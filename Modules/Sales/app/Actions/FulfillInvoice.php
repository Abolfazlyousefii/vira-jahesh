<?php

namespace Modules\Sales\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Inventory\Actions\ReserveStock;
use Modules\Sales\Models\FulfillmentOrder;
use Modules\Sales\Models\Proforma;
use Modules\Sales\Models\Sale;
use Modules\Sales\Support\FulfillmentAccess;

final class FulfillInvoice
{
    public const ACTIONS = [
        'approve' => ['finance', 'finance', 'ready'],
        'start' => ['picking', 'ready', 'collecting'],
        'scan' => ['picking', 'collecting', 'collecting'],
        'quantity' => ['picking', 'collecting', 'collecting'],
        'finish' => ['picking', 'collecting', 'packing'],
        'pack' => ['packing', 'packing', 'shipping'],
        'ship' => ['shipping', 'shipping', 'shipped'],
    ];

    public const LABELS = [
        'finance' => 'در انتظار بررسی مالی',
        'ready' => 'آمادهٔ جمع‌آوری',
        'collecting' => 'در حال جمع‌آوری',
        'packing' => 'آمادهٔ بسته‌بندی',
        'shipping' => 'آمادهٔ ارسال',
        'shipped' => 'ارسال‌شده',
        'stopped' => 'متوقف‌شده به‌علت مرجوعی',
    ];

    public const OPEN_STATES = ['finance', 'ready', 'collecting', 'packing', 'shipping'];

    public const METHODS = ['courier' => 'پیک', 'carrier' => 'باربری / پست', 'pickup' => 'تحویل حضوری'];

    /** Called inside the same transaction that issues a direct invoice. */
    public function register(Sale $sale, array $lines): void
    {
        abort_unless(DB::transactionLevel() > 0 && $sale->channel === 'direct' && $lines !== [], 422);
        FulfillmentOrder::create(['sale_id' => $sale->id, 'status' => 'finance', 'history' => [
            $this->event(null, 'finance', $sale->created_at->toISOString()),
        ]])->lines()->createMany($lines);
    }

    public function registerApproved(Sale $sale, array $lines, string $review, ?string $reference): void
    {
        FulfillmentAccess::check('finance', write: true);
        abort_unless(DB::transactionLevel() > 0 && $sale->channel === 'direct' && $lines !== [], 422);
        FulfillmentOrder::create([
            'sale_id' => $sale->id, 'status' => 'ready', 'finance_review' => $review, 'finance_reference' => $reference,
            'history' => [$this->event('finance', 'ready', now()->toISOString())],
        ])->lines()->createMany($lines);
    }

    public function change(int $id, int $version, string $action, array $input = []): FulfillmentOrder
    {
        abort_unless(isset(self::ACTIONS[$action]), 403);
        [$desk, $before, $after] = self::ACTIONS[$action];
        FulfillmentAccess::check($desk, write: true);

        return DB::transaction(function () use ($id, $version, $action, $input, $before, $after): FulfillmentOrder {
            $order = FulfillmentOrder::lockForUpdate()->findOrFail($id);
            $this->require($order->status === $before && $order->version === $version, 'این فاکتور تغییر کرده است. آخرین وضعیت را بررسی کنید.');
            $this->advance($order, $after);

            match ($action) {
                'approve' => $this->approve($order, $input),
                'scan', 'quantity' => $this->pick($order, $action, $input),
                'finish' => $this->require(! $order->lines()->whereHas('item', fn ($query) => $query->whereColumn('sale_items.quantity', '>', 'fulfillment_lines.picked'))->exists(),
                    'برای پایان جمع‌آوری، تعداد همهٔ اقلام باید کامل باشد.'),
                'pack' => $this->pack($order, $input),
                'ship' => $this->ship($order, $input),
                default => null,
            };

            return $order;
        }, 3);
    }

    /** An early return preserves the existing returns flow and stops the entire open task. */
    public function stopForReturn(int $saleId): void
    {
        abort_unless(DB::transactionLevel() > 0, 422);
        $order = FulfillmentOrder::where('sale_id', $saleId)->lockForUpdate()->first();
        if ($order && ! in_array($order->status, ['shipped', 'stopped'], true)) {
            if (Proforma::where('sale_id', $saleId)->exists()) {
                throw ValidationException::withMessages(['returnQuantity' => 'ثبت مرجوعی پس از خروج کالا و ارسال فاکتور امکان‌پذیر است.']);
            }
            $this->advance($order, 'stopped');
        }
    }

    private function advance(FulfillmentOrder $order, string $status): void
    {
        $history = $order->history;
        if ($status !== $order->status) {
            $history[] = $this->event($order->status, $status, now()->toISOString());
        }
        // The conditional update also rejects concurrent writes on SQLite, which lacks row locks.
        $updated = FulfillmentOrder::whereKey($order->id)->where('version', $order->version)->update([
            'status' => $status, 'version' => $order->version + 1, 'history' => json_encode($history, JSON_THROW_ON_ERROR),
        ]);
        $this->require($updated === 1, 'این فاکتور تغییر کرده است. آخرین وضعیت را بررسی کنید.');
        $order->refresh();
    }

    private function event(?string $from, string $to, string $at): array
    {
        return ['from' => $from, 'to' => $to, 'actor_id' => auth()->id(), 'actor' => auth()->user()->name, 'at' => $at];
    }

    private function approve(FulfillmentOrder $order, array $input): void
    {
        $data = Validator::make($input, [
            'review' => ['required', 'string', 'max:500'],
            'reference' => ['nullable', 'string', 'max:100'],
        ], ['review.required' => 'نتیجهٔ بررسی مالی را وارد کنید.'], ['review' => 'نتیجهٔ بررسی', 'reference' => 'مرجع مالی'])->validate();
        $sale = Sale::where('channel', 'direct')->lockForUpdate()->findOrFail($order->sale_id);
        InvoiceAccounting::approve($sale, null, $data['reference'] ?? null, $input['terminal'] ?? null, $input['postingDigest'] ?? null);
        $order->update(['finance_review' => $data['review'], 'finance_reference' => $data['reference'] ?? null]);
    }

    private function pick(FulfillmentOrder $order, string $action, array $input): void
    {
        if ($action === 'scan') {
            $barcode = WorkspaceAccess::digits((string) ($input['barcode'] ?? ''));
            $this->require(preg_match('/^[0-9]{4,64}$/D', $barcode) === 1, 'بارکد معتبر وارد کنید.');
            $matches = $order->lines()->where('barcode', $barcode)->with('item')->limit(2)->get();
            $this->require($matches->count() === 1, 'بارکد به یک قلم مشخص در این فاکتور تعلق ندارد.');
            $line = $matches->first();
            $this->require(! in_array($line->unit, ['متر', 'کیلو', 'کیلوگرم', 'گرم', 'لیتر'], true), 'مقدار این قلم را دستی وارد کنید.');
            $quantity = $line->picked + 1;
        } else {
            $data = Validator::make($input, ['line' => ['required', 'integer'], 'quantity' => ['required', 'integer', 'min:0']],
                [], ['line' => 'ردیف فاکتور', 'quantity' => 'تعداد جمع‌شده'])->validate();
            $line = $order->lines()->with('item')->find($data['line']);
            $this->require($line !== null, 'این ردیف در فاکتور انتخاب‌شده وجود ندارد.');
            $quantity = (int) $data['quantity'];
        }
        $this->require($quantity <= $line->item->quantity, 'تعداد ثبت‌شده نمی‌تواند از تعداد فاکتور بیشتر باشد.');
        $line->update(['picked' => $quantity]);
    }

    private function pack(FulfillmentOrder $order, array $input): void
    {
        $data = Validator::make($input, ['packages' => ['required', 'integer', 'between:1,9999'], 'note' => ['nullable', 'string', 'max:500']],
            [], ['packages' => 'تعداد بسته', 'note' => 'یادداشت بسته‌بندی'])->validate();
        $order->update(['packages' => $data['packages'], 'packing_note' => $data['note'] ?? null]);
    }

    private function ship(FulfillmentOrder $order, array $input): void
    {
        $data = Validator::make($input, [
            'method' => ['required', Rule::in(array_keys(self::METHODS))],
            'tracking' => [Rule::requiredIf(($input['method'] ?? '') !== 'pickup'), 'nullable', 'string', 'max:100'],
        ], ['tracking.required' => 'کد رهگیری یا بارنامه را وارد کنید.'], ['method' => 'روش تحویل', 'tracking' => 'کد رهگیری'])->validate();
        $updates = ['shipping_method' => $data['method'], 'tracking' => $data['tracking'] ?? null];
        $proforma = Proforma::where('sale_id', $order->sale_id)->first();
        if ($proforma) {
            $document = app(ReserveStock::class)->dispatch($proforma->reservation_source, $proforma->warehouse_id, $order->sale->invoice_number, $proforma->lines);
            $updates['dispatch_document_id'] = $document->id;
        }
        $order->update($updates);
    }

    private function require(bool $condition, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['fulfillment' => $message]);
        }
    }
}

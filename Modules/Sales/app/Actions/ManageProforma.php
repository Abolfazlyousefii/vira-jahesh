<?php

namespace Modules\Sales\Actions;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Actions\ProductDirectory;
use Modules\Customers\Actions\CustomerDirectory;
use Modules\Inventory\Actions\ReserveStock;
use Modules\Inventory\Models\Warehouse;
use Modules\Sales\Models\Proforma;
use Modules\Sales\Models\Sale;
use Modules\Sales\Support\FulfillmentAccess;
use Modules\Sales\Support\ProformaAccess;

final class ManageProforma
{
    public function save(string $token, ?int $id, int $version, int $warehouse, ?int $customer, array $items, string $payment, ?array $prices = null, array $details = [], ?int $seller = null, bool $submit = false): Proforma
    {
        ProformaAccess::checkSales(write: true);
        abort_unless($id !== null || ProformaAccess::startsNew(), 404);
        abort_unless(! $submit || FulfillmentAccess::available(), 404);
        [$items, $details] = app(RecordSale::class)->validateInput($token, $warehouse, $customer, $items, 'direct', $payment, $details, $submit);
        $status = $submit ? 'pending' : 'draft';
        $hash = hash('sha256', json_encode([$warehouse, $customer, $items, $prices, $payment, $details, $seller, $status], JSON_THROW_ON_ERROR));

        try {
            return DB::transaction(function () use ($token, $id, $version, $warehouse, $customer, $items, $payment, $prices, $details, $seller, $submit, $status, $hash) {
                $query = Proforma::visible()->where('request_token', $token)->lockForUpdate();
                $document = $id !== null ? $query->findOrFail($id) : $query->first();
                if ($document && $document->status === $status && hash_equals($document->request_hash, $hash)
                    && ($document->version === $version || $document->version === $version + 1)) {
                    $this->require($document->current_status === $status, 'مهلت رزرو این پیش‌فاکتور تمام شده است.');

                    return $document;
                }
                if ($document) {
                    $this->require($id !== null && $version === $document->version && in_array($document->current_status, Proforma::EDITABLE, true),
                        'پیش‌فاکتور تغییر کرده است. آخرین نسخه را باز کنید.');
                    if ($document->status === 'pending') {
                        $this->expireLocked($document);
                    }
                }
                $attribution = app(InvoiceSellerDirectory::class)->resolve($seller, 'direct');
                $name = $customer ? app(CustomerDirectory::class)->find($customer)->name : 'مشتری گذری';
                [$lines, $total] = $this->snapshot($items, $prices);
                $location = Warehouse::findOrFail($warehouse);
                $source = $submit ? (string) Str::uuid() : null;
                $expires = $submit ? now()->addHours(max(1, min(168, (int) config('vira.proformas.hours')))) : null;
                if ($submit) {
                    app(ReserveStock::class)->place($source, $warehouse, $lines, $expires);
                }
                $document ??= new Proforma(['user_id' => auth()->id(), 'request_token' => $token, 'version' => 0, 'history' => []]);
                $document->fill([
                    'request_hash' => $hash, 'assigned_employee_id' => $attribution['employee_id'], 'attribution' => $attribution['snapshot'],
                    'customer_id' => $customer, 'customer_name' => $name, 'warehouse_id' => $warehouse, 'warehouse_name' => $location->name,
                    'payment_method' => $payment, 'lines' => $lines, 'total_toman' => $total, 'details' => $details,
                    'expires_at' => $expires, 'reservation_source' => $source ?? $document->reservation_source,
                ]);
                $this->transition($document, $status);

                return $document;
            }, 5);
        } catch (UniqueConstraintViolationException $error) {
            $existing = Proforma::visible()->where('request_token', $token)->where('user_id', auth()->id())->first();
            if ($id === null && $existing?->version === 1 && $existing->current_status === $status && hash_equals($existing->request_hash, $hash)) {
                return $existing;
            }
            throw $error;
        }
    }

    public function review(int $id, int $version, string $decision, string $note, ?string $reference = null, bool $received = false, ?int $terminal = null, ?string $postingDigest = null): Proforma
    {
        FulfillmentAccess::check('finance', write: true);
        abort_unless(in_array($decision, ['approve', 'returned', 'rejected'], true), 403);
        $note = trim($note);
        $reference = filled($reference) ? trim($reference) : null;
        Validator::make(compact('note', 'reference'), ['note' => 'required|string|max:500', 'reference' => 'nullable|string|max:100'],
            [], ['note' => 'نتیجهٔ بررسی مالی', 'reference' => 'مرجع دریافت'])->validate();

        return DB::transaction(function () use ($id, $version, $decision, $note, $reference, $received, $terminal, $postingDigest): Proforma {
            $document = Proforma::whereNotNull('reservation_source')->lockForUpdate()->findOrFail($id);
            $last = collect($document->history)->last();
            if ($decision === 'approve' && $document->status === 'approved' && $document->version === $version + 1
                && $last['actor_id'] === auth()->id() && $last['note'] === $note && $last['reference'] === $reference) {
                return $document;
            }
            $this->require($document->current_status === 'pending' && $document->version === $version,
                'پیش‌فاکتور تغییر کرده یا مهلت رزرو تمام شده است.');
            if ($decision === 'approve') {
                $this->require($document->payment_method === 'terms' || $received, 'دریافت کامل مبلغ را پس از بررسی تأیید کنید.');
                $sale = $this->issue($document, $note, $reference);
                InvoiceAccounting::approve($sale, $document, $reference, $terminal, $postingDigest);
                $document->sale_id = $sale->id;
                $this->transition($document, 'approved', $note, $reference);
            } else {
                app(ReserveStock::class)->release($document->reservation_source, $document->warehouse_id, $decision);
                $this->transition($document, $decision, $note);
            }

            return $document;
        }, 5);
    }

    public function cancel(int $id, int $version): void
    {
        ProformaAccess::checkSales(write: true);
        DB::transaction(function () use ($id, $version) {
            $document = Proforma::visible()->lockForUpdate()->findOrFail($id);
            $this->require($document->version === $version && in_array($document->status, [...Proforma::EDITABLE, 'pending'], true),
                'پیش‌فاکتور تغییر کرده یا قابل لغو نیست.');
            if ($document->status === 'pending') {
                app(ReserveStock::class)->release($document->reservation_source, $document->warehouse_id, 'canceled');
            }
            $this->transition($document, 'canceled');
        }, 5);
    }

    public function expire(): int
    {
        if (! Schema::hasTable('sales_proformas')) {
            return 0;
        }
        $count = 0;
        Proforma::where('status', 'pending')->where('expires_at', '<=', now())->select('id')->chunkById(100, function ($expired) use (&$count) {
            foreach ($expired as $candidate) {
                $count += DB::transaction(function () use ($candidate): int {
                    $document = Proforma::lockForUpdate()->findOrFail($candidate->id);
                    if ($document->status !== 'pending' || $document->current_status !== 'expired') {
                        return 0;
                    }
                    $this->expireLocked($document);

                    return 1;
                }, 5);
            }
        });

        return $count;
    }

    private function expireLocked(Proforma $document): void
    {
        app(ReserveStock::class)->release($document->reservation_source, $document->warehouse_id, 'expired');
        $this->transition($document, 'expired', automatic: true);
    }

    private function transition(Proforma $document, string $status, ?string $note = null, ?string $reference = null, bool $automatic = false): void
    {
        if ($document->status !== $status) {
            $document->history = [...$document->history, [
                'from' => $document->status, 'to' => $status, 'at' => now()->toIso8601String(),
                'actor_id' => $automatic ? null : auth()->id(), 'actor' => $automatic ? 'سامانه' : auth()->user()->name,
                'note' => $note, 'reference' => $reference,
            ]];
        }
        $document->status = $status;
        $document->version++;
        $document->save();
    }

    private function snapshot(array $items, ?array $prices): array
    {
        $lines = [];
        $total = 0;
        foreach ($items as $item) {
            $product = app(ProductDirectory::class)->forSale($item['product_id']);
            $price = $product->price_toman;
            $this->require($prices === null || ($prices[$product->id] ?? null) === $price,
                "قیمت «{$product->name}» تغییر کرده است. قیمت‌ها را به‌روز کنید.", 'items');
            $this->require($price <= intdiv(9_000_000_000_000_000 - $total, $item['quantity']), 'جمع فاکتور از سقف مجاز بیشتر است.', 'items');
            $total += $price * $item['quantity'];
            $lines[] = [...$item, 'name' => $product->name, 'sku' => $product->sku, 'unit_price_toman' => $price,
                'barcode' => $product->barcode, 'unit' => $product->unit ?: 'عدد',
                'variant' => collect($product->options ?: [$product->color, $product->size])->flatten()->filter()->implode(' · ') ?: null];
        }

        return [$lines, $total];
    }

    private function issue(Proforma $document, string $note, ?string $reference): Sale
    {
        app(ReserveStock::class)->commit($document->reservation_source, $document->warehouse_id, count($document->lines));
        $sale = new Sale([
            'request_token' => $document->reservation_source, 'request_hash' => $document->request_hash,
            'warehouse_id' => $document->warehouse_id, 'customer_id' => $document->customer_id, 'customer_name' => $document->customer_name,
            'invoice_note' => $document->details['note'] ?? null, 'visit_location' => $document->details['visit'] ?? null,
            'payment_terms_note' => $document->payment_method === 'terms' ? $document->details['terms_note'] : null,
            'user_id' => $document->user_id, 'channel' => 'direct', 'payment_method' => $document->payment_method,
            'total_toman' => $document->total_toman, 'received_toman' => $document->payment_method === 'terms' ? 0 : $document->total_toman,
        ]);
        $sale->assigned_employee_id = $document->assigned_employee_id;
        $sale->issuance_attribution = $document->attribution;
        $sale->save();
        $picking = [];
        foreach ($document->lines as $line) {
            $item = $sale->items()->create(array_intersect_key($line, array_flip(['product_id', 'name', 'sku', 'unit_price_toman', 'quantity'])));
            $picking[] = ['sale_item_id' => $item->id, 'barcode' => $line['barcode'], 'unit' => $line['unit'], 'variant' => $line['variant']];
        }
        app(FulfillInvoice::class)->registerApproved($sale, $picking, $note, $reference);

        return $sale;
    }

    private function require(bool $valid, string $message, string $field = 'proforma'): void
    {
        if (! $valid) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }
}

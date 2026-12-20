<?php

namespace Modules\Accounting\Actions;

use App\Support\ModuleAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Accounting\Support\CollectionAccess;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Sales\Actions\PosInvoiceSource;
use Modules\Sales\Models\Sale;

final class PosPosting
{
    public function __construct(private SalePosting $posting) {}

    public static function visible(): bool
    {
        return app(ModuleAccess::class)->available('Pos') && CollectionAccess::visible();
    }

    public static function canPost(): bool
    {
        return self::visible() && CollectionAccess::canWrite() && SalePosting::canPost(true);
    }

    private static function check(bool $write = false): void
    {
        CollectionAccess::check($write);
        abort_unless(app(ModuleAccess::class)->available('Pos'), 404);
        if ($write) {
            Treasury::access(true);
        }
    }

    private static function ensure(bool $condition, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['posting' => $message]);
        }
    }

    /** Called only by checkout, inside the original sale and stock transaction. No posting grant is delegated to the cashier. */
    public static function enqueue(Sale $sale): void
    {
        WorkspaceAccess::check('Pos', 'pos.manage');
        abort_unless(DB::transactionLevel() && $sale->wasRecentlyCreated && $sale->channel === 'pos' && $sale->user_id === auth()->id(), 403);
        if (! SalePosting::enabled()) {
            return;
        }

        DB::table('accounting_books')->where('id', 1)->lockForUpdate()->sole();
        $date = $sale->created_at->setTimezone('Asia/Tehran')->toDateString();
        $year = DB::table('accounting_years')->where('book_id', 1)->whereNull('closed_at')
            ->where('starts_on', '<=', $date)->where('ends_on', '>=', $date)->lockForUpdate()->value('id');
        self::ensure((bool) $year, 'برای تاریخ فروش صندوق سال مالی باز وجود ندارد. با مسئول مالی تماس بگیرید.');
        self::ensure($sale->total_toman > 0 && $sale->total_toman <= Ledger::MAX_AMOUNT, 'مبلغ فاکتور صندوق برای ثبت در دفتر معتبر نیست. مبلغ فروش را بررسی کنید.');
        DB::table('accounting_pos_queue')->insert(['sale_id' => $sale->id, 'year_id' => $year, 'document_date' => $date]);
    }

    public static function hasPending(int $year): bool
    {
        return DB::table('accounting_pos_queue')->where('year_id', $year)->whereNull('journal_id')->exists();
    }

    public function pending(?int $year = null): array
    {
        self::check();
        $dates = DB::table('accounting_pos_queue')->whereNull('journal_id')
            ->when($year !== null, fn ($q) => $q->where('year_id', $year))->pluck('document_date', 'sale_id');

        return $dates->isEmpty() ? [] : PosInvoiceSource::pending($dates->keys()->all())
            ->map(fn ($row) => $row + ['date' => Ledger::jalali($dates[$row['id']])])->all();
    }

    public function terminals(): array
    {
        self::check(true);

        return SalePosting::terminals();
    }

    private function source(object $ticket, bool $lock): array
    {
        $source = PosInvoiceSource::snapshot($ticket->sale_id, $lock);
        self::ensure($source['date'] === $ticket->document_date && in_array($source['method'], ['cash', 'card'], true), 'تاریخ یا روش پرداخت فاکتور با فروش صندوق هم‌خوانی ندارد.');

        return $source;
    }

    public function preview(int $saleId, ?string $reference, ?int $terminal): array
    {
        self::check(true);
        $ticket = DB::table('accounting_pos_queue')->where('sale_id', $saleId)->whereNull('journal_id')->first();
        abort_unless($ticket, 404);
        $source = $this->source($ticket, false);

        return $this->posting->preview($source, $reference, $terminal) + ['returned' => $source['returned']];
    }

    public function post(int $saleId, ?string $reference, ?int $terminal, string $digest): int
    {
        self::check(true);
        $hash = hash('sha256', json_encode([auth()->id(), $saleId, WorkspaceAccess::digits($reference ?? ''), $terminal, $digest], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($saleId, $reference, $terminal, $digest, $hash) {
            DB::table('accounting_books')->where('id', 1)->lockForUpdate()->sole();
            $ticket = DB::table('accounting_pos_queue')->where('sale_id', $saleId)->lockForUpdate()->first();
            abort_unless($ticket, 404);
            $source = $this->source($ticket, true);
            if ($ticket->journal_id) {
                self::ensure(hash_equals($ticket->request_hash, $hash), 'سند این فروش صندوق قبلاً ثبت شده است.');

                return $ticket->journal_id;
            }
            $this->posting->post($saleId, $source['invoice'], $source, $reference, $terminal, $digest);
            $journal = DB::table('accounting_journals')->where('sale_id', $saleId)->where('year_id', $ticket->year_id)
                ->where('treasury_kind', 'sale')->where('status', 'posted')->sole();
            DB::table('accounting_pos_queue')->where('sale_id', $saleId)->update(['journal_id' => $journal->id, 'request_hash' => $hash]);

            return $journal->id;
        }, 5);
    }
}

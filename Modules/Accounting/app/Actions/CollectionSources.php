<?php

namespace Modules\Accounting\Actions;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Accounting\Support\AccountingAccess;
use Modules\Accounting\Support\CollectionAccess;

/** Previously posted incoming instruments. Initial sale receipts are part of the sales journal and never enter this pool. */
final class CollectionSources
{
    private const ACTIVE = ['held', 'collecting', 'endorsed', 'cleared'];

    private static function sources(int $party, string $method): Builder
    {
        $voucher = $method === 'voucher';
        $key = $voucher ? 'voucher_id' : 'cheque_id';
        $used = DB::table('accounting_collection_allocations')->whereNull('released_at')->whereNotNull($key)
            ->select($key)->selectRaw('SUM(amount) as used')->groupBy($key);

        if ($voucher) {
            $query = DB::table('accounting_vouchers as s')
                ->join('accounting_journals as j', 'j.id', '=', 's.journal_id')
                ->where('s.kind', 'receipt')->whereNull('s.cancel_reason')
                ->where('j.treasury_kind', 'receipt');
        } else {
            // A reversed approval can later be approved again. Only the extant approval is an available source.
            $query = DB::table('accounting_cheques as s')
                ->join('accounting_cheque_events as e', 'e.cheque_id', '=', 's.id')
                ->join('accounting_journals as j', 'j.id', '=', 'e.journal_id')
                ->where('e.operation', 'approve')->where('s.book_id', 1)->where('s.purpose', 'trade')
                ->where('s.kind', 'in')->whereIn('s.state', self::ACTIVE)->where('j.treasury_kind', 'cheque')
                ->addSelect('s.version', 's.last_date');
        }

        return $query->join('accounting_years as y', 'y.id', '=', 'j.year_id')->where('y.book_id', 1)
            ->leftJoin('accounting_journals as r', 'r.reverses_id', '=', 'j.id')->whereNull('r.id')
            ->leftJoinSub($used, 'u', 'u.'.$key, '=', 's.id')
            ->where('s.party_id', $party)->where('j.status', 'posted')->whereNull('j.sale_id')
            ->where('j.document_date', '<=', now('Asia/Tehran')->toDateString())
            ->whereRaw('s.amount > COALESCE(u.used, 0)')
            ->addSelect('s.id', 's.amount', 'j.id as journal_id', 'j.document_date', 'u.used')
            ->orderBy('j.document_date')->orderBy('s.id');
    }

    private static function item(string $method, object $row): array
    {
        return [
            'method' => $method, 'source_id' => $row->id, 'journal_id' => $row->journal_id,
            'number' => $method === 'voucher' ? Treasury::number((object) ['kind' => 'receipt', 'id' => $row->id]) : ChequeBook::number($row->id),
            'date' => Ledger::jalali($row->document_date), 'amount' => (int) $row->amount - (int) $row->used,
            'version' => $row->version ?? null, 'since' => $row->last_date ?? $row->document_date,
        ];
    }

    public static function available(int $party): array
    {
        CollectionAccess::check(true);
        abort_unless(CollectionAccess::canAllocateExisting(), 403);
        if (! app(CollectionDirectory::class)->hasOpenInvoices($party)) {
            return [];
        }
        $items = [];
        foreach (['voucher' => 'treasury', 'received' => 'cheques'] as $method => $section) {
            if (! auth()->user()->can(["accounting-$section.view", "accounting-$section.manage"])) {
                continue;
            }
            foreach (self::sources($party, $method)->get() as $row) {
                $items[] = Arr::only(self::item($method, $row), ['method', 'source_id', 'number', 'date', 'amount']);
            }
        }

        return $items;
    }

    /** Called under the book lock at commit, and re-resolves all source identities, amounts and states. */
    public static function selected(int $party, array $payments, string $day): array
    {
        $selected = [];
        foreach (['voucher', 'received'] as $method) {
            $ids = [];
            foreach ($payments as $i => $payment) {
                if ($payment['method'] === $method) {
                    $ids[$i] = $payment['source_id'];
                }
            }
            if (! $ids) {
                continue;
            }
            abort_unless(CollectionAccess::canAllocateExisting(), 403);
            $method === 'voucher' ? Treasury::access(true) : ChequeBook::access(true, true);
            $records = self::sources($party, $method)->whereIn('s.id', $ids)->get()->keyBy('id');
            foreach ($ids as $i => $id) {
                $item = $records->has($id) ? self::item($method, $records->get($id)) : null;
                if (! $item || $item['since'] > $day || $item['amount'] < $payments[$i]['amount'] || count(array_keys($ids, $id, true)) !== 1) {
                    throw ValidationException::withMessages(['payments' => 'دریافت قبلی معتبر نیست، تاریخ آن بعد از تخصیص است، تکراری است یا ماندهٔ کافی ندارد.']);
                }
                $selected[$i] = $item;
            }
        }

        return $selected;
    }

    public static function reverseReceipt(int $journal, string $date): void
    {
        abort_unless(DB::transactionLevel() > 0, 422);
        $links = DB::table('accounting_collection_allocations')->where('journal_id', $journal)->whereNotNull('voucher_id')->whereNull('released_at');
        if (! $links->exists()) {
            return;
        }
        Treasury::access(true);
        AccountingAccess::check('accounting-posting.manage');
        abort_unless(DB::table('accounting_journals')->where('reverses_id', $journal)
            ->where('document_date', $date)->where('status', 'posted')->exists(), 422);
        self::checkEffectiveDate($links, $date);
        $links->update(['released_at' => now()]);
    }

    private static function checkEffectiveDate(Builder $links, string $date): void
    {
        if ($date > now('Asia/Tehran')->toDateString() || DB::table('accounting_collections')->whereIn('id', (clone $links)->select('collection_id'))->where('date', '>', $date)->exists()) {
            throw ValidationException::withMessages(['collection' => 'تاریخ اصلاح دریافت باید از آخرین تخصیص آن تا امروز باشد.']);
        }
    }

    /** ChequeBook owns transitions. Share its transaction, including corrections and a reversal of the original approval. */
    public static function syncCheque(object $ch): void
    {
        if ($ch->kind !== 'in' || $ch->purpose !== 'trade') {
            return;
        }
        abort_unless(DB::transactionLevel() > 0, 422);
        $active = in_array($ch->state, self::ACTIVE, true);
        $links = DB::table('accounting_collection_allocations')->where('cheque_id', $ch->id)
            ->when($active, fn ($q) => $q->whereNotNull('released_at'), fn ($q) => $q->whereNull('released_at'));
        $rows = (clone $links)->orderBy('sale_id')->lockForUpdate()->get();
        if ($rows->isEmpty()) {
            return;
        }
        ChequeBook::access(true, true);
        abort_unless(DB::table('accounting_cheques')->where('id', $ch->id)->where('book_id', 1)
            ->where('kind', 'in')->where('purpose', 'trade')->where('state', $ch->state)
            ->where('last_date', $ch->last_date)->where('version', $ch->version)->exists(), 422);
        self::checkEffectiveDate($links, $ch->last_date);
        if ($active) {
            $paid = DB::table('accounting_collection_allocations')->whereIn('sale_id', $rows->pluck('sale_id')->unique())
                ->whereNull('released_at')->select('sale_id')->selectRaw('SUM(amount) as paid')->groupBy('sale_id')->pluck('paid', 'sale_id');
            $reductions = SaleReturns::reductions($rows->pluck('sale_id')->unique()->all());
            foreach ($rows->groupBy('sale_id') as $id => $allocations) {
                if ((int) $paid->get($id, 0) + $allocations->sum('amount') > $allocations->first()->invoice_total - (int) $reductions->get($id, 0)) {
                    throw ValidationException::withMessages(['cheque' => 'فعال‌سازی دوبارهٔ چک از ماندهٔ فاکتور فروش بیشتر می‌شود. ابتدا دریافت جایگزین را بررسی کنید.']);
                }
            }
        }
        $links->update(['released_at' => $active ? null : now()]);
    }
}

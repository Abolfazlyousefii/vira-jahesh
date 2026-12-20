<?php

namespace Modules\Accounting\Actions;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Accounting\Support\ValuationAccess;
use Modules\Inventory\Actions\ValuationSources;

/**
 * Read a coherent stock history from the owning modules and replay it to year end.
 * The only authority for accounting amounts is the local posted book.
 */
final class StockValuation
{
    public function report(int $year, bool $lock = false): array
    {
        ValuationAccess::check();
        abort_if($lock && DB::transactionLevel() === 0, 422);

        return DB::transaction(function () use ($year, $lock) {
            $period = app(PartyLedgerReport::class)->period($year);
            abort_unless($period && $period->id === $year, 404);
            $through = min($period->ends_on, now('Asia/Tehran')->toDateString());
            $source = app(ValuationSources::class)->get($through, $lock);
            $firstYear = ! DB::table('accounting_years')->where('book_id', 1)->where('starts_on', '<', $period->starts_on)->exists();
            $bases = DB::table('accounting_valuation_bases as b')
                ->join('accounting_years as y', 'y.id', '=', 'b.year_id')
                ->where('y.book_id', 1)->where('y.starts_on', '<=', $period->ends_on)
                ->get(['b.*'])->keyBy('movement_id')->all();
            $costs = DB::table('accounting_valuation_issues as i')
                ->join('accounting_journals as j', 'j.id', '=', 'i.journal_id')
                ->join('accounting_years as y', 'y.id', '=', 'j.year_id')
                ->where('y.book_id', 1)->where('j.status', 'posted')->where('j.treasury_kind', 'cost')
                ->whereColumn('i.year_id', 'j.year_id')->where('j.document_date', '<=', $through)
                ->get(['i.id', 'i.movement_id', 'i.sale_id', 'i.warehouse_id', 'i.product_id', 'i.quantity', 'i.cost_toman', 'i.sale_toman', 'j.number', 'j.id as journal_id'])
                ->keyBy('movement_id')->all();
            $revenue = DB::table('accounting_journals as j')
                ->join('accounting_years as y', 'y.id', '=', 'j.year_id')
                ->where('y.book_id', 1)->where('j.status', 'posted')->where('j.treasury_kind', 'sale')->whereNotNull('j.sale_id')
                ->where('j.document_date', '<=', $through)
                ->get(['j.id', 'j.year_id', 'j.sale_id', 'j.document_date'])->keyBy('sale_id')->all();
            $purchases = $this->purchases($through);
            $report = (new ValuationReplay(
                $period, $firstYear, $source['products'], $source['warehouses'], $purchases, $bases, $costs, $revenue,
                $this->saleReturns($through), $this->purchaseReturns($through),
            ))->run($source['movements'], $source['waiting']);
            [$book, $stockCodes] = $this->inventoryLedger($year, $through);
            $gap = ValuationMath::bounded($book - $report['value']);

            return $report + compact('book', 'gap', 'stockCodes');
        });
    }

    private function saleReturns(string $through): array
    {
        $refunds = $this->returns('accounting_sale_returns', 'sale_return', $through)
            ->get(['r.return_id', 'r.quantity', 'r.amount', 'r.sale_id', 'r.issue_id', 'r.cost', 'r.journal_id', 'j.number', 'j.document_date', 'j.year_id'])
            ->keyBy('return_id')->all();
        // Only the issue snapshot can identify a reversal included in a later cost posting.
        if ($refunds) {
            $linked = array_filter(array_unique(array_column($refunds, 'issue_id')));
            $issues = DB::table('accounting_valuation_issues')->whereIntegerInRaw('id', $linked)
                ->select(['id', 'snapshot'])->cursor();
            foreach ($issues as $issue) {
                $snapshot = json_decode($issue->snapshot, true, flags: JSON_THROW_ON_ERROR);
                foreach ($snapshot['returns'] ?? [] as $offset) {
                    $refund = $refunds[$offset['return']] ?? null;
                    if (! $refund || $refund->issue_id !== $issue->id || $refund->cost !== $offset['cost']
                        || $refund->journal_id !== $offset['journal']) {
                        throw ValidationException::withMessages(['valuation' => 'بهای برگشت با سابقهٔ خروج فروش یکسان نیست.']);
                    }
                    $refund->deferred = true;
                }
            }
        }

        return $refunds;
    }

    private function purchaseReturns(string $through): array
    {
        $buyReturns = [];
        foreach ($this->returns('accounting_purchase_returns', 'buy_return', $through)
            ->select(['r.id', 'r.lines', 'r.cost', 'r.warehouse_id', 'r.journal_id', 'j.number'])->cursor() as $return) {
            $lines = json_decode($return->lines, true, flags: JSON_THROW_ON_ERROR);
            if (! $lines || array_sum(array_column($lines, 'cost')) !== $return->cost
                || count(array_unique(array_column($lines, 'product'))) !== count($lines)) {
                throw ValidationException::withMessages(['valuation' => 'اقلام برگشت از خرید با بهای ثبت‌شده در دفتر هم‌خوانی ندارد.']);
            }
            foreach ($lines as $line) {
                $buyReturns[$return->id][$line['product']] = [
                    'wh' => $return->warehouse_id, 'qty' => $line['qty'], 'cost' => $line['cost'],
                    'journal' => $return->journal_id, 'number' => $return->number,
                ];
            }
        }

        return $buyReturns;
    }

    private function returns(string $table, string $kind, string $through): Builder
    {
        return DB::table($table.' as r')->join('accounting_journals as j', 'j.id', '=', 'r.journal_id')
            ->join('accounting_years as y', 'y.id', '=', 'j.year_id')
            ->where('y.book_id', 1)->where('j.status', 'posted')->where('j.treasury_kind', $kind)
            ->where('j.document_date', '<=', $through);
    }

    /**
     * A posted invoice matches whole receipts, but one SKU can span many receipts.
     * Allocate (subtotal + freight - discount) in proportion to invoice line amounts.
     * Rounding cumulative shares, then differencing them, preserves the exact posted debit.
     */
    private function purchases(string $through): array
    {
        $invoices = DB::table('accounting_purchases as p')
            ->join('accounting_journals as j', 'j.id', '=', 'p.journal_id')
            ->join('accounting_years as y', 'y.id', '=', 'j.year_id')
            ->where('y.book_id', 1)->where('j.status', 'posted')->where('j.treasury_kind', 'purchase')
            ->whereColumn('p.year_id', 'j.year_id')->whereNull('p.cancelled_at')
            ->where('j.document_date', '<=', $through)
            ->select(['p.id', 'p.lines', 'p.total', 'p.tax', 'p.discount', 'p.freight', 'p.journal_id']);
        $links = DB::table('accounting_purchase_receipts')->pluck('purchase_id', 'receipt_id');
        $lines = [];
        foreach ($invoices->cursor() as $invoice) {
            $net = (int) $invoice->total - (int) $invoice->tax;
            $subtotal = $net + (int) $invoice->discount - (int) $invoice->freight;
            $weight = $allocated = 0;
            foreach (json_decode($invoice->lines, true, flags: JSON_THROW_ON_ERROR) as $line) {
                $weight += ValuationMath::amount($line['qty'], $line['price']);
                $cumulative = ValuationMath::share($net, $subtotal, $weight);
                $lines[$invoice->id][$line['product']] = [
                    'purchase_id' => (int) $invoice->id, 'purchase_journal' => (int) $invoice->journal_id,
                    'qty' => $line['qty'], 'unit' => $line['price'], 'total' => $cumulative - $allocated,
                ];
                $allocated = $cumulative;
            }
            PurchaseBook::ensure($allocated === $net && $weight === $subtotal, 'جمع اقلام فاکتور خرید با سند موجودی یکسان نیست.');
        }

        $receipts = [];
        foreach ($links as $receipt => $invoice) {
            if (isset($lines[$invoice])) {
                $receipts[$receipt] = $lines[$invoice];
            }
        }

        return $receipts;
    }

    /** Include every inventory subaccount, including inactive historical mappings, before closing. */
    private function inventoryLedger(int $year, string $through): array
    {
        $accounts = DB::table('accounting_accounts as a')
            ->join('accounting_accounts as parent', 'parent.id', '=', 'a.parent_id')
            ->where('a.book_id', 1)->where('parent.book_id', 1)->where('parent.code', '13')
            ->where('a.level', 3)->orderBy('a.code')->pluck('a.code', 'a.id');
        $entries = DB::table('accounting_lines as l')->join('accounting_journals as j', 'j.id', '=', 'l.journal_id')
            ->where('j.year_id', $year)->where('j.status', 'posted')->where('j.document_date', '<=', $through)
            ->where(fn ($q) => $q->whereNull('j.fiscal_kind')->orWhere('j.fiscal_kind', '!=', 'closing'))
            ->whereIn('l.account_id', $accounts->keys())->orderBy('l.id')->select(['l.debit', 'l.credit']);
        $book = 0;
        foreach ($entries->cursor() as $line) {
            $book = ValuationMath::bounded($book + (int) $line->debit - (int) $line->credit);
        }

        return [$book, $accounts->values()->all()];
    }
}

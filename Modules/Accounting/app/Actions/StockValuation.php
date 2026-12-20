<?php

namespace Modules\Accounting\Actions;

use Illuminate\Support\Facades\DB;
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
                ->get(['i.movement_id', 'i.sale_id', 'i.warehouse_id', 'i.product_id', 'i.quantity', 'i.cost_toman', 'i.sale_toman', 'j.number', 'j.id as journal_id'])
                ->keyBy('movement_id')->all();
            $revenue = DB::table('accounting_journals as j')
                ->join('accounting_years as y', 'y.id', '=', 'j.year_id')
                ->where('y.book_id', 1)->where('j.status', 'posted')->where('j.treasury_kind', 'sale')->whereNotNull('j.sale_id')
                ->where('j.document_date', '<=', $through)
                ->get(['j.id', 'j.year_id', 'j.sale_id', 'j.document_date'])->keyBy('sale_id')->all();
            $purchases = $this->purchases($through);
            $report = (new ValuationReplay($period, $firstYear, $source['products'], $source['warehouses'], $purchases, $bases, $costs, $revenue))->run($source['movements'], $source['waiting']);
            [$book,$stockCodes] = $this->inventoryLedger($year, $through);
            $gap = ValuationMath::bounded($book - $report['value']);

            return $report + compact('book', 'gap', 'stockCodes');
        });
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

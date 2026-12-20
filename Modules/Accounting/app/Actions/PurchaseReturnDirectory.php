<?php

namespace Modules\Accounting\Actions;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Accounting\Support\ReturnAccess;
use Modules\Inventory\Actions\PurchaseReceipts;
use Modules\Inventory\Actions\StockLedger;

final class PurchaseReturnDirectory
{
    public function __construct(private PartyLedgerReport $report, private PurchaseReceipts $receipts, private StockLedger $stock) {}

    public static function number(int $id): string
    {
        return 'PR-'.str_pad((string) $id, 5, '0', STR_PAD_LEFT);
    }

    /** A return may be posted in a later year. Its archive follows the source invoice. */
    public function yearForJournal(int $journal): int
    {
        ReturnAccess::check('purchase', false);
        $year = $this->source()
            ->join('accounting_purchase_returns as r', 'r.purchase_id', '=', 'p.id')
            ->join('accounting_journals as ret', 'ret.id', '=', 'r.journal_id')
            ->join('accounting_years as ry', 'ry.id', '=', 'ret.year_id')
            ->where('ry.book_id', 1)->where('ret.status', 'posted')->where('ret.treasury_kind', 'buy_return')
            ->where('r.journal_id', $journal)->first()?->year_id;
        abort_unless($year, 404);

        return $year;
    }

    private function source()
    {
        return DB::table('accounting_purchases as p')
            ->join('accounting_journals as j', 'j.id', '=', 'p.journal_id')
            ->join('accounting_years as y', 'y.id', '=', 'p.year_id')
            ->where('y.book_id', 1)->whereColumn('p.year_id', 'j.year_id')
            ->where('j.status', 'posted')->where('j.treasury_kind', 'purchase')
            ->whereNull('p.cancelled_at')->select('p.*')->orderByDesc('p.id');
    }

    public function directory(?int $year): array
    {
        ReturnAccess::check('purchase', false);
        abort_if($year !== null && $year <= 0, 404);
        $year = $this->report->period($year)?->id;
        $today = Ledger::jalali(now('Asia/Tehran')->toDateString());
        $years = $this->report->years()->pluck('name', 'id');
        $rows = $year ? $this->source()->where('p.year_id', $year)->get() : collect();

        return compact('year', 'years', 'today') + $this->project($rows, false);
    }

    public function find(int $id, bool $lock): array
    {
        ReturnAccess::check('purchase', true);
        $rows = $this->source()->where('p.id', $id)->when($lock, fn ($q) => $q->lockForUpdate())->get();
        PurchaseBook::ensure($rows->count() === 1, 'فاکتور خرید قطعی و معتبر را انتخاب کنید.');
        $data = $this->project($rows, $lock);

        return [$rows->first(), $data['invoices'][0]];
    }

    private function project(Collection $rows, bool $lock): array
    {
        $invoices = $history = [];
        if ($rows->isEmpty()) {
            return compact('invoices', 'history');
        }
        $links = DB::table('accounting_purchase_receipts')->whereIn('purchase_id', $rows->pluck('id'))->orderBy('receipt_id')->get();
        $docs = $this->receipts->get($links->pluck('receipt_id')->all(), $lock);
        $free = [];
        foreach ($docs->groupBy('warehouse_id') as $warehouse => $group) {
            $free[$warehouse] = $this->stock->quantities($warehouse, $group->pluck('lines')->collapse()->pluck('product')->unique()->all());
        }
        $byReceipt = $byInvoice = [];
        $posted = $rows->keyBy('id');
        $returns = DB::table('accounting_purchase_returns as r')->join('accounting_journals as j', 'j.id', '=', 'r.journal_id')
            ->join('accounting_years as y', 'y.id', '=', 'j.year_id')->where('y.book_id', 1)
            ->where('j.status', 'posted')->where('j.treasury_kind', 'buy_return')
            ->whereIn('r.purchase_id', $rows->pluck('id'))->orderByDesc('r.id')->get(['r.*', 'j.year_id']);
        foreach ($returns as $return) {
            $invoice = $posted[$return->purchase_id];
            $doc = $docs->get($return->receipt_id);
            $lines = json_decode($return->lines, true, flags: JSON_THROW_ON_ERROR);
            foreach ($lines as $l) {
                $product = $l['product'];
                $byReceipt[$return->receipt_id][$product] = ($byReceipt[$return->receipt_id][$product] ?? 0) + $l['qty'];
                $byInvoice[$return->purchase_id][$product] = ($byInvoice[$return->purchase_id][$product] ?? 0) + $l['qty'];
            }
            $history[] = ['id' => $return->id, 'number' => self::number($return->id), 'purchase_id' => $invoice->id, 'purchase_year' => $invoice->year_id, 'year' => $return->year_id,
                'invoice' => PurchaseBook::number($invoice->id), 'supplier' => $invoice->supplier_name, 'receipt_id' => $return->receipt_id,
                'receipt' => $doc['number'] ?? null, 'warehouse' => $doc['warehouse'] ?? null, 'date' => Ledger::jalali($return->date),
                'total' => $return->total, 'cost' => $return->cost, 'tax' => $return->tax, 'variance' => $return->variance, 'credit' => $return->credit,
                'journal' => $return->journal_id, 'reason' => $return->reason, 'reference' => $return->reference, 'lines' => $lines];
        }
        $links = $links->groupBy('purchase_id');
        foreach ($rows as $row) {
            $receipts = [];
            $items = collect(json_decode($row->lines, true, flags: JSON_THROW_ON_ERROR))->keyBy('product');
            foreach ($links->get($row->id, []) as $link) {
                $doc = $docs->get($link->receipt_id);
                if (! $doc || $doc['vendor'] !== $row->supplier_id) {
                    continue;
                }
                $lines = [];
                foreach (collect($doc['lines'])->groupBy('product') as $product => $group) {
                    $item = $items->get($product);
                    if (! $item) {
                        continue;
                    }
                    $qty = $group->sum('qty');
                    $returned = $byReceipt[$doc['id']][$product] ?? 0;
                    $lines[] = ['product' => $product, 'sku' => $item['sku'], 'name' => $item['name'], 'price' => $item['price'],
                        'qty' => $qty, 'returned' => $returned, 'remaining' => $qty - $returned, 'invoiceReturned' => $byInvoice[$row->id][$product] ?? 0,
                        'free' => $free[$doc['warehouse_id']][$product] ?? 0];
                }
                $receipts[] = ['id' => $doc['id'], 'number' => $doc['number'], 'warehouse' => $doc['warehouse'], 'warehouse_id' => $doc['warehouse_id'], 'lines' => $lines];
            }
            $balance = $row->total - $row->paid - $row->returned;
            $invoices[] = ['id' => $row->id, 'year' => $row->year_id, 'invoice' => PurchaseBook::number($row->id), 'reference' => $row->reference, 'supplier' => $row->supplier_name,
                'date' => Ledger::jalali($row->date), 'total' => $row->total, 'paid' => $row->paid, 'returned' => $row->returned, 'open' => max(0, $balance),
                'credit' => max(0, -$balance), 'journal' => $row->journal_id, 'receipts' => $receipts];
        }

        return compact('invoices', 'history');
    }
}

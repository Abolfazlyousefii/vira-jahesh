<?php

namespace Modules\Accounting\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Accounting\Support\ReturnAccess;
use Modules\Sales\Actions\ValuationSales;

/** Price only. Callers post the physical and financial effects under the original operation's locks. */
final class ReturnValuation
{
    /** @param array<int,int> $quantities product ID => quantity to return */
    public function purchase(int $year, int $warehouseId, array $quantities, bool $lock = false): array
    {
        ReturnAccess::check('purchase', true);
        $today = now('Asia/Tehran')->toDateString();
        $open = DB::table('accounting_years')->where('book_id', 1)->whereNull('closed_at')
            ->where('starts_on', '<=', $today)->where('ends_on', '>=', $today)->where('id', $year)->exists();
        if (! $open) {
            throw ValidationException::withMessages(['date' => 'برگشت خرید باید در سال مالی باز و در تاریخ خروج کالا ثبت شود.']);
        }

        $report = app(StockValuation::class)->report($year, $lock);
        $pool = array_column($report['stock'], null, 'key');
        $costs = [];
        foreach ($quantities as $product => $qty) {
            $row = $pool[$warehouseId.':'.$product] ?? null;
            if (! is_int($qty) || $qty < 1 || ! $row || $qty > $row['qty']) {
                throw ValidationException::withMessages(['quantity' => 'تعداد برگشت با موجودی این انبار سازگار نیست.']);
            }
            if ($row['value'] === null) {
                throw ValidationException::withMessages(['valuation' => 'بهای موجودی این کالا نامشخص است. ابتدا ارزش‌گذاری انبار را تکمیل کنید.']);
            }
            $costs[$product] = ValuationMath::share($row['value'], $row['qty'], $qty);
        }

        return $costs;
    }

    /** Restore the cost of the original sale, never the sale price or today's average. */
    public function sale(int $itemId, int $quantity, ?int $returnId, string $isoDate): array
    {
        ReturnAccess::check('sale', true);
        $source = app(ValuationSales::class)->returnSource($itemId, $quantity, $returnId);
        $issue = DB::table('accounting_valuation_issues as i')
            ->join('accounting_journals as j', 'j.id', '=', 'i.journal_id')
            ->join('accounting_years as y', 'y.id', '=', 'j.year_id')
            ->where('y.book_id', 1)->where('j.status', 'posted')->where('j.treasury_kind', 'cost')
            ->where('i.sale_id', $source['sale'])->where('i.product_id', $source['item'])
            ->first(['i.id', 'i.warehouse_id', 'i.quantity', 'i.cost_toman', 'i.journal_id', 'j.document_date']);
        if (! $issue) {
            $original = DB::table('accounting_journals as j')->join('accounting_years as y', 'y.id', '=', 'j.year_id')
                ->where('y.book_id', 1)->where('j.status', 'posted')->where('j.treasury_kind', 'sale')
                ->where('j.sale_id', $source['sale'])->value('y.ends_on');
            if ($original && $isoDate > $original) {
                throw ValidationException::withMessages(['valuation' => 'پیش از برگشت فروش سال قبل، سند بهای خروج را در دورهٔ اصلی ثبت کنید.']);
            }

            return ['cost' => null, 'rows' => [], 'issue_id' => null];
        }
        if ($issue->document_date > $isoDate || $issue->warehouse_id !== $source['wh'] || $issue->quantity !== $source['qty']) {
            throw ValidationException::withMessages(['valuation' => 'تاریخ، انبار یا تعداد برگشت با سند بهای فروش هم‌خوانی ندارد.']);
        }

        $remaining = $issue->cost_toman;
        $qty = $issue->quantity;
        foreach ($source['refunds'] as $id => $previous) {
            if ($id === $returnId) {
                break;
            }
            $remaining -= ValuationMath::share($remaining, $qty, $previous);
            $qty -= $previous;
        }
        $cost = ValuationMath::share($remaining, $qty, $quantity);
        // The first two lines are the gross issue. Further lines offset earlier returns.
        $lines = DB::table('accounting_lines')->where('journal_id', $issue->journal_id)
            ->orderBy('id')->limit(2)->get(['account_id', 'debit', 'credit']);
        if ($lines->count() !== 2 || $lines[0]->debit < $issue->cost_toman || $lines[0]->debit !== $lines[1]->credit) {
            throw ValidationException::withMessages(['valuation' => 'ردیف‌های سند بهای تمام‌شده با خروج کالا سازگار نیست.']);
        }

        return ['cost' => $cost, 'issue_id' => $issue->id, 'rows' => $cost ? [
            ['account_id' => $lines[1]->account_id, 'debit' => $cost, 'credit' => 0],
            ['account_id' => $lines[0]->account_id, 'debit' => 0, 'credit' => $cost],
        ] : []];
    }
}

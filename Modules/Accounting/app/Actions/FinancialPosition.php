<?php

namespace Modules\Accounting\Actions;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Accounting\Support\AccountingAccess;
use Modules\Accounting\Support\RetailChart;
use stdClass;

final class FinancialPosition
{
    private const TEMPORARY = ['revenue', 'cost', 'expense'];

    /** Reconstruct the ledger before the two year-end transfers, even for a closed year. */
    private function posted(stdClass $period): Builder
    {
        return LedgerMovements::posted($period)
            ->where(fn (Builder $q) => $q->whereNull('j.fiscal_kind')->orWhere('j.fiscal_kind', 'opening'));
    }

    public function report(stdClass $period): array
    {
        AccountingAccess::check();

        return DB::transaction(function () use ($period) {
            $lines = $this->posted($period);
            $counts = (clone $lines)->selectRaw('COUNT(DISTINCT j.id) AS documents')
                ->selectRaw('COUNT(DISTINCT CASE WHEN j.fiscal_kind IS NULL AND j.document_date >= ? THEN j.id END) AS entries', [$period->from])
                ->first();

            $accounts = $lines->leftJoin('accounting_accounts as g', fn ($join) => $join->on('g.id', '=', 'a.parent_id')->where('g.book_id', 1)->where('g.level', 2))
                ->groupBy('a.id', 'a.kind', 'a.name', 'a.code', 'g.name')
                ->select('a.id', 'a.kind', 'a.code', 'a.name', 'g.name as parent')
                ->selectRaw('SUM(l.debit) AS debit, SUM(l.credit) AS credit')
                ->selectRaw('SUM(CASE WHEN j.fiscal_kind IS NULL AND j.document_date >= ? THEN l.debit ELSE 0 END) AS period_debit', [$period->from])
                ->selectRaw('SUM(CASE WHEN j.fiscal_kind IS NULL AND j.document_date >= ? THEN l.credit ELSE 0 END) AS period_credit', [$period->from])
                ->orderBy('a.code')->get();

            $groups = array_fill_keys([...array_keys(RetailChart::KINDS), 'earnings'], []);
            foreach ($accounts as $account) {
                if (! isset(RetailChart::KINDS[$account->kind])) {
                    throw ValidationException::withMessages(['year' => 'نوع یکی از حساب‌های دارای گردش شناسایی نشد. کدینگ دفتر را بررسی کنید.']);
                }
                $label = ['id' => (int) $account->id, 'code' => $account->code, 'name' => $account->name, 'parent' => $account->parent ?? 'بدون حساب کل'];
                $kind = $account->kind;
                if (in_array($kind, self::TEMPORARY, true)) {
                    // A filtered loss can coexist with positive earnings since the start of the year.
                    $groups['earnings'][] = $label + self::amounts('earnings', $account->debit, $account->credit);
                    if ($account->period_debit || $account->period_credit) {
                        $groups[$kind][] = $label + self::amounts($kind, $account->period_debit, $account->period_credit);
                    }
                } else {
                    $groups[$kind][] = $label + self::amounts($kind, $account->debit, $account->credit);
                }
            }

            $totals = [];
            foreach ($groups as $kind => $rows) {
                $totals[$kind] = self::exact(array_sum(array_column($rows, 'amount')));
            }
            $totals['gross'] = self::exact($totals['revenue'] - $totals['cost']);
            $totals['profit'] = self::exact($totals['gross'] - $totals['expense']);
            $totals['difference'] = self::exact($totals['asset'] - $totals['liability'] - $totals['equity'] - $totals['earnings']);

            return $totals + [
                'groups' => $groups, 'documents' => (int) $counts->documents, 'periodDocuments' => (int) $counts->entries,
                'missingOpening' => ! DB::table('accounting_rollovers')->where('target_id', $period->id)->exists()
                    && LedgerMovements::posted()->where('y.ends_on', '<', $period->starts_on)->exists(),
            ];
        });
    }

    /** One contribution per journal, even if split into multiple details or centres. */
    public function trace(stdClass $period, string $group, int $account): array
    {
        AccountingAccess::check();
        abort_unless(isset(RetailChart::KINDS[$group]) || $group === 'earnings', 404);
        $lines = $this->posted($period)->where('a.id', $account)
            ->whereIn('a.kind', $group === 'earnings' ? self::TEMPORARY : [$group]);
        if (in_array($group, self::TEMPORARY, true)) {
            $lines->whereNull('j.fiscal_kind')->where('j.document_date', '>=', $period->from);
        }
        $rows = $lines->groupBy('j.id', 'j.number', 'j.document_date', 'j.description')
            ->select('j.id as journal', 'j.number', 'j.document_date as date', 'j.description')
            ->selectRaw('SUM(l.debit) AS debit, SUM(l.credit) AS credit')
            ->orderBy('j.document_date')->orderBy('j.number')->get();
        abort_if($rows->isEmpty(), 404);

        return $rows->map(fn ($row) => [
            'journal' => (int) $row->journal, 'number' => $row->number, 'date' => $row->date, 'description' => $row->description,
        ] + self::amounts($group, $row->debit, $row->credit))->all();
    }

    private static function amounts(string $group, int|string $debit, int|string $credit): array
    {
        $debit = self::exact($debit);
        $credit = self::exact($credit);
        // Presentation follows the statement side, so a debit to sales returns reduces revenue.
        $amount = in_array($group, ['asset', 'cost', 'expense'], true) ? $debit - $credit : $credit - $debit;

        return compact('debit', 'credit', 'amount');
    }

    /** SUM may arrive as a decimal string. Never send a rounded financial value to the browser. */
    private static function exact(mixed $value): int
    {
        if (is_float($value) || (int) $value > 9_007_199_254_740_991 || (int) $value < -9_007_199_254_740_991) {
            throw ValidationException::withMessages(['year' => 'مبلغ گزارش از محدودهٔ نمایش دقیق بیشتر است. گردش حساب‌ها و دوره را بررسی کنید.']);
        }

        return (int) $value;
    }
}

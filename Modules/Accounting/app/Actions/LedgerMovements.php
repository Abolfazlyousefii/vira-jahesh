<?php

namespace Modules\Accounting\Actions;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Accounting\Support\AccountingAccess;
use Modules\Core\Support\WorkspaceAccess;
use stdClass;

final class LedgerMovements
{
    public const FLOWS = ['all' => 'هر دو سمت', 'debit' => 'فقط بدهکار', 'credit' => 'فقط بستانکار'];

    public static function posted(?stdClass $period = null): Builder
    {
        AccountingAccess::check();
        $query = DB::table('accounting_lines as l')->join('accounting_journals as j', 'j.id', '=', 'l.journal_id')
            ->join('accounting_years as y', 'y.id', '=', 'j.year_id')->join('accounting_accounts as a', 'a.id', '=', 'l.account_id')
            ->where('y.book_id', 1)->where('a.book_id', 1)->where('a.level', 3)->where('j.status', 'posted');
        if ($period) {
            $query->where('j.year_id', $period->id)->where('j.document_date', '<=', $period->to);
        }

        return $query;
    }

    public static function totals(Builder $lines, stdClass $period): stdClass
    {
        return self::aggregate(clone $lines, $period)->first();
    }

    public static function aggregate(Builder $lines, stdClass $period): Builder
    {
        return $lines
            ->selectRaw('COUNT(*) AS entries, COALESCE(SUM(CASE WHEN j.document_date < ? THEN CAST(l.debit AS SIGNED) - CAST(l.credit AS SIGNED) ELSE 0 END), 0) AS opening', [$period->from])
            ->selectRaw('COALESCE(SUM(CASE WHEN j.document_date >= ? THEN l.debit ELSE 0 END), 0) AS debit', [$period->from])
            ->selectRaw('COALESCE(SUM(CASE WHEN j.document_date >= ? THEN l.credit ELSE 0 END), 0) AS credit', [$period->from])
            ->selectRaw('COALESCE(SUM(CAST(l.debit AS SIGNED) - CAST(l.credit AS SIGNED)), 0) AS closing');
    }

    public static function rows(Builder $lines, stdClass $period, string $source, string $search, string $flow = 'all'): Builder
    {
        // Compute balances before hiding earlier dates, filtering or paginating.
        $running = $lines->select('l.id', 'l.debit', 'l.credit', 'l.note', 'l.party_name', 'l.party_id', 'l.account_id', 'l.detail_name', 'l.center_name',
            'a.code as account_code', 'a.name as account_name', 'j.id as journal_id', 'j.number', 'j.document_date',
            'j.description', 'j.reference', 'j.fiscal_kind', 'j.treasury_kind', 'j.reverses_id', 'origin.number as reference_number')
            ->leftJoin('accounting_journals as origin', 'origin.id', '=', 'j.reverses_id')
            ->selectRaw('SUM(CAST(l.debit AS SIGNED) - CAST(l.credit AS SIGNED)) OVER (ORDER BY j.document_date, j.number, l.id ROWS UNBOUNDED PRECEDING) AS running');

        $query = DB::query()->fromSub($running, 'movement')->where('document_date', '>=', $period->from)
            ->orderBy('document_date')->orderBy('number')->orderBy('id');
        // Apply the side after the window sum. Earlier opposite entries must remain in the balance.
        abort_unless(isset(self::FLOWS[$flow]), 404);
        if ($flow !== 'all') {
            $query->where($flow, '>', 0);
        }
        match ($source) {
            'manual' => $query->whereNull('reverses_id')->whereNull('fiscal_kind')->whereNull('treasury_kind'),
            'treasury' => $query->whereIn('treasury_kind', ['receipt', 'payment']),
            'returns' => $query->whereIn('treasury_kind', ['sale_return', 'buy_return']),
            'valuation' => $query->where('treasury_kind', 'cost'),
            'purchases' => $query->where('treasury_kind', 'purchase'),
            'sales' => $query->where('treasury_kind', 'sale'),
            'cheques' => $query->where('treasury_kind', 'cheque'),
            'expenses' => $query->whereIn('treasury_kind', ['expense', 'petty']),
            'fiscal' => $query->whereNotNull('fiscal_kind'),
            'reversal' => $query->whereNotNull('reverses_id'),
            default => null,
        };
        $term = str_replace(['%', '_'], '', mb_substr(trim($search), 0, 100));
        if ($term !== '') {
            $digits = WorkspaceAccess::digits($term);
            $query->where(function (Builder $match) use ($term, $digits): void {
                foreach (array_unique([$term, $digits]) as $value) {
                    foreach (['description', 'note', 'reference', 'party_name', 'detail_name', 'center_name', 'account_code', 'account_name'] as $column) {
                        $match->orWhere($column, 'like', '%'.$value.'%');
                    }
                }
                if (ctype_digit($digits) && strlen($digits) <= 16) {
                    $match->orWhere('number', (int) $digits);
                }
            });
        }

        return $query;
    }
}

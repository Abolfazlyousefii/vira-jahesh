<?php

namespace Modules\Accounting\Actions;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Accounting\Support\AccountingAccess;
use Modules\Core\Support\WorkspaceAccess;
use stdClass;

final class TrialBalanceReport
{
    public const LEVELS = ['group' => 'گروه', 'general' => 'کل', 'account' => 'معین', 'detail' => 'تفصیلی', 'center' => 'مرکز و پروژه'];

    public const DEPTH = ['group' => 1, 'general' => 2, 'account' => 3, 'detail' => 3, 'center' => 3];

    public const BALANCES = ['all' => 'همهٔ مانده‌ها', 'open' => 'دارای مانده', 'debit' => 'ماندهٔ بدهکار', 'credit' => 'ماندهٔ بستانکار', 'zero' => 'ماندهٔ صفر'];

    public const FIELDS = ['opening_debit', 'opening_credit', 'debit', 'credit', 'closing_debit', 'closing_credit'];

    public const PAIRS = ['ماندهٔ اول دوره', 'گردش دوره', 'ماندهٔ پایان دوره'];

    public function __construct(private PartyLedgerReport $calendar) {}

    public function report(array $params): stdClass
    {
        AccountingAccess::check();
        $period = $this->calendar->period((int) $params['year'], $params['from'] ?? '', $params['to'] ?? '');
        abort_unless($period, 404);
        $level = $params['level'] ?? 'account';
        $balance = $params['balance'] ?? 'all';
        $columns = (int) ($params['columns'] ?? 6);
        abort_unless(isset(self::LEVELS[$level], self::BALANCES[$balance]) && in_array($columns, [2, 4, 6], true), 404);
        $detailed = in_array($level, ['detail', 'center'], true);
        $branch = null;
        if (isset($params['branch'])) {
            $branch = DB::table('accounting_accounts')->where('book_id', 1)->find($params['branch']);
            abort_unless($branch && $branch->level === ($detailed ? 3 : self::DEPTH[$level] - 1), 404);
        }

        // Sum the posted lines at exactly one level before splitting the two sides of each balance.
        $lines = LedgerMovements::posted($period);
        if ($level === 'group') {
            $lines->join('accounting_accounts as parent', 'parent.id', '=', 'a.parent_id')->where('parent.book_id', 1);
        }
        $node = match ($level) {
            'group' => 'parent.parent_id', 'general' => 'a.parent_id', default => 'a.id',
        };
        $grouped = LedgerMovements::aggregate($lines, $period)->addSelect($node.' as node_id')->groupBy($node);
        if ($level === 'detail') {
            $grouped->addSelect('l.party_id', 'l.detail_id')->groupBy('l.party_id', 'l.detail_id');
        } elseif ($level === 'center') {
            $grouped->addSelect('l.center_id')->groupBy('l.center_id');
        }
        if ($detailed) {
            // A rename must not split an identity. Use the last captured line in this scope for its label.
            $grouped->selectRaw('MAX(l.id) AS snapshot_id');
        }
        $nodes = DB::table('accounting_accounts as n')->where('n.book_id', 1)->where('n.level', self::DEPTH[$level])
            ->leftJoinSub($grouped, 's', 's.node_id', '=', 'n.id')
            ->select('n.id', 'n.name', 'n.code', 'n.active', 'n.kind')
            ->selectRaw('COALESCE(s.entries,0) AS entries, COALESCE(s.debit,0) AS debit, COALESCE(s.credit,0) AS credit')
            ->selectRaw('CASE WHEN s.opening > 0 THEN s.opening ELSE 0 END AS opening_debit, CASE WHEN s.opening < 0 THEN -s.opening ELSE 0 END AS opening_credit')
            ->selectRaw('CASE WHEN s.closing > 0 THEN s.closing ELSE 0 END AS closing_debit, CASE WHEN s.closing < 0 THEN -s.closing ELSE 0 END AS closing_credit');
        if ($branch) {
            $nodes->where($detailed ? 'n.id' : 'n.parent_id', $branch->id);
        }
        if ($detailed || empty($params['includeUnusedAccounts'])) {
            $nodes->whereNotNull('s.node_id')->where(fn ($q) => $q->where('s.opening', '<>', 0)->orWhere('s.debit', '>', 0)->orWhere('s.credit', '>', 0));
        }
        if ($detailed) {
            $nodes->join('accounting_lines as snapshot', 'snapshot.id', '=', 's.snapshot_id')
                ->leftJoin('accounting_dimensions as d', fn ($join) => $join->on('d.id', '=', 's.'.$level.'_id')
                    ->where('d.book_id', 1)->where('d.type', $level));
            if ($level === 'detail') {
                $nodes->selectRaw("CASE WHEN s.party_id IS NULL THEN 'detail' ELSE 'party' END AS axis, COALESCE(s.party_id,s.detail_id,0) AS axis_id")
                    ->selectRaw("COALESCE(snapshot.party_name,snapshot.detail_name,'بدون تفصیلی') AS caption, d.code AS dimension_code");
            } else {
                $nodes->selectRaw("'center' AS axis, COALESCE(s.center_id,0) AS axis_id, COALESCE(snapshot.center_name,'بدون مرکز یا پروژه') AS caption, d.code AS dimension_code");
            }
        }
        $rows = DB::query()->fromSub($nodes, 'b')->orderBy('code');
        if ($detailed) {
            $rows->orderByDesc('axis')->orderBy('caption')->orderBy('axis_id');
        }
        match ($balance) {
            'debit' => $rows->where('closing_debit', '>', 0),
            'credit' => $rows->where('closing_credit', '>', 0),
            'zero' => $rows->where('closing_debit', 0)->where('closing_credit', 0),
            'open' => $rows->where(fn ($q) => $q->where('closing_debit', '>', 0)->orWhere('closing_credit', '>', 0)),
            default => null,
        };
        $term = mb_substr(trim($params['q'] ?? ''), 0, 100);
        if ($term !== '') {
            $code = WorkspaceAccess::digits($term);
            $rows->where(function (Builder $q) use ($term, $code, $detailed): void {
                $q->where('code', 'like', $code.'%')->orWhere('name', 'like', '%'.$term.'%');
                if ($detailed) {
                    $q->orWhere('caption', 'like', '%'.$term.'%')->orWhere('dimension_code', 'like', $code.'%');
                    if (preg_match('/^P-0*([1-9][0-9]{0,14})$/iD', $code, $m)) {
                        $q->orWhere(fn ($part) => $part->where('axis', 'party')->where('axis_id', (int) $m[1]));
                    }
                }
            });
        }
        $sum = (clone $rows)->reorder()->selectRaw('COUNT(*) AS row_count');
        foreach (self::FIELDS as $field) {
            $sum->selectRaw("COALESCE(SUM($field),0) AS $field");
        }
        $totals = $sum->first();
        $filtered = $term !== '' || $balance !== 'all' || $branch;
        $balanced = $totals->opening_debit == $totals->opening_credit && $totals->debit == $totals->credit && $totals->closing_debit == $totals->closing_credit;

        return (object) compact('period', 'level', 'balance', 'columns', 'branch', 'detailed', 'rows', 'totals', 'filtered', 'balanced', 'term');
    }

    public static function amounts(stdClass $row, int $columns): array
    {
        return array_map(fn ($field) => (int) $row->{$field}, array_slice(self::FIELDS, -$columns));
    }

    public static function detailCode(stdClass $row): string
    {
        return $row->axis === 'party' ? PartyLedgerReport::partyCode($row->axis_id) : ($row->dimension_code ?? '');
    }

    public static function restrictSegment(Builder $lines, string $segment, int $account, int $year): string
    {
        abort_unless(preg_match('/^(party|detail|center)-(0|[1-9][0-9]{0,17})$/D', $segment, $match), 404);
        [, $axis,$id] = $match;
        if ((int) $id === 0) {
            abort_if($axis === 'party', 404);
            if ($axis === 'detail') {
                $lines->whereNull('l.party_id')->whereNull('l.detail_id');

                return 'بدون تفصیلی';
            }
            $lines->whereNull('l.center_id');

            return 'بدون مرکز یا پروژه';
        }
        $lines->where('l.'.$axis.'_id', (int) $id);
        $label = (clone $lines)->orderByDesc('l.id')->value('l.'.$axis.'_name');
        // Keep a valid selection when the user narrows the register to before its first entry.
        $label ??= LedgerMovements::posted()->where('j.year_id', $year)->where('l.account_id', $account)
            ->where('l.'.$axis.'_id', (int) $id)->orderByDesc('l.id')->value('l.'.$axis.'_name');
        abort_unless(filled($label), 404);

        return ($axis === 'center' ? 'مرکز و پروژه' : 'تفصیلی').' · '.$label;
    }
}

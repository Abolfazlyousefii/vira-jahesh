<?php

namespace Modules\Accounting\Actions;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

final class AccountLedgerReport
{
    public function __construct(private PartyLedgerReport $calendar) {}

    public function statement(array $filters, ?Collection $chart = null): stdClass
    {
        $period = $this->calendar->period((int) $filters['year'], $filters['from'] ?? '', $filters['to'] ?? '');
        abort_unless($period, 404);
        $chart ??= DB::table('accounting_accounts')->where('book_id', 1)->orderBy('code')->get();
        $account = $chart->firstWhere('id', (int) $filters['account']);
        abort_unless($account && (int) $account->book_id === 1, 404);
        $nodes = collect([$account]);
        for ($level = (int) $account->level; $level < 3; $level++) {
            $nodes = $chart->whereIn('parent_id', $nodes->pluck('id'));
        }
        $lines = LedgerMovements::posted($period)->whereIn('l.account_id', $nodes->pluck('id'));
        $segment = $filters['segment'] ?? '';
        $caption = '';
        if ($segment !== '') {
            abort_unless((int) $account->level === 3, 404);
            $caption = TrialBalanceReport::restrictSegment($lines, $segment, $account->id, $period->id);
        }
        $totals = LedgerMovements::totals($lines, $period);

        return (object) [
            'segmentLabel' => $caption, 'account' => $account, 'period' => $period,
            'opening' => (int) $totals->opening, 'closing' => (int) $totals->closing,
            'debit' => (int) $totals->debit, 'credit' => (int) $totals->credit,
            'movements' => LedgerMovements::rows($lines, $period, $filters['source'] ?? 'all', $filters['q'] ?? '', $filters['flow'] ?? 'all'),
        ];
    }
}

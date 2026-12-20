<?php

namespace Modules\Accounting\Http\Controllers;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Modules\Accounting\Actions\Ledger;
use Modules\Accounting\Actions\PartyLedgerReport;
use Modules\Accounting\Actions\StockValuation;
use Modules\Accounting\Actions\ValuationPosting;
use Modules\Accounting\Support\ValuationAccess;

final class ValuationController
{
    public function index(Request $request, PartyLedgerReport $calendar, StockValuation $valuation)
    {
        ValuationAccess::check();
        $year = $calendar->period($request->integer('year') ?: null);
        $today = now('Asia/Tehran')->toDateString();
        $data = [
            'access' => ['post' => ValuationAccess::canWrite() && ! $year?->closed_at && $year?->starts_on <= $today],
            'years' => $calendar->years()->pluck('name', 'id'),
        ];
        if ($year) {
            $data += ['year' => $year->id, 'closed' => (bool) $year->closed_at, 'future' => $year->starts_on > $today];
            if (! $data['future']) {
                try {
                    $data += $this->present($valuation->report($year->id), $year->starts_on, min($year->ends_on, $today));
                } catch (ValidationException $e) {
                    if ($request->expectsJson()) {
                        throw $e;
                    }
                    $data['problem'] = collect($e->errors())->flatten()->first();
                }
            }
        }
        $response = $request->expectsJson() ? response()->json($data) : response()->view('accounting::valuation', compact('data'));

        return $response->header('Cache-Control', 'private, no-store');
    }

    /** Ship the authorised movement stream only once, without an extra copy per report tab. */
    private function present(array $report, string $from, string $to): array
    {
        $days = [];
        $day = static function (string $date) use (&$days): string {
            return $days[$date] ??= Ledger::jalali($date);
        };
        $series = [];
        $cursor = CarbonImmutable::parse($to, 'Asia/Tehran')->subDays(29);
        $balance = $report['openingValue'];
        for ($i = 0; $i < 30; $i++, $cursor = $cursor->addDay()) {
            if ($cursor->toDateString() >= $from) {
                $series[$cursor->toDateString()] = 0;
            }
        }
        $sales = array_column($report['sales'], null, 'id');
        $problems = array_column($report['exceptions'], 'reason', 'id');
        $data = Arr::except($report, ['sales', 'rows', 'unknown', 'pending', 'missing', 'waiting', 'exceptions']);
        $data['rows'] = [];
        foreach ($report['rows'] as $row) {
            $date = $row['date'];
            if (isset($series[$date])) {
                $series[$date] += $row['knownDelta'];
            } else {
                $balance += $row['knownDelta'];
            }
            $row = $sales[$row['id']] ?? $row;
            $row['date'] = $day($date);
            $row['exception'] = $problems[$row['id']] ?? null;
            $data['rows'][] = $row;
        }
        foreach (['missing', 'waiting', 'corrections'] as $set) {
            $data[$set] = array_map(static function (array $row) use ($day) {
                $row['date'] = $day($row['date']);

                return $row;
            }, $report[$set]);
        }
        foreach ($series as $date => $delta) {
            $balance += $delta;
            $data['trend'][] = ['date' => $day($date), 'value' => $balance];
        }

        return $data + ['start' => $day($from), 'end' => $day($to)];
    }

    public function save(Request $request, ValuationPosting $posting)
    {
        ValuationAccess::check(true);
        $data = $request->validate([
            'year' => 'required|integer|min:1',
            'action' => 'required|in:preview,post,basis',
            'date' => 'required_unless:action,basis|nullable|string|max:10',
            'ids' => 'required_unless:action,basis|nullable|array|min:1|max:'.ValuationPosting::MAX_ISSUES,
            'ids.*' => 'integer|min:1|distinct',
            'digest' => 'required_if:action,post|nullable|string|size:64',
            'movement' => 'required_if:action,basis|nullable|integer|min:1',
            'price' => 'required_if:action,basis|nullable|integer|min:1|max:'.Ledger::MAX_AMOUNT,
            'note' => 'required_if:action,basis|nullable|string|max:500',
        ], [], ['action' => 'عملیات', 'year' => 'سال مالی', 'date' => 'تاریخ سند', 'ids' => 'ردیف‌های خروج', 'ids.*' => 'ردیف خروج', 'digest' => 'تأیید پیش‌نمایش', 'movement' => 'شناسه گردش', 'price' => 'بهای مبنا', 'note' => 'مستند یا دلیل تعیین بها']);
        $year = (int) $data['year'];
        if ($data['action'] === 'basis') {
            $posting->basis($year, (int) $data['movement'], (int) $data['price'], $data['note']);
            $result = ['saved' => true];
        } elseif ($data['action'] === 'preview') {
            $result = $posting->preview($year, $data['ids'], $data['date']);
        } else {
            $journal = $posting->post($year, $data['ids'], $data['date'], $data['digest']);
            $result = ['journal' => $journal->id, 'number' => $journal->number];
        }

        return response()->json($result)->header('Cache-Control', 'private, no-store');
    }
}

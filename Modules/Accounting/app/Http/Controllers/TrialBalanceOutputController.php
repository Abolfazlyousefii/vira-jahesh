<?php

namespace Modules\Accounting\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Accounting\Actions\Ledger;
use Modules\Accounting\Actions\TrialBalanceReport as Report;
use stdClass;

final class TrialBalanceOutputController
{
    public function __invoke(Request $request, string $format, Report $report)
    {
        $params = $request->validate([
            'year' => 'required|integer|min:1', 'from' => 'nullable|string|max:10', 'to' => 'nullable|string|max:10',
            'level' => ['sometimes', Rule::in(array_keys(Report::LEVELS))], 'branch' => 'sometimes|integer|min:1',
            'balance' => ['sometimes', Rule::in(array_keys(Report::BALANCES))], 'columns' => 'sometimes|integer|in:2,4,6',
            'includeUnusedAccounts' => 'sometimes|boolean', 'q' => 'nullable|string|max:100',
        ], [], ['level' => 'سطح حساب', 'columns' => 'تعداد ستون‌ها', 'year' => 'سال مالی', 'from' => 'از تاریخ', 'to' => 'تا تاریخ', 'branch' => 'حساب بالادست', 'q' => 'جست‌وجو', 'balance' => 'مانده', 'includeUnusedAccounts' => 'نمایش حساب‌های بدون گردش']);
        $trial = $report->report($params);
        $title = 'تراز آزمایشی · '.Report::LEVELS[$trial->level];
        $span = $trial->period->name.' · '.Ledger::jalali($trial->period->from).' تا '.Ledger::jalali($trial->period->to);
        $note = implode(' · ', array_filter(['اسناد قطعی', $trial->branch?->name, Report::BALANCES[$trial->balance],
            $trial->term !== '' ? 'جست‌وجوی '.$trial->term : null, $trial->filtered ? 'جمع نتایج فیلترشده' : 'کل دفتر']));
        $headings = ['کد حساب', 'عنوان حساب'];
        if ($trial->detailed) {
            $headings[] = Report::LEVELS[$trial->level];
        }
        $first = count($headings);
        foreach (array_slice(Report::PAIRS, -(int) ($trial->columns / 2)) as $label) {
            $headings[] = $label.' بدهکار';
            $headings[] = $label.' بستانکار';
        }

        return LedgerOutput::download($format, $title, $span, $note, $headings, range($first, count($headings) - 1),
            $this->rows($trial), route('panel.accounting', ['tab' => 'trial'] + $params), 'vira-trial-balance.xlsx', 'تراز آزمایشی');
    }

    private function rows(stdClass $trial): iterable
    {
        foreach ($trial->rows->cursor() as $row) {
            $labels = [$row->code, $row->name];
            if ($trial->detailed) {
                $labels[] = trim(Report::detailCode($row).' '.$row->caption);
            }
            yield [...$labels, ...Report::amounts($row, $trial->columns)];
        }
        if ($trial->totals->row_count) {
            $labels = ['', $trial->filtered ? 'جمع نتایج' : 'جمع کل'];
            if ($trial->detailed) {
                $labels[] = '';
            }
            yield [...$labels, ...Report::amounts($trial->totals, $trial->columns)];
        } else {
            yield array_pad(['', 'حسابی در این گزارش پیدا نشد.'], ($trial->detailed ? 3 : 2) + $trial->columns, '');
        }
    }
}

<?php

namespace Modules\Accounting\Http\Controllers;

use Illuminate\Http\Request;
use Modules\Accounting\Actions\AccountLedgerReport;
use Modules\Accounting\Actions\Ledger;
use Modules\Accounting\Actions\LedgerMovements;
use Modules\Accounting\Actions\PartyLedgerReport;
use stdClass;

final class AccountLedgerOutputController
{
    public function __invoke(Request $request, AccountLedgerReport $report)
    {
        $filters = $request->validate([
            'year' => 'required|integer|min:1', 'account' => 'required|integer|min:1',
            'from' => 'nullable|string|max:10', 'to' => 'nullable|string|max:10',
            'flow' => 'nullable|in:all,debit,credit', 'segment' => 'nullable|string|max:32',
            'source' => 'nullable|in:'.implode(',', array_keys(PartyLedgerReport::SOURCES)), 'q' => 'nullable|string|max:100',
        ], [], ['segment' => 'تفصیلی', 'flow' => 'سمت گردش']);
        $statement = $report->statement($filters);
        $title = 'گردش حساب '.$statement->account->code.' · '.$statement->account->name;
        if ($statement->segmentLabel !== '') {
            $title .= ' · '.$statement->segmentLabel;
        }
        $span = Ledger::jalali($statement->period->from).' تا '.Ledger::jalali($statement->period->to);
        $note = PartyLedgerReport::SOURCES[$filters['source'] ?? 'all'].' · مانده‌ها و جمع‌ها برای کل بازه، ماندهٔ منفی بستانکار است.';
        $note .= ' · '.LedgerMovements::FLOWS[$filters['flow'] ?? 'all'];
        if (filled($filters['q'] ?? '')) {
            $note .= ' جست‌وجو '.$filters['q'];
        }

        return LedgerOutput::download($request->route('format'), $title, $span, $note,
            ['تاریخ', 'سند', 'حساب معین', 'شرح و طرف‌حساب', 'مرجع مدرک', 'بدهکار', 'بستانکار', 'مانده'],
            [5, 6, 7], $this->rows($statement), route('panel.accounting', ['tab' => 'ledger'] + $filters), 'vira-account-ledger.xlsx');
    }

    private function rows(stdClass $statement): iterable
    {
        yield ['', '', '', 'ماندهٔ اول بازه', '', '', '', $statement->opening];
        foreach ($statement->movements->cursor() as $row) {
            $description = implode(' · ', array_filter([$row->description, $row->note, $row->party_name, $row->detail_name, $row->center_name,
                $row->reference_number ? 'معکوس سند '.PartyLedgerReport::number($row->reference_number) : null], fn ($value) => filled($value)));
            yield [Ledger::jalali($row->document_date), PartyLedgerReport::number($row->number),
                $row->account_code.' · '.$row->account_name, $description, $row->reference ?? '',
                (int) $row->debit, (int) $row->credit, (int) $row->running];
        }
        yield ['', '', '', 'جمع گردش و ماندهٔ پایان بازه', '', $statement->debit, $statement->credit, $statement->closing];
    }
}

<?php

namespace Modules\Accounting\Http\Controllers;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Modules\Accounting\Actions\FiscalClosing;
use Modules\Accounting\Actions\Ledger;
use Modules\Accounting\Actions\LedgerMovements;
use Modules\Accounting\Actions\PartyLedgerReport;
use stdClass;

final class PartyLedgerOutputController
{
    public function __invoke(Request $request, PartyLedgerReport $report)
    {
        $format = $request->route('format');
        $partyId = (int) $request->route('partyId');
        $side = (string) $request->route('side');
        $validated = $request->validate([
            'year' => 'nullable|integer|min:1', 'from' => 'nullable|string|max:10', 'to' => 'nullable|string|max:10',
            'flow' => 'nullable|in:all,debit,credit',
            'text' => 'nullable|string|max:100', 'role' => 'nullable|string|max:12', 'balance' => 'nullable|string|max:12', 'q' => 'nullable|string|max:100',
            'sort' => 'nullable|string|max:12', 'dir' => 'nullable|string|max:4', 'source' => 'nullable|string|max:12',
        ], [], ['flow' => 'سمت گردش']);
        $period = $report->period($request->integer('year') ?: null, $validated['from'] ?? '', $validated['to'] ?? '');
        abort_unless($period, 404);
        $span = Ledger::jalali($period->from).' تا '.Ledger::jalali($period->to);
        $routeArgs = array_filter($validated, fn ($value) => $value !== null);
        if ($partyId) {
            $statement = $report->statement($partyId, $side, $period);
            $source = $validated['source'] ?? 'all';
            $title = 'صورت‌حساب '.$statement['party']->name.' · '.PartyLedgerReport::ROLES[$side][1];
            $note = (PartyLedgerReport::SOURCES[$source] ?? PartyLedgerReport::SOURCES['all']).' · مانده‌ها بر مبنای کل بازه'.(filled($validated['text'] ?? '') ? ' · جست‌وجو '.$validated['text'] : '');
            $note .= ' · '.LedgerMovements::FLOWS[$validated['flow'] ?? 'all'];
            $headings = ['تاریخ شمسی', 'شماره سند', 'شرح سند', 'منشأ', 'سند اصلی', 'مرجع مدرک', 'بدهکار', 'بستانکار', 'مانده'];
            $numeric = [6, 7, 8];
            $rows = $this->statementRows($statement['summary'], $report->movements($partyId, $side, $period, $source, $validated['text'] ?? '', $validated['flow'] ?? 'all'));
            $backUrl = route('panel.accounting.parties.show', $routeArgs + compact('partyId', 'side'));
        } else {
            $role = $validated['role'] ?? 'all';
            $balance = $validated['balance'] ?? 'all';
            $title = 'فهرست گردش حساب اشخاص';
            $note = (PartyLedgerReport::FILTER_ROLES[$role] ?? PartyLedgerReport::FILTER_ROLES['all']).' · '.(PartyLedgerReport::BALANCES[$balance] ?? PartyLedgerReport::BALANCES['all']);
            $headings = ['کد شخص', 'طرف‌حساب', 'نقش', 'ماندهٔ اول بازه', 'گردش بدهکار', 'گردش بستانکار', 'ماندهٔ پایان', 'وضعیت مانده'];
            $numeric = [3, 4, 5, 6];
            $accounts = $report->accounts($period, $role, $balance, $validated['q'] ?? '');
            $rows = $this->accountRows($report->ordered($accounts, $validated['sort'] ?? '', $validated['dir'] ?? 'asc'));
            $backUrl = route('panel.accounting.parties', $routeArgs);
        }

        return LedgerOutput::download($format, $title, $span, $note, $headings, $numeric, $rows, $backUrl, 'vira-party-ledger.xlsx');
    }

    private function accountRows(Builder $accounts): iterable
    {
        foreach ($accounts->cursor() as $row) {
            yield [PartyLedgerReport::partyCode($row->party_id), $row->name, PartyLedgerReport::ROLES[PartyLedgerReport::roleForCode($row->code)][1],
                (int) $row->opening, (int) $row->debit, (int) $row->credit, (int) $row->closing, PartyLedgerReport::balanceLabel($row->closing)];
        }
    }

    private function statementRows(stdClass $summary, Builder $movements): iterable
    {
        yield ['', '', 'ماندهٔ اول بازه', '', '', '', '', '', (int) $summary->opening];
        foreach ($movements->cursor() as $row) {
            yield [Ledger::jalali($row->document_date), PartyLedgerReport::number($row->number), $row->description.($row->note ? ' · '.$row->note : ''),
                FiscalClosing::label($row), $row->reference_number ? PartyLedgerReport::number($row->reference_number) : '', $row->reference ?? '',
                (int) $row->debit, (int) $row->credit, (int) $row->running];
        }
        yield ['', '', 'جمع گردش و ماندهٔ پایان بازه', '', '', '', (int) $summary->debit, (int) $summary->credit, (int) $summary->closing];
    }
}

<?php

namespace Modules\Accounting\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Modules\Accounting\Actions\Ledger;
use Modules\Accounting\Actions\PartyLedgerReport;
use Modules\Accounting\Actions\Treasury;

final class TreasuryOutputController
{
    public function archive(Request $request, string $format, Treasury $desk, PartyLedgerReport $report)
    {
        Treasury::access();
        $filters = $request->validate([
            'year' => 'required|integer|min:1', 'from' => 'nullable|string|max:10', 'to' => 'nullable|string|max:10', 'q' => 'nullable|string|max:100',
            'method' => ['nullable', Rule::in(array_keys(Treasury::METHODS))],
            'kind' => ['nullable', Rule::in(array_keys(Treasury::KINDS))],
            'state' => ['nullable', Rule::in(array_keys(Treasury::STATES))],
        ], [], ['year' => 'سال مالی', 'from' => 'از تاریخ', 'to' => 'تا تاریخ', 'q' => 'جست‌وجو', 'method' => 'روش', 'kind' => 'نوع', 'state' => 'وضعیت']);
        $period = $report->period((int) $filters['year'], $filters['from'] ?? '', $filters['to'] ?? '');
        $span = $period->name.' · '.Ledger::jalali($period->from).' تا '.Ledger::jalali($period->to);
        $rows = $desk->query($period->id, $filters)->cursor()->map(fn ($v) => [
            Treasury::number($v), Ledger::jalali($v->date), Treasury::KINDS[$v->kind], $v->party_name, $v->description, $v->reference ?? '—',
            (int) $v->amount, Treasury::STATES[$v->state], (string) ($v->number ?? '—'),
        ]);
        $note = implode(' · ', array_filter([Treasury::KINDS[$filters['kind'] ?? ''] ?? null, Treasury::STATES[$filters['state'] ?? ''] ?? null, Treasury::METHODS[$filters['method'] ?? ''] ?? null, $filters['q'] ?? null, 'مبلغ کل هر برگه']));

        return LedgerOutput::download($format, 'دفتر دریافت و پرداخت', $span, $note,
            ['شماره', 'تاریخ', 'عملیات', 'طرف‌حساب', 'شرح', 'مرجع', 'مبلغ', 'وضعیت', 'سند'], [6], $rows,
            route('panel.accounting.treasury', $filters), 'treasury.xlsx', 'خزانه‌داری');
    }

    public function document(int $id, Treasury $desk)
    {
        $v = $desk->find($id);
        abort_unless($v->journal_id, 404);
        $people = DB::table('users')->whereIn('id', [$v->author_id, $v->editor_id])->pluck('name', 'id');

        return response()->view('accounting::treasury-print', compact('v', 'people'))->header('Cache-Control', 'private, no-store');
    }
}

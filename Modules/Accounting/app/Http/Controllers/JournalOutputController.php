<?php

namespace Modules\Accounting\Http\Controllers;

use App\Support\TabularWorkbook;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Modules\Accounting\Actions\FiscalClosing;
use Modules\Accounting\Actions\JournalArchive;
use Modules\Accounting\Actions\Ledger;
use Modules\Accounting\Actions\PartyLedgerReport;

final class JournalOutputController
{
    public function archive(Request $request, string $format, JournalArchive $archive)
    {
        $filters = $request->validate([
            'year' => 'required|integer|min:1',
            'q' => 'nullable|string|max:100',
            'from' => 'nullable|string|max:10',
            'to' => 'nullable|string|max:10',
            'control' => ['nullable', Rule::in(array_keys(JournalArchive::CONTROLS))],
            'order' => ['nullable', Rule::in(array_keys(JournalArchive::ORDERS))],
            'status' => ['nullable', Rule::in(array_keys(JournalArchive::STATUSES))],
            'source' => ['nullable', Rule::in(array_keys(JournalArchive::SOURCES))],
        ], [], ['year' => 'سال مالی', 'from' => 'از تاریخ', 'to' => 'تا تاریخ', 'q' => 'جست‌وجو', 'control' => 'کنترل سند', 'order' => 'ترتیب نمایش', 'status' => 'وضعیت', 'source' => 'منشأ']);
        $year = DB::table('accounting_years')->where('book_id', 1)->find($filters['year']);
        abort_if($year === null, 404);
        $rows = $this->rows($archive, $archive->query($year->id, $filters));
        [$from, $to] = JournalArchive::dates($filters['from'] ?? '', $filters['to'] ?? '');
        $title = 'فهرست اسناد حسابداری';
        $span = $year->name.' · '.Ledger::jalali($from ?? $year->starts_on).' تا '.Ledger::jalali($to ?? $year->ends_on);
        $note = JournalArchive::STATUSES[$filters['status'] ?? 'all'].' · '.JournalArchive::SOURCES[$filters['source'] ?? 'all'];
        if (isset($filters['control']) && $filters['control'] !== 'all') {
            $note .= ' · '.JournalArchive::CONTROLS[$filters['control']];
        }
        if (filled($filters['q'] ?? null)) {
            $note .= ' · جست‌وجو: '.$filters['q'];
        }
        $headings = ['شماره سند', 'تاریخ شمسی', 'شرح سند', 'مرجع', 'تفصیلی شخص', 'منشأ', 'وضعیت', 'بدهکار', 'بستانکار'];
        if ($format === 'print') {
            $backUrl = route('panel.accounting.journals', $filters);
            $numeric = [7, 8];
            $emptyMessage = 'سندی مطابق فیلترها پیدا نشد.';

            return response()->view('accounting::party-ledger-print', compact('title', 'span', 'note', 'headings', 'numeric', 'rows', 'backUrl', 'emptyMessage'))
                ->header('Cache-Control', 'private, no-store');
        }

        $path = app(TabularWorkbook::class)->create('اسناد حسابداری', $headings, $rows,
            'تعداد اسناد برای یک فایل اکسل زیاد است؛ بازه یا فیلتر را محدود کنید.',
            [[1, 2, 17], [3, 5, 37], [6, 9, 20]], [$title, $span.' · تومان · '.$note]);

        return response()->streamDownload(function () use ($path): void {
            try {
                readfile($path);
            } finally {
                unlink($path);
            }
        }, 'vira-journals.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Cache-Control' => 'private, no-store']);
    }

    public function document(int $journalId, Ledger $ledger)
    {
        $document = $ledger->journal($journalId);
        abort_unless($document->status === 'posted', 404);
        $lines = $ledger->lines($journalId);
        $year = DB::table('accounting_years')->where('book_id', 1)->find($document->year_id);
        $original = $document->reverses_id ? $ledger->journal($document->reverses_id) : null;

        return response()->view('accounting::journal-print', compact('document', 'lines', 'year', 'original'))
            ->header('Cache-Control', 'private, no-store');
    }

    private function rows(JournalArchive $archive, Builder $query): iterable
    {
        foreach ($query->lazy(200)->chunk(200) as $batch) {
            $parties = $archive->parties($batch->pluck('id')->collect());
            foreach ($batch as $document) {
                $names = $parties->get($document->id, collect())->unique('party_id')
                    ->map(fn ($party) => $party->party_name ?: PartyLedgerReport::partyCode($party->party_id))->implode('، ');
                yield [$document->number === null ? '—' : PartyLedgerReport::number($document->number), Ledger::jalali($document->document_date), $document->description,
                    $document->reference ?? '', $names, FiscalClosing::label($document),
                    JournalArchive::STATUSES[$document->status], (int) $document->total_debit, (int) $document->total_credit];
            }
        }
    }
}

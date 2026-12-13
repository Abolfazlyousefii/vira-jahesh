<?php

namespace Modules\Accounting\Livewire;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;
use Modules\Accounting\Actions\Ledger;
use Modules\Accounting\Support\AccountingAccess;
use Modules\Core\Models\Party;
use Modules\Core\Support\WorkspaceAccess;
use stdClass;
use Throwable;

#[Layout('components.layouts.panel')]
final class JournalEditor extends Component
{
    use WithFileUploads;

    #[Locked]
    public ?int $documentId = null;

    #[Locked]
    public int $version = 0;

    #[Locked]
    public string $token = '';

    #[Locked]
    public array $archiveQuery = [];

    #[Locked]
    public ?int $returnYear = null;

    public string $journalDate = '';

    public string $journalDescription = '';

    public string $journalReference = '';

    public $journalEvidence = null;

    public array $rows = [];

    #[Locked]
    public array $rowKeys = [];

    #[Locked]
    public ?int $pickerRow = null;

    #[Locked]
    public string $pickerKind = 'account';

    public string $pickerSearch = '';

    public string $reversalDate = '';

    public string $reversalReason = '';

    public string $notice = '';

    public function mount(?int $journalId = null): void
    {
        AccountingAccess::check($journalId ? 'accounting.view' : 'accounting.manage');
        $this->documentId = $journalId;
        $this->readArchiveContext();
        $this->token = (string) Str::uuid();
        $today = now('Asia/Tehran')->toDateString();
        $this->reversalDate = Ledger::jalali($today);
        if ($journalId === null) {
            $yearId = request()->integer('year');
            $openYear = DB::table('accounting_years')->where('book_id', 1)->whereNull('closed_at')
                ->when($yearId > 0, fn ($query) => $query->where('id', $yearId))->orderByDesc('starts_on')->first();
            abort_if($openYear === null, 404);
            $this->returnYear = $openYear->id;
            $date = min(max($today, $openYear->starts_on), $openYear->ends_on);
            $this->journalDate = Ledger::jalali($date);
            $this->rows = [$this->emptyRow(), $this->emptyRow()];
            $this->rowKeys = [(string) Str::uuid(), (string) Str::uuid()];

            return;
        }
        $journal = app(Ledger::class)->journal($journalId);
        $this->returnYear = $journal->year_id;
        if ($journal->status === 'draft') {
            $this->token = $journal->request_token;
        }
        $this->version = $journal->version;
        $this->journalDate = Ledger::jalali($journal->document_date);
        $this->journalDescription = $journal->description;
        $this->journalReference = $journal->reference ?? '';
        $this->rows = DB::table('accounting_lines')->where('journal_id', $journal->id)->orderBy('id')->get()->map(fn ($line) => [
            'account_id' => (int) $line->account_id, 'party_id' => $line->party_id ? (int) $line->party_id : null,
            'note' => $line->note ?? '', 'debit' => $line->debit ? (string) $line->debit : '', 'credit' => $line->credit ? (string) $line->credit : '',
        ])->all();
        $this->rowKeys = array_map(fn (): string => (string) Str::uuid(), $this->rows);
    }

    public function addRow(): void
    {
        AccountingAccess::check('accounting.manage');
        if (count($this->rows) < Ledger::MAX_ROWS) {
            $this->rows[] = $this->emptyRow();
            $this->rowKeys[] = (string) Str::uuid();
            $this->dispatch('journal-row-added', index: count($this->rows) - 1);
        }
    }

    public function removeRow(int $index): void
    {
        AccountingAccess::check('accounting.manage');
        if (count($this->rows) > 1 && isset($this->rows[$index])) {
            array_splice($this->rows, $index, 1);
            array_splice($this->rowKeys, $index, 1);
            $this->pickerRow = null;
            $this->resetValidation();
        }
    }

    public function openPicker(int $index, string $kind): void
    {
        AccountingAccess::check('accounting.manage');
        abort_unless(isset($this->rows[$index]) && in_array($kind, ['account', 'party'], true), 404);
        $this->pickerRow = $index;
        $this->pickerKind = $kind;
        $this->pickerSearch = '';
        $this->dispatch('journal-picker-opened');
    }

    public function pick(?int $id): void
    {
        AccountingAccess::check('accounting.manage');
        abort_unless($this->pickerRow !== null && isset($this->rows[$this->pickerRow]), 404);
        if ($this->pickerKind === 'account') {
            abort_unless($this->activeAccounts()->where('id', $id)->exists(), 404);
            $this->rows[$this->pickerRow]['account_id'] = $id;
            $this->resetValidation("rows.{$this->pickerRow}.account_id");
        } elseif ($id !== null) {
            Party::query()->findOrFail($id);
            $this->rows[$this->pickerRow]['party_id'] = $id;
            $this->resetValidation("rows.{$this->pickerRow}.party_id");
        } else {
            $this->rows[$this->pickerRow]['party_id'] = null;
        }
        $this->closePicker();
        $this->dispatch('journal-picker-selected');
    }

    public function closePicker(): void
    {
        AccountingAccess::check('accounting.manage');
        $this->pickerRow = null;
        $this->pickerSearch = '';
    }

    public function save(Ledger $ledger)
    {
        $journal = $this->saveDraft($ledger);

        return $this->openDocument($journal, 'پیش‌نویس ذخیره شد.');
    }

    public function post(Ledger $ledger)
    {
        AccountingAccess::check('accounting-posting.manage');
        abort_if($this->documentId === null, 404);
        $journal = DB::transaction(function () use ($ledger): stdClass {
            if (! auth()->user()->can('accounting.manage')) {
                return $ledger->post($this->documentId, $this->version);
            }
            $saved = $this->saveDraft($ledger);

            return $saved->status === 'posted' ? $saved : $ledger->post($saved->id, $saved->version);
        }, 5);

        return $this->openDocument($journal, 'سند قطعی شد.');
    }

    public function discard(Ledger $ledger)
    {
        $journal = $ledger->journal($this->documentId ?? 0);
        $ledger->discard($journal->id, $this->version);

        return redirect()->to($this->archiveUrl());
    }

    public function reverse(Ledger $ledger)
    {
        $journal = $ledger->reverse($this->documentId ?? 0, $this->reversalDate, $this->reversalReason);

        return $this->openDocument($journal, 'سند معکوس ثبت شد.');
    }

    public function uploadEvidence(Ledger $ledger)
    {
        AccountingAccess::check('accounting.manage');
        abort_if($this->documentId === null, 404);
        $this->validate([
            'journalEvidence' => ['required', File::types(['pdf', 'jpg', 'jpeg', 'png'])->max(8 * 1024)],
        ], [
            'journalEvidence.required' => 'مدرک را انتخاب کنید.',
            'journalEvidence.mimes' => 'پیوست باید PDF، JPG یا PNG باشد.',
            'journalEvidence.max' => 'حداکثر حجم پیوست ۸ مگابایت است.',
        ], ['journalEvidence' => 'پیوست سند']);

        $file = $this->journalEvidence;
        $name = basename(str_replace('\\', '/', $file->getClientOriginalName()));
        $name = mb_substr(trim(preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?? ''), 0, 180) ?: 'پیوست';
        $path = $file->store('journals/'.$this->documentId, Ledger::EVIDENCE_DISK);
        if ($path === false) {
            throw ValidationException::withMessages(['journalEvidence' => 'ذخیرهٔ پیوست انجام نشد. دوباره تلاش کنید.']);
        }
        try {
            $document = $ledger->setEvidence($this->documentId, $this->version, $path, $name);
        } catch (Throwable $exception) {
            Storage::disk(Ledger::EVIDENCE_DISK)->delete($path);
            throw $exception;
        }
        $this->reset('journalEvidence');

        return $this->openDocument($document, 'پیوست ذخیره شد.');
    }

    public function removeEvidence(Ledger $ledger)
    {
        abort_if($this->documentId === null, 404);

        return $this->openDocument($ledger->setEvidence($this->documentId, $this->version, null, null), 'پیوست حذف شد.');
    }

    public function render()
    {
        AccountingAccess::check();
        $ledger = app(Ledger::class);
        $document = $this->documentId ? $ledger->journal($this->documentId) : null;
        $immutable = $document?->status === 'posted';
        $editable = ! $immutable && auth()->user()->can('accounting.manage');
        $data = $immutable || ! $editable
            ? DB::table('accounting_lines as l')->join('accounting_accounts as a', 'a.id', '=', 'l.account_id')
                ->where('l.journal_id', $this->documentId)->orderBy('l.id')->select('l.*', 'a.code', 'a.name')->get()
            : collect();
        $accounts = $editable ? $this->activeAccounts()->whereIn('id', collect($this->rows)->pluck('account_id')->filter(fn ($id) => is_numeric($id)))->get()->keyBy('id') : collect();
        $pickerResults = $editable && $this->pickerRow !== null ? $this->pickerResults() : collect();
        $selected = $editable ? Party::query()->whereIn('id', collect($this->rows)->pluck('party_id')->filter(fn ($id) => is_numeric($id)))->pluck('name', 'id') : collect();
        $reversed = $immutable ? DB::table('accounting_journals')->where('reverses_id', $document->id)->value('id') : null;
        // Only the stored amounts are used when posting. The form preview is independent.
        $preview = function ($row, string $key): int {
            $digits = str_replace([',', '٬'], '', WorkspaceAccess::digits(is_scalar($row[$key] ?? null) ? (string) $row[$key] : ''));

            return ctype_digit($digits) && strlen($digits) <= 13 && (int) $digits <= Ledger::MAX_AMOUNT ? (int) $digits : 0;
        };

        return view('accounting::journal', [
            'document' => $document, 'immutable' => $immutable, 'editable' => $editable, 'data' => $data, 'accounts' => $accounts,
            'archiveUrl' => $this->archiveUrl(),
            'pickerResults' => $pickerResults, 'selected' => $selected, 'reversed' => $reversed,
            'debitTotal' => $editable ? collect($this->rows)->sum(fn ($row) => $preview($row, 'debit')) : $data->sum('debit'),
            'creditTotal' => $editable ? collect($this->rows)->sum(fn ($row) => $preview($row, 'credit')) : $data->sum('credit'),
        ])->layoutData(['title' => $document ? 'سند حسابداری' : 'سند حسابداری جدید']);
    }

    private function saveDraft(Ledger $ledger): stdClass
    {
        $rows = $this->rows;
        while (count($rows) > 1 && is_array(end($rows)) && ! collect(end($rows))->contains(fn ($value) => filled($value))) {
            array_pop($rows);
        }

        return $ledger->save($this->documentId, $this->token, $this->version, $this->journalDate,
            $this->journalDescription, $rows, $this->journalReference);
    }

    private function activeAccounts(): Builder
    {
        return DB::table('accounting_accounts')->where('book_id', 1)->where('level', 3)->where('active', true);
    }

    private function pickerResults(): Collection
    {
        $search = mb_substr(trim($this->pickerSearch), 0, 100);
        $digits = WorkspaceAccess::digits($search);
        if ($this->pickerKind === 'account') {
            return $this->activeAccounts()->when($search !== '', fn ($query) => $query->where(
                fn ($match) => $match->where('name', 'like', '%'.$search.'%')->orWhere('code', 'like', $digits.'%')
            ))->orderBy('code')->limit(24)->get(['id', 'name', 'code']);
        }

        return Party::query()->when($search !== '', function ($query) use ($search, $digits): void {
            $query->where(function ($match) use ($search, $digits): void {
                $match->where('name', 'like', '%'.$search.'%');
                if (preg_match('/^(?:P-)?0*(\d{1,15})$/iD', $digits, $code)) {
                    $match->orWhereKey((int) $code[1]);
                }
            });
        })->orderBy('name')->orderBy('id')->limit(24)->get(['id', 'name']);
    }

    private function emptyRow(): array
    {
        return ['account_id' => '', 'party_id' => null, 'note' => '', 'debit' => '', 'credit' => ''];
    }

    private function openDocument(stdClass $document, string $notice)
    {
        if ($document->id === $this->documentId) {
            $this->version = $document->version;
            $this->notice = $notice;
            $this->resetValidation();

            return null;
        }
        session()->flash('accounting-notice', $notice);

        return redirect()->route('panel.accounting.journal', ['journalId' => $document->id, 'archive' => $this->archiveQuery]);
    }

    private function readArchiveContext(): void
    {
        $year = request()->integer('archive.year');
        $page = request()->integer('archive.page');
        $status = request()->input('archive.status');
        $source = request()->input('archive.source');
        $query = request()->input('archive.q');
        $this->archiveQuery = array_filter([
            'year' => $year > 0 ? $year : null,
            'status' => is_string($status) && isset(AccountingPage::JOURNAL_STATUSES[$status]) ? $status : null,
            'source' => is_string($source) && isset(AccountingPage::JOURNAL_SOURCES[$source]) ? $source : null,
            'q' => is_string($query) ? mb_substr($query, 0, 100) : null,
            'page' => $page > 1 ? $page : null,
        ], fn ($value) => filled($value));
    }

    private function archiveUrl(): string
    {
        return route('panel.accounting', ['tab' => 'journals'] + $this->archiveQuery + ['year' => $this->returnYear]);
    }
}

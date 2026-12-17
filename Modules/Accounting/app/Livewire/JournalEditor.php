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
use Modules\Accounting\Actions\JournalArchive;
use Modules\Accounting\Actions\Ledger;
use Modules\Accounting\Actions\PartyLedgerReport;
use Modules\Accounting\Support\AccountingAccess;
use Modules\Accounting\Support\ChartRules;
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

    #[Locked]
    public bool $copied = false;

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

    public int $pickerGroup = 0;

    public int $pickerParent = 0;

    #[Locked]
    public int $pickerLimit = 24;

    public string $reversalDate = '';

    public string $reversalReason = '';

    public string $notice = '';

    #[Locked]
    public ?array $removedRow = null;

    private array $reviewLines = [];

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
            if ($sourceId = request()->integer('copy')) {
                $ledger = app(Ledger::class);
                $source = $ledger->journal($sourceId);
                abort_if($source->fiscal_kind || $source->treasury_kind, 404);
                $this->journalDescription = $source->description;
                $this->loadRows($ledger, $sourceId);
                $this->copied = true;
            }

            return;
        }
        $ledger = app(Ledger::class);
        $journal = $ledger->journal($journalId);
        $this->returnYear = $journal->year_id;
        if ($journal->status === 'draft') {
            $this->token = $journal->request_token;
        }
        $this->version = $journal->version;
        $this->journalDate = Ledger::jalali($journal->document_date);
        $this->journalDescription = $journal->description;
        $this->journalReference = $journal->reference ?? '';
        $this->loadRows($ledger, $journal->id);
    }

    private function loadRows(Ledger $ledger, int $journalId): void
    {
        $this->rows = $ledger->lines($journalId)->map(fn ($line) => [
            'account_id' => (int) $line->account_id, 'party_id' => $line->party_id ? (int) $line->party_id : null,
            'detail_id' => $line->detail_id, 'center_id' => $line->center_id,
            'note' => $line->note ?? '', 'debit' => $line->debit ? (string) $line->debit : '', 'credit' => $line->credit ? (string) $line->credit : '',
        ])->all();
        $this->rowKeys = array_map(fn (): string => (string) Str::uuid(), $this->rows);
    }

    private function checkEditable(): void
    {
        AccountingAccess::check('accounting.manage');
        abort_if($this->documentId && app(Ledger::class)->journal($this->documentId)->status !== 'draft', 403);
    }

    private function insertLine(int $position, array $row, ?string $key = null): void
    {
        if (count($this->rows) >= Ledger::MAX_ROWS) {
            throw ValidationException::withMessages(['journal' => 'هر سند حداکثر ۱۰۰ ردیف دارد.']);
        }
        array_splice($this->rows, $position, 0, [$row]);
        array_splice($this->rowKeys, $position, 0, [$key ?? (string) Str::uuid()]);
        $this->rowChanged($position);
    }

    private function rowChanged(int $position): void
    {
        $this->pickerRow = null;
        $this->notice = '';
        $this->resetValidation();
        $this->dispatch('journal-row-added', index: $position);
    }

    public function addRow(): void
    {
        $this->checkEditable();
        $this->insertLine(count($this->rows), $this->emptyRow());
    }

    public function insertAfter(int $index): void
    {
        $this->checkEditable();
        abort_unless(isset($this->rows[$index]), 404);
        $this->insertLine($index + 1, $this->emptyRow());
    }

    public function moveRow(int $index, int $direction): void
    {
        $this->checkEditable();
        $target = $index + $direction;
        abort_unless(in_array($direction, [-1, 1], true) && isset($this->rows[$index]), 404);
        if (! isset($this->rows[$target])) {
            return;
        }
        foreach (['rows', 'rowKeys'] as $property) {
            [$this->{$property}[$index], $this->{$property}[$target]] = [$this->{$property}[$target], $this->{$property}[$index]];
        }
        $this->rowChanged($target);
    }

    private function totals(Ledger $ledger): array
    {
        $debit = $credit = 0;
        foreach ($this->rows as $index => $row) {
            $left = $ledger->amount($row['debit'] ?? '', "rows.$index.debit");
            $right = $ledger->amount($row['credit'] ?? '', "rows.$index.credit");
            if ($left && $right) {
                throw ValidationException::withMessages(["rows.$index.debit" => 'در هر ردیف فقط یک سمت مبلغ داشته باشد.']);
            }
            $debit += $left;
            $credit += $right;
        }

        return [$debit, $credit];
    }

    public function balanceRow(int $index, Ledger $ledger): void
    {
        AccountingAccess::check('accounting.manage');
        abort_unless(isset($this->rows[$index]) && count($this->rows) <= Ledger::MAX_ROWS, 404);
        abort_if($this->documentId && $ledger->journal($this->documentId)->status !== 'draft', 403);
        $this->resetValidation();
        [$debit, $credit] = $this->totals($ledger);
        foreach (['debit', 'credit'] as $side) {
            if (filled($this->rows[$index][$side] ?? null)) {
                throw ValidationException::withMessages(["rows.$index.$side" => 'برای تکمیل اختلاف، یک ردیف بدون مبلغ انتخاب کنید.']);
            }
        }
        if ($debit === $credit || abs($debit - $credit) > Ledger::MAX_AMOUNT) {
            throw ValidationException::withMessages(['journal' => 'اختلاف باید بیشتر از صفر و در محدودهٔ مبلغ یک ردیف باشد.']);
        }
        $this->rows[$index][$debit > $credit ? 'credit' : 'debit'] = (string) abs($debit - $credit);
        $this->dispatch('journal-amount-filled', index: $index);
        $this->notice = '';
    }

    public function review(Ledger $ledger): void
    {
        AccountingAccess::check('accounting.manage');
        $this->resetValidation();
        $this->reviewLines = $ledger->review($this->journalDate, $this->journalDescription, $this->draftRows(), $this->journalReference);
        $this->dispatch('journal-reviewed');
    }

    public function duplicateRow(int $index): void
    {
        $this->checkEditable();
        abort_unless(isset($this->rows[$index]), 404);
        $this->insertLine($index + 1, $this->rows[$index]);
    }

    public function removeRow(int $index): void
    {
        $this->checkEditable();
        if (count($this->rows) > 1 && isset($this->rows[$index])) {
            $this->removedRow = ['position' => $index, 'row' => $this->rows[$index], 'key' => $this->rowKeys[$index]];
            array_splice($this->rows, $index, 1);
            array_splice($this->rowKeys, $index, 1);
            $this->rowChanged(min($index, count($this->rows) - 1));
        }
    }

    public function restoreRow(): void
    {
        $this->checkEditable();
        if ($removed = $this->removedRow) {
            $this->insertLine(min($removed['position'], count($this->rows)), $removed['row'], $removed['key']);
            $this->removedRow = null;
        }
    }

    public function openPicker(int $index, string $kind, string $query = ''): void
    {
        $this->checkEditable();
        abort_unless(isset($this->rows[$index]) && in_array($kind, ['account', 'party'], true), 404);
        $this->pickerRow = $index;
        $this->pickerKind = $kind;
        $this->reset('pickerGroup', 'pickerParent', 'pickerLimit');
        $this->pickerSearch = mb_substr($query, 0, 100);
        $this->dispatch('journal-picker-opened');
    }

    public function acceptSearch(string $query): void
    {
        $this->checkEditable();
        abort_unless($this->pickerRow !== null, 404);
        // Enter may precede the debounced search. Resolve the current text against the active branch again.
        $this->pickerSearch = mb_substr(trim($query), 0, 100);
        $this->reset('pickerLimit');
        $matches = $this->pickerResults();
        $digits = strtoupper(WorkspaceAccess::digits($this->pickerSearch));
        $exact = $matches->first(fn ($item) => $item->code === $digits);
        if ($digits !== '' && ($exact || $matches->count() === 1)) {
            $this->pick(($exact ?? $matches->first())->id);
        } else {
            $this->dispatch('journal-search-ready');
        }
    }

    public function updatedPickerGroup(): void
    {
        $this->reset('pickerParent', 'pickerLimit');
    }

    public function updatedPickerParent(): void
    {
        $this->reset('pickerLimit');
    }

    public function updatedPickerSearch(): void
    {
        $this->reset('pickerLimit');
    }

    public function morePickerResults(): void
    {
        AccountingAccess::check('accounting.manage');
        abort_if($this->pickerRow === null, 404);
        $this->pickerLimit += 24;
    }

    public function updatedRows(mixed $value, ?string $key = null): void
    {
        if ($value && preg_match('/^(\d+)\.detail_id$/D', $key ?? '', $match) && isset($this->rows[$match[1]])) {
            $this->rows[$match[1]]['party_id'] = null;
            $this->resetValidation("rows.{$match[1]}.party_id");
        }
    }

    public function pick(?int $id): void
    {
        $this->checkEditable();
        abort_unless($this->pickerRow !== null && isset($this->rows[$this->pickerRow]), 404);
        if ($this->pickerKind === 'account') {
            abort_unless($this->activeAccounts()->where('id', $id)->exists(), 404);
            if (($this->rows[$this->pickerRow]['account_id'] ?? null) !== $id) {
                $this->rows[$this->pickerRow]['detail_id'] = null;
                $this->rows[$this->pickerRow]['center_id'] = null;
                $account = DB::table('accounting_accounts')->where('book_id', 1)->find($id);
                $rules = ChartRules::account($account);
                if (! $rules['legacyParty'] && ! in_array('party', $rules['groups'], true)) {
                    $this->rows[$this->pickerRow]['party_id'] = null;
                }
            }
            $this->rows[$this->pickerRow]['account_id'] = $id;
            $this->resetValidation("rows.{$this->pickerRow}.account_id");
        } elseif ($id !== null) {
            Party::query()->findOrFail($id);
            $this->rows[$this->pickerRow]['detail_id'] = null;
            $this->rows[$this->pickerRow]['party_id'] = $id;
            $this->resetValidation("rows.{$this->pickerRow}.party_id");
        } else {
            $this->rows[$this->pickerRow]['party_id'] = null;
        }
        $index = $this->pickerRow;
        $this->closePicker();
        $this->dispatch('journal-picker-selected', index: $index, field: $this->pickerKind);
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
        $data = $document && ! $editable ? $ledger->lines($document->id) : collect();
        $accounts = $editable ? DB::table('accounting_accounts as a')->where('a.book_id', 1)->where('a.level', 3)
            ->join('accounting_accounts as parent', 'parent.id', '=', 'a.parent_id')
            ->join('accounting_accounts as category', 'category.id', '=', 'parent.parent_id')
            ->whereIn('a.id', collect($this->rows)->pluck('account_id')->filter(fn ($id) => is_numeric($id)))
            ->get(['a.*', 'parent.name as parent_name', 'category.name as category_name'])->keyBy('id') : collect();
        $pickerOpen = $editable && $this->pickerRow !== null;
        $pickerResults = $pickerOpen ? $this->pickerResults() : collect();
        $pickerCategories = $pickerOpen && $this->pickerKind === 'account'
            ? DB::table('accounting_accounts')->where('book_id', 1)->where('active', true)
                ->whereIn('level', [1, 2])->orderBy('code')->get(['id', 'code', 'name', 'level', 'parent_id'])
            : collect();
        $selected = $editable ? Party::query()->whereIn('id', collect($this->rows)->pluck('party_id')->filter(fn ($id) => is_numeric($id)))->pluck('name', 'id') : collect();
        $reversed = $immutable ? DB::table('accounting_journals')->where('reverses_id', $document->id)->value('id') : null;
        $copyYear = $document && ! $document->fiscal_kind && ! $document->treasury_kind && auth()->user()->can('accounting.manage')
            ? DB::table('accounting_years')->where('book_id', 1)->whereNull('closed_at')
                ->orderByRaw('CASE WHEN id = ? THEN 0 ELSE 1 END', [$document->year_id])->orderByDesc('starts_on')->value('id')
            : null;
        $invalidAmount = null;
        try {
            [$debitTotal, $creditTotal] = $editable ? $this->totals($ledger) : [$data->sum('debit'), $data->sum('credit')];
        } catch (ValidationException $exception) {
            $invalidAmount = $exception->getMessage();
            $debitTotal = $creditTotal = 0;
        }

        return view('accounting::journal', [
            'saleParty' => $document?->sale_id ? $data->pluck('party_id')->filter()->first() : null,
            'originRule' => $document?->rule_version_id && auth()->user()->can('accounting-settings.manage')
                ? DB::table('accounting_rule_versions')->where('book_id', 1)->find($document->rule_version_id) : null,
            'receiptRule' => $document?->sale_receipt_rule_id && auth()->user()->can('accounting-settings.manage')
                ? DB::table('accounting_rule_versions')->where('book_id', 1)->where('operation', 'receipt')->find($document->sale_receipt_rule_id) : null,
            'dimensions' => $editable && $accounts->isNotEmpty() ? ChartRules::dimensions() : collect(),
            'reviewLines' => $this->reviewLines,
            'yearName' => DB::table('accounting_years')->where('book_id', 1)->where('id', $this->returnYear)->value('name'),
            'debitTotal' => $debitTotal, 'creditTotal' => $creditTotal, 'invalidAmount' => $invalidAmount,
            'document' => $document, 'immutable' => $immutable, 'editable' => $editable, 'data' => $data, 'accounts' => $accounts,
            'archiveUrl' => $this->archiveUrl(), 'copyYear' => $copyYear,
            'pickerResults' => $pickerResults->take($this->pickerLimit), 'morePickerResults' => $pickerResults->count() > $this->pickerLimit,
            'pickerGroups' => $pickerCategories->where('level', 1),
            'pickerParents' => $pickerCategories->where('level', 2)->when($this->pickerGroup, fn ($parents) => $parents->where('parent_id', $this->pickerGroup)),
            'selected' => $selected, 'reversed' => $reversed,
        ])->layoutData(['title' => $document ? 'سند حسابداری' : 'سند حسابداری جدید']);
    }

    private function draftRows(): array
    {
        AccountingAccess::check('accounting.manage');
        app(PartyLedgerReport::class)->period($this->returnYear, $this->journalDate, '', ['journalDate', 'journalDate']);
        $rows = $this->rows;
        while (count($rows) > 1 && is_array(end($rows)) && ! collect(end($rows))->contains(fn ($value) => filled($value))) {
            array_pop($rows);
        }

        return $rows;
    }

    private function saveDraft(Ledger $ledger): stdClass
    {
        return $ledger->save($this->documentId, $this->token, $this->version, $this->journalDate,
            $this->journalDescription, $this->draftRows(), $this->journalReference);
    }

    private function activeAccounts(): Builder
    {
        return DB::table('accounting_accounts as account')->where('account.book_id', 1)->where('account.level', 3)->where('account.active', true);
    }

    private function pickerResults(): Collection
    {
        $search = mb_substr(trim($this->pickerSearch), 0, 100);
        $digits = WorkspaceAccess::digits($search);
        if ($this->pickerKind === 'account') {
            return $this->activeAccounts()
                ->join('accounting_accounts as parent', 'parent.id', '=', 'account.parent_id')
                ->join('accounting_accounts as category', 'category.id', '=', 'parent.parent_id')
                ->where('parent.active', true)->where('category.active', true)
                ->when($this->pickerGroup, fn ($query) => $query->where('category.id', $this->pickerGroup))
                ->when($this->pickerParent, fn ($query) => $query->where('parent.id', $this->pickerParent))
                ->when($search !== '', fn ($query) => $query->where(fn ($match) => $match
                    ->where('account.name', 'like', '%'.$search.'%')->orWhere('parent.name', 'like', '%'.$search.'%')->orWhere('category.name', 'like', '%'.$search.'%')->orWhere('account.code', 'like', $digits.'%')))
                ->when(ctype_digit($digits), fn ($query) => $query->orderByRaw('CASE WHEN account.code = ? THEN 0 ELSE 1 END', [$digits]))
                ->orderBy('account.code')->limit($this->pickerLimit + 1)
                ->get(['account.id', 'account.name', 'account.code', 'account.party_required', 'account.detail_rule', 'account.center_rule', 'parent.name as parent_name', 'category.name as category_name']);
        }

        return Party::query()->when($search !== '', function ($query) use ($search, $digits): void {
            $query->where(function ($match) use ($search, $digits): void {
                $match->where('name', 'like', '%'.$search.'%');
                if (preg_match('/^(?:P-)?0*(\d{1,15})$/iD', $digits, $code)) {
                    $match->orWhereKey((int) $code[1]);
                }
            });
        })->when(preg_match('/^(?:P-)?0*(\d{1,15})$/iD', $digits, $identifier), fn ($query) => $query->orderByRaw('CASE WHEN id = ? THEN 0 ELSE 1 END', [(int) $identifier[1]]))
            ->orderBy('name')->orderBy('id')->limit($this->pickerLimit + 1)->get(['id', 'name']);
    }

    private function emptyRow(): array
    {
        return ['account_id' => '', 'party_id' => null, 'detail_id' => null, 'center_id' => null, 'note' => '', 'debit' => '', 'credit' => ''];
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
        $control = request()->input('archive.control');
        $order = request()->input('archive.order');
        $query = request()->input('archive.q');
        $from = request()->input('archive.from');
        $to = request()->input('archive.to');
        $this->archiveQuery = array_filter([
            'year' => $year > 0 ? $year : null,
            'status' => is_string($status) && isset(JournalArchive::STATUSES[$status]) ? $status : null,
            'control' => is_string($control) && isset(JournalArchive::CONTROLS[$control]) ? $control : null,
            'order' => is_string($order) && isset(JournalArchive::ORDERS[$order]) ? $order : null,
            'source' => is_string($source) && isset(JournalArchive::SOURCES[$source]) ? $source : null,
            'from' => is_string($from) && mb_strlen($from) <= 10 ? $from : null,
            'to' => is_string($to) && mb_strlen($to) <= 10 ? $to : null,
            'q' => is_string($query) ? mb_substr($query, 0, 100) : null,
            'page' => $page > 1 ? $page : null,
        ], fn ($value) => filled($value));
    }

    private function archiveUrl(): string
    {
        return route('panel.accounting.journals', $this->archiveQuery + ['year' => $this->returnYear]);
    }
}

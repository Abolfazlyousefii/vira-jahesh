<?php

namespace Modules\Accounting\Livewire;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Renderless;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\Accounting\Actions\AccountLedgerReport;
use Modules\Accounting\Actions\ChartWorkspace;
use Modules\Accounting\Actions\FiscalClosing;
use Modules\Accounting\Actions\JournalArchive;
use Modules\Accounting\Actions\Ledger;
use Modules\Accounting\Actions\PartyLedgerReport;
use Modules\Accounting\Actions\TrialBalanceReport;
use Modules\Accounting\Support\AccountingAccess;
use Modules\Accounting\Support\RetailChart;
use Morilog\Jalali\Jalalian;

#[Layout('components.layouts.panel')]
final class AccountingPage extends Component
{
    use ManagesFiscalYears;
    use WithPagination;

    public const TABS = [
        'overview' => ['نمای کلی', 'layout-dashboard'],
        'journals' => ['اسناد', 'files'],
        'chart' => ['کدینگ حساب‌ها', 'list-tree'],
        'ledger' => ['گردش حساب', 'book-open'],
        'trial' => ['تراز آزمایشی', 'scale'],
        'years' => ['سال مالی', 'calendar-range'],
    ];

    #[Url(except: 'overview')]
    public string $tab = 'overview';

    #[Url(as: 'year')]
    public ?int $yearId = null;

    #[Url(as: 'account')]
    public ?int $accountId = null;

    #[Url(except: 'all')]
    public string $status = 'all';

    #[Url(except: 'all')]
    public string $control = 'all';

    #[Url(except: 'recent')]
    public string $order = 'recent';

    #[Url(except: 'all')]
    public string $flow = 'all';

    #[Locked]
    public ?int $previewId = null;

    #[Url(except: 'account')]
    public string $level = 'account';

    #[Url(except: 6)]
    public int $columns = 6;

    #[Url]
    public ?int $branch = null;

    #[Url(except: 'all')]
    public string $balance = 'all';

    #[Url(except: '')]
    public string $segment = '';

    #[Url(except: false)]
    public bool $includeUnusedAccounts = false;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: 'all')]
    public string $source = 'all';

    #[Url(except: '')]
    public string $from = '';

    #[Url(except: '')]
    public string $to = '';

    public string $fromInput = '';

    public string $toInput = '';

    public string $yearName = '';

    public string $yearStart = '';

    public string $yearEnd = '';

    public string $closingReason = '';

    public string $notice = '';

    public function mount(): void
    {
        AccountingAccess::check();
        if (request()->routeIs('panel.accounting.journals')) {
            $this->tab = 'journals';
        }
        $this->fromInput = $this->from;
        $this->toInput = $this->to;
        $today = Jalalian::fromDateTime(now('Asia/Tehran'));
        $this->yearName = 'سال مالی '.$today->getYear();
        $this->yearStart = $today->getYear().'/01/01';
        $this->yearEnd = $today->getYear().'/12/'.($today->isLeapYear() ? '30' : '29');
        abort_unless(isset(self::TABS[$this->tab]), 404);
    }

    public function updated($name): void
    {
        if (in_array($name, ['yearId', 'equityId', 'tab'], true)) {
            $this->cancelRollover();
            $this->reset('notice', 'visibleLines', 'creatingYear');
        }
        if ($name === 'yearId') {
            $this->reset('equityId', 'proposal');
            $this->reset('from', 'to', 'fromInput', 'toInput', 'segment');
            $this->resetValidation(['fromInput', 'toInput']);
        }
        if ($name === 'level') {
            $this->branch = null;
        }
        if (in_array($name, ['level', 'balance', 'branch', 'segment', 'includeUnusedAccounts', 'search', 'yearId', 'accountId', 'status', 'source', 'order', 'control', 'flow'], true)) {
            $this->previewId = null;
            $this->resetPage();
        }
    }

    public function previewJournal(int $id): void
    {
        AccountingAccess::check();
        abort_unless(in_array($this->tab, ['journals', 'ledger'], true), 404);
        $this->previewId = $id;
        $this->dispatch('register-preview');
    }

    public function dismissPreview(): void
    {
        AccountingAccess::check();
        $this->previewId = null;
    }

    public function chooseJournalStatus(string $status): void
    {
        AccountingAccess::check();
        abort_unless(isset(JournalArchive::STATUSES[$status]), 404);
        $this->status = $status;
        $this->resetPage();
    }

    public function chooseJournalParty(int $partyId)
    {
        AccountingAccess::check();
        abort_if($partyId < 1, 404);
        $code = PartyLedgerReport::partyCode($partyId);
        if ($this->tab !== 'journals') {
            return redirect()->route('panel.accounting.journals', ['year' => $this->yearId, 'q' => $code]);
        }

        $this->search = $code;
        $this->reset('status', 'source');
        $this->resetPage();
    }

    public function clearTrialFilters(): void
    {
        AccountingAccess::check();
        $this->reset('search', 'balance', 'includeUnusedAccounts');
        $this->resetPage();
    }

    public function clearMovementFilters(): void
    {
        AccountingAccess::check();
        $this->reset('search', 'source', 'flow', 'previewId');
        $this->resetPage();
    }

    public function clearPeriod(): void
    {
        AccountingAccess::check();
        $this->reset('from', 'to', 'fromInput', 'toInput', 'previewId');
        $this->resetValidation(['fromInput', 'toInput']);
        $this->resetPage();
    }

    public function clearJournalFilters(): void
    {
        AccountingAccess::check();
        $this->reset('search', 'status', 'source', 'from', 'to', 'fromInput', 'toInput', 'control', 'order', 'flow', 'previewId');
        $this->resetValidation(['fromInput', 'toInput']);
        $this->resetPage();
    }

    public function applyJournalRange(): void
    {
        AccountingAccess::check();
        [$from, $to] = JournalArchive::dates($this->fromInput, $this->toInput, 'fromInput', 'toInput');
        if (in_array($this->tab, ['ledger', 'trial'], true)) {
            app(PartyLedgerReport::class)->period($this->yearId, trim($this->fromInput), trim($this->toInput), ['fromInput', 'toInput']);
        }
        $this->from = $this->fromInput = $from ? Ledger::jalali($from) : '';
        $this->to = $this->toInput = $to ? Ledger::jalali($to) : '';
        $this->resetValidation(['fromInput', 'toInput']);
        $this->resetPage();
    }

    #[Renderless]
    public function saveChart(string $operation, int $revision, array $data, string $original = ''): array
    {
        AccountingAccess::check('accounting-settings.manage');
        try {
            return ['state' => app(ChartWorkspace::class)->change($operation, $revision, $data, $original)];
        } catch (ValidationException $error) {
            return ['error' => collect($error->errors())->flatten()->first()];
        }
    }

    public function render()
    {
        AccountingAccess::check();
        abort_unless(isset(self::TABS[$this->tab]), 404);
        $years = DB::table('accounting_years')->where('book_id', 1)->orderByDesc('starts_on')->get();
        $year = $this->yearId ? $years->firstWhere('id', $this->yearId) : $years->first();
        abort_if($this->yearId !== null && $year === null, 404);
        $this->yearId = $year?->id;
        $ledger = app(Ledger::class);
        $journals = $year ? $ledger->journals($year->id) : null;
        $rows = null;
        $drafts = $posted = 0;
        $accounts = collect();
        $trial = $trialPage = null;
        $trialFilters = [];
        $activity = null;
        $account = null;
        $accountTotals = null;
        $ledgerFilters = [];
        $documentParties = collect();
        $archiveQuery = [];
        $rangeError = null;
        $preview = null;
        $hasJournalFilters = $this->search !== '' || $this->status !== 'all' || $this->source !== 'all' || $this->from !== '' || $this->to !== '' || $this->control !== 'all' || $this->order !== 'recent';
        if ($journals && in_array($this->tab, ['overview', 'journals'], true)) {
            $archive = app(JournalArchive::class);
            $filters = ['q' => mb_substr(trim($this->search), 0, 100)];
            if ($this->tab === 'journals') {
                abort_unless(isset(JournalArchive::CONTROLS[$this->control], JournalArchive::ORDERS[$this->order]), 404);
                $filters += [
                    'control' => $this->control !== 'all' ? $this->control : null,
                    'order' => $this->order !== 'recent' ? $this->order : null,
                    'status' => $this->status !== 'all' && isset(JournalArchive::STATUSES[$this->status]) ? $this->status : null,
                    'source' => $this->source !== 'all' && isset(JournalArchive::SOURCES[$this->source]) ? $this->source : null,
                    'from' => $this->from, 'to' => $this->to,
                ];
            }
            try {
                $query = $archive->query($year->id, array_diff_key($filters, ['status' => true]));
            } catch (ValidationException $exception) {
                $rangeError = $exception->getMessage();
                $query = $journals->whereRaw('1 = 0');
            }
            $counts = (clone $query)->reorder()->select('status')->selectRaw('COUNT(*) AS total')->groupBy('status')->pluck('total', 'status');
            $drafts = (int) ($counts['draft'] ?? 0);
            $posted = (int) ($counts['posted'] ?? 0);
            if ($filters['status'] ?? null) {
                $query->where('status', $filters['status']);
            }
            $rows = $this->tab === 'overview' ? $query->limit(5)->get() : $query->paginate(20);
            $documentParties = $archive->parties($rows->pluck('id'));
            if ($this->tab === 'journals') {
                $archiveQuery = array_filter([
                    'year' => $year->id,
                    'page' => $rows->currentPage() > 1 ? $rows->currentPage() : null,
                ] + $filters, fn ($value) => filled($value));
            }
        }
        if ($year && $this->tab === 'ledger') {
            $accounts = DB::table('accounting_accounts')->where('book_id', 1)->orderBy('code')->get();
        }
        if ($year && $this->tab === 'trial') {
            $trialFilters = array_filter([
                'year' => $year->id, 'level' => $this->level, 'columns' => $this->columns,
                'branch' => $this->branch, 'balance' => $this->balance,
                'q' => mb_substr(trim($this->search), 0, 100), 'from' => $this->from, 'to' => $this->to,
                'includeUnusedAccounts' => $this->includeUnusedAccounts && ! in_array($this->level, ['detail', 'center'], true) ? 1 : null,
            ], fn ($v) => filled($v));
            try {
                $trial = app(TrialBalanceReport::class)->report($trialFilters);
                $trialPage = $trial->rows->paginate(25, ['*'], 'page', null, (int) $trial->totals->row_count);
            } catch (ValidationException $exception) {
                $rangeError = $exception->getMessage();
            }
        }
        if ($year && $this->tab === 'ledger' && $this->accountId) {
            $account = $accounts->firstWhere('id', $this->accountId);
            abort_if($account === null, 404);
            $ledgerFilters = array_filter([
                'segment' => $this->segment,
                'flow' => $this->flow === 'all' ? null : $this->flow,
                'year' => $year->id, 'account' => $account->id, 'from' => $this->from, 'to' => $this->to,
                'source' => isset(PartyLedgerReport::SOURCES[$this->source]) ? $this->source : 'all', 'q' => mb_substr(trim($this->search), 0, 100),
            ], fn ($value) => filled($value));
            try {
                $accountTotals = app(AccountLedgerReport::class)->statement($ledgerFilters, $accounts);
                $activity = $accountTotals->movements->paginate(25);
            } catch (ValidationException $exception) {
                $rangeError = $exception->getMessage();
            }
        }

        if ($this->previewId !== null) {
            // Only preview documents represented on the currently visible, filtered page.
            $page = $this->tab === 'ledger' ? $activity : $rows;
            abort_unless($year && $page && in_array($this->tab, ['ledger', 'journals'], true), 404);
            $ids = $page->getCollection()->pluck($this->tab === 'ledger' ? 'journal_id' : 'id')->unique()->values();
            $preview = app(JournalArchive::class)->preview($year->id, $this->previewId, $ids);
        }

        $fiscal = null;
        if ($year && $this->tab === 'years') {
            $fiscal = app(FiscalClosing::class)->inspect($year->id, $this->equityId);
            $this->equityId ??= $fiscal->equityId;
            if ($this->reviewDigest && ! hash_equals($this->reviewDigest, $fiscal->digest)) {
                $this->reset('reviewDigest', 'accepted');
                $this->addError('rollover', 'اطلاعات دفتر تغییر کرده است. پیش‌نمایش را دوباره بررسی کنید.');
            }
        }

        return view('accounting::accounting', [
            'fiscal' => $fiscal,
            'preview' => $preview,
            'chartData' => $year && $this->tab === 'chart' ? app(ChartWorkspace::class)->read() : null,
            'tabs' => self::TABS, 'years' => $years, 'year' => $year, 'drafts' => $drafts, 'posted' => $posted, 'documents' => $rows,
            'documentParties' => $documentParties, 'archiveQuery' => $archiveQuery,
            'rangeError' => $rangeError, 'hasJournalFilters' => $hasJournalFilters,
            'accounts' => $accounts, 'kinds' => RetailChart::KINDS, 'trial' => $trial, 'trialPage' => $trialPage, 'trialFilters' => $trialFilters, 'activity' => $activity, 'account' => $account, 'accountTotals' => $accountTotals, 'ledgerFilters' => $ledgerFilters,
        ])->layoutData(['title' => $this->tab === 'journals' ? 'اسناد حسابداری' : match ($this->tab) {
            'trial' => 'تراز آزمایشی','years' => 'مدیریت سال مالی', default => 'دفتر حسابداری'
        }]);
    }
}

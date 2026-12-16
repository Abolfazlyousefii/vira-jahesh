<?php

namespace Modules\Accounting\Livewire;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\Accounting\Actions\JournalArchive;
use Modules\Accounting\Actions\Ledger;
use Modules\Accounting\Actions\PartyLedgerReport;
use Modules\Accounting\Support\AccountingAccess;
use Modules\Accounting\Support\RetailChart;
use Morilog\Jalali\Jalalian;

#[Layout('components.layouts.panel')]
final class AccountingPage extends Component
{
    use WithPagination;

    public const TABS = [
        'overview' => ['نمای کلی', 'layout-dashboard'],
        'journals' => ['اسناد', 'files'],
        'chart' => ['کدینگ حساب‌ها', 'list-tree'],
        'ledger' => ['گردش حساب', 'book-open'],
        'trial' => ['تراز آزمایشی', 'scale'],
    ];

    #[Url(except: 'overview')]
    public string $tab = 'overview';

    #[Url(as: 'year')]
    public ?int $yearId = null;

    #[Url(as: 'account')]
    public ?int $accountId = null;

    #[Url(except: 'all')]
    public string $status = 'all';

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

    public string $accountName = '';

    public string $accountCode = '';

    public ?int $accountParent = null;

    public bool $partyRequired = false;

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
        if ($name === 'yearId') {
            $this->reset('from', 'to', 'fromInput', 'toInput');
            $this->resetValidation(['fromInput', 'toInput']);
        }
        if (in_array($name, ['search', 'yearId', 'accountId', 'status', 'source'], true)) {
            $this->resetPage();
        }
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

    public function clearJournalFilters(): void
    {
        AccountingAccess::check();
        $this->reset('search', 'status', 'source', 'from', 'to', 'fromInput', 'toInput');
        $this->resetValidation(['fromInput', 'toInput']);
        $this->resetPage();
    }

    public function applyJournalRange(): void
    {
        AccountingAccess::check();
        [$from, $to] = JournalArchive::dates($this->fromInput, $this->toInput, 'fromInput', 'toInput');
        $this->from = $this->fromInput = $from ? Ledger::jalali($from) : '';
        $this->to = $this->toInput = $to ? Ledger::jalali($to) : '';
        $this->resetValidation(['fromInput', 'toInput']);
        $this->resetPage();
    }

    public function openYear(Ledger $ledger): void
    {
        $this->yearId = $ledger->openYear($this->yearName, $this->yearStart, $this->yearEnd);
        $this->notice = 'سال مالی و کدینگ پایه آماده شد.';
        $this->resetValidation();
        $this->resetPage();
    }

    public function closeYear(Ledger $ledger): void
    {
        $ledger->closeYear($this->yearId ?? 0, $this->closingReason);
        $this->closingReason = '';
        $this->notice = 'ثبت در این سال مالی قفل شد.';
    }

    public function addAccount(Ledger $ledger): void
    {
        $ledger->addAccount($this->accountParent ?? 0, $this->accountCode, $this->accountName, $this->partyRequired);
        $this->reset('accountName', 'accountCode', 'accountParent', 'partyRequired');
        $this->resetValidation();
        $this->notice = 'حساب به کدینگ اضافه شد.';
    }

    public function archiveAccount(int $id, Ledger $ledger): void
    {
        $ledger->archiveAccount($id);
        $this->notice = 'حساب بایگانی شد.';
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
        $trial = collect();
        $activity = null;
        $account = null;
        $accountTotals = null;
        $documentParties = collect();
        $archiveQuery = [];
        $rangeError = null;
        $hasJournalFilters = $this->search !== '' || $this->status !== 'all' || $this->source !== 'all' || $this->from !== '' || $this->to !== '';
        if ($journals && in_array($this->tab, ['overview', 'journals'], true)) {
            $archive = app(JournalArchive::class);
            $filters = ['q' => mb_substr(trim($this->search), 0, 100)];
            if ($this->tab === 'journals') {
                $filters += [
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
        if ($year && in_array($this->tab, ['chart', 'ledger'], true)) {
            $accounts = DB::table('accounting_accounts')->where('book_id', 1)->orderBy('code')->get();
        }
        if ($year && $this->tab === 'trial') {
            $trial = $ledger->trial($year->id);
        }
        if ($year && $this->tab === 'ledger' && $this->accountId) {
            $account = $accounts->where('level', 3)->firstWhere('id', $this->accountId);
            abort_if($account === null, 404);
            $activityQuery = DB::table('accounting_lines as l')->join('accounting_journals as j', 'j.id', '=', 'l.journal_id')
                ->where('j.year_id', $year->id)->where('j.status', 'posted')->where('l.account_id', $account->id);
            $accountTotals = (clone $activityQuery)->selectRaw('COALESCE(SUM(l.debit), 0) as debit, COALESCE(SUM(l.credit), 0) as credit')->first();
            $activity = $activityQuery
                ->select('l.*', 'j.number', 'j.document_date', 'j.description')
                ->orderBy('j.document_date')->orderBy('j.number')->orderBy('l.id')->paginate(25);
        }

        return view('accounting::accounting', [
            'tabs' => self::TABS, 'years' => $years, 'year' => $year, 'drafts' => $drafts, 'posted' => $posted, 'documents' => $rows,
            'documentParties' => $documentParties, 'archiveQuery' => $archiveQuery,
            'rangeError' => $rangeError, 'hasJournalFilters' => $hasJournalFilters,
            'accounts' => $accounts, 'kinds' => RetailChart::KINDS, 'trial' => $trial, 'activity' => $activity, 'account' => $account, 'accountTotals' => $accountTotals,
        ])->layoutData(['title' => $this->tab === 'journals' ? 'اسناد حسابداری' : 'دفتر حسابداری']);
    }
}

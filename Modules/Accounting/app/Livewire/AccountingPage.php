<?php

namespace Modules\Accounting\Livewire;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\Accounting\Actions\Ledger;
use Modules\Accounting\Actions\PartyLedgerReport;
use Modules\Accounting\Support\AccountingAccess;
use Modules\Accounting\Support\RetailChart;
use Modules\Core\Support\WorkspaceAccess;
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

    public const JOURNAL_STATUSES = ['all' => 'همهٔ اسناد', 'posted' => 'قطعی', 'draft' => 'پیش‌نویس'];

    public const JOURNAL_SOURCES = ['all' => 'همهٔ منشأها', 'manual' => 'ثبت دستی', 'reversal' => 'سند معکوس'];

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
        $today = Jalalian::fromDateTime(now('Asia/Tehran'));
        $this->yearName = 'سال مالی '.$today->getYear();
        $this->yearStart = $today->getYear().'/01/01';
        $this->yearEnd = $today->getYear().'/12/'.($today->isLeapYear() ? '30' : '29');
        abort_unless(isset(self::TABS[$this->tab]), 404);
    }

    public function updated($name): void
    {
        if (in_array($name, ['search', 'yearId', 'accountId', 'status', 'source'], true)) {
            $this->resetPage();
        }
    }

    public function chooseJournalStatus(string $status): void
    {
        AccountingAccess::check();
        abort_unless(isset(self::JOURNAL_STATUSES[$status]), 404);
        $this->status = $status;
        $this->resetPage();
    }

    public function chooseJournalParty(int $partyId)
    {
        AccountingAccess::check();
        abort_if($partyId < 1, 404);
        $code = PartyLedgerReport::partyCode($partyId);
        if ($this->tab !== 'journals') {
            return redirect()->route('panel.accounting', ['tab' => 'journals', 'year' => $this->yearId, 'q' => $code]);
        }

        $this->search = $code;
        $this->reset('status', 'source');
        $this->resetPage();
    }

    public function clearJournalFilters(): void
    {
        AccountingAccess::check();
        $this->reset('search', 'status', 'source');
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
        $term = mb_substr(trim($this->search), 0, 100);
        $search = WorkspaceAccess::digits($term);
        if ($journals && in_array($this->tab, ['overview', 'journals'], true)) {
            $drafts = (clone $journals)->where('status', 'draft')->count();
            $posted = (clone $journals)->where('status', 'posted')->count();
            $query = $journals->select('accounting_journals.*')
                ->selectSub($this->journalTotal('debit'), 'total_debit')
                ->selectSub($this->journalTotal('credit'), 'total_credit')
                ->when($search !== '', fn (Builder $q) => $this->searchJournals($q, $term, $search))
                ->latest('document_date')->latest('id');
            if ($this->tab === 'journals') {
                $query->when(in_array($this->status, ['draft', 'posted'], true), fn ($q) => $q->where('status', $this->status))
                    ->when($this->source === 'manual', fn ($q) => $q->whereNull('reverses_id'))
                    ->when($this->source === 'reversal', fn ($q) => $q->whereNotNull('reverses_id'));
            }
            $rows = $this->tab === 'overview' ? $query->limit(5)->get() : $query->paginate(20);
            $documentParties = DB::table('accounting_lines')->whereIn('journal_id', $rows->pluck('id'))
                ->whereNotNull('party_id')->select('journal_id', 'party_id', 'party_name')
                ->distinct()->orderBy('party_name')->orderBy('party_id')->get()->groupBy('journal_id');
            if ($this->tab === 'journals') {
                $archiveQuery = array_filter([
                    'year' => $year->id,
                    'status' => $this->status !== 'all' ? $this->status : null,
                    'source' => $this->source !== 'all' ? $this->source : null,
                    'q' => $term,
                    'page' => $rows->currentPage() > 1 ? $rows->currentPage() : null,
                ], fn ($value) => filled($value));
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
            'accounts' => $accounts, 'kinds' => RetailChart::KINDS, 'trial' => $trial, 'activity' => $activity, 'account' => $account, 'accountTotals' => $accountTotals,
        ])->layoutData(['title' => $this->tab === 'journals' ? 'اسناد حسابداری' : 'دفتر حسابداری']);
    }

    private function journalTotal(string $field): Builder
    {
        return DB::table('accounting_lines')->whereColumn('journal_id', 'accounting_journals.id')
            ->selectRaw("COALESCE(SUM($field), 0)");
    }

    private function searchJournals(Builder $query, string $term, string $normalized): void
    {
        $lines = DB::table('accounting_lines as line')->whereColumn('line.journal_id', 'accounting_journals.id');
        if (preg_match('/^P-0*([1-9][0-9]{0,14})$/iD', $normalized, $match)) {
            $query->whereExists($lines->where('line.party_id', (int) $match[1]));

            return;
        }

        $parties = $lines->leftJoin('parties as party', 'party.id', '=', 'line.party_id')
            ->whereNotNull('line.party_id')->where(fn (Builder $names) => $names
            ->where('line.party_name', 'like', '%'.$term.'%')->orWhere('party.name', 'like', '%'.$term.'%'));

        $query->where(function (Builder $nested) use ($term, $normalized, $parties): void {
            $nested->where('description', 'like', '%'.$term.'%')
                ->orWhere('reference', 'like', '%'.$normalized.'%')
                ->orWhereExists($parties);
            if ($term !== $normalized) {
                $nested->orWhere('description', 'like', '%'.$normalized.'%');
            }
            if (ctype_digit($normalized) && strlen($normalized) <= 16) {
                $nested->orWhere('number', (int) $normalized);
            }
        });
    }
}

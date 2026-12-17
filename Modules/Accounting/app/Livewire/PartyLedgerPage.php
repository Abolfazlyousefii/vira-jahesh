<?php

namespace Modules\Accounting\Livewire;

use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\Accounting\Actions\Ledger;
use Modules\Accounting\Actions\PartyLedgerReport;
use Modules\Accounting\Support\AccountingAccess;
use Morilog\Jalali\Jalalian;
use stdClass;

#[Layout('components.layouts.panel')]
final class PartyLedgerPage extends Component
{
    use WithPagination;

    #[Locked]
    public ?int $partyId = null;

    #[Locked]
    public string $side = '';

    #[Locked]
    public ?int $journalId = null;

    #[Url(as: 'year')]
    public ?int $yearId = null;

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    #[Url(as: 'role')]
    public string $roleFilter = 'all';

    #[Url(as: 'balance')]
    public string $balanceFilter = 'all';

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $sort = '';

    #[Url(as: 'dir')]
    public string $direction = 'asc';

    #[Url]
    public string $source = 'all';

    #[Url(except: 'all')]
    public string $flow = 'all';

    #[Url(as: 'text')]
    public string $movementSearch = '';

    #[Url]
    public int $returnPage = 1;

    public ?int $rangeYear = null;

    public string $rangeFrom = '';

    public string $rangeTo = '';

    public function mount(?int $partyId = null, string $side = ''): void
    {
        AccountingAccess::check();
        $this->partyId = $partyId;
        $this->side = $side;
        if ($partyId !== null) {
            abort_unless(isset(PartyLedgerReport::ROLES[$side]), 404);
        }
    }

    public function updated(string $name): void
    {
        AccountingAccess::check();
        if (in_array($name, ['flow', 'movementSearch', 'search', 'roleFilter', 'balanceFilter', 'source'], true)) {
            $this->resetPage();
            $this->journalId = null;
        }
        if ($name === 'rangeYear' && $this->rangeYear) {
            $this->setRangeFields(app(PartyLedgerReport::class)->period($this->rangeYear));
        }
    }

    public function chooseRole(string $role): void
    {
        AccountingAccess::check();
        abort_unless(isset(PartyLedgerReport::FILTER_ROLES[$role]), 404);
        $this->roleFilter = $role;
        $this->resetPage();
    }

    public function sortBy(string $sort): void
    {
        AccountingAccess::check();
        abort_unless(isset(PartyLedgerReport::SORTS[$sort]), 404);
        $this->direction = $this->sort === $sort ? ($this->direction === 'asc' ? 'desc' : 'asc') : ($sort === 'name' ? 'asc' : 'desc');
        $this->sort = $sort;
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        AccountingAccess::check();
        $this->reset('search', 'roleFilter', 'balanceFilter');
        $this->resetPage();
    }

    public function clearMovementFilters(): void
    {
        AccountingAccess::check();
        $this->reset('movementSearch', 'source', 'flow', 'journalId');
        $this->resetPage();
    }

    public function preparePeriod(): void
    {
        $period = $this->period();
        abort_unless($period, 404);
        $this->rangeYear = $period->id;
        $this->setRangeFields($period);
    }

    public function rangePreset(string $preset): void
    {
        AccountingAccess::check();
        abort_unless(in_array($preset, ['year', 'month'], true), 404);
        $period = app(PartyLedgerReport::class)->period($this->rangeYear);
        abort_unless($period, 404);
        if ($preset === 'month') {
            $month = Jalalian::fromDateTime(now('Asia/Tehran'));
            $start = Ledger::parseDate($month->format('Y/m/').'01', 'rangeFrom');
            $end = Ledger::parseDate($month->format('Y/m/').$month->getMonthDays(), 'rangeTo');
            if ($end < $period->starts_on || $start > $period->ends_on) {
                $this->addError('rangeTo', 'ماه جاری در سال مالی انتخاب‌شده قرار ندارد.');

                return;
            }
            $period->from = max($period->starts_on, $start);
            $period->to = min($period->ends_on, $end);
        }
        $this->setRangeFields($period);
    }

    public function applyPeriod(): void
    {
        AccountingAccess::check();
        $this->resetValidation();
        $period = app(PartyLedgerReport::class)->period($this->rangeYear, $this->rangeFrom, $this->rangeTo, ['rangeFrom', 'rangeTo']);
        abort_unless($period, 404);
        $this->yearId = $period->id;
        $this->from = Ledger::jalali($period->from);
        $this->to = Ledger::jalali($period->to);
        $this->journalId = null;
        $this->resetPage();
        $this->dispatch('party-ledger-period-applied');
    }

    public function openJournal(int $journalId): void
    {
        $period = $this->period();
        abort_unless($period && $this->partyId, 404);
        app(PartyLedgerReport::class)->preview($journalId, $this->partyId, $this->side, $period, $this->source, $this->movementSearch, $this->flow);
        $this->journalId = $journalId;
        $this->dispatch('party-ledger-journal-open');
    }

    public function closeJournal(): void
    {
        AccountingAccess::check();
        $this->journalId = null;
    }

    public function render()
    {
        AccountingAccess::check();
        $report = app(PartyLedgerReport::class);
        $period = $this->period();
        $statement = null;
        $totals = null;
        $rows = null;
        $preview = null;
        $listParams = array_filter([
            'year' => $period?->id, 'from' => $this->from, 'to' => $this->to, 'role' => $this->roleFilter,
            'balance' => $this->balanceFilter, 'q' => $this->search, 'sort' => $this->sort, 'dir' => $this->direction,
        ], fn ($value) => $value !== null && $value !== '');
        $detailParams = $this->partyId ? ['partyId' => $this->partyId, 'side' => $this->side, 'source' => $this->source, 'flow' => $this->flow, 'text' => mb_substr(trim($this->movementSearch), 0, 100)] : [];

        if ($period && $this->partyId) {
            $statement = $report->statement($this->partyId, $this->side, $period);
            $rows = $report->movements($this->partyId, $this->side, $period, $this->source, $this->movementSearch, $this->flow)->paginate(25);
            if ($this->journalId !== null) {
                $preview = $report->preview($this->journalId, $this->partyId, $this->side, $period, $this->source, $this->movementSearch, $this->flow);
            }
        } elseif ($period) {
            $accounts = $report->accounts($period, $this->roleFilter, $this->balanceFilter, $this->search);
            $totals = $report->totals(clone $accounts);
            $rows = $report->ordered($accounts, $this->sort, $this->direction)->paginate(25);
        }

        return view('accounting::party-ledger', [
            'period' => $period, 'years' => $report->years(), 'statement' => $statement, 'totals' => $totals,
            'rows' => $rows, 'preview' => $preview, 'listParams' => $listParams, 'detailParams' => $detailParams,
            'printHref' => route($detailParams ? 'panel.accounting.parties.show.output' : 'panel.accounting.parties.output', $listParams + $detailParams + ['format' => 'print']),
            'excelHref' => route($detailParams ? 'panel.accounting.parties.show.output' : 'panel.accounting.parties.output', $listParams + $detailParams + ['format' => 'xlsx']),
        ])->layoutData(['title' => 'گردش حساب اشخاص']);
    }

    private function period(): ?stdClass
    {
        return app(PartyLedgerReport::class)->period($this->yearId, $this->from, $this->to);
    }

    private function setRangeFields(stdClass $period): void
    {
        $this->resetValidation();
        $this->rangeFrom = Ledger::jalali($period->from);
        $this->rangeTo = Ledger::jalali($period->to);
    }
}

<?php

namespace Modules\Accounting\Livewire;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\Accounting\Actions\ChartWorkspace;
use Modules\Accounting\Actions\Ledger;
use Modules\Accounting\Actions\PartyLedgerReport;
use Modules\Accounting\Actions\Treasury;
use Modules\Accounting\Support\AccountingAccess;
use Modules\Accounting\Support\ChartRules;

#[Layout('components.layouts.panel')]
final class TreasuryPage extends Component
{
    use WithPagination;

    #[Url]
    public ?int $year = null;

    #[Url]
    public string $kind = '';

    #[Url]
    public string $state = '';

    #[Url]
    public string $method = '';

    #[Url]
    public string $q = '';

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    public string $dateFrom = '';

    public string $dateTo = '';

    public string $searchParty = '';

    public string $reason = '';

    public array $form = [];

    public array $fund = ['name' => '', 'code' => '', 'type' => 'cash'];

    #[Locked]
    public string $mode = 'list';

    #[Locked]
    public string $token = '';

    #[Locked]
    public int $version = 0;

    #[Locked]
    public ?int $selected = null;

    #[Locked]
    public ?int $formYear = null;

    #[Locked]
    public ?string $digest = null;

    #[Locked]
    public array $preview = [];

    #[Locked]
    public string $notice = '';

    #[Locked]
    public bool $setup = false;

    #[Locked]
    public int $revision = 0;

    #[Locked]
    public ?int $targetLine = null;

    private const EMPTY_LINE = ['method' => 'cash', 'detail' => '', 'amount' => '', 'tracking' => ''];

    public function mount(Treasury $desk, PartyLedgerReport $report): void
    {
        Treasury::access();
        $this->year = $report->period($this->year, $this->from, $this->to)?->id;
        $this->dateFrom = $this->from;
        $this->dateTo = $this->to;
        if ($this->year && request()->has('journal')) {
            $j = request()->integer('journal');
            $item = $desk->query($this->year)->where('journal_id', $j)->first();
            abort_unless($item, 404);
            $this->show($item->id);
        } elseif ($this->year && request()->has(['person', 'action'])) {
            $this->start((string) request()->string('action'));
            $this->chooseParty(request()->integer('person'));
        }
    }

    public function updated(string $name, mixed $value): void
    {
        if (preg_match('/^form\.lines\.(\d+)\.method$/D', $name, $matches)) {
            $this->form['lines'][$matches[1]]['detail'] = '';
            $this->form['lines'][$matches[1]]['tracking'] = '';
        }
        if (in_array($name, ['year', 'kind', 'state', 'method', 'q'], true)) {
            if ($name === 'year') {
                $this->reset('from', 'to', 'dateFrom', 'dateTo');
                $this->back();
            }
            $this->resetPage();
        }
        if ($name === 'searchParty') {
            $this->resetValidation('form.party');
        }
    }

    public function applyDates(): void
    {
        Treasury::access();
        app(PartyLedgerReport::class)->period($this->year, trim($this->dateFrom), trim($this->dateTo), ['dateFrom', 'dateTo']);
        $this->from = trim($this->dateFrom);
        $this->to = trim($this->dateTo);
        $this->resetValidation();
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset('q', 'state', 'kind', 'method', 'from', 'to', 'dateFrom', 'dateTo');
        $this->resetValidation();
        $this->resetPage();
    }

    public function back(): void
    {
        $this->reset('mode', 'form', 'token', 'version', 'selected', 'formYear', 'digest', 'notice', 'preview', 'searchParty', 'reason', 'setup', 'targetLine', 'fund');
        $this->resetValidation();
        $this->dispatch('treasury-focus', target: 'heading');
    }

    public function start(string $kind): void
    {
        Treasury::access(true);
        $year = app(PartyLedgerReport::class)->period($this->year);
        abort_unless(isset(Treasury::KINDS[$kind]) && $year && ! $year->closed_at, 404);
        $this->back();
        $this->formYear = $year->id;
        $today = now('Asia/Tehran')->toDateString();
        $this->form = ['kind' => $kind, 'party' => null, 'date' => ($today >= $year->starts_on && $today <= $year->ends_on) ? Ledger::jalali($today) : '',
            'description' => '', 'reference' => '', 'lines' => [self::EMPTY_LINE]];
        $this->token = (string) Str::uuid();
        $this->mode = 'editor';
        $this->dispatch('treasury-focus', target: 'person');
    }

    public function show(int $id): void
    {
        $v = app(Treasury::class)->find($id);
        abort_unless($v->year_id === $this->year, 404);
        $this->back();
        $this->selected = $id;
        $this->mode = 'detail';
        if ($v->state === 'draft' && $this->canWrite() && ($this->canEdit($v) || auth()->user()->can('accounting-posting.manage'))) {
            $this->formYear = $v->year_id;
            $this->token = $v->token;
            $this->version = $v->version;
            $this->form = ['kind' => $v->kind, 'party' => $v->party_id, 'date' => Ledger::jalali($v->date), 'description' => $v->description, 'reference' => $v->reference ?? '',
                'lines' => $v->items->map(fn ($row) => ['method' => $row->method, 'amount' => Ledger::formatAmount($row->amount), 'detail' => $row->detail_id ?? '', 'tracking' => $row->tracking ?? ''])->all()];
            $this->mode = 'editor';
        }
    }

    public function chooseParty(?int $id = null): void
    {
        $this->editing();
        if ($id !== null) {
            abort_unless(app(Treasury::class)->people('', $id)->isNotEmpty(), 404);
        }
        $this->form['party'] = $id;
        $this->searchParty = '';
        $this->resetValidation('form.party');
        $this->dispatch('treasury-focus', target: $id ? 'description' : 'person');
    }

    public function addLine(): void
    {
        $this->editing();
        if (count($this->form['lines']) < 20) {
            $this->form['lines'][] = array_replace(self::EMPTY_LINE, ['method' => 'bank']);
            $this->dispatch('treasury-focus', target: 'method'.(count($this->form['lines']) - 1));
        }
    }

    public function removeLine(int $index): void
    {
        $this->editing();
        if (count($this->form['lines']) > 1) {
            unset($this->form['lines'][$index]);
            $this->form['lines'] = array_values($this->form['lines']);
            $this->resetValidation();
        }
    }

    public function openSetup(?int $line = null): void
    {
        Treasury::access();
        AccountingAccess::check('accounting-settings.manage');
        if ($line !== null) {
            $this->editing();
        }
        $this->reset('fund');
        $this->resetValidation();
        $this->revision = DB::table('accounting_books')->where('id', 1)->value('chart_version');
        $this->targetLine = $line;
        $this->fund['type'] = $this->form['lines'][$line]['method'] ?? 'cash';
        $this->setup = true;
        $this->dispatch('treasury-focus', target: 'fundName');
    }

    public function closeSetup(): void
    {
        $this->setup = false;
        $this->resetValidation();
    }

    public function saveFund(): void
    {
        Treasury::access();
        AccountingAccess::check('accounting-settings.manage');
        abort_unless($this->setup, 403);
        $this->validate(['fund.type' => 'required|in:cash,bank,terminal', 'fund.name' => 'required|string|max:100', 'fund.code' => 'required|string|max:16'],
            [], ['fund.type' => 'نوع حساب', 'fund.name' => 'نام حساب', 'fund.code' => 'کد تفصیلی']);
        $type = $this->fund['type'];
        $state = app(ChartWorkspace::class)->change('detail', $this->revision, ['groups' => [$type], 'name' => $this->fund['name'], 'code' => $this->fund['code']]);
        if ($this->targetLine !== null && ($this->form['lines'][$this->targetLine]['method'] ?? null) === $type) {
            $this->form['lines'][$this->targetLine]['detail'] = collect($state['details'])->firstWhere('name', trim($this->fund['name']))['id'] ?? '';
        }
        $this->notice = 'حساب در تفصیلی‌های کدینگ ثبت شد.';
        $this->closeSetup();
    }

    private function editing(): void
    {
        Treasury::access(true);
        abort_unless($this->mode === 'editor' && $this->formYear === $this->year && $this->token !== '', 403);
    }

    public function review(): void
    {
        $this->editing();
        $this->resetValidation();
        $plan = app(Treasury::class)->plan($this->formYear, $this->form);
        $this->digest = $plan->digest;
        $this->preview = ['ruleCaption' => $plan->rule?->id ? $plan->caption : null, 'lines' => $plan->preview, 'before' => $plan->before, 'after' => $plan->after, 'header' => $plan->header, 'items' => $plan->items];
        $this->mode = 'review';
        $this->dispatch('treasury-focus', target: 'heading');
    }

    public function edit(): void
    {
        Treasury::access(true);
        abort_unless($this->mode === 'review', 403);
        $this->mode = 'editor';
        $this->reset('digest', 'preview');
    }

    public function draft(): void
    {
        $this->editing();
        $this->resetValidation();
        $v = app(Treasury::class)->save($this->formYear, $this->form, $this->token, $this->version);
        $this->back();
        $this->clearFilters();
        $this->notice = 'پیش‌نویس '.Treasury::number($v).' ذخیره شد. مانده‌ها تغییری نکردند.';
    }

    public function confirm(): void
    {
        Treasury::access(true);
        AccountingAccess::check('accounting-posting.manage');
        if ($this->mode !== 'review' || ! $this->digest || $this->formYear !== $this->year) {
            $this->addError('voucher', 'ابتدا برگه را بررسی کنید.');

            return;
        }
        $v = app(Treasury::class)->save($this->formYear, $this->form, $this->token, $this->version, $this->digest);
        $this->clearFilters();
        $this->show($v->id);
        $this->notice = 'برگه قطعی شد و سند حسابداری شمارهٔ '.$v->number.' در دفتر ثبت شد.';
    }

    public function cancelDraft(): void
    {
        $this->editing();
        abort_unless($this->selected, 404);
        app(Treasury::class)->cancel($this->selected, $this->version, $this->reason);
        $this->back();
        $this->notice = 'پیش‌نویس لغو شد و در سوابق باقی ماند.';
    }

    private function canWrite(): bool
    {
        return auth()->user()->can('accounting-treasury.manage') && auth()->user()->can('accounting.manage');
    }

    private function canEdit(object $voucher): bool
    {
        return $voucher->author_id === auth()->id() || auth()->user()->hasRole('owner');
    }

    public function render(Treasury $desk, PartyLedgerReport $report)
    {
        Treasury::access();
        $period = $report->period($this->year);
        $years = $report->years();
        $voucher = $this->selected ? $desk->find($this->selected) : null;
        $canWrite = $this->canWrite();
        $canPost = $canWrite && auth()->user()->can('accounting-posting.manage');
        $canEdit = $canWrite && (! $voucher || $this->canEdit($voucher));
        $canSetup = auth()->user()->can('accounting-settings.manage');
        $rows = $stats = $party = null;
        $people = $details = $items = $balances = collect();
        $filters = array_filter(['year' => $this->year, 'q' => mb_substr(trim($this->q), 0, 100), 'kind' => $this->kind, 'method' => $this->method,
            'state' => $this->state, 'from' => $this->from, 'to' => $this->to], fn ($v) => $v !== '' && $v !== null);
        if ($period && $this->mode === 'list') {
            $query = $desk->query($period->id, $filters);
            $stats = (clone $query)->reorder()->selectRaw("COUNT(*) as count, SUM(CASE WHEN state='posted' AND kind='receipt' THEN amount ELSE 0 END) as receipts,
                SUM(CASE WHEN state='posted' AND kind='payment' THEN amount ELSE 0 END) as payments,
                SUM(CASE WHEN state='draft' THEN 1 ELSE 0 END) as drafts")->first();
            $rows = $query->paginate(20);
            $items = DB::table('accounting_voucher_lines')->whereIn('voucher_id', $rows->pluck('id'))->orderBy('id')->get()->groupBy('voucher_id');
            $balances = $desk->balances($period->id);
        }
        if (in_array($this->mode, ['editor', 'review'], true)) {
            Treasury::access(true);
            $id = $this->form['party'] ?? null;
            if (is_numeric($id)) {
                $party = $desk->people('', (int) $id)->first();
            }
            if (! $party && $this->mode === 'editor') {
                $people = $desk->people($this->searchParty);
            }
        }
        if ($this->mode === 'editor' || $this->setup || $this->mode === 'list') {
            $details = ChartRules::dimensions()->where('type', 'detail')->filter(fn ($d) => array_intersect($d['groups'], array_keys(Treasury::METHODS)));
        }

        return view('accounting::treasury', compact('period', 'years', 'voucher', 'canWrite', 'canPost', 'canEdit', 'canSetup', 'rows', 'stats', 'party', 'people', 'details', 'items', 'balances', 'filters'))
            ->layoutData(['title' => 'خزانه‌داری']);
    }
}

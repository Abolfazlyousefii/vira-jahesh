<?php

namespace Modules\Accounting\Livewire;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\Accounting\Actions\ChequeBook;
use Modules\Accounting\Actions\Ledger;
use Modules\Core\Support\WorkspaceAccess;
use Morilog\Jalali\Jalalian;

#[Layout('components.layouts.panel')]
final class ChequesPage extends Component
{
    use WithPagination;

    public string $q = '';

    public string $state = '';

    public string $kind = '';

    public string $when = '';

    public string $from = '';

    public string $to = '';

    public string $bank = '';

    public string $search = '';

    public array $form = [];

    public array $action = [];

    #[Locked]
    public string $mode = 'list';

    #[Locked]
    public string $op = '';

    #[Locked]
    public ?int $selected = null;

    #[Locked]
    public string $token = '';

    #[Locked]
    public int $version = 0;

    #[Locked]
    public string $digest = '';

    #[Locked]
    public array $preview = [];

    #[Locked]
    public string $notice = '';

    #[Locked]
    public string $startDate = '';

    #[Locked]
    public string $endDate = '';

    #[Locked]
    public bool $calendar = false;

    #[Locked]
    public int $offset = 0;

    public function mount(ChequeBook $book): void
    {
        ChequeBook::access();
        if (request()->has('journal')) {
            $id = DB::table('accounting_cheque_events')->where('journal_id', request()->integer('journal'))->value('cheque_id');
            abort_unless($id, 404);
            $this->show($id);
        } elseif (request()->has('cheque')) {
            $this->show(request()->integer('cheque'));
        } elseif (request()->query('due') === 'today') {
            $this->when = 'open';
            $this->endDate = now('Asia/Tehran')->toDateString();
            $this->to = Ledger::jalali($this->endDate);
        }
    }

    private function today(): string
    {
        return Ledger::jalali(now('Asia/Tehran')->toDateString());
    }

    public function updated(string $name): void
    {
        if (in_array($name, ['q', 'kind', 'state', 'when', 'bank'], true)) {
            $this->resetPage();
            if ($name === 'when') {
                $this->reset('startDate', 'endDate', 'from', 'to');
            }
        }
        if ($name === 'form.kind') {
            $this->form['account'] = '';
        }
        if ($name === 'form.format') {
            $this->form['sayad'] = '';
        }
    }

    public function clearFilters(): void
    {
        $this->reset('kind', 'state', 'when', 'q', 'from', 'to', 'startDate', 'endDate', 'bank');
        $this->resetPage();
        $this->resetValidation();
    }

    public function applyDates(): void
    {
        ChequeBook::access();
        $start = $this->from === '' ? '' : Ledger::parseDate($this->from, 'from');
        $end = $this->to === '' ? '' : Ledger::parseDate($this->to, 'to');
        if ($start && $end && $start > $end) {
            $this->addError('from', 'شروع بازه باید پیش از پایان آن باشد.');

            return;
        }
        $this->startDate = $start;
        $this->endDate = $end;
        $this->reset('when');
        $this->resetValidation();
        $this->resetPage();
    }

    public function toggleCalendar(): void
    {
        $this->calendar = ! $this->calendar;
    }

    public function moveMonth(int $step): void
    {
        $this->offset = $step === 0 ? 0 : max(-120, min(120, $this->offset + ($step <=> 0)));
    }

    public function day(string $date): void
    {
        $this->clearFilters();
        $this->from = $this->to = $date;
        $this->applyDates();
        $this->when = 'open';
    }

    public function back(): void
    {
        $this->reset('form', 'action', 'mode', 'selected', 'version', 'token', 'preview', 'digest', 'notice', 'op', 'search');
        $this->resetValidation();
        $this->dispatch('cq-focus', target: 'heading');
    }

    public function start(): void
    {
        ChequeBook::access(true);
        $this->back();
        $this->mode = 'form';
        $this->token = (string) Str::uuid();
        $this->form = ['kind' => 'in', 'purpose' => 'trade', 'format' => 'sayad', 'date' => $this->today(), 'issued' => $this->today(), 'due' => '', 'party' => null,
            'serial' => '', 'series' => '', 'sayad' => '', 'account' => '', 'bank' => '', 'branch' => '', 'amount' => '', 'location' => '', 'issuer' => '', 'note' => ''];
        $this->dispatch('cq-focus', target: 'party');
    }

    public function choose(?int $id = null): void
    {
        ChequeBook::access(true);
        if ($id !== null) {
            abort_unless(app(ChequeBook::class)->people('', $id)->isNotEmpty(), 404);
        }
        if ($this->mode === 'form') {
            $this->form['party'] = $id;
        } else {
            abort_unless($this->mode === 'action' && $this->op === 'endorse', 403);
            $this->action['recipient'] = $id;
        }
        $this->search = '';
        $this->dispatch('cq-focus', target: $id === null ? 'party' : ($this->mode === 'form' ? 'amount' : 'reference'));
    }

    public function register(): void
    {
        ChequeBook::access(true);
        abort_unless($this->mode === 'form', 403);
        $ch = app(ChequeBook::class)->register($this->form, $this->token);
        $this->show($ch->id);
        $this->notice = 'پرونده ثبت شد. تا زمان تأیید، ماندهٔ حساب‌ها تغییر نمی‌کند.';
    }

    public function show(int $id): void
    {
        $ch = app(ChequeBook::class)->find($id);
        $this->back();
        $this->selected = $id;
        $this->mode = 'detail';
        $this->version = $ch->version;
    }

    public function reveal(): string
    {
        abort_unless($this->selected && $this->mode === 'detail', 403);

        return app(ChequeBook::class)->reveal($this->selected);
    }

    public function begin(string $op): void
    {
        ChequeBook::access(true, $op !== 'cancel');
        abort_unless($this->selected, 404);
        $ch = app(ChequeBook::class)->find($this->selected);
        if ($ch->version !== $this->version || ! in_array($op, ChequeBook::allowed($ch), true)) {
            $this->addError('cheque', 'این عملیات در دسترس نیست. پرونده را دوباره باز کنید.');

            return;
        }
        $this->resetValidation();
        $this->reset('preview', 'digest', 'notice', 'search');
        $this->mode = 'action';
        $this->op = $op;
        $this->token = (string) Str::uuid();
        $this->action = ['date' => $this->today(), 'note' => '', 'reference' => '', 'account' => '', 'recipient' => null, 'verified' => false];
        $this->dispatch('cq-focus', target: 'heading');
    }

    public function review(): void
    {
        ChequeBook::access(true, $this->op !== 'cancel');
        abort_unless($this->selected && $this->mode === 'action', 403);
        $this->resetValidation();
        $p = app(ChequeBook::class)->plan($this->selected, $this->version, $this->op, $this->action);
        $this->digest = $p->digest;
        $this->preview = ['ruleCaption' => $p->rule?->id ? $p->caption : null, 'state' => $p->change['state'], 'holder' => $p->holder, 'date' => $p->jalali, 'lines' => $p->lines, 'note' => $p->note, 'reference' => $p->reference];
        $this->mode = 'review';
        $this->dispatch('cq-focus', target: 'heading');
    }

    public function edit(): void
    {
        abort_unless($this->mode === 'review', 403);
        $this->mode = 'action';
        $this->reset('digest', 'preview');
        $this->resetValidation();
    }

    public function confirm(): void
    {
        ChequeBook::access(true, $this->op !== 'cancel');
        abort_unless($this->selected && $this->mode === 'review', 403);
        $c = app(ChequeBook::class)->commit($this->selected, $this->version, $this->op, $this->action, $this->token, $this->digest);
        $posted = (bool) $this->preview['lines'];
        $this->show($c->id);
        $this->notice = $posted ? 'عملیات چک و سند حسابداری آن قطعی شدند.' : 'رویداد در پرونده ثبت شد و مانده‌ها تغییری نکردند.';
    }

    private function listing(ChequeBook $book): array
    {
        $today = now('Asia/Tehran')->startOfDay();
        $q = $book->query();
        $term = mb_substr(trim(str_replace(['%', '_'], '', $this->q)), 0, 90);
        $digits = WorkspaceAccess::digits($term);
        if ($term !== '') {
            $q->where(function ($b) use ($term, $digits) {
                foreach (['c.party_name', 'c.issuer', 'c.location', 'c.bank', 'p.name', 'd.name'] as $name) {
                    $b->orWhere($name, 'like', "%$term%");
                }
                $b->orWhere('c.serial', 'like', "%$digits%")->orWhere('c.series', 'like', "%$digits%");
                if (preg_match('/^CH-(\d{1,15})$/iD', $digits, $m)) {
                    $b->orWhere('c.id', (int) $m[1]);
                }
            });
        }
        if (in_array($this->kind, ['in', 'out'], true)) {
            $q->where('c.kind', $this->kind);
        }
        if ($this->kind === 'guarantee') {
            $q->where('c.purpose', 'guarantee');
        }
        if ($this->bank !== '') {
            $q->where('c.bank', $this->bank);
        }
        if ($this->startDate) {
            $q->where('c.due', '>=', $this->startDate);
        }
        if ($this->endDate) {
            $q->where('c.due', '<=', $this->endDate);
        }
        if (in_array($this->when, ['open', 'overdue', 'today', 'week'], true)) {
            $q->whereIn('c.state', ChequeBook::OPEN);
            if ($this->when === 'overdue') {
                $q->where('c.due', '<', $today->toDateString());
            }
            if ($this->when === 'today') {
                $q->where('c.due', $today->toDateString());
            }
            if ($this->when === 'week') {
                $q->whereBetween('c.due', [$today->toDateString(), $today->copy()->addDays(6)->toDateString()]);
            }
        }
        $counts = (clone $q)->select('c.state')->selectRaw('count(*) as total')->groupBy('c.state')->pluck('total', 'state');
        if (isset(ChequeBook::STATES[$this->state])) {
            $q->where('c.state', $this->state);
        }
        $rows = $q->orderBy('c.due')->orderByDesc('c.id')->paginate(20);
        $issuers = $book->query()->select('c.bank')->distinct()->orderBy('c.bank')->pluck('c.bank');
        $month = $days = null;
        if ($this->calendar) {
            $j = Jalalian::fromCarbon($today);
            $month = new Jalalian($j->getYear(), $j->getMonth(), 1);
            if ($this->offset > 0) {
                $month = $month->addMonths($this->offset);
            }
            if ($this->offset < 0) {
                $month = $month->subMonths(-$this->offset);
            }
            $first = $month->toCarbon()->toDateString();
            $end = $month->addMonths(1)->toCarbon()->toDateString();
            $days = $book->query()->select('c.due')->whereIn('c.state', ChequeBook::OPEN)->where('c.due', '>=', $first)->where('c.due', '<', $end)
                ->selectRaw('COUNT(*) as total')->groupBy('c.due')->pluck('total', 'due');
        }

        return compact('counts', 'rows', 'month', 'days', 'issuers', 'today');
    }

    public function render(ChequeBook $book)
    {
        ChequeBook::access();
        $canWrite = auth()->user()->can('accounting-cheques.manage') && auth()->user()->can('accounting.manage');
        $canPost = $canWrite && auth()->user()->can('accounting-posting.manage');
        $ch = $this->selected ? $book->find($this->selected) : null;
        $events = $ch ? $book->history($ch->id) : collect();
        $party = null;
        $people = $banks = collect();
        if (in_array($this->mode, ['action', 'form', 'review'], true)) {
            ChequeBook::access(true, $this->mode !== 'form' && $this->op !== 'cancel');
            $banks = ChequeBook::banks();
            if ($this->mode === 'form' || $this->op === 'endorse') {
                $id = $this->mode === 'form' ? ($this->form['party'] ?? null) : ($this->action['recipient'] ?? null);
                $party = is_numeric($id) ? $book->people('', (int) $id)->first() : null;
                if (! $party) {
                    $people = $book->people($this->search);
                }
            }
        }
        $data = $this->mode === 'list' ? $this->listing($book) : [];

        return view('accounting::cheques', compact('ch', 'events', 'canWrite', 'canPost', 'party', 'people', 'banks') + $data)->layoutData(['title' => 'چک‌های حسابداری']);
    }
}

<?php

namespace Modules\Accounting\Livewire;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;
use Modules\Accounting\Actions\ExpenseBook;
use Modules\Accounting\Actions\ExpenseSettlement;
use Modules\Accounting\Actions\ExpenseSetup;
use Modules\Accounting\Actions\Ledger;
use Modules\Accounting\Actions\PartyLedgerReport;
use Modules\Accounting\Actions\Treasury;
use Modules\Accounting\Support\ChartRules;
use Modules\Core\Support\WorkspaceAccess;

#[Layout('components.layouts.panel')]
final class ExpensesPage extends Component
{
    use WithFileUploads, WithPagination;

    #[Locked]
    public string $mode = 'list';

    #[Locked]
    public string $tab = 'expenses';

    #[Locked]
    public ?int $selected = null;

    #[Locked]
    public ?int $movement = null;

    #[Locked]
    public string $token = '';

    #[Locked]
    public int $version = 0;

    #[Locked]
    public string $digest = '';

    #[Locked]
    public array $preview = [];

    #[Locked]
    public bool $approval = false;

    #[Locked]
    public string $notice = '';

    public string $search = '';

    public string $q = '';

    public string $status = '';

    public string $method = '';

    public string $reason = '';

    public string $source = 'voucher';

    public ?int $year = null;

    public ?int $payment = null;

    public array $form = [];

    public $proof;

    public function mount(PartyLedgerReport $report, ExpenseBook $book): void
    {
        ExpenseSetup::access();
        $this->year = $report->period(request()->integer('year') ?: null)?->id;
        if ($journal = request()->integer('journal')) {
            $e = $book->query()->where('e.journal_id', $journal)->first();
            abort_unless($e, 404);
            $this->show($e->id);
        }
    }

    private function screen(string $mode): void
    {
        ExpenseSetup::access();
        $this->resetValidation();
        $this->mode = $mode;
        $this->notice = '';
        $this->dispatch('expense-focus');
    }

    public function back(): void
    {
        $this->screen('list');
        $this->reset('form', 'selected', 'token', 'version', 'proof', 'digest', 'preview', 'approval', 'reason', 'payment', 'search', 'source');
    }

    public function switchTab(string $tab): void
    {
        abort_unless(in_array($tab, ['expenses', 'pending', 'funds', 'categories'], true), 404);
        $this->back();
        $this->tab = $tab;
        $this->reset('movement', 'q', 'method', 'status');
        $this->resetPage();
    }

    public function updated(string $key): void
    {
        if (in_array($key, ['year', 'q', 'method', 'status'], true)) {
            $this->resetPage();
        }
        if ($key === 'source') {
            $this->payment = null;
        }
        if ($key === 'form.method') {
            $this->form['detail'] = null;
            $this->form['tracking'] = '';
            if (($this->form['kind'] ?? '') === 'expense') {
                $this->form['fund'] = null;
            }
        }
    }

    public function movements(int $id): void
    {
        $this->switchTab('funds');
        abort_unless(app(ExpenseSetup::class)->funds()->has($id), 404);
        $this->movement = $id;
    }

    public function start(string $kind = 'expense', ?int $fund = null): void
    {
        ExpenseSetup::access(true, $kind !== 'expense');
        abort_unless(isset(ExpenseBook::KINDS[$kind]), 404);
        if ($fund) {
            abort_unless(app(ExpenseSetup::class)->funds()->whereNull('closed_at')->has($fund), 404);
        }
        if ($kind !== 'expense') {
            Treasury::access(true);
        }
        $this->back();
        $this->token = (string) Str::uuid();
        $this->form = ['kind' => $kind, 'title' => $kind === 'expense' ? '' : ExpenseBook::KINDS[$kind], 'date' => Ledger::jalali(now('Asia/Tehran')->toDateString()), 'amount' => '', 'category' => null, 'method' => $fund && $kind === 'expense' ? 'fund' : 'cash', 'party' => null, 'detail' => null, 'fund' => $fund, 'tracking' => '', 'reference' => '', 'note' => '', 'center' => null, 'split' => []];
        $this->screen('form');
    }

    public function show(int $id): void
    {
        $e = app(ExpenseBook::class)->find($id);
        $this->back();
        $this->selected = $e->id;
        $this->version = $e->version;
        $this->year = $e->year_id;
        if (! auth()->user()->can('accounting-treasury.manage') || ! auth()->user()->can('accounting-treasury.view')) {
            $this->source = 'cheque';
        }
        $this->screen('detail');
    }

    public function resume(): void
    {
        $e = app(ExpenseBook::class)->find((int) $this->selected);
        $pending = $e->status === 'pending';
        ExpenseSetup::access(true, $pending);
        abort_unless($pending || (in_array($e->status, ['draft', 'returned'], true) && ($e->author_id === auth()->id() || auth()->user()->hasRole('owner'))), 403);
        ExpenseSetup::check($e->version === $this->version, 'برگه تغییر کرده است. آن را دوباره باز کنید.');
        $this->token = $e->token;
        $this->form = $e->payload;
        $this->approval = $pending;
        if ($pending) {
            $this->review();
        } else {
            $this->screen('form');
        }
    }

    public function clearPerson(): void
    {
        ExpenseSetup::access(true);
        $this->form[$this->mode === 'fund' ? 'person' : 'party'] = null;
        $this->search = '';
    }

    public function split(?int $remove = null): void
    {
        ExpenseSetup::access(true);
        abort_unless($this->mode === 'form', 403);
        $items = $this->form['split'] ?? [];
        if ($remove !== null) {
            unset($items[$remove]);
            $items = array_values($items);
            if (count($items) < 2) {
                $items = [];
            }
        } elseif (count($items) < 30) {
            if (! $items) {
                $items[] = ['center' => $this->form['center'] ?? null, 'amount' => ''];
            }
            $items[] = ['center' => null, 'amount' => ''];
        }
        $this->form['split'] = $items;
    }

    public function review(): void
    {
        ExpenseSetup::access(true, true);
        abort_unless($this->mode === 'form' || ($this->mode === 'detail' && $this->approval), 403);
        $this->validate(['proof' => ExpenseBook::PROOF], [], ['proof' => 'مدرک هزینه']);
        $p = app(ExpenseBook::class)->plan($this->form, $this->selected);
        if ($p->header['method'] !== 'due') {
            Treasury::access(true);
        }
        $this->digest = $p->digest;
        $this->preview = ['ruleCaption' => $p->rule?->id ? $p->caption : null, 'header' => $p->header, 'lines' => $p->lines, 'note' => $p->d['note'] ?? null, 'proof' => $this->proof ? hash_file('sha256', $this->proof->getRealPath()) : null];
        $this->screen('review');
    }

    public function revise(): void
    {
        abort_unless($this->mode === 'review', 403);
        if ($this->approval) {
            $this->show($this->selected);
        } else {
            $this->screen('form');
        }
    }

    public function save(string $status): void
    {
        $posting = $status === 'posted';
        ExpenseSetup::access(true, $posting);
        abort_unless($this->mode === ($posting ? 'review' : 'form'), 403);
        if ($posting) {
            ExpenseSetup::check(($this->proof ? hash_file('sha256', $this->proof->getRealPath()) : null) === $this->preview['proof'], 'مدرک تغییر کرده است. دوباره بررسی کنید.');
        }
        $e = app(ExpenseBook::class)->save($this->form, $this->token, $this->version, $status, $this->digest, $this->proof);
        $this->show($e->id);
        $this->notice = match ($status) {
            'posted' => 'برگه قطعی و سند حسابداری ثبت شد.','pending' => 'برگه برای تأیید مالی ارسال شد.',default => 'پیش‌نویس ذخیره شد.'
        };
    }

    public function decide(string $action): void
    {
        app(ExpenseBook::class)->decide((int) $this->selected, $this->version, $action, $this->reason);
        $this->show($this->selected);
        $this->notice = 'وضعیت برگه به‌روز شد.';
    }

    public function configure(string $mode): void
    {
        ExpenseSetup::access(true);
        abort_unless(auth()->user()->can('accounting-settings.manage') && in_array($mode, ['fund', 'category'], true), 403);
        $this->switchTab($mode === 'fund' ? 'funds' : 'categories');
        $this->screen($mode);
    }

    public function createSetting(): void
    {
        $setup = app(ExpenseSetup::class);
        abort_unless(in_array($this->mode, ['fund', 'category'], true), 403);
        if ($this->mode === 'fund') {
            $setup->fund($this->form);
        } else {
            $setup->category($this->form);
        }
        $this->back();
        $this->notice = 'تعریف جدید ذخیره شد.';
    }

    public function toggle(int $id): void
    {
        app(ExpenseSetup::class)->toggle($id);
        $this->notice = 'وضعیت دسته تغییر کرد.';
    }

    public function closeFund(int $id): void
    {
        app(ExpenseSetup::class)->close($id);
        $this->notice = 'تنخواه بسته شد. گردش آن در دسترس است.';
    }

    public function allocate(): void
    {
        app(ExpenseSettlement::class)->attach((int) $this->selected, $this->source, (int) $this->payment);
        $this->payment = null;
        $this->notice = 'پرداخت به این برگه متصل شد.';
    }

    public function detach(int $id): void
    {
        app(ExpenseSettlement::class)->detach((int) $this->selected, $id);
        $this->notice = 'ارتباط با پرداخت برداشته شد. سند پرداخت تغییری نکرد.';
    }

    public function render(ExpenseBook $book, ExpenseSetup $setup, PartyLedgerReport $report, ExpenseSettlement $settlement)
    {
        ExpenseSetup::access();
        $u = auth()->user();
        $write = $u->can('accounting.manage') && $u->can('accounting-expenses.manage');
        $post = $write && $u->can('accounting-posting.manage');
        $manage = $write && $u->can('accounting-settings.manage');
        $cash = $post && $u->can('accounting-treasury.view') && $u->can('accounting-treasury.manage');
        $cheque = $post && $u->can('accounting-cheques.view') && $u->can('accounting-cheques.manage');
        $years = $report->years();
        $yearInfo = $years->firstWhere('id', $this->year);
        $funds = $setup->funds();
        $categories = $setup->categories();
        $item = $this->selected ? $book->find($this->selected) : null;
        $data = [];
        if ($this->mode === 'list') {
            $all = DB::query()->fromSub($book->query(), 'docs')->where('year_id', $this->year)->where('kind', 'expense');
            $stats = (clone $all)->selectRaw("SUM(CASE WHEN status='posted' THEN amount ELSE 0 END) AS cost,SUM(remaining) AS unpaid,COUNT(CASE WHEN status='pending' THEN 1 END) AS pending")->first();
            $rows = null;
            if ($this->movement || in_array($this->tab, ['expenses', 'pending'], true)) {
                $query = $this->movement ? DB::query()->fromSub($book->query(), 'docs')->where('fund_id', $this->movement) : $all;
                $term = mb_substr(trim(str_replace(['%', '_'], '', $this->q)), 0, 80);
                $digits = WorkspaceAccess::digits($term);
                $rows = $query->when($this->tab === 'pending', fn ($q) => $q->where('status', 'pending'))
                    ->when($this->status === 'unpaid', fn ($q) => $q->where('remaining', '>', 0))
                    ->when(isset(ExpenseBook::STATES[$this->status]), fn ($q) => $q->where('status', $this->status))
                    ->when(isset(ExpenseBook::METHODS[$this->method]), fn ($q) => $q->where('method', $this->method))
                    ->when($term !== '', fn ($q) => $q->where(function ($q) use ($term, $digits) {
                        foreach (['title', 'category_name', 'party_name', 'author', 'reference', 'tracking'] as $field) {
                            $q->orWhere($field, 'like', "%$term%");
                        }
                        if (preg_match('/^(?:EX-)?(\d{1,15})$/iD', $digits, $match)) {
                            $q->orWhere('id', (int) $match[1])->orWhere('reference', $digits)->orWhere('tracking', $digits);
                        }
                    }))->orderByDesc('date')->orderByDesc('id')->paginate(20);
            }
            $liquidity = [];
            if ($yearInfo && $u->can('accounting-treasury.view')) {
                $treasury = app(Treasury::class);
                $balances = $treasury->balances($yearInfo->id)->groupBy('code');
                foreach ($treasury->codes() as $key => $code) {
                    $liquidity[$key] = $balances->get($code, collect())->sum('balance');
                }
            }
            $issued = $u->can('accounting-cheques.view') ? DB::table('accounting_cheques')->where(['book_id' => 1, 'kind' => 'out', 'state' => 'issued', 'purpose' => 'trade'])->sum('amount') : null;
            $data = compact('stats', 'rows', 'liquidity', 'issued');
        } elseif ($this->mode === 'detail') {
            $history = $book->history($item->id);
            $links = DB::table('accounting_expense_links')->where('expense_id', $item->id)->whereNull('released_at')->get();
            $payments = $item->remaining > 0 && ($this->source === 'voucher' ? $cash : $cheque) ? $settlement->options($item, $this->source) : collect();
            $data = compact('history', 'links', 'payments');
        } else {
            ExpenseSetup::access(true, $this->mode === 'review');
            if (in_array($this->mode, ['fund', 'category'], true)) {
                abort_unless($manage, 403);
            }
            $id = (int) ($this->mode === 'fund' ? ($this->form['person'] ?? 0) : ($this->form['party'] ?? 0));
            $party = $id ? $setup->people('', $id)->first() : null;
            $people = $party ? collect() : $setup->people($this->search);
            $dims = ChartRules::dimensions();
            $centers = $dims->where('type', 'center');
            $details = $dims->where('type', 'detail')->filter(fn ($d) => in_array($this->form['method'] ?? 'cash', $d['groups'], true));
            $accounts = DB::table('accounting_accounts')->where(['book_id' => 1, 'kind' => 'expense', 'level' => 3, 'active' => true])->orderBy('code')->get();
            $data = compact('people', 'party', 'centers', 'details', 'accounts');
        }

        return view('accounting::expenses', compact('write', 'post', 'manage', 'cash', 'cheque', 'years', 'yearInfo', 'funds', 'categories', 'item') + $data)->layoutData(['title' => 'هزینه‌ها و تنخواه']);
    }
}

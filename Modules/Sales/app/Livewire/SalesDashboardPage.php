<?php

namespace Modules\Sales\Livewire;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Modules\Core\Livewire\WorkspacePage;
use Modules\Core\Support\SalesReportAccess;
use Modules\Inventory\Actions\LowStockReport;
use Modules\Sales\Actions\SalesDashboardReport;
use Modules\Sales\Actions\SalesDashboardTable;
use Modules\Sales\Livewire\Concerns\ReportCalendar;
use Morilog\Jalali\Jalalian;

class SalesDashboardPage extends WorkspacePage
{
    use ReportCalendar;

    protected string $module = 'Sales';

    protected string $permission = 'sales.view';

    public string $stockThreshold = '5';

    public string $from = '';

    public string $to = '';

    public string $team = '';

    public string $seller = '';

    public string $channel = 'all';

    public string $warehouse = '';

    public string $view = 'overview';

    public string $query = '';

    public string $sort = 'sales';

    public string $direction = 'desc';

    public string $category = '';

    public string $product = '';

    public string $paymentTab = 'receipts';

    public string $method = 'all';

    public string $unit = '';

    public string $chartMode = 'sellers';

    public string $metric = 'sales';

    public bool $compare = true;

    #[Locked]
    public array $applied = [];

    #[Locked]
    public string $period = 'today';

    #[Locked]
    public string $detailKind = '';

    #[Locked]
    public string $detailId = '';

    #[Locked]
    public ?int $invoiceId = null;

    public function mount(): void
    {
        parent::mount();
        $this->quickPeriod('today');
    }

    private function input(): array
    {
        return ['from' => $this->from, 'to' => $this->to, 'seller' => $this->seller, 'team' => $this->team, 'channel' => $this->channel, 'warehouse' => $this->warehouse];
    }

    public function state(): array
    {
        return app(SalesDashboardTable::class)->state(['view' => $this->view, 'query' => $this->query, 'sort' => $this->sort, 'direction' => $this->direction, 'category' => $this->category, 'product' => $this->product, 'paymentTab' => $this->paymentTab, 'method' => $this->method, 'unit' => $this->unit]);
    }

    public function quickPeriod(string $period): void
    {
        $this->guard();
        abort_unless(in_array($period, ['today', 'yesterday', 'week', 'month']), 422);
        $to = Jalalian::fromCarbon(now('Asia/Tehran'));
        $from = $to;
        if ($period === 'yesterday') {
            $from = $to = $to->subDays(1);
        }if ($period === 'week') {
            $from = $to->subDays(6);
        }if ($period === 'month') {
            $from = $to->getFirstDayOfMonth();
        }
        $this->from = $from->format('Y/m/d');
        $this->to = $to->format('Y/m/d');
        $this->applyFilters();
        $this->period = $period;
    }

    public function applyFilters(): void
    {
        $this->guard();
        $f = app(SalesDashboardReport::class)->filters($this->input());
        $this->applied = $f;
        $this->from = $f['from'];
        $this->to = $f['to'];
        $this->period = 'custom';
        $this->detailKind = '';
        $this->invoiceId = null;
        $this->resetPage();
        $this->resetValidation();
        $this->invoiceCalendarField = '';
        $this->dispatch('report-date-close');
    }

    public function updatedTeam(): void
    {
        $this->seller = '';
        $this->applyFilters();
    }

    public function updatedSeller(): void
    {
        $this->applyFilters();
    }

    public function updatedChannel(): void
    {
        $this->applyFilters();
    }

    public function updatedWarehouse(): void
    {
        $this->applyFilters();
    }

    public function updated($name): void
    {
        $this->guard();
        if (in_array($name, ['view', 'query', 'paymentTab', 'method', 'category', 'product', 'unit'])) {
            $this->resetPage();
        }
        if ($name === 'view' && $this->view === 'products' && $this->metric === 'invoiceCount') {
            $this->metric = 'sales';
        }
        $this->state();
    }

    public function selectTeam(string $id): void
    {
        $this->guard();
        $this->team = $id;
        $this->seller = '';
        $this->applyFilters();
    }

    public function resetFilters(): void
    {
        $this->guard();
        $this->team = $this->seller = $this->warehouse = $this->query = $this->category = $this->product = $this->unit = '';
        $this->channel = $this->method = 'all';
        $this->sort = 'sales';
        $this->direction = 'desc';
        $this->paymentTab = 'receipts';
        $this->compare = true;
        $this->stockThreshold = '5';
        $this->quickPeriod('today');
    }

    public function sortBy(string $key): void
    {
        $this->guard();
        abort_unless(in_array($key, ['name', 'sales', 'invoiceCount', 'received', 'outstanding']), 422);
        $this->direction = $this->sort === $key && $this->direction === 'desc' ? 'asc' : 'desc';
        $this->sort = $key;
        $this->resetPage();
    }

    public function drill(string $kind, string $id): void
    {
        $this->guard();
        $r = app(SalesDashboardReport::class)->handle($this->applied);
        $nodes = app(SalesDashboardTable::class)->nodes($r, $this->state());
        $node = collect($nodes)->first(fn ($n) => $n['id'] === $id && $n['kind'] === $kind);
        abort_unless($node, 404);
        if ($kind === 'category') {
            $this->category = $id;
            $this->product = '';
        } elseif ($kind === 'product') {
            $this->product = $id;
        } else {
            $this->openDetails('variant', $id);

            return;
        }$this->resetPage();
    }

    public function productBack(string $level): void
    {
        $this->guard();
        $this->product = '';
        if ($level === 'root') {
            $this->category = '';
        }$this->resetPage();
    }

    public function openDetails(string $kind, string $id = ''): void
    {
        $this->guard();
        abort_unless(in_array($kind, ['all', 'seller', 'bucket', 'method', 'returns', 'outstanding', 'customers', 'variant', 'help']), 422);
        $r = app(SalesDashboardReport::class)->handle($this->applied);
        $this->detailEvents($r, $kind, $id);
        $this->detailKind = $kind;
        $this->detailId = $id;
        $this->invoiceId = null;
        $this->resetPage('detailsPage');
        $this->dispatch('report-detail-open');
    }

    private function detailEvents(array $r, string $kind, string $id): array
    {
        if ($kind === 'help') {
            return [];
        }
        $allowedVariantSales = [];
        if ($kind === 'seller') {
            abort_unless(collect($r['sellers'])->contains('id', $id), 404);
        }
        if ($kind === 'bucket') {
            $parts = explode('|', $id);
            abort_unless(count($parts) <= 2 && collect($r['timeline'])->contains('id', $parts[0]) && collect($r['timeline'])->contains('id', $parts[count($parts) - 1]), 404);
        }
        if ($kind === 'method') {
            abort_unless(in_array($id, ['cash', 'card']), 404);
        }
        if ($kind === 'variant') {
            abort_unless(collect($r['products'])->contains('id', $id), 404);
            $allowedVariantSales = app(SalesDashboardReport::class)->query($r['filters'])->whereHas('items', fn ($i) => $i->where('product_id', (int) $id))->pluck('id')->all();
        }

        return array_values(array_filter($r['events'], fn ($e) => match ($kind) {
            'seller' => $e['seller'] === $id,'bucket' => str_contains($id, '|') ? ($e[str_contains(explode('|', $id)[0], ' ') ? 'bucketHour' : 'bucketDay'] >= explode('|', $id)[0] && $e[str_contains(explode('|', $id)[0], ' ') ? 'bucketHour' : 'bucketDay'] <= explode('|', $id)[1]) : ($e['bucketHour'] === $id || $e['bucketDay'] === $id),'method' => $e['type'] === 'sale' && $e['method'] === $id && $e['received'] > 0,'returns' => $e['type'] === 'return','outstanding' => $e['type'] === 'sale' && $e['balance'] > 0,'customers' => $e['type'] === 'sale','variant' => in_array($e['sale_id'], $allowedVariantSales),default => true
        }));
    }

    public function openInvoice(int $id): void
    {
        $this->openDetails('all');
        $this->showInvoice($id);
    }

    public function showInvoice(int $id): void
    {
        $this->guard();
        app(SalesDashboardReport::class)->invoice($id, $this->applied);
        $this->invoiceId = $id;
    }

    public function backToDetails(): void
    {
        $this->guard();
        $this->invoiceId = null;
        $this->dispatch('report-detail-back');
    }

    private function paginate(array $rows, string $name = 'page'): LengthAwarePaginator
    {
        $page = $this->getPage($name);

        return new LengthAwarePaginator(collect($rows)->forPage($page, 20)->values(), count($rows), 20, $page, ['pageName' => $name, 'path' => request()->url()]);
    }

    public function render()
    {
        $this->guard();
        $this->state();
        abort_unless(in_array($this->chartMode, ['sellers', 'trend']) && in_array($this->metric, ['sales', 'invoiceCount', 'quantity']), 422);
        $action = app(SalesDashboardReport::class);
        $r = null;
        $previous = null;
        try {
            $r = $action->handle($this->applied);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $key => $messages) {
                $this->addError($key, $messages[0]);
            }
        }
        if ($r && $this->compare) {
            [$start,$end] = $action->bounds($this->applied);
            $days = (int) round($start->copy()->timezone('Asia/Tehran')->diffInDays($end->copy()->timezone('Asia/Tehran')));
            $before = $start->copy()->timezone('Asia/Tehran')->subDays($days);
            $last = $start->copy()->timezone('Asia/Tehran')->subDay();
            $previousInput = $this->applied;
            $previousInput['from'] = Jalalian::fromCarbon($before)->format('Y/m/d');
            $previousInput['to'] = Jalalian::fromCarbon($last)->format('Y/m/d');
            $cutoff = $last->copy()->addDay()->startOfDay();
            if ($this->applied['to'] === Jalalian::fromCarbon(now('Asia/Tehran'))->format('Y/m/d')) {
                $now = now('Asia/Tehran');
                $cutoff = $last->copy()->setTime($now->hour, $now->minute, $now->second);
            }
            try {
                $previous = $action->handle($previousInput, $cutoff->utc());
            } catch (ValidationException) {
                $previous = null;
            }
        }
        $opts = $action->options();
        $stock = null;
        if (auth()->user()->can('inventory.view')) {
            $this->validate(['stockThreshold' => 'required|integer|between:0,1000000'], [], ['stockThreshold' => 'حد هشدار موجودی']);
            $stock = app(LowStockReport::class)->handle((int) $this->stockThreshold, (int) ($this->applied['warehouse'] ?? 0) ?: null, app(SalesReportAccess::class)->employeeIds() === null ? null : $opts['warehouses']->pluck('id')->all());
        }
        $tree = [];
        $teamStats = [];
        if ($r) {
            foreach ($opts['employees'] as $employee) {
                $unit = $employee->organization_unit_id ?: 0;
                $name = $opts['teams']->firstWhere('id', $unit)?->name ?? 'بدون واحد سازمانی';
                $stat = collect($r['sellers'])->firstWhere('employee_id', $employee->id);
                $tree[$unit] ??= ['name' => $name, 'members' => []];
                $manager = $opts['employees']->firstWhere('id', $employee->manager_id);
                $tree[$unit]['members'][] = ['name' => $employee->name, 'manager' => $manager ? 'زیرمجموعهٔ '.$manager->name : '', 'reportId' => $stat['id'] ?? null, 'sales' => $stat['sales'] ?? 0];
            }
            foreach ($opts['teams'] as $team) {
                $members = collect($r['sellers'])->where('team_id', $team->id);
                $ids = [];
                foreach ($members as $m) {
                    $ids += $m['customerIds'];
                }
                $teamStats[] = ['id' => $team->id, 'name' => $team->name, 'sales' => app(SalesDashboardTable::class)->totalMoney($members->all()), 'customers' => count($ids), 'count' => $members->sum('invoiceCount')];
            }
        }
        if ($r) {
            foreach ($r['sellers'] as $s) {
                if ($s['employee_id']) {
                    continue;
                }$tree['unassigned'] ??= ['name' => 'فروش‌های فاقد انتساب', 'members' => []];
                $tree['unassigned']['members'][] = ['name' => $s['name'], 'manager' => 'ثبت‌کننده: '.$s['issuer'], 'reportId' => $s['id'], 'sales' => $s['sales']];
            }
        }
        $table = app(SalesDashboardTable::class);
        $nodes = $r ? $table->nodes($r, $this->state()) : [];
        $rows = $r ? $table->rows($r, $this->state()) : [];
        $details = $r && $this->detailKind !== '' ? $this->detailEvents($r, $this->detailKind, $this->detailId) : [];

        return view('sales::livewire.sales-dashboard', ['report' => $r, 'invoiceCalendar' => $this->calendarData(), 'stock' => $stock, 'tree' => $tree, 'teamStats' => $teamStats, 'options' => $opts, 'nodes' => $nodes, 'rows' => $this->paginate($rows), 'detailRows' => $this->paginate($details, 'detailsPage'), 'invoice' => $this->invoiceId ? $action->invoice($this->invoiceId, $this->applied) : null, 'previous' => $previous])->layoutData(['title' => 'داشبورد فروش']);
    }
}

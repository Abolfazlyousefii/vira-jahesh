<?php

namespace Modules\Inventory\Livewire;

use Carbon\Carbon;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Modules\Core\Livewire\WorkspacePage;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Inventory\Actions\CreateWarehouse;
use Modules\Inventory\Actions\WarehouseDocumentDirectory;
use Modules\Inventory\Models\Warehouse;
use Morilog\Jalali\Jalalian;

class WarehouseWorkspacePage extends WorkspacePage
{
    protected string $module = 'Inventory';

    protected string $permission = 'inventory.view';

    #[Locked]
    public bool $archive = false;

    public string $mode = 'warehouses';

    #[Url]
    public string $kind = '';

    #[Url]
    public string $warehouse = '';

    #[Url]
    public string $status = '';

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    public string $dateFrom = '';

    public string $dateTo = '';

    public string $sort = 'new';

    #[Locked]
    public int $limit = 20;

    public array $newWarehouse = ['name' => '', 'location' => '', 'custodian' => ''];

    public function mount(bool $archive = false): void
    {
        parent::mount();
        $this->archive = $archive;
        app(WarehouseDocumentDirectory::class)->query($this->filters());
        foreach (['from' => 'dateFrom', 'to' => 'dateTo'] as $key => $field) {
            if ($this->$key && preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->$key)) {
                $this->$field = Jalalian::fromCarbon(Carbon::parse($this->$key, 'Asia/Tehran'))->format('Y/m/d');
            }
        }
    }

    public function filters(): array
    {
        return ['search' => mb_substr($this->search, 0, 160), 'kind' => $this->kind, 'warehouse' => $this->warehouse, 'status' => $this->status, 'from' => $this->from, 'to' => $this->to];
    }

    public function applyFilters(): void
    {
        $this->guard();
        foreach (['dateFrom' => 'from', 'dateTo' => 'to'] as $field => $target) {
            try {
                $value = WorkspaceAccess::digits($this->$field);
                $date = $value === '' ? null : Jalalian::fromFormat('Y/m/d', $value);
                if ($date && $date->format('Y/m/d') !== $value) {
                    throw new \RuntimeException;
                }
                $this->$target = $date?->toCarbon()->format('Y-m-d') ?? '';
            } catch (\Throwable) {
                throw ValidationException::withMessages([$field => 'تاریخ شمسی معتبر را با الگوی ۱۴۰۵/۰۹/۲۱ وارد کنید.']);
            }
        }
        app(WarehouseDocumentDirectory::class)->query($this->filters());
        $this->limit = 20;
        $this->dispatch('warehouse-close');
    }

    public function clearFilters(): void
    {
        $this->guard();
        $this->reset('kind', 'warehouse', 'status', 'from', 'to', 'dateFrom', 'dateTo', 'search', 'limit');
        $this->resetValidation();
        $this->dispatch('warehouse-close');
    }

    public function saveWarehouse(): void
    {
        $this->guard('inventory.manage');
        app(CreateWarehouse::class)->handle($this->newWarehouse);
        $this->newWarehouse = ['name' => '', 'location' => '', 'custodian' => ''];
        $this->notice = 'انبار جدید ساخته شد؛ موجودی اولیه آن صفر است.';
        $this->dispatch('warehouse-close');
    }

    public function more(): void
    {
        $this->guard();
        $this->limit += 20;
    }

    public function updatedSearch(): void
    {
        $this->limit = 20;
    }

    public function render()
    {
        $this->guard();
        $directory = app(WarehouseDocumentDirectory::class);
        $all = $directory->query([]);
        $warehouses = Warehouse::orderBy('name')->get();
        $counts = (clone $all)->selectRaw('warehouse_id as wid, COUNT(*) as n')->groupBy('warehouse_id')->pluck('n', 'wid')->all();
        foreach ((clone $all)->whereNotNull('target_warehouse_id')->selectRaw('target_warehouse_id as wid, COUNT(*) as n')->groupBy('target_warehouse_id')->pluck('n', 'wid') as $id => $n) {
            $counts[$id] = ($counts[$id] ?? 0) + $n;
        }
        $query = $directory->query($this->filters())->orderBy('created_at', $this->sort === 'old' ? 'asc' : 'desc')->orderBy('source')->orderBy('id', $this->sort === 'old' ? 'asc' : 'desc');

        return view('inventory::livewire.warehouse-workspace', [
            'warehouses' => $warehouses, 'warehouseCounts' => $counts,
            'visibleWarehouses' => $warehouses->filter(fn ($w) => str_contains(mb_strtolower($w->name.' '.$w->location), mb_strtolower($this->search))),
            'types' => WarehouseDocumentDirectory::TYPES,
            'typeCounts' => (clone $all)->selectRaw('kind, COUNT(*) as n')->groupBy('kind')->pluck('n', 'kind'),
            'total' => (clone $all)->count(), 'draftCount' => (clone $all)->where('status', 'draft')->count(),
            'documents' => $this->archive ? (clone $query)->limit($this->limit)->get() : collect(), 'count' => $this->archive ? (clone $query)->count() : 0,
        ])->layoutData(['title' => $this->archive ? 'آرشیو حواله‌ها' : 'انبارها و حواله‌ها']);
    }
}

<?php

namespace Modules\Inventory\Livewire;

use Carbon\Carbon;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Modules\Core\Livewire\WorkspacePage;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Inventory\Actions\SupplierDirectory;
use Modules\Inventory\Actions\WarehouseDocumentDirectory;
use Modules\Inventory\Models\Warehouse;
use Modules\Inventory\Models\WarehouseTransferShortcut;
use Morilog\Jalali\Jalalian;

class WarehouseWorkspacePage extends WorkspacePage
{
    protected string $module = 'Inventory';

    protected string $permission = 'inventory.view';

    #[Locked]
    public bool $purchases = false;

    #[Locked]
    public string $documentKind = '';

    #[Url]
    public string $search = '';

    #[Url]
    public string $kind = '';

    #[Url]
    public string $warehouse = '';

    #[Url]
    public string $supplier = '';

    #[Url]
    public string $status = '';

    #[Url]
    public string $actor = '';

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    #[Url]
    public string $sort = 'new';

    public string $dateFrom = '';

    public string $dateTo = '';

    #[Locked]
    public int $limit = 20;

    #[Locked]
    public array $detail = [];

    public function mount(bool $purchases = false, string $documentKind = ''): void
    {
        parent::mount();
        abort_unless($documentKind === '' || isset(WarehouseDocumentDirectory::ARCHIVE_TYPES[$documentKind]), 404);
        $this->purchases = $purchases || $documentKind === 'purchase';
        $this->documentKind = $this->purchases ? 'purchase' : $documentKind;
        $this->limit = min(500, max(20, request()->integer('loaded', 20)));
        app(WarehouseDocumentDirectory::class)->query($this->filters());
        foreach (['from' => 'dateFrom', 'to' => 'dateTo'] as $key => $field) {
            if ($this->$key !== '') {
                $this->$field = Jalalian::fromCarbon(Carbon::parse($this->$key, 'Asia/Tehran'))->format('Y/m/d');
            }
        }
    }

    public function filters(): array
    {
        return array_filter([
            'search' => mb_substr($this->search, 0, 160), 'kind' => $this->documentKind ?: $this->kind,
            'warehouse' => $this->warehouse, 'supplier' => $this->supplier, 'status' => $this->status,
            'actor' => $this->actor, 'from' => $this->from, 'to' => $this->to, 'sort' => $this->sort,
        ], fn ($value) => $value !== '');
    }

    public function applyFilters(): void
    {
        $this->guard();
        $dates = [];
        foreach (['dateFrom' => 'from', 'dateTo' => 'to'] as $field => $target) {
            try {
                $value = WorkspaceAccess::digits($this->$field);
                $date = $value === '' ? null : Jalalian::fromFormat('Y/m/d', $value);
                if ($date && $date->format('Y/m/d') !== $value) {
                    throw new \RuntimeException;
                }
                $dates[$target] = $date?->toCarbon()->format('Y-m-d') ?? '';
            } catch (\Throwable) {
                throw ValidationException::withMessages([$field => 'تاریخ شمسی معتبر را با الگوی ۱۴۰۵/۰۹/۲۱ وارد کنید.']);
            }
        }
        app(WarehouseDocumentDirectory::class)->query([...$this->filters(), ...$dates]);
        $this->from = $dates['from'];
        $this->to = $dates['to'];
        $this->limit = 20;
        $this->resetValidation();
        $this->dispatch('warehouse-close');
    }

    public function clearFilters(): void
    {
        $this->guard();
        $this->reset('kind', 'warehouse', 'supplier', 'status', 'actor', 'from', 'to', 'dateFrom', 'dateTo', 'search', 'sort', 'limit');
        $this->resetValidation();
        $this->dispatch('warehouse-close');
    }

    public function clearAdvancedFilters(): void
    {
        $this->guard();
        $this->reset('supplier', 'actor', 'from', 'to', 'dateFrom', 'dateTo', 'limit');
        $this->resetValidation();
        $this->dispatch('warehouse-close');
    }

    public function more(string $filterKey): void
    {
        $this->guard();
        if (hash_equals($this->filterKey(), $filterKey)) {
            $this->limit += 20;
        }
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['kind', 'warehouse', 'supplier', 'status', 'actor', 'search', 'sort'], true)) {
            $this->limit = 20;
        }
    }

    public function updatedSearch(): void
    {
        $this->limit = 20;
    }

    public function preview(string $source, int $id): void
    {
        $this->guard();
        $detail = app(WarehouseDocumentDirectory::class)->find($source, $id);
        abort_if($this->documentKind !== '' && $detail['kind'] !== $this->documentKind, 404);
        $this->detail = [
            ...array_intersect_key($detail, array_flip(['source', 'id', 'number', 'type_label', 'kind', 'status', 'warehouse_name', 'target_warehouse_name', 'supplier_name', 'actor', 'posted_actor', 'posted_at', 'created_at', 'reason', 'reference', 'lines', 'purchase_amounts', 'can_edit'])),
        ];
        $this->dispatch('warehouse-preview');
    }

    public function render()
    {
        $this->guard();
        $directory = app(WarehouseDocumentDirectory::class);
        $filters = $this->filters();
        $direction = $this->sort === 'old' ? 'asc' : 'desc';
        $query = $directory->query($filters)->orderBy('created_at', $direction)->orderBy('source')->orderBy('id', $direction);
        $scope = $this->documentKind === '' ? [] : ['kind' => $this->documentKind];
        $facets = $directory->query(array_diff_key($filters, ['status' => true]))->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status');
        $heading = match (true) {
            $this->purchases => 'رسیدهای خرید',
            $this->documentKind !== '' => 'آرشیو '.WarehouseDocumentDirectory::ARCHIVE_TYPES[$this->documentKind],
            default => 'حواله‌های انبار',
        };

        return view('inventory::livewire.warehouse-workspace', [
            'heading' => $heading,
            'warehouses' => Warehouse::orderBy('name')->get(),
            'suppliers' => $this->documentKind === '' || $this->purchases ? app(SupplierDirectory::class)->visible()->orderBy('name')->get(['id', 'name']) : collect(),
            'actors' => $directory->query($scope)->whereNotNull('actor')->select('user_id', 'actor')->distinct()->orderBy('actor')->get(),
            'types' => WarehouseDocumentDirectory::TYPES,
            'shortcuts' => $this->documentKind === '' && auth()->user()->can('inventory.manage') ? WarehouseTransferShortcut::with(['warehouse', 'target'])->orderBy('name')->get() : collect(),
            'documents' => (clone $query)->limit($this->limit)->get(),
            'count' => (clone $query)->reorder()->count(),
            'facets' => $facets, 'filterKey' => $this->filterKey(),
        ])->layoutData(['title' => $heading]);
    }

    private function filterKey(): string
    {
        return hash('sha256', json_encode($this->filters(), JSON_THROW_ON_ERROR));
    }
}

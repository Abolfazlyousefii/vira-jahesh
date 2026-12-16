<?php

namespace Modules\Catalog\Livewire;

use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Reactive;
use Livewire\WithoutUrlPagination;
use Livewire\WithPagination;
use Modules\Catalog\Actions\CatalogProductQuery;
use Modules\Catalog\Models\Product;
use Modules\Catalog\Support\CatalogFeatures;
use Modules\Core\Livewire\WorkspacePage;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Inventory\Actions\ProductStockSnapshot;

class ProductQuickView extends WorkspacePage
{
    use WithoutUrlPagination;
    use WithPagination;

    protected string $module = 'Catalog';

    protected string $permission = 'catalog.view';

    #[Locked]
    public ?int $selectedId = null;

    #[Reactive]
    public string $warehouse = '';

    #[Reactive]
    public array $context = [];

    #[Reactive]
    public array $filters = [];

    #[Locked]
    public bool $wholeFamily = false;

    #[Locked]
    public bool $exactSku = false;

    #[Locked]
    public int $variantLimit = 20;

    public string $tab = 'variants';

    public string $scopeWarehouse = '';

    #[On('catalog-detail')]
    public function show(int $id, string $tab = 'overview', bool $exact = false): void
    {
        $this->guard();
        $this->selectedId = Product::findOrFail($id)->id;
        $this->search = '';
        $this->exactSku = $exact;
        $this->wholeFamily = $exact;
        $this->variantLimit = 20;
        $this->scopeWarehouse = $this->warehouse;
        $this->resetPage('productHistoryPage');
        $this->changeTab($tab === 'overview' ? (app(CatalogProductQuery::class)->stockEnabled() ? 'stock' : 'variants') : $tab);
        $this->dispatch('catalog-quick-open');
    }

    public function changeTab(string $tab): void
    {
        $this->guard();
        abort_unless(in_array($tab, ['stock', 'variants', 'history', 'spec'], true), 422);
        if (in_array($tab, ['stock', 'history'], true)) {
            WorkspaceAccess::check('Inventory', 'inventory.view');
        }
        $this->tab = $tab;
        if ($tab === 'variants') {
            $this->exactSku = false;
        }
    }

    public function moreVariants(): void
    {
        $this->guard();
        abort_unless($this->selectedId, 404);
        $this->variantLimit = min(1000, $this->variantLimit + 20);
    }

    public function updatedSearch(): void
    {
        $this->variantLimit = 20;
    }

    public function updatedWarehouse(): void
    {
        $this->scopeWarehouse = $this->warehouse;
        $this->resetPage('productHistoryPage');
    }

    public function chooseWarehouse(int $id = 0): void
    {
        $this->guard();
        WorkspaceAccess::check('Inventory', 'inventory.view');
        abort_unless($id === 0 || app(ProductStockSnapshot::class)->warehouses()->contains('id', $id), 404);
        $this->scopeWarehouse = $id ? (string) $id : '';
        $this->resetPage('productHistoryPage');
    }

    public function focusVariant(int $id): void
    {
        $this->guard();
        $product = Product::findOrFail($this->selectedId);
        $query = Product::query()->whereKey($id);
        $product->group_id ? $query->where('group_id', $product->group_id) : $query->whereKey($product->id);
        $this->selectedId = $query->firstOrFail()->id;
        $this->exactSku = true;
        $this->resetPage('productHistoryPage');
        $this->changeTab(app(CatalogProductQuery::class)->stockEnabled() ? 'stock' : 'spec');
    }

    public function showFamily(): void
    {
        $this->guard();
        $this->exactSku = false;
        $this->wholeFamily = true;
        $this->search = '';
        $this->resetPage('productHistoryPage');
    }

    private function totals($members, array $stocks): array
    {
        return $members->groupBy(fn ($p) => $p->unit ?: 'عدد')->map(fn ($unitMembers) => [
            'physical' => (int) $unitMembers->sum(fn ($p) => $stocks[$p->id]['physical'] ?? 0),
            'blocked' => (int) $unitMembers->sum(fn ($p) => $stocks[$p->id]['blocked'] ?? 0),
            'free' => (int) $unitMembers->sum(fn ($p) => $stocks[$p->id]['free'] ?? 0),
        ])->all();
    }

    public function close(): void
    {
        $this->guard();
        $this->selectedId = null;
        $this->resetPage('productHistoryPage');
    }

    public function render()
    {
        $this->guard();
        $product = $this->selectedId ? Product::with('media', 'group.media')->findOrFail($this->selectedId) : null;
        $all = $product ? Product::when($product->group_id, fn ($q) => $q->where('group_id', $product->group_id), fn ($q) => $q->whereKey($product->id))->orderBy('id')->get() : collect();
        $canStock = app(CatalogProductQuery::class)->stockEnabled();
        if (! $canStock) {
            $this->tab = $this->tab === 'spec' ? 'spec' : 'variants';
            $this->scopeWarehouse = '';
        }
        abort_unless(in_array($this->tab, ['stock', 'variants', 'history', 'spec'], true), 422);
        $this->validate(['scopeWarehouse' => 'nullable|integer|min:1|exists:warehouses,id'], [], ['scopeWarehouse' => 'انبار']);
        $familyCount = $all->count();
        if ($product?->group_id && ! $this->wholeFamily && $this->filters) {
            $matchingIds = app(CatalogProductQuery::class)->skus($this->filters)
                ->where('products.group_id', $product->group_id)->reorder()->pluck('products.id');
            $all = $all->whereIn('id', $matchingIds);
        }
        $scope = $this->exactSku ? $all->where('id', $this->selectedId) : $all;
        $warehouseId = $this->scopeWarehouse !== '' ? (int) $this->scopeWarehouse : null;
        $stocks = $product && $canStock ? app(ProductStockSnapshot::class)->for($all->pluck('id')->all(), $warehouseId) : [];
        $term = CatalogProductQuery::normalize($this->search);
        $aliases = CatalogFeatures::enabled('compatibility');
        $members = $all->filter(function ($p) use ($term, $aliases) {
            $haystack = CatalogProductQuery::normalize(implode(' ', [$p->name, $p->sku, $aliases ? $p->aliases : null, $p->mpn, $p->barcode, $p->gtin, ...array_values($p->options ?? []), $p->color, $p->size]));

            return collect(preg_split('/\s+/u', $term, -1, PREG_SPLIT_NO_EMPTY))->every(fn ($word) => mb_stripos($haystack, $word) !== false);
        });
        $memberCount = $all->count();
        $visibleMembers = $members->take($this->variantLimit);
        $stockTotals = $product && $canStock ? $this->totals($scope, $stocks) : [];
        $warehouseRows = $product && $canStock && $this->tab === 'stock'
            ? app(ProductStockSnapshot::class)->breakdown($scope->pluck('id')->all())->map(fn ($row) => ['warehouse' => $row['warehouse'], 'totals' => $this->totals($scope, $row['stocks'])]) : collect();
        $warehouses = $product && $canStock ? app(ProductStockSnapshot::class)->warehouses() : collect();
        $scopeLabel = $warehouseId ? $warehouses->firstWhere('id', $warehouseId)?->name : 'همهٔ انبارها';
        $ledger = $product && $canStock && $this->tab === 'history'
            ? app(ProductStockSnapshot::class)->ledger($scope->pluck('id')->all(), $warehouseId)->with('product')->paginate(15, ['*'], 'productHistoryPage') : null;

        return view('catalog::livewire.product-quick-view', compact('product', 'members', 'visibleMembers', 'memberCount', 'familyCount', 'scope', 'canStock', 'stocks', 'stockTotals', 'warehouseRows', 'warehouses', 'scopeLabel', 'ledger'));
    }
}

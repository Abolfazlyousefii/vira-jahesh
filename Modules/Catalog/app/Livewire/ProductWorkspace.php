<?php

namespace Modules\Catalog\Livewire;

use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Modules\Catalog\Actions\CatalogProductQuery;
use Modules\Core\Support\WorkspaceAccess;

trait ProductWorkspace
{
    #[Locked]
    public int $loadedVersion = 0;

    #[Url]
    public string $mode = 'products';

    #[Url]
    public string $warehouse = '';

    #[Url]
    public string $brand = '';

    #[Url]
    public string $stock = '';

    #[Url]
    public string $minPrice = '';

    #[Url]
    public string $maxPrice = '';

    #[Url]
    public string $lifecycle = 'active';

    #[Url]
    public string $saleFilter = '';

    #[Url]
    public string $imageFilter = '';

    public array $selectedRows = [];

    public bool $allMatching = false;

    #[Locked]
    public ?string $nextCursor = null;

    #[Locked]
    public int $loadedRows = 0;

    public array $selectedVariants = [];

    public string $variantSearch = '';

    public bool $onlyUnpriced = false;

    public string $bulkPrice = '';

    public string $bulkMinimum = '';

    public string $bulkActive = '';

    public function variantMatches(int $index): bool
    {
        $v = $this->variants[$index] ?? [];
        if ($this->onlyUnpriced && trim((string) ($v['price_toman'] ?? '')) !== '') {
            return false;
        }
        $term = trim(CatalogProductQuery::normalize($this->variantSearch));
        $text = CatalogProductQuery::normalize(implode(' ', [$v['sku'] ?? '', $v['barcode'] ?? '', $v['mpn'] ?? '', $v['aliases'] ?? '', ...array_values($v['options'] ?? [])]));

        foreach (preg_split('/\s+/u', $term, -1, PREG_SPLIT_NO_EMPTY) as $word) {
            if (mb_stripos($text, $word) === false) {
                return false;
            }
        }

        return true;
    }

    public function updatedOnlyUnpriced(): void
    {
        $this->variantPage = 1;
    }

    public function applyMatchingPrices(): void
    {
        $this->guard('catalog.manage');
        abort_unless($this->showForm && $this->kind === 'variants' && ! $this->matrixAxes, 422);
        $this->bulkPrice = WorkspaceAccess::digits($this->bulkPrice);
        $this->validate(['bulkPrice' => 'required|integer|between:0,1000000000000'], [], ['bulkPrice' => 'قیمت گروهی']);
        $count = 0;
        foreach (array_keys($this->variants) as $index) {
            if ($this->variantMatches($index)) {
                $this->variants[$index]['price_toman'] = $this->bulkPrice;
                $count++;
            }
        }
        $this->reset('onlyUnpriced', 'bulkPrice');
        $this->notice = $count ? 'قیمت '.$count.' قلم تغییر کرد. برای ثبت نهایی، کالا را ذخیره کنید.' : 'قلمی با این شرایط پیدا نشد.';
    }

    public function selectMatchingVariants(): void
    {
        $this->guard('catalog.manage');
        $this->selectedVariants = array_values(array_unique([...$this->selectedVariants, ...array_filter(array_keys($this->variants), fn ($i) => $this->variantMatches($i))]));
    }

    public function clearWorkspaceFilters(): void
    {
        $this->clearFilters();
        $this->reset('warehouse', 'brand', 'stock', 'minPrice', 'maxPrice', 'lifecycle', 'saleFilter', 'imageFilter', 'selectedRows', 'allMatching');
        $this->dispatch('catalog-search-reset');
    }

    public function filters(): array
    {
        return ['search' => $this->search, 'category' => $this->categoryFilter, 'brand' => $this->brand, 'kind' => $this->kindFilter,
            'sort' => $this->sortBy, 'mode' => $this->mode, 'warehouse' => $this->warehouse, 'stock' => $this->stock,
            'min' => $this->minPrice, 'max' => $this->maxPrice, 'lifecycle' => $this->lifecycle,
            'sale' => $this->saleFilter, 'image' => $this->imageFilter, 'price' => $this->statusFilter === 'without_price' ? 'without' : ''];
    }

    public function contextQuery(): array
    {
        return array_filter(['search' => $this->search, 'categoryFilter' => $this->categoryFilter, 'statusFilter' => $this->statusFilter, 'kindFilter' => $this->kindFilter, 'sortBy' => $this->sortBy, 'mode' => $this->mode, 'warehouse' => $this->warehouse, 'brand' => $this->brand, 'stock' => $this->stock, 'minPrice' => $this->minPrice, 'maxPrice' => $this->maxPrice, 'lifecycle' => $this->lifecycle, 'saleFilter' => $this->saleFilter, 'imageFilter' => $this->imageFilter], fn ($v) => $v !== '');
    }

    public function listUrl(): string
    {
        return route('panel.catalog', $this->contextQuery());
    }

    public function updated($name): void
    {
        if (in_array($name, ['search', 'categoryFilter', 'statusFilter', 'kindFilter', 'sortBy', 'mode', 'warehouse', 'brand', 'stock', 'minPrice', 'maxPrice', 'lifecycle', 'saleFilter', 'imageFilter'])) {
            $this->selectedRows = [];
            $this->allMatching = false;
            $this->nextCursor = null;
            $this->loadedRows = 0;
            $this->dispatch('catalog-filter-reset');
        }
    }

    private function listData(?string $cursor = null): array
    {
        $action = app(CatalogProductQuery::class);
        $query = $action->rows($this->filters());
        $page = $query->cursorPaginate(25, ['*'], 'cursor', $cursor);
        $this->nextCursor = $page->nextCursor()?->encode();
        if (! $cursor) {
            $this->loadedRows = $page->count();
        }
        $products = $page->getCollection();
        $summaries = $action->summary($this->filters(), $products->all());
        $total = (clone $query)->reorder()->count();
        $skuCount = $action->skus($this->filters())->reorder()->count();
        $productCount = $this->mode === 'products' ? $total : $action->rows([...$this->filters(), 'mode' => 'products'])->reorder()->count();

        return compact('products', 'summaries', 'total', 'skuCount', 'productCount') + ['filters' => $this->filters(), 'context' => $this->contextQuery(), 'mode' => $this->mode, 'hasMore' => $page->hasMorePages(), 'canStock' => $action->stockEnabled(), 'rowOffset' => $cursor ? $this->loadedRows : 0];
    }

    public function applyVariantBulk(): void
    {
        $this->guard('catalog.manage');
        $this->bulkPrice = WorkspaceAccess::digits($this->bulkPrice);
        $this->bulkMinimum = WorkspaceAccess::digits($this->bulkMinimum);
        $this->validate(['selectedVariants' => 'required|array|min:1|max:1000', 'selectedVariants.*' => 'integer|min:0', 'bulkPrice' => 'nullable|integer|between:0,1000000000000', 'bulkMinimum' => 'nullable|integer|between:0,1000000', 'bulkActive' => 'nullable|in:yes,no']);
        foreach (array_unique($this->selectedVariants) as $index) {
            abort_unless(isset($this->variants[$index]), 422);
            if ($this->bulkPrice !== '') {
                $this->variants[$index]['price_toman'] = $this->bulkPrice;
            }
            if ($this->bulkMinimum !== '') {
                $this->variants[$index]['minimum_stock'] = (int) $this->bulkMinimum;
            }
            if ($this->bulkActive !== '') {
                $this->variants[$index]['is_active'] = $this->bulkActive === 'yes';
            }
        }
        $this->notice = 'پیش‌نمایش تغییرات اعمال شد؛ برای ثبت نهایی محصول را ذخیره کنید.';
    }

    public function saveDraft(): void
    {
        $this->guard('catalog.manage');
        abort_if($this->editingId && $this->form['lifecycle'] !== 'draft', 422);
        $this->form['lifecycle'] = 'draft';
        $this->draftSave = true;
        try {
            $this->save();
        } finally {
            $this->draftSave = false;
        }
    }

    public function duplicate(int $id): void
    {
        $this->edit($id);
        $this->editingId = null;
        $this->groupId = null;
        $this->loadedVersion = 0;
        $this->form['sku'] = '';
        $this->form['barcode'] = '';
        $this->form['gtin'] = '';
        $this->form['mpn'] = '';
        $this->form['version'] = 0;
        $this->form['lifecycle'] = 'draft';
        $this->form['name'] .= ' — نسخه جدید';
        foreach ($this->variants as &$variant) {
            $variant['id'] = null;
            $variant['sku'] = '';
            $variant['barcode'] = '';
            $variant['gtin'] = '';
            $variant['mpn'] = '';
        }
        unset($variant);
    }
}

<?php

namespace Modules\Catalog\Livewire;

use Livewire\Attributes\Locked;
use Livewire\Attributes\Renderless;
use Livewire\Attributes\Url;
use Livewire\WithFileUploads;
use Modules\Catalog\Actions\CatalogOutput;
use Modules\Catalog\Actions\CatalogProductQuery;
use Modules\Catalog\Actions\CatalogWorkspaceDirectory;
use Modules\Catalog\Actions\SaveCatalogProduct;
use Modules\Catalog\Models\Product;
use Modules\Catalog\Models\ProductGroup;
use Modules\Catalog\Support\CatalogFeatures;
use Modules\Core\Livewire\WorkspacePage;
use Modules\Inventory\Actions\ProductStockSnapshot;

class ProductsPage extends WorkspacePage
{
    use ProductDefinitions, ProductWorkspace, WithFileUploads;

    #[Url]
    public string $search = '';

    #[Locked]
    public bool $draftSave = false;

    protected string $module = 'Catalog';

    protected string $permission = 'catalog.view';

    #[Locked]
    public ?int $editingId = null;

    #[Locked]
    public ?int $groupId = null;

    #[Locked]
    public string $kind = 'simple';

    public bool $showForm = false;

    #[Locked]
    public bool $fullPageEditor = false;

    #[Locked]
    public ?int $selectedId = null;

    public $productImage;

    public array $variants = [];

    public array $variantFeatures = [];

    public array $form = [
        'name' => '', 'sku' => '', 'barcode' => '', 'category' => '',
        'unit' => 'عدد', 'brand' => '', 'price_toman' => '',
        'specs' => [], 'aliases' => '', 'description' => '', 'is_active' => true,
        'mpn' => '', 'gtin' => '', 'minimum_stock' => 0, 'lifecycle' => 'active', 'sale_enabled' => true, 'version' => 0,
    ];

    #[Url]
    public string $categoryFilter = '';

    #[Url]
    public string $statusFilter = '';

    #[Url]
    public string $kindFilter = '';

    #[Url]
    public string $sortBy = 'newest';

    #[Locked]
    public string $displayMode = 'table';

    public int $visibleCount = 25;

    public function mount(?int $product = null): void
    {
        parent::mount();
        $this->fullPageEditor = request()->routeIs('panel.catalog.create', 'panel.catalog.edit', 'panel.catalog.copy');

        if ($product && request()->routeIs('panel.catalog.copy')) {
            $this->duplicate($product);
        }
        if ($product && request()->routeIs('panel.catalog.edit')) {
            $this->edit($product);
        }
        if (request()->routeIs('panel.catalog.create')) {
            $this->create();
        }
    }

    public function create(): void
    {
        $this->loadedVersion = 0;
        $this->guard('catalog.manage');
        $this->reset('onlyUnpriced', 'bulkPrice', 'bulkMinimum', 'bulkActive');
        $this->reset('matrixAxes', 'templateName', 'variantPage', 'selectedVariants', 'variantSearch', 'editingId', 'groupId', 'kind', 'variants', 'variantFeatures', 'productImage', 'form', 'notice');
        $this->resetValidation();
        $this->showForm = true;
        $this->selectedId = null;
        $this->dispatch('catalog-scroll-top');
    }

    public function cancel(): void
    {
        if ($this->fullPageEditor) {
            $this->redirect($this->listUrl());

            return;
        }
        $this->showForm = false;
        $this->resetValidation();
        $this->dispatch('catalog-scroll-top');
    }

    public function chooseKind(string $kind): void
    {
        $this->guard('catalog.manage');
        abort_if($this->editingId !== null || ! in_array($kind, ['simple', 'variants'], true), 422);
        $this->kind = $kind;
        if ($kind === 'simple') {
            $this->matrixAxes = [];
        }
        $this->resetValidation();
    }

    public function addAttribute(): void
    {
        $this->guard('catalog.manage');
        abort_unless($this->showForm && $this->kind === 'variants' && $this->editingId === null && ! $this->variants && count($this->variantFeatures) < 8, 422);
        $this->variantFeatures[] = ['name' => '', 'values' => ''];
    }

    public function removeAttribute(int $index): void
    {
        $this->guard('catalog.manage');
        abort_unless(! $this->variants && $this->editingId === null && array_key_exists($index, $this->variantFeatures), 422);
        array_splice($this->variantFeatures, $index, 1);
        $this->variants = [];
    }

    public function generateCode(): void
    {
        $this->guard('catalog.manage');
        abort_unless($this->showForm && $this->editingId === null, 422);
        // Kept as a permission-checked compatibility entry point.
        // The real code is assigned atomically when the new product is saved.
        $this->form['sku'] = '';
        $this->notice = 'کد کالا هنگام ذخیره، براساس دسته‌بندی و شماره ترتیبی ساخته می‌شود.';
    }

    // Backward-compatible entry point for existing products and authorization tests.
    public function addVariant(): void
    {
        $this->guard('catalog.manage');
        abort_unless($this->kind === 'variants' && count($this->variants) < 1000, 422);
        $this->variants[] = [
            'id' => null, 'color' => '', 'size' => '', 'sku' => '', 'barcode' => '',
            'price_toman' => '', 'is_active' => true,
        ];
    }

    public function removeVariant(int $index): void
    {
        $this->guard('catalog.manage');
        if (isset($this->variants[$index]['id'])) {
            $this->addError('variants', 'تنوع ثبت‌شده حذف نمی‌شود؛ برای توقف فروش، آن را غیرفعال کنید.');

            return;
        }
        $this->selectedVariants = [];
        unset($this->variants[$index]);
        $this->variants = array_values($this->variants);
    }

    public function edit(int $id): void
    {
        $this->guard('catalog.manage');
        $this->reset('onlyUnpriced', 'bulkPrice', 'bulkMinimum', 'bulkActive');
        $this->reset('matrixAxes', 'templateName', 'variantPage', 'variantSearch', 'form', 'variants', 'variantFeatures', 'productImage', 'notice', 'groupId');
        $product = Product::with('group.variants')->findOrFail($id);
        $this->editingId = $id;
        $this->kind = $product->group_id ? 'variants' : 'simple';

        if ($product->group_id) {
            $group = $product->group;
            $this->groupId = $product->group_id;
            $this->form = [...$this->form, ...$group->only(['specs', 'name', 'sku', 'category', 'unit', 'brand', 'description', 'version', 'lifecycle', 'sale_enabled', 'mpn'])];
            $this->form['price_toman'] = (string) $product->price_toman;
            $this->variantFeatures = collect($group->attributes ?? [])->map(fn ($a) => [
                'name' => $a['name'], 'values' => implode('، ', $a['values']),
            ])->all();
            $this->variants = $group->variants->map(fn (Product $variant) => $variant->only([
                'id', 'aliases', 'color', 'size', 'options', 'sku', 'barcode', 'price_toman', 'is_active', 'mpn', 'gtin', 'minimum_stock',
            ]))->all();
        } else {
            $this->form = $product->only(array_keys($this->form));
        }

        $this->loadedVersion = (int) $this->form['version'];
        $this->selectedVariants = [];
        $this->resetValidation();
        $this->showForm = true;
        $this->dispatch('catalog-scroll-top');
    }

    public function save(): void
    {
        $this->guard('catalog.manage');
        if ($this->matrixAxes && CatalogFeatures::enabled('matrix')) {
            $this->matrixError('ابتدا انتخاب ترکیب‌ها را تأیید کنید یا جدول را ببندید.');
        }
        if (! $this->draftSave && ($this->form['lifecycle'] ?? '') === 'draft') {
            $this->form['lifecycle'] = 'active';
        }
        $this->validate([
            'productImage' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:5120'],
        ], [
            'productImage.image' => 'فایل انتخاب‌شده تصویر معتبر نیست.',
            'productImage.mimes' => 'فرمت تصویر باید JPG، PNG، WebP یا GIF باشد.',
            'productImage.max' => 'حجم تصویر نباید بیشتر از ۵ مگابایت باشد.',
            'productImage.uploaded' => 'بارگذاری تصویر انجام نشد؛ دوباره تلاش کنید.',
        ]);

        $this->form['version'] = $this->loadedVersion;
        $record = app(SaveCatalogProduct::class)->handle(
            $this->kind, $this->form, $this->variants, $this->editingId, $this->groupId, $this->variantFeatures
        );
        if ($record instanceof ProductGroup) {
            $this->groupId = $record->id;
            $this->editingId = $record->variants()->firstOrFail()->id;
        } else {
            $this->editingId = $record->id;
        }
        if ($this->productImage) {
            $record->addMedia($this->productImage->getRealPath())
                ->usingFileName($this->productImage->hashName())
                ->toMediaCollection('product-image');
            $this->productImage = null;
        }
        $this->loadedVersion = (int) $record->version;
        $this->form['version'] = $this->loadedVersion;
        if ($this->fullPageEditor) {
            session()->flash('catalog-saved', 'محصول ذخیره شد.');
            $this->dispatch('catalog-saved');
            $this->redirect($this->listUrl());

            return;
        }
        $this->showForm = false;
        $this->visibleCount = 25;
        $this->notice = 'کالا با کد '.($record->sku ?? '').' با موفقیت ذخیره شد.';
        $this->dispatch('catalog-saved');
        $this->dispatch('catalog-scroll-top');
    }

    public function removeImage(): void
    {
        $this->guard('catalog.manage');
        $record = $this->imageRecord();
        abort_unless($record, 404);
        $record->clearMediaCollection('product-image');
        $this->notice = 'تصویر کالا حذف شد.';
    }

    private function imageRecord(): Product|ProductGroup|null
    {
        return $this->groupId
            ? ProductGroup::findOrFail($this->groupId)
            : ($this->editingId ? Product::findOrFail($this->editingId) : null);
    }

    public function setDisplayMode(string $mode): void
    {
        $this->guard();
        abort_unless(in_array($mode, ['table', 'grid'], true), 422);
        $this->displayMode = $mode;
    }

    public function exportCsv(array $selection = [], bool $all = false, array $excluded = [])
    {
        $this->guard('catalog.manage');

        $this->skipRender();

        return app(CatalogOutput::class)->csv($this->filters(), $selection ?: $this->selectedRows, $all || $this->allMatching, $excluded);
    }

    #[Renderless]
    public function loadMore(): void
    {
        $this->guard();
        if (! $this->nextCursor) {
            return;
        }
        $data = $this->listData($this->nextCursor);
        $this->loadedRows += $data['products']->count();
        $this->stream(to: 'catalog-rows', content: view('catalog::livewire.product-rows', $data)->render());
        $this->dispatch('catalog-chunk', more: $this->nextCursor !== null, count: $this->loadedRows);
    }

    public function showDetails(int $id): void
    {
        $this->guard();
        $this->selectedId = Product::findOrFail($id)->id;
    }

    public function closeDetails(): void
    {
        $this->selectedId = null;
    }

    public function clearFilters(): void
    {
        $this->search = '';
        $this->categoryFilter = '';
        $this->statusFilter = '';
        $this->kindFilter = '';
        $this->sortBy = 'newest';
        $this->visibleCount = 25;
    }

    public function updatedSearch(): void
    {
        $this->visibleCount = 25;
    }

    public function updatedCategoryFilter(): void
    {
        $this->visibleCount = 25;
    }

    public function updatedStatusFilter(): void
    {
        $this->visibleCount = 25;
    }

    public function updatedKindFilter(): void
    {
        $this->visibleCount = 25;
    }

    public function updatedSortBy(): void
    {
        $this->visibleCount = 25;
    }

    public function render()
    {
        $this->guard();
        if ($this->showForm) {
            $this->guard('catalog.manage');
        }
        $data = $this->showForm ? $this->definitionData() : $this->listData();
        $directory = app(CatalogWorkspaceDirectory::class);

        return view('catalog::livewire.products', [...$data,
            'categories' => $directory->categories(),
            'canStock' => app(CatalogProductQuery::class)->stockEnabled(),
            'warehouses' => app(CatalogProductQuery::class)->stockEnabled() ? app(ProductStockSnapshot::class)->warehouses() : collect(),
            'brands' => Product::whereNotNull('brand')->where('brand', '!=', '')->distinct()->orderBy('brand')->pluck('brand'),
            'details' => $this->selectedId ? Product::with('group.variants')->findOrFail($this->selectedId) : null,
            'editedImageUrl' => $this->showForm && auth()->user()->can('catalog.manage') ? ($this->imageRecord()?->imageUrl() ?? '') : '',
        ])->layoutData(['title' => $this->showForm ? ($this->editingId ? 'ویرایش محصول' : 'افزودن محصول جدید') : 'کالاهای انبار']);
    }
}

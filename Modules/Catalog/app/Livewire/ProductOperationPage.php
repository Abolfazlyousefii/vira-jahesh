<?php

namespace Modules\Catalog\Livewire;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Modules\Catalog\Actions\ChangeProductStatus;
use Modules\Catalog\Models\Product;
use Modules\Core\Livewire\WorkspacePage;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Inventory\Actions\ProductStockOperation;
use Modules\Inventory\Actions\ProductStockSnapshot;

class ProductOperationPage extends WorkspacePage
{
    protected string $module = 'Catalog';

    protected string $permission = 'catalog.view';

    #[Locked]
    public int $productId;

    #[Locked]
    public string $operation;

    #[Locked]
    public string $token;

    #[Locked]
    public array $baseline = [];

    public string $warehouse = '';

    public string $target = '';

    public string $reason = '';

    public string $blockMode = 'block';

    public string $scope = 'product';

    public bool $enabled = false;

    public array $values = [];

    public array $selected = [];

    #[Locked]
    public ?int $postedId = null;

    #[Locked]
    public array $context = [];

    #[Locked]
    public bool $completed = false;

    public function mount(?int $product = null, ?string $operation = null): void
    {
        parent::mount();
        abort_unless(in_array($operation, ['ledger', 'count', 'transfer', 'block', 'sale', 'archive']), 404);
        $this->productId = Product::findOrFail($product)->id;
        $this->operation = $operation;
        $this->token = (string) Str::uuid();
        $this->context = request()->only(['search', 'categoryFilter', 'statusFilter', 'kindFilter', 'sortBy', 'mode', 'warehouse', 'brand', 'stock', 'minPrice', 'maxPrice', 'lifecycle', 'saleFilter', 'imageFilter']);
        $this->authorizeOperation();
        if (in_array($operation, ['ledger', 'count', 'transfer', 'block'])) {
            $warehouses = app(ProductStockSnapshot::class)->warehouses();
            $requested = request()->input('warehouse');
            $this->warehouse = (string) ($warehouses->firstWhere('id', $requested)?->id ?? $warehouses->first()?->id);
        }
        $this->refreshBaseline();
    }

    private function authorizeOperation(): void
    {
        $this->guard();
        if (in_array($this->operation, ['sale', 'archive'])) {
            $this->guard('catalog.manage');
        } else {
            WorkspaceAccess::check('Inventory', $this->operation === 'ledger' ? 'inventory.view' : 'inventory.manage');
        }
    }

    private function members()
    {
        $p = Product::findOrFail($this->productId);

        return Product::when($p->group_id, fn ($q) => $q->where('group_id', $p->group_id), fn ($q) => $q->whereKey($p->id))->orderBy('id')->get();
    }

    public function updatedWarehouse(): void
    {
        $this->authorizeOperation();
        $this->values = [];
        $this->selected = [];
        $this->postedId = null;
        $this->token = (string) Str::uuid();
        $this->refreshBaseline();
    }

    public function refreshBaseline(): void
    {
        $this->authorizeOperation();
        if (in_array($this->operation, ['ledger', 'count', 'transfer', 'block']) && $this->warehouse) {
            $this->baseline = app(ProductStockSnapshot::class)->for($this->members()->pluck('id')->all(), (int) $this->warehouse);
        }
    }

    public function fillCurrent(): void
    {
        $this->authorizeOperation();
        foreach ($this->baseline as $id => $data) {
            $this->selected[] = $id;
            $this->values[$id] = (string) $data['physical'];
        }
        $this->selected = array_values(array_unique($this->selected));
    }

    public function post(): void
    {
        $this->authorizeOperation();
        $this->validate(['blockMode' => 'in:block,unblock', 'scope' => 'in:product,variants', 'reason' => 'required|string|max:255', 'selected' => 'array|max:1000', 'values' => 'array|max:1000']);
        $members = $this->members();
        if ($this->operation === 'sale' && $this->scope === 'variants') {
            $this->validate(['selected' => 'required|array|min:1|max:1000']);
        }
        if (in_array($this->operation, ['sale', 'archive'])) {
            app(ChangeProductStatus::class)->handle($this->token, $this->productId, $this->operation, $this->enabled, $this->scope === 'variants' ? $this->selected : [], $this->reason);
        } else {
            $lines = [];
            foreach (array_unique($this->selected) as $id) {
                abort_unless($members->contains('id', (int) $id), 422);
                $qty = WorkspaceAccess::digits((string) ($this->values[$id] ?? ''));
                $lines[] = ['product_id' => (int) $id, 'quantity' => $qty, 'version' => $this->baseline[$id]['version'] ?? null];
            }
            $result = app(ProductStockOperation::class)->handle($this->token, $this->operation === 'block' ? $this->blockMode : $this->operation, (int) $this->warehouse, $this->target !== '' ? (int) $this->target : null, $lines, $this->reason);
            $this->postedId = $result->id;
        }
        $this->completed = true;
        $this->refreshBaseline();
        $this->notice = 'عملیات با موفقیت ثبت شد. برای سند تازه صفحه را دوباره باز کنید.';
        $this->dispatch('catalog-saved');
    }

    public function render()
    {
        $this->authorizeOperation();
        $inventory = in_array($this->operation, ['ledger', 'count', 'transfer', 'block']);
        $members = $this->members();

        return view('catalog::livewire.product-operation', [
            'history' => in_array($this->operation, ['sale', 'archive']) ? DB::table('catalog_operations')->leftJoin('users', 'users.id', '=', 'catalog_operations.user_id')->whereIn('product_id', $members->pluck('id'))->orderByDesc('catalog_operations.id')->limit(50)->select('catalog_operations.*', 'users.name as actor')->get() : collect(),
            'product' => Product::with('group')->findOrFail($this->productId), 'members' => $members,
            'warehouses' => $inventory ? app(ProductStockSnapshot::class)->warehouses() : collect(),
            'ledger' => $this->operation === 'ledger' ? app(ProductStockSnapshot::class)->ledger($members->pluck('id')->all(), $this->warehouse !== '' ? (int) $this->warehouse : null)->limit(100)->get() : collect(),
        ])->layoutData(['title' => ['ledger' => 'گردش کالا', 'count' => 'انبارگردانی', 'transfer' => 'انتقال بین انبارها', 'block' => 'مسدودی کالا', 'sale' => 'وضعیت فروش', 'archive' => 'بایگانی محصول'][$this->operation]]);
    }
}

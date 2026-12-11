<?php

namespace Modules\Sales\Livewire;

use Livewire\Attributes\Locked;
use Modules\Catalog\Actions\InvoiceProductDirectory;
use Modules\Catalog\Actions\ProductDirectory;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Customers\Actions\CustomerDirectory;
use Modules\Inventory\Actions\StockLedger;
use Modules\Sales\Actions\RecordSale;

class InvoiceWorkspace extends SalesPage
{
    #[Locked]
    public int $step = 1;

    #[Locked]
    public ?int $detailProductId = null;

    #[Locked]
    public ?int $variantId = null;

    public string $category = '';

    public string $sort = 'default';

    public bool $onlyAvailable = false;

    public string $invoiceNote = '';

    public bool $visitEnabled = false;

    public string $visitName = '';

    public string $visitAddress = '';

    public string $visitLatitude = '';

    public string $visitLongitude = '';

    public string $paymentTerms = 'cash';

    public bool $paymentConfirmed = false;

    public function mount(): void
    {
        $this->guard('sales.manage');
        parent::mount();
        parent::newSale();
    }

    private function contextRules(): array
    {
        return ['warehouseId' => 'required|integer|exists:warehouses,id', 'customerId' => 'nullable|integer|exists:customers,id',
            'visitName' => 'nullable|string|max:100', 'visitAddress' => 'nullable|string|max:500',
            'visitLatitude' => $this->visitEnabled ? ['required', 'regex:/^-?\d{1,2}(?:\.\d{1,6})?$/', 'numeric', 'between:-85,85'] : 'nullable',
            'visitLongitude' => $this->visitEnabled ? ['required', 'regex:/^-?\d{1,3}(?:\.\d{1,6})?$/', 'numeric', 'between:-180,180'] : 'nullable'];
    }

    private function validateContext(): void
    {
        $this->visitLatitude = WorkspaceAccess::digits($this->visitLatitude);
        $this->visitLongitude = WorkspaceAccess::digits($this->visitLongitude);
        $this->validate($this->contextRules());
        if ($this->customerId !== '') {
            app(CustomerDirectory::class)->find((int) $this->customerId);
        }
    }

    public function goToStep(int $step): void
    {
        $this->guard('sales.manage');
        abort_unless(in_array($step, [1, 2, 3], true), 422);
        if ($step > 1) {
            $this->validateContext();
        }
        if ($step === 3) {
            foreach ($this->items as &$item) {
                $item['quantity'] = WorkspaceAccess::digits((string) ($item['quantity'] ?? ''));
            }
            unset($item);
            $this->validate(['items' => 'required|array|min:1|max:100', 'items.*.quantity' => 'required|integer|between:1,1000000']);
        }
        $this->step = $step;
        $this->dispatch('invoice-step-changed');
    }

    public function openProduct(int $id): void
    {
        $this->guard('sales.manage');
        $variants = app(InvoiceProductDirectory::class)->variants($id);
        $stock = app(StockLedger::class)->quantities((int) $this->warehouseId, $variants->pluck('id')->all());
        $this->detailProductId = $id;
        $this->variantId = ($variants->first(fn ($p) => ($stock[$p->id] ?? 0) > 0) ?? $variants->first())->id;
    }

    public function chooseVariant(int $id): void
    {
        $this->guard('sales.manage');
        abort_unless($this->detailProductId, 404);
        abort_unless(app(InvoiceProductDirectory::class)->variants($this->detailProductId)->contains('id', $id), 404);
        $this->variantId = $id;
    }

    public function closeProduct(): void
    {
        $this->guard('sales.manage');
        $this->detailProductId = null;
        $this->variantId = null;
        $this->dispatch('invoice-product-closed');
    }

    public function pickProduct(int $id): void
    {
        $this->guard('sales.manage');
        $variants = app(InvoiceProductDirectory::class)->variants($id);
        if ($variants->count() === 1) {
            $this->addItem($variants->first()->id);
        } else {
            $this->openProduct($id);
        }
    }

    public function addSelectedVariant(): void
    {
        $this->guard('sales.manage');
        $this->chooseVariant((int) $this->variantId);
        $this->addItem((int) $this->variantId);
        $this->closeProduct();
    }

    public function addItem(int $id): void
    {
        $this->guard('sales.manage');
        $quantity = 1;
        foreach ($this->items as $item) {
            if ((int) $item['product_id'] === $id) {
                $quantity += (int) WorkspaceAccess::digits((string) $item['quantity']);
            }
        }
        $stock = app(StockLedger::class)->quantities((int) $this->warehouseId, [$id]);
        if ($quantity > ($stock[$id] ?? 0)) {
            $this->addError('items', 'موجودی این کالا در انبار انتخاب‌شده کافی نیست.');

            return;
        }
        parent::addItem($id);
        $this->resetValidation('items');
        $this->paymentConfirmed = false;
    }

    public function changeQuantity(int $index, int $direction): void
    {
        $this->guard('sales.manage');
        abort_unless(isset($this->items[$index]) && in_array($direction, [-1, 1], true), 422);
        $current = (int) WorkspaceAccess::digits((string) $this->items[$index]['quantity']);
        $next = $current + $direction;
        if ($next < 1) {
            return;
        }
        if ($direction === 1) {
            $this->addItem((int) $this->items[$index]['product_id']);
        } else {
            $this->items[$index]['quantity'] = $next;
            $this->paymentConfirmed = false;
        }
    }

    public function removeItem(int $index): void
    {
        parent::removeItem($index);
        $this->paymentConfirmed = false;
    }

    public function refreshPrices(): void
    {
        parent::refreshPrices();
        $this->paymentConfirmed = false;
    }

    public function addFirstMatch(string $term): void
    {
        $this->guard('sales.manage');
        $this->search = mb_substr($term, 0, 160);
        $product = app(InvoiceProductDirectory::class)->query($this->search, $this->category, $this->sort,
            $this->onlyAvailable ? app(StockLedger::class)->availableProductIds((int) $this->warehouseId) : null)->first();
        if ($product) {
            $this->pickProduct($product->id);
        }
    }

    public function updatedItems(): void
    {
        $this->guard('sales.manage');
        $this->paymentConfirmed = false;
    }

    public function updatedWarehouseId(): void
    {
        $this->guard('sales.manage');
        $this->paymentConfirmed = false;
        $this->resetPage('productsPage');
    }

    public function updatedSearch(): void
    {
        $this->resetPage('productsPage');
    }

    public function updatedCategory(): void
    {
        $this->resetPage('productsPage');
    }

    public function updatedSort(): void
    {
        $this->resetPage('productsPage');
    }

    public function updatedOnlyAvailable(): void
    {
        $this->resetPage('productsPage');
    }

    public function completeSale(): void
    {
        $this->guard('sales.manage');
        if ($this->completed) {
            return;
        }
        $this->validateContext();
        foreach ($this->items as &$item) {
            $item['quantity'] = WorkspaceAccess::digits((string) ($item['quantity'] ?? ''));
        }
        unset($item);
        $this->validate(['invoiceNote' => 'nullable|string|max:2000', 'paymentTerms' => 'required|in:cash', 'paymentConfirmed' => 'accepted']);
        $details = ['note' => trim($this->invoiceNote)];
        if ($this->visitEnabled) {
            $details['visit'] = ['name' => trim($this->visitName), 'address' => trim($this->visitAddress), 'latitude' => $this->visitLatitude, 'longitude' => $this->visitLongitude];
        }
        $sale = app(RecordSale::class)->handle($this->requestToken, (int) $this->warehouseId, $this->customerId === '' ? null : (int) $this->customerId, $this->items, 'direct', $this->paymentMethod, $this->quotedPrices, $details);
        $this->selectedSaleId = $sale->id;
        $this->completed = true;
        $this->redirectRoute('panel.sales.show', ['saleId' => $sale->id]);
    }

    public function render()
    {
        $this->guard('sales.manage');
        $this->validate(['sort' => 'in:default,low,high', 'category' => 'string|max:160']);
        $directory = app(InvoiceProductDirectory::class);
        $ledger = app(StockLedger::class);
        $cards = $directory->query($this->search, $this->category, $this->sort, $this->onlyAvailable ? $ledger->availableProductIds((int) $this->warehouseId) : null)->paginate(12, ['*'], 'productsPage');
        $variants = $this->detailProductId ? $directory->variants($this->detailProductId) : collect();
        $cartProducts = app(ProductDirectory::class)->search()->whereIn('id', collect($this->items)->pluck('product_id')->take(100))->get()->keyBy('id');
        $ids = $cards->getCollection()->flatMap(fn ($p) => $p->group ? $p->group->variants->pluck('id') : [$p->id])->merge($variants->pluck('id'))->merge($cartProducts->keys())->unique()->all();
        abort_if(count($this->items) > 100, 422);
        $total = 0;
        $lineTotals = [];
        foreach ($this->items as $index => $item) {
            $quantity = WorkspaceAccess::digits((string) ($item['quantity'] ?? ''));
            $price = $this->quotedPrices[$item['product_id'] ?? 0] ?? null;
            $line = null;
            if (ctype_digit($quantity) && strlen($quantity) <= 7 && (int) $quantity >= 1 && (int) $quantity <= 1000000 && is_int($price) && $price >= 0 && $price <= intdiv(9000000000000000, (int) $quantity)) {
                $line = $price * (int) $quantity;
            }
            $lineTotals[$index] = $line;
            if ($line === null || $total === null || $line > 9000000000000000 - $total) {
                $total = null;
            } else {
                $total += $line;
            }
        }

        return view('sales::livewire.invoice-workspace', [
            'cards' => $cards, 'variants' => $variants, 'variant' => $variants->firstWhere('id', $this->variantId),
            'stock' => $ledger->quantities((int) $this->warehouseId, $ids), 'cartProducts' => $cartProducts, 'total' => $total, 'lineTotals' => $lineTotals,
            'categories' => $directory->categories(), 'warehouses' => $ledger->warehouses(),
            'customers' => app(CustomerDirectory::class)->options($this->customerSearch, (int) $this->customerId ?: null),
            'selectedCustomer' => $this->customerId !== '' ? app(CustomerDirectory::class)->find((int) $this->customerId) : null,
        ])->layoutData(['title' => 'صدور فاکتور']);
    }
}

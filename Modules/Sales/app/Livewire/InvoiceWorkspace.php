<?php

namespace Modules\Sales\Livewire;

use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Modules\Catalog\Actions\InvoiceProductDirectory;
use Modules\Catalog\Actions\ProductDirectory;
use Modules\Core\Support\IranianMobile;
use Modules\Core\Support\SalesResponsibilityAccess;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Customers\Actions\CustomerDirectory;
use Modules\Customers\Actions\QuickCreateCustomer;
use Modules\Customers\Support\IranProvinces;
use Modules\Inventory\Actions\StockLedger;
use Modules\Sales\Actions\InvoiceSellerDirectory;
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

    public string $sellerEmployeeId = '';

    public function mount(): void
    {
        $this->guard('sales.manage');
        parent::mount();
        parent::newSale();
        $this->sellerEmployeeId = (string) (app(SalesResponsibilityAccess::class)->initialAssigneeId() ?? '');
        if (request()->query->has('customer')) {
            $customer = request()->query('customer');
            abort_unless(is_scalar($customer) && ctype_digit((string) $customer) && strlen((string) $customer) <= 18 && (int) $customer > 0, 404);
            $this->selectCustomer((int) $customer);
        }
    }

    public function updatedSellerEmployeeId(): void
    {
        $this->guard('sales.manage');
        $this->paymentConfirmed = false;
        $this->resetValidation('sellerEmployeeId');
    }

    public bool $catalogOpen = false;

    public string $termsNote = '';

    public string $visitProvince = '';

    public string $visitCity = '';

    public string $newCustomerName = '';

    public string $newCustomerMobile = '';

    #[Locked]
    public string $customerId = '';

    public function openCatalog(): void
    {
        $this->guard('sales.manage');
        $this->catalogOpen = true;
        $this->detailProductId = null;
        $this->dispatch('invoice-catalog-open');
    }

    public function closeCatalog(): void
    {
        $this->guard('sales.manage');
        $this->catalogOpen = false;
        $this->detailProductId = null;
        $this->dispatch('invoice-catalog-close');
    }

    public function selectCustomer(int $id): void
    {
        $this->guard('sales.manage');
        $customer = app(CustomerDirectory::class)->find($id);
        $this->customerId = (string) $customer->id;
        $this->customerSearch = '';
        $this->paymentConfirmed = false;
        $this->resetValidation('customerId');
        $this->dispatch('invoice-customer-selected');
    }

    public function clearCustomer(): void
    {
        $this->guard('sales.manage');
        $this->customerId = $this->customerSearch = '';
        $this->paymentConfirmed = false;
    }

    public function createCustomer(): void
    {
        $this->guard('sales.manage');
        try {
            $customer = app(QuickCreateCustomer::class)->handle($this->newCustomerName, $this->newCustomerMobile);
        } catch (ValidationException $e) {
            $errors = [];
            foreach ($e->errors() as $key => $messages) {
                $errors[$key === 'name' ? 'newCustomerName' : 'newCustomerMobile'] = $messages;
            }
            throw ValidationException::withMessages($errors);
        }
        $this->selectCustomer($customer->id);
        $this->reset('newCustomerName', 'newCustomerMobile');
        $this->dispatch('invoice-customer-created');
    }

    public function updatedVisitProvince(): void
    {
        $this->visitCity = '';
    }

    public function updatedPaymentMethod(): void
    {
        $this->paymentConfirmed = false;
    }

    public function applyVariants(array $quantities): void
    {
        $this->guard('sales.manage');
        abort_unless($this->detailProductId, 404);
        abort_if($this->completed, 422);
        $variants = app(InvoiceProductDirectory::class)->variants($this->detailProductId)->keyBy('id');
        $stock = app(StockLedger::class)->quantities((int) $this->warehouseId, $variants->keys()->all());
        $replacements = [];
        $fail = fn ($message) => throw ValidationException::withMessages(['variantDraft' => $message]);
        if (count($quantities) > $variants->count()) {
            $fail('انتخاب تنوع معتبر نیست.');
        }
        foreach ($quantities as $id => $value) {
            if (! $variants->has($id) || (! is_string($value) && ! is_int($value))) {
                $fail('تنوع یا تعداد نامعتبر است.');
            }
            $value = WorkspaceAccess::digits((string) $value);
            if ($value === '') {
                $value = '0';
            }
            if (! ctype_digit($value) || strlen($value) > 7 || (int) $value > 1000000) {
                $fail('تعداد '.$variants[$id]->sku.' باید عدد صحیح از صفر تا یک میلیون باشد.');
            }
            $quantity = (int) $value;
            if ($quantity > ($stock[$id] ?? 0)) {
                $fail('موجودی تنوع '.$variants[$id]->sku.' در انبار انتخاب‌شده کافی نیست.');
            }
            if ($quantity > 0) {
                $replacements[] = ['product_id' => (int) $id, 'quantity' => $quantity];
            }
        }
        $memberIds = app(InvoiceProductDirectory::class)->memberIds($this->detailProductId);
        $items = array_values(array_filter($this->items, fn ($item) => ! in_array((int) $item['product_id'], $memberIds, true)));
        if (count($items) + count($replacements) > 100) {
            $fail('هر فاکتور حداکثر ۱۰۰ ردیف دارد.');
        }
        $prices = array_diff_key($this->quotedPrices, array_flip($memberIds));
        foreach ($replacements as $item) {
            $prices[$item['product_id']] = $variants[$item['product_id']]->price_toman;
        }
        $this->items = [...$items, ...$replacements];
        $this->quotedPrices = $prices;
        $this->paymentConfirmed = false;
        $this->resetValidation('variantDraft');
        $this->closeProduct();
        $this->closeCatalog();
    }

    private function contextRules(): array
    {
        return ['warehouseId' => 'required|integer|exists:warehouses,id', 'customerId' => 'nullable|integer|exists:customers,id',
            'visitName' => 'nullable|string|max:100', 'visitAddress' => 'nullable|string|max:500',
            'visitProvince' => ['nullable', Rule::in(IranProvinces::all())], 'visitCity' => 'nullable|string|max:100',
            'visitLatitude' => ['nullable', 'regex:/^-?\d{1,2}(?:\.\d{1,6})?$/', 'numeric', 'between:-85,85'],
            'visitLongitude' => ['nullable', 'regex:/^-?\d{1,3}(?:\.\d{1,6})?$/', 'numeric', 'between:-180,180']];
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
        $this->resetValidation('variantDraft');
        $this->catalogOpen = true;
        $this->dispatch('invoice-catalog-open');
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
        $this->validate(['sellerEmployeeId' => 'nullable|integer|min:1', 'invoiceNote' => 'nullable|string|max:2000', 'paymentTerms' => 'required|in:cash',
            'paymentMethod' => 'required|in:cash,card,terms',
            'termsNote' => $this->paymentMethod === 'terms' ? 'required|string|max:2000' : 'nullable|string|max:2000',
            'customerId' => $this->paymentMethod === 'terms' ? 'required|integer|exists:customers,id' : 'nullable|integer|exists:customers,id',
            'paymentConfirmed' => $this->paymentMethod === 'terms' ? 'boolean' : 'accepted']);
        $details = ['note' => trim($this->invoiceNote)];
        if ($this->paymentMethod === 'terms') {
            $details['terms_note'] = trim($this->termsNote);
        }
        if ($this->visitEnabled) {
            $details['visit'] = ['name' => trim($this->visitName), 'address' => trim($this->visitAddress), 'province' => $this->visitProvince, 'city' => trim($this->visitCity), 'latitude' => $this->visitLatitude, 'longitude' => $this->visitLongitude];
        }
        $sale = app(RecordSale::class)->handle($this->requestToken, (int) $this->warehouseId, $this->customerId === '' ? null : (int) $this->customerId, $this->items, 'direct', $this->paymentMethod, $this->quotedPrices, $details, $this->sellerEmployeeId === '' ? null : (int) $this->sellerEmployeeId);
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

        $customerTerm = trim($this->customerSearch);
        $normalizedMobile = IranianMobile::normalize($customerTerm);
        if (IranianMobile::isValid($normalizedMobile)) {
            $customerTerm = $normalizedMobile;
        }
        $variantStock = $ledger->quantities((int) $this->warehouseId, $variants->pluck('id')->all());

        return view('sales::livewire.invoice-workspace', [
            'sellers' => app(InvoiceSellerDirectory::class)->options(),
            'cards' => $cards, 'variants' => $variants, 'variant' => $variants->firstWhere('id', $this->variantId),
            'stock' => $ledger->quantities((int) $this->warehouseId, $ids), 'cartProducts' => $cartProducts, 'total' => $total, 'lineTotals' => $lineTotals,
            'categories' => $directory->categories(), 'warehouses' => $ledger->warehouses(),
            'customers' => mb_strlen(trim($this->customerSearch)) >= 2 ? app(CustomerDirectory::class)->options($customerTerm) : collect(),
            'provinces' => IranProvinces::all(),
            'cities' => app(CustomerDirectory::class)->visible()->where('province', $this->visitProvince)->whereNotNull('city')->where('city', '!=', '')->distinct()->orderBy('city')->pluck('city'),
            'variantRows' => $variants->map(fn ($p) => ['id' => $p->id, 'sku' => $p->sku, 'name' => $p->name, 'size' => $p->size ?? '', 'color' => $p->color ?? '',
                'options' => $p->options ?? [], 'price' => $p->price_toman, 'stock' => $variantStock[$p->id] ?? 0])->values()->all(),
            'variantSeed' => collect($this->items)->pluck('quantity', 'product_id')->all(),
            'selectedCustomer' => $this->customerId !== '' ? app(CustomerDirectory::class)->find((int) $this->customerId) : null,
        ])->layoutData(['title' => 'صدور فاکتور']);
    }
}

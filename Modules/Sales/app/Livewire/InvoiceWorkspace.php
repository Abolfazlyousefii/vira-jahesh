<?php

namespace Modules\Sales\Livewire;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Modules\Catalog\Actions\InvoiceProductDirectory;
use Modules\Catalog\Actions\ProductDirectory;
use Modules\Core\Actions\PartyAddressDirectory;
use Modules\Core\Support\IranianMobile;
use Modules\Core\Support\SalesResponsibilityAccess;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Customers\Actions\CustomerDirectory;
use Modules\Customers\Actions\QuickCreateCustomer;
use Modules\Customers\Support\IranProvinces;
use Modules\Inventory\Actions\StockLedger;
use Modules\Sales\Actions\InvoiceSellerDirectory;
use Modules\Sales\Actions\ManageProforma;
use Modules\Sales\Actions\RecordSale;
use Modules\Sales\Models\Proforma;
use Modules\Sales\Support\FulfillmentAccess;
use Modules\Sales\Support\ProformaAccess;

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

    #[Locked]
    public bool $usesProforma = false;

    #[Locked]
    public ?int $proformaId = null;

    #[Locked]
    public int $proformaVersion = 0;

    #[Locked]
    public bool $editingProforma = false;

    private array $draftBeforeRequest = [];

    private bool $explicitDocumentSave = false;

    public function mount(): void
    {
        $this->guard('sales.manage');
        parent::mount();
        parent::newSale();
        $this->sellerEmployeeId = (string) (app(SalesResponsibilityAccess::class)->initialAssigneeId() ?? '');
        $this->usesProforma = ProformaAccess::startsNew();
        if ($this->usesProforma) {
            $warehouses = app(StockLedger::class)->warehouses()->sortBy('id');
            $this->warehouseId = (string) ($warehouses->firstWhere('purpose', 'central')?->id
                ?? $warehouses->firstWhere('purpose', null)?->id ?? '');
        }
        if (request()->query->has('proforma')) {
            $document = Proforma::visible()->findOrFail(request()->integer('proforma'));
            abort_unless(in_array($document->current_status, Proforma::EDITABLE, true), 404);
            $this->loadProforma($document);
        } elseif (request()->query->has('customer')) {
            $customer = request()->query('customer');
            abort_unless(is_scalar($customer) && ctype_digit((string) $customer) && strlen((string) $customer) <= 18 && (int) $customer > 0, 404);
            $this->selectCustomer((int) $customer);
        }
        $this->hydrate();
    }

    public function hydrate(): void
    {
        $this->draftBeforeRequest = $this->draftState();
    }

    private function loadProforma(Proforma $document): void
    {
        $this->usesProforma = true;
        $this->editingProforma = true;
        $this->proformaId = $document->id;
        $this->proformaVersion = $document->version;
        $this->requestToken = $document->request_token;
        $this->warehouseId = (string) $document->warehouse_id;
        if ($document->customer_id) {
            $this->selectCustomer($document->customer_id);
        }
        $this->sellerEmployeeId = (string) $document->assigned_employee_id;
        $this->paymentMethod = $document->payment_method;
        $this->invoiceNote = $document->details['note'] ?? '';
        $this->termsNote = $document->details['terms_note'] ?? '';
        $visit = $document->details['visit'] ?? [];
        $this->visitEnabled = $visit !== [];
        $this->visitName = $visit['name'] ?? '';
        $this->visitAddress = $visit['address'] ?? '';
        $this->visitProvince = $visit['province'] ?? '';
        $this->visitCity = $visit['city'] ?? '';
        $this->visitLatitude = $visit['latitude'] ?? '';
        $this->visitLongitude = $visit['longitude'] ?? '';
        $this->items = collect($document->lines)->map(fn ($line) => ['product_id' => $line['product_id'], 'quantity' => $line['quantity']])->all();
        $this->quotedPrices = collect($document->lines)->pluck('unit_price_toman', 'product_id')->all();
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

    #[Locked]
    public bool $visitFromParty = false;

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

    public function scanBarcode(string $code): bool
    {
        $this->guard('sales.manage');
        abort_unless($this->usesProforma, 404);
        $this->resetValidation('barcode');
        $code = WorkspaceAccess::digits($code);
        if ($code === '' || mb_strlen($code) > 160) {
            $this->addError('barcode', 'بارکد یا کد کالا را وارد کنید.');

            return false;
        }

        $directory = app(InvoiceProductDirectory::class);
        if ($product = $directory->exactScan($code)) {
            $this->addItem($product->id);
            if ($this->getErrorBag()->has('items')) {
                $this->addError('barcode', $this->getErrorBag()->first('items'));

                return false;
            }
            $this->notice = 'یک واحد از «'.$product->name.'» به اقلام اضافه شد.';

            return true;
        }
        if ($family = $directory->familyForCode($code)) {
            $this->openProduct($family->id);

            return true;
        }
        $this->addError('barcode', 'این بارکد یا کد در کالاهای قابل فروش پیدا نشد.');

        return false;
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
        if ($this->customerId !== (string) $customer->id && $this->visitFromParty) {
            $this->clearPartyVisit();
        }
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
        if ($this->visitFromParty) {
            $this->clearPartyVisit();
        }
    }

    public function selectPartyVisit(string $key): void
    {
        $this->guard('sales.manage');
        abort_unless($this->customerId !== '', 404);
        if ($key === '') {
            $this->clearPartyVisit();

            return;
        }
        $address = app(PartyAddressDirectory::class)->forInvoice((int) $this->customerId)[$key] ?? null;
        if ($address === null) {
            throw ValidationException::withMessages(['visitAddress' => 'این نشانی تغییر کرده است. آن را دوباره انتخاب کنید.']);
        }
        $this->visitFromParty = $this->visitEnabled = true;
        foreach (['name', 'address', 'province', 'city', 'latitude', 'longitude'] as $field) {
            $this->{'visit'.ucfirst($field)} = $address[$field];
        }
        $this->paymentConfirmed = false;
    }

    private function clearPartyVisit(): void
    {
        $this->reset('visitFromParty', 'visitEnabled', 'visitName', 'visitAddress', 'visitProvince', 'visitCity', 'visitLatitude', 'visitLongitude');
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
        if (! $this->usesProforma) {
            $this->closeCatalog();
        }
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
            if ($this->usesProforma && ! $this->catalogOpen) {
                $this->reset('search');
                $this->resetPage('productsPage');
            }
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
        $this->finishDocument(submit: true);
    }

    public function reviewProforma(): void
    {
        $this->guard('sales.manage');
        abort_unless($this->usesProforma && FulfillmentAccess::available(), 404);
        [$items] = $this->validatedContent(submit: true);
        Validator::make(['items' => $items], ['items' => 'required|array|min:1|max:100',
            'items.*.quantity' => 'required|integer|between:1,1000000'])->validate();
        $this->dispatch('invoice-review-open');
    }

    public function saveProformaDraft(): void
    {
        abort_unless($this->usesProforma, 404);
        $this->finishDocument(submit: false);
    }

    private function finishDocument(bool $submit): void
    {
        $this->guard('sales.manage');
        $this->explicitDocumentSave = true;
        if ($this->completed) {
            return;
        }
        [$items, $details] = $this->validatedContent($submit);
        if ($this->usesProforma) {
            $document = $this->persistProforma($items, $details, $submit);
            $this->completed = true;
            session()->flash('proforma_notice', $submit ? 'اقلام رزرو و پیش‌فاکتور برای مالی ارسال شد.' : 'پیش‌نویس پیش‌فاکتور ذخیره شد.');
            $this->redirectRoute('panel.sales.proformas', ['document' => $document->id, ...($submit ? [] : ['drafts' => 1])]);

            return;
        }
        abort_if(ProformaAccess::startsNew(), 409);
        $sale = app(RecordSale::class)->handle($this->requestToken, (int) $this->warehouseId, $this->customerId === '' ? null : (int) $this->customerId, $items, 'direct', $this->paymentMethod, $this->quotedPrices, $details, $this->sellerEmployeeId === '' ? null : (int) $this->sellerEmployeeId);
        $this->selectedSaleId = $sale->id;
        $this->completed = true;
        $this->redirectRoute('panel.sales.show', ['saleId' => $sale->id]);
    }

    private function validatedContent(bool $submit): array
    {
        $this->validateContext();
        $this->validate(['sellerEmployeeId' => 'nullable|integer|min:1', 'invoiceNote' => 'nullable|string|max:2000', 'paymentTerms' => 'required|in:cash',
            'paymentMethod' => 'required|in:cash,card,terms',
            'termsNote' => $submit && $this->paymentMethod === 'terms' ? 'required|string|max:2000' : 'nullable|string|max:2000',
            'customerId' => $submit && $this->paymentMethod === 'terms' ? 'required|integer|exists:customers,id' : 'nullable|integer|exists:customers,id',
            'paymentConfirmed' => $this->usesProforma || $this->paymentMethod === 'terms' ? 'boolean' : 'accepted']);
        $items = array_map(fn (array $item) => [...$item, 'quantity' => WorkspaceAccess::digits((string) ($item['quantity'] ?? ''))], $this->items);

        return [$items, $this->documentDetails()];
    }

    private function documentDetails(): array
    {
        return [
            'note' => trim($this->invoiceNote),
            ...($this->paymentMethod === 'terms' ? ['terms_note' => trim($this->termsNote)] : []),
            ...($this->visitEnabled ? ['visit' => [
                'name' => trim($this->visitName), 'address' => trim($this->visitAddress), 'province' => $this->visitProvince,
                'city' => trim($this->visitCity), 'latitude' => $this->visitLatitude, 'longitude' => $this->visitLongitude,
            ]] : []),
        ];
    }

    private function draftState(): array
    {
        return [$this->warehouseId, $this->sellerEmployeeId, $this->customerId, $this->paymentMethod, $this->items, $this->quotedPrices, $this->documentDetails()];
    }

    private function persistProforma(array $items, array $details, bool $submit): Proforma
    {
        return app(ManageProforma::class)->save($this->requestToken, $this->proformaId, $this->proformaVersion, (int) $this->warehouseId,
            $this->customerId === '' ? null : (int) $this->customerId, $items, $this->paymentMethod, $this->quotedPrices, $details,
            $this->sellerEmployeeId === '' ? null : (int) $this->sellerEmployeeId, $submit);
    }

    private function autosaveChangedDraft(): void
    {
        if (! $this->usesProforma || $this->explicitDocumentSave || $this->completed || ($this->proformaId === null && $this->items === [])
            || $this->draftState() === $this->draftBeforeRequest) {
            return;
        }
        // Changes are saved once after all of the current Livewire request's mutations have run.
        $this->resetValidation('autosave');
        try {
            [$items, $details] = $this->validatedContent(submit: false);
            $document = $this->persistProforma($items, $details, submit: false);
        } catch (ValidationException $error) {
            $this->addError('autosave', $error->validator->errors()->first());

            return;
        }

        if ($this->proformaId === null) {
            $this->dispatch('invoice-draft-created', id: $document->id);
        }
        $this->proformaId = $document->id;
        $this->proformaVersion = $document->version;
    }

    public function render()
    {
        $this->guard('sales.manage');
        Validator::make(['sort' => $this->sort, 'category' => $this->category],
            ['sort' => 'in:default,low,high', 'category' => 'string|max:160'])->validate();
        abort_if(count($this->items) > 100, 422);
        $this->autosaveChangedDraft();
        $directory = app(InvoiceProductDirectory::class);
        $ledger = app(StockLedger::class);
        $cards = $directory->query($this->search, $this->category, $this->sort, $this->onlyAvailable ? $ledger->availableProductIds((int) $this->warehouseId) : null)->paginate(12, ['*'], 'productsPage');
        $variants = $this->detailProductId ? $directory->variants($this->detailProductId) : collect();
        $cartProducts = app(ProductDirectory::class)->search()->whereIn('id', collect($this->items)->pluck('product_id')->take(100))->get()->keyBy('id');
        $ids = $cards->getCollection()->flatMap(fn ($p) => $p->group ? $p->group->variants->pluck('id') : [$p->id])->merge($variants->pluck('id'))->merge($cartProducts->keys())->unique()->all();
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
            'canSubmitProforma' => FulfillmentAccess::available(),
            'reservationHours' => max(1, min(168, (int) config('vira.proformas.hours'))),
            'sellers' => app(InvoiceSellerDirectory::class)->options(),
            'cards' => $cards, 'variants' => $variants, 'variant' => $variants->firstWhere('id', $this->variantId),
            'stock' => $ledger->quantities((int) $this->warehouseId, $ids), 'cartProducts' => $cartProducts, 'total' => $total, 'lineTotals' => $lineTotals,
            'categories' => $directory->categories(), 'warehouses' => $ledger->warehouses(),
            'customers' => mb_strlen(trim($this->customerSearch)) >= 2 ? app(CustomerDirectory::class)->options($customerTerm) : collect(),
            'provinces' => IranProvinces::all(),
            'partyAddresses' => $this->customerId !== '' ? app(PartyAddressDirectory::class)->forInvoice((int) $this->customerId) : [],
            'cities' => app(CustomerDirectory::class)->visible()->where('province', $this->visitProvince)->whereNotNull('city')->where('city', '!=', '')->distinct()->orderBy('city')->pluck('city'),
            'variantRows' => $variants->map(fn ($p) => ['id' => $p->id, 'sku' => $p->sku, 'barcode' => $p->barcode, 'gtin' => $p->gtin,
                'name' => $p->name, 'size' => $p->size ?? '', 'color' => $p->color ?? '', 'unit' => $p->unit ?: 'عدد',
                'options' => $p->options ?? [], 'price' => $p->price_toman, 'stock' => $variantStock[$p->id] ?? 0])->values()->all(),
            'variantSeed' => collect($this->items)->pluck('quantity', 'product_id')->all(),
            'selectedCustomer' => $this->customerId !== '' ? app(CustomerDirectory::class)->find((int) $this->customerId) : null,
        ])->layoutData(['title' => $this->usesProforma ? 'پیش‌فاکتور فروش' : 'صدور فاکتور']);
    }
}

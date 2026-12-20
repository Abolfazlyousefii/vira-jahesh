<?php

namespace Modules\Sales\Livewire;

use App\Models\User;
use App\Support\ModuleAccess;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Modules\Catalog\Actions\ProductDirectory;
use Modules\Core\Livewire\WorkspacePage;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Customers\Actions\CustomerDirectory;
use Modules\Inventory\Actions\StockLedger;
use Modules\Sales\Actions\InvoiceAccounting;
use Modules\Sales\Actions\InvoiceArchiveQuery;
use Modules\Sales\Actions\RecordReturn;
use Modules\Sales\Actions\RecordSale;
use Modules\Sales\Models\Sale;
use Modules\Sales\Support\ProformaAccess;
use Morilog\Jalali\Jalalian;

class SalesPage extends WorkspacePage
{
    protected string $module = 'Sales';

    protected string $permission = 'sales.view';

    protected string $writePermission = 'sales.manage';

    protected string $channel = 'direct';

    #[Locked]
    public string $requestToken;

    #[Locked]
    public ?int $selectedSaleId = null;

    #[Locked]
    public bool $completed = false;

    #[Locked]
    public array $quotedPrices = [];

    #[Locked]
    public int $invoiceLimit = 20;

    public string $invoiceSearch = '';

    public string $invoiceChannel = '';

    public string $invoicePayment = '';

    public string $invoiceReturns = '';

    public string $invoicePeriod = '';

    public string $invoiceSort = 'newest';

    public string $invoiceFrom = '';

    public string $invoiceTo = '';

    #[Locked]
    public string $invoiceCalendarField = '';

    #[Locked]
    public int $invoiceCalendarYear = 1405;

    #[Locked]
    public int $invoiceCalendarMonth = 1;

    #[Locked]
    public string $invoiceCustomerId = '';

    public string $invoiceCustomerSearch = '';

    public string $invoiceSellerId = '';

    public bool $showForm = false;

    public string $warehouseId = '';

    public string $customerId = '';

    public string $customerSearch = '';

    public string $paymentMethod = 'cash';

    public array $items = [];

    #[Locked]
    public ?int $returnItemId = null;

    #[Locked]
    public string $returnToken = '';

    #[Locked]
    public bool $returnCompleted = false;

    public string $returnQuantity = '';

    public string $returnReason = '';

    public string $refundMethod = 'cash';

    public bool $refundConfirmed = false;

    public function beginReturn(int $itemId): void
    {
        $this->guard();
        WorkspaceAccess::check('Sales', 'sales.manage');
        $sale = $this->saleQuery()->findOrFail($this->selectedSaleId);
        if ($sale->payment_method === 'terms') {
            throw ValidationException::withMessages(['returnQuantity' => 'مرجوعی فاکتور شرایطی نیازمند گردش اصلاح بدهی در بخش مالی است.']);
        }
        $sale->items()->whereKey($itemId)->firstOrFail();
        $this->reset('returnQuantity', 'returnReason', 'refundMethod', 'refundConfirmed', 'returnCompleted');
        $this->resetValidation();
        $this->returnItemId = $itemId;
        $this->returnToken = (string) Str::uuid();
    }

    public function saveReturn(): void
    {
        $this->guard();
        WorkspaceAccess::check('Sales', 'sales.manage');
        if ($this->returnCompleted) {
            return;
        }
        $sale = $this->saleQuery()->findOrFail($this->selectedSaleId);
        $line = $sale->items()->whereKey($this->returnItemId)->firstOrFail();
        $this->returnQuantity = WorkspaceAccess::digits($this->returnQuantity);
        $this->validate(['returnQuantity' => 'required|integer|between:1,1000000', 'returnReason' => 'required|string|max:255', 'refundMethod' => 'required|in:cash,card', 'refundConfirmed' => 'accepted']);
        $return = app(RecordReturn::class)->handle($this->returnToken, $line->id, (int) $this->returnQuantity, $this->returnReason, $this->refundMethod, $this->refundConfirmed);
        $this->returnCompleted = true;
        $this->notice = 'مرجوعی شمارهٔ '.$return->id.' ثبت شد؛ بازپرداخت دستی '.number_format($return->refund_toman).' تومان و بازگشت کالا به انبار اصلی فاکتور ثبت شد.';
    }

    public function mount(): void
    {
        parent::mount();
        $this->requestToken = (string) Str::uuid();
        $this->warehouseId = (string) (app(StockLedger::class)->warehouses()->first()?->id ?? '');
        $this->showForm = $this->channel === 'pos';
        if (static::class === self::class && $this->channel === 'direct' && request()->filled('invoice')) {
            $this->selectSale((int) request('invoice'));
            $this->redirectRoute('panel.sales.show', ['saleId' => $this->selectedSaleId]);
        }
    }

    public function newSale(): void
    {
        $this->guard($this->writePermission);
        $this->reset('items', 'quotedPrices', 'notice', 'completed', 'selectedSaleId', 'customerId', 'customerSearch', 'paymentMethod', 'search');
        $this->resetValidation();
        $this->requestToken = (string) Str::uuid();
        $this->showForm = true;
    }

    public function cancelSale(): void
    {
        $this->guard($this->writePermission);
        $this->reset('items', 'quotedPrices', 'customerId', 'customerSearch', 'paymentMethod', 'search', 'showForm', 'completed');
        $this->resetValidation();
        $this->requestToken = (string) Str::uuid();
        $this->notice = 'پیش‌نویس بسته شد؛ فروشی ثبت نشد.';
        $this->dispatch('sale-draft-closed');
    }

    public function addItem(int $id): void
    {
        $this->guard($this->writePermission);
        abort_if($this->completed, 422);
        $product = app(ProductDirectory::class)->search()->findOrFail($id);
        foreach ($this->items as $index => $item) {
            if ((int) $item['product_id'] === $product->id) {
                $this->items[$index]['quantity'] = (int) WorkspaceAccess::digits((string) $item['quantity']) + 1;

                return;
            }
        }
        abort_if(count($this->items) >= 100, 422);
        $this->items[] = ['product_id' => $product->id, 'quantity' => 1];
        $this->quotedPrices[$product->id] = $product->price_toman;
        $this->showForm = true;
    }

    public function removeItem(int $index): void
    {
        $this->guard($this->writePermission);
        abort_if($this->completed, 422);
        unset($this->items[$index]);
        $this->items = array_values($this->items);
    }

    public function completeSale(): void
    {
        $this->guard($this->writePermission);
        abort_if($this->channel === 'direct' && ProformaAccess::startsNew(), 409);
        if ($this->completed) {
            return;
        }
        foreach ($this->items as &$item) {
            $item['quantity'] = WorkspaceAccess::digits((string) ($item['quantity'] ?? ''));
        }
        unset($item);
        $this->validate(['warehouseId' => 'required|integer|exists:warehouses,id', 'customerId' => 'nullable|integer|exists:customers,id']);
        $sale = app(RecordSale::class)->handle($this->requestToken, (int) $this->warehouseId, $this->customerId === '' ? null : (int) $this->customerId, $this->items, $this->channel, $this->paymentMethod, $this->quotedPrices);
        $this->selectedSaleId = $sale->id;
        $this->completed = true;
        $this->showForm = false;
        $this->notice = 'فروش ثبت شد؛ شمارهٔ فاکتور: '.$sale->invoice_number;
    }

    public function refreshPrices(): void
    {
        $this->guard($this->writePermission);
        abort_if($this->completed, 422);
        $this->quotedPrices = app(ProductDirectory::class)->search()->whereIn('id', collect($this->items)->pluck('product_id')->take(100))->pluck('price_toman', 'id')->all();
        $this->resetValidation('items');
        $this->notice = 'قیمت‌ها به‌روز شد؛ مبلغ دریافتی را دوباره بررسی کنید.';
    }

    public function selectSale(int $id): void
    {
        $this->guard();
        $this->saleQuery()->findOrFail($id);
        $this->selectedSaleId = $id;
        $this->returnItemId = null;
    }

    public function closeReceipt(): void
    {
        $this->guard();
        $this->selectedSaleId = null;
        $this->returnItemId = null;
    }

    public function updatedInvoiceSearch(): void
    {
        $this->invoiceLimit = 20;
        $this->resetPage();
    }

    public function updatedInvoiceChannel(): void
    {
        $this->invoiceLimit = 20;
        $this->resetPage();
    }

    public function updatedInvoicePayment(): void
    {
        $this->invoiceLimit = 20;
        $this->resetPage();
    }

    public function updatedInvoiceReturns(): void
    {
        $this->invoiceLimit = 20;
        $this->resetPage();
    }

    public function updatedInvoicePeriod(): void
    {
        $this->invoiceLimit = 20;
        $this->resetPage();
    }

    public function updatedInvoiceSort(): void
    {
        $this->invoiceLimit = 20;
        $this->resetPage();
    }

    public function sortInvoices(string $column): void
    {
        $this->guard();
        abort_unless(in_array($column, ['number', 'date', 'customer', 'seller', 'amount'], true), 422);
        $current = app(InvoiceArchiveQuery::class)->sortSelection($this->invoiceSort);
        $direction = $current['column'] === $column && $current['direction'] === 'asc' ? 'desc' : 'asc';
        $this->invoiceSort = $column === 'date' ? ($direction === 'asc' ? 'oldest' : 'newest') : $column.'_'.$direction;
        $this->updatedInvoiceSort();
    }

    public function resetInvoiceFilters(): void
    {
        $this->guard();
        $this->reset('invoiceSearch', 'invoiceChannel', 'invoicePayment', 'invoiceReturns', 'invoicePeriod', 'invoiceSort', 'invoiceFrom', 'invoiceTo', 'invoiceCustomerId', 'invoiceCustomerSearch', 'invoiceSellerId');
        $this->invoiceCalendarField = '';
        $this->resetValidation(['invoiceFrom', 'invoiceTo', 'invoiceSellerId', 'invoiceCustomerId']);
        $this->invoiceLimit = 20;
        $this->resetPage();
    }

    public function loadMoreInvoices(): void
    {
        $this->guard();
        $this->invoiceLimit = min(1000, $this->invoiceLimit + 20);
    }

    protected function invoiceQuery()
    {
        $this->resetValidation(['invoiceFrom', 'invoiceTo', 'invoiceSellerId', 'invoiceCustomerId']);
        try {
            return app(InvoiceArchiveQuery::class)->apply($this->saleQuery(), [
                'invoiceSearch' => $this->invoiceSearch, 'invoiceChannel' => $this->invoiceChannel,
                'invoicePayment' => $this->invoicePayment, 'invoiceReturns' => $this->invoiceReturns,
                'invoicePeriod' => $this->invoicePeriod,
                'invoiceFrom' => $this->invoiceFrom, 'invoiceTo' => $this->invoiceTo,
                'invoiceCustomerId' => $this->invoiceCustomerId, 'invoiceSellerId' => $this->invoiceSellerId,
            ]);
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $field => $messages) {
                $this->addError($field, $messages[0]);
            }

            return $this->saleQuery()->whereRaw('1 = 0');
        }
    }

    public function updatedInvoiceFrom(): void
    {
        $this->updatedInvoicePeriod();
    }

    public function openInvoiceCalendar(string $field): void
    {
        $this->guard();
        abort_unless(in_array($field, ['invoiceFrom', 'invoiceTo'], true), 422);
        $date = WorkspaceAccess::digits($this->{$field});
        $today = Jalalian::fromCarbon(now('Asia/Tehran'));
        $this->invoiceCalendarYear = $today->getYear();
        $this->invoiceCalendarMonth = $today->getMonth();
        if (preg_match('/^(1[34][0-9]{2})\/(0[1-9]|1[0-2])\/[0-9]{2}$/', $date, $matches)) {
            $this->invoiceCalendarYear = (int) $matches[1];
            $this->invoiceCalendarMonth = (int) $matches[2];
        }
        $this->invoiceCalendarField = $field;
    }

    public function closeInvoiceCalendar(): void
    {
        $this->guard();
        $field = $this->invoiceCalendarField;
        $this->invoiceCalendarField = '';
        $this->dispatch('invoice-date-picked', field: $field);
    }

    public function changeInvoiceCalendar(int $year, int $month): void
    {
        $this->guard();
        abort_unless($this->invoiceCalendarField !== '' && $year >= 1300 && $year <= 1499 && $month >= 1 && $month <= 12, 422);
        $this->invoiceCalendarYear = $year;
        $this->invoiceCalendarMonth = $month;
    }

    public function moveInvoiceCalendar(int $direction): void
    {
        $this->guard();
        abort_unless(in_array($direction, [-1, 1], true), 422);
        $date = new Jalalian($this->invoiceCalendarYear, $this->invoiceCalendarMonth, 1);
        $date = $direction === 1 ? $date->addMonths() : $date->subMonths();
        $this->changeInvoiceCalendar($date->getYear(), $date->getMonth());
    }

    public function chooseInvoiceDate(int $day): void
    {
        $this->guard();
        abort_unless(in_array($this->invoiceCalendarField, ['invoiceFrom', 'invoiceTo'], true), 422);
        $date = new Jalalian($this->invoiceCalendarYear, $this->invoiceCalendarMonth, 1);
        abort_unless($day >= 1 && $day <= $date->getMonthDays(), 422);
        $this->{$this->invoiceCalendarField} = sprintf('%04d/%02d/%02d', $this->invoiceCalendarYear, $this->invoiceCalendarMonth, $day);
        $this->invoicePeriod = '';
        $this->updatedInvoicePeriod();
        $this->closeInvoiceCalendar();
    }

    public function chooseInvoiceToday(): void
    {
        $this->guard();
        $today = Jalalian::fromCarbon(now('Asia/Tehran'));
        $this->changeInvoiceCalendar($today->getYear(), $today->getMonth());
        $this->chooseInvoiceDate($today->getDay());
    }

    public function clearInvoiceDate(): void
    {
        $this->guard();
        abort_unless(in_array($this->invoiceCalendarField, ['invoiceFrom', 'invoiceTo'], true), 422);
        $this->{$this->invoiceCalendarField} = '';
        $this->updatedInvoicePeriod();
        $this->closeInvoiceCalendar();
    }

    public function updatedInvoiceTo(): void
    {
        $this->updatedInvoicePeriod();
    }

    public function updatedInvoiceSellerId(): void
    {
        $this->updatedInvoicePeriod();
    }

    public function quickInvoiceRange(int $days): void
    {
        $this->guard();
        abort_unless(in_array($days, [0, 1, 7, 30], true), 422);
        $this->invoicePeriod = '';
        $this->invoiceFrom = $days ? Jalalian::fromCarbon(now('Asia/Tehran')->subDays($days - 1))->format('Y/m/d') : '';
        $this->invoiceTo = $days ? Jalalian::fromCarbon(now('Asia/Tehran'))->format('Y/m/d') : '';
        $this->updatedInvoicePeriod();
    }

    public function selectInvoiceCustomer(int $id): void
    {
        $this->guard();
        WorkspaceAccess::check('Customers', 'customers.view');
        $this->invoiceCustomerId = (string) app(CustomerDirectory::class)->find($id)->id;
        $this->invoiceCustomerSearch = '';
        $this->updatedInvoicePeriod();
        $this->dispatch('invoice-customer-selected');
    }

    public function clearInvoiceCustomer(): void
    {
        $this->guard();
        $this->invoiceCustomerId = '';
        $this->invoiceCustomerSearch = '';
        $this->updatedInvoicePeriod();
        $this->dispatch('invoice-customer-cleared');
    }

    protected function saleQuery()
    {
        return Sale::visible()->when($this->channel === 'pos' && ! auth()->user()->can('sales.view'), fn ($q) => $q->where('user_id', auth()->id()));
    }

    public function render()
    {
        $this->guard();
        $canWrite = auth()->user()->can($this->writePermission);
        $directory = app(ProductDirectory::class);
        $products = $canWrite ? $directory->search($this->search)->limit(24)->get() : collect();
        $cartProducts = $canWrite ? $directory->search()->whereIn('id', collect($this->items)->pluck('product_id')->take(100))->get()->keyBy('id') : collect();
        $total = 0;
        foreach ($this->items as $item) {
            $quantity = WorkspaceAccess::digits((string) ($item['quantity'] ?? ''));
            if (ctype_digit($quantity) && strlen($quantity) <= 7) {
                $total += ($this->quotedPrices[$item['product_id'] ?? 0] ?? 0) * (int) $quantity;
            }
        }

        $archive = $this->invoiceQuery();
        $canFilterCustomers = auth()->user()->can('customers.view') && app(ModuleAccess::class)->available('Customers');
        $invoiceCustomerDirectory = $canFilterCustomers ? app(CustomerDirectory::class) : null;
        $archiveStats = [
            'count' => (clone $archive)->count(),
            'returned' => (clone $archive)->whereHas('items', fn ($items) => $items->where('returned_quantity', '>', 0))->count(),
            'pos' => (clone $archive)->where('channel', 'pos')->count(),
        ];

        $sales = app(InvoiceArchiveQuery::class)->order($archive, $this->invoiceSort)
            ->with('issuer:id,name', 'assignedEmployee:id,name')->withSum('returns as refunded_toman', 'refund_toman')->withCount('items')->withExists(['items as has_returns' => fn ($items) => $items->where('returned_quantity', '>', 0)])
            ->paginate($this->channel === 'pos' ? 12 : $this->invoiceLimit, ['*'], 'page', $this->channel === 'pos' ? null : 1);

        return view('sales::livewire.sales', [
            'isPos' => $this->channel === 'pos', 'canWrite' => $canWrite,
            'products' => $products,
            'stock' => $canWrite ? app(StockLedger::class)->quantities((int) $this->warehouseId, $products->pluck('id')->all()) : [],
            'customers' => $canWrite ? app(CustomerDirectory::class)->options($this->customerSearch, (int) $this->customerId ?: null) : collect(),
            'warehouses' => $canWrite ? app(StockLedger::class)->warehouses() : collect(),
            'cartProducts' => $cartProducts, 'total' => $total,
            'archiveStats' => $archiveStats,
            'invoiceOrder' => app(InvoiceArchiveQuery::class)->sortSelection($this->invoiceSort),
            'invoiceCalendar' => $this->invoiceCalendarField !== '' ? [
                'year' => $this->invoiceCalendarYear, 'month' => $this->invoiceCalendarMonth,
                'days' => (new Jalalian($this->invoiceCalendarYear, $this->invoiceCalendarMonth, 1))->getMonthDays(),
                'offset' => (new Jalalian($this->invoiceCalendarYear, $this->invoiceCalendarMonth, 1))->getDayOfWeek(),
                'today' => Jalalian::fromCarbon(now('Asia/Tehran'))->format('Y/m/d'),
            ] : null,
            'canFilterCustomers' => $canFilterCustomers,
            'invoiceCustomerOptions' => $invoiceCustomerDirectory && trim($this->invoiceCustomerSearch) !== ''
                ? $invoiceCustomerDirectory->search($this->invoiceCustomerSearch)->select('customers.id', 'customers.name', 'customers.mobile')->limit(8)->get() : collect(),
            'invoiceSelectedCustomer' => $invoiceCustomerDirectory && $this->invoiceCustomerId !== ''
                ? $invoiceCustomerDirectory->visible()->select('id', 'name', 'mobile')->find($this->invoiceCustomerId) : null,
            'invoiceSellers' => User::query()->select('id', 'name', 'is_active')->whereIn('id', $this->saleQuery()->select('user_id'))->orderBy('name')->get(),
            'sales' => $sales,
            'settlements' => InvoiceAccounting::settlements($sales->getCollection()->modelKeys()),
            'selectedSale' => $this->selectedSaleId ? $this->saleQuery()->with('items.returns.user')->findOrFail($this->selectedSaleId) : null,
        ])->layoutData(['title' => $this->channel === 'pos' ? 'صندوق فروش' : 'فروش و فاکتورها']);
    }
}

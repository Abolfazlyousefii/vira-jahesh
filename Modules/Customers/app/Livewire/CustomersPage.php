<?php

namespace Modules\Customers\Livewire;

use App\Support\ModuleAccess;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Modules\Core\Livewire\WorkspacePage;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Crm\Actions\SaveFollowUp;
use Modules\Crm\Models\FollowUp;
use Modules\Customers\Actions\CustomerDirectory;
use Modules\Customers\Models\Customer;
use Modules\Sales\Models\Sale;
use Morilog\Jalali\Jalalian;

class CustomersPage extends WorkspacePage
{
    protected string $module = 'Customers';

    protected string $permission = 'customers.view';

    #[Locked]
    public ?int $editingId = null;

    #[Locked]
    public ?int $followUpCustomerId = null;

    public bool $showForm = false;

    public bool $showFollowUpForm = false;

    public bool $showFilters = false;

    public string $customerTypeFilter = 'all';

    public string $cityFilter = '';

    public string $purchaseFilter = 'all';

    public string $followUpFilter = 'all';

    #[Locked]
    public int $perPage = 20;

    public array $form = ['name' => '', 'mobile' => '', 'customer_type' => 'person', 'email' => '', 'city' => '', 'address' => '', 'note' => ''];

    public array $followUpForm = ['title' => '', 'due_date' => '', 'note' => ''];

    public function create(): void
    {
        $this->guard('customers.manage');
        $this->reset('editingId', 'form', 'notice');
        $this->resetValidation();
        $this->showForm = true;
    }

    public function closeForm(): void
    {
        $this->guard('customers.manage');
        $this->showForm = false;
        $this->resetValidation();
    }

    public function edit(int $id): void
    {
        $this->guard('customers.manage');
        $customer = app(CustomerDirectory::class)->find($id);
        $this->editingId = $customer->id;
        $this->form = array_merge($this->form, $customer->only(array_keys($this->form)));
        $this->resetValidation();
        $this->showForm = true;
    }

    public function save(): void
    {
        $this->guard('customers.manage');
        $this->form['mobile'] = WorkspaceAccess::digits(is_string($this->form['mobile'] ?? null) ? $this->form['mobile'] : '');
        $this->form['name'] = is_string($this->form['name'] ?? null) ? trim($this->form['name']) : '';
        $this->form['email'] = is_string($this->form['email'] ?? null) ? trim($this->form['email']) : '';

        $data = $this->validate([
            'form.name' => 'required|string|max:120',
            'form.mobile' => ['required', 'regex:/^09[0-9]{9}$/', Rule::unique('customers', 'mobile')->ignore($this->editingId)],
            'form.customer_type' => 'required|in:person,business',
            'form.email' => 'nullable|email|max:190',
            'form.city' => 'nullable|string|max:100',
            'form.address' => 'nullable|string|max:1000',
            'form.note' => 'nullable|string|max:2000',
        ])['form'];

        $customer = $this->editingId ? app(CustomerDirectory::class)->find($this->editingId) : new Customer;
        $customer->fill($data)->save();

        $this->showForm = false;
        $this->resetValidation();
        $this->notice = 'اطلاعات مشتری ذخیره شد.';
    }

    public function createFollowUp(int $id): void
    {
        $this->guard();
        WorkspaceAccess::check('Crm', 'crm.manage');

        $customer = app(CustomerDirectory::class)->find($id);
        $this->followUpCustomerId = $customer->id;
        $this->followUpForm = [
            'title' => '',
            'due_date' => Jalalian::fromCarbon(now('Asia/Tehran'))->format('Y/m/d'),
            'note' => '',
        ];
        $this->resetValidation();
        $this->showFollowUpForm = true;
    }

    public function closeFollowUp(): void
    {
        $this->guard();
        $this->showFollowUpForm = false;
        $this->followUpCustomerId = null;
        $this->resetValidation();
    }

    public function saveFollowUp(): void
    {
        $this->guard();
        WorkspaceAccess::check('Crm', 'crm.manage');

        $customer = app(CustomerDirectory::class)->find($this->followUpCustomerId ?? 0);

        try {
            app(SaveFollowUp::class)->handle([
                ...$this->followUpForm,
                'customer_id' => $customer->id,
            ]);
        } catch (ValidationException $exception) {
            $errors = [];
            foreach ($exception->errors() as $key => $messages) {
                $errors[str_replace('form.', 'followUpForm.', $key)] = $messages;
            }

            throw ValidationException::withMessages($errors);
        }

        $this->showFollowUpForm = false;
        $this->followUpCustomerId = null;
        $this->resetValidation();
        $this->notice = 'پیگیری برای مشتری ثبت شد.';
    }

    public function updatedSearch(): void
    {
        parent::updatedSearch();
        $this->perPage = 20;
    }

    public function updatedCustomerTypeFilter(): void
    {
        $this->validate(['customerTypeFilter' => 'required|in:all,person,business']);
        $this->resetLoadedCustomers();
    }

    public function updatedCityFilter(): void
    {
        $this->validate(['cityFilter' => 'nullable|string|max:100']);
        $this->resetLoadedCustomers();
    }

    public function updatedPurchaseFilter(): void
    {
        $this->validate(['purchaseFilter' => 'required|in:all,with_sales,without_sales']);
        $this->resetLoadedCustomers();
    }

    public function updatedFollowUpFilter(): void
    {
        $this->validate(['followUpFilter' => 'required|in:all,overdue,today,upcoming,none']);
        $this->resetLoadedCustomers();
    }

    public function toggleFilters(): void
    {
        $this->guard();
        $this->showFilters = ! $this->showFilters;
    }

    public function resetFilters(): void
    {
        $this->guard();
        $this->customerTypeFilter = 'all';
        $this->cityFilter = '';
        $this->purchaseFilter = 'all';
        $this->followUpFilter = 'all';
        $this->resetLoadedCustomers();
        $this->resetValidation();
    }

    public function clearDirectory(): void
    {
        $this->guard();
        $this->search = '';
        $this->resetFilters();
    }

    public function loadMore(): void
    {
        $this->guard();
        $this->perPage += 20;
    }

    private function resetLoadedCustomers(): void
    {
        $this->perPage = 20;
        $this->resetPage();
    }

    public function render()
    {
        $this->guard();

        $modules = app(ModuleAccess::class);
        $canSales = $modules->available('Sales') && auth()->user()->can('sales.view');
        $canCrm = $modules->available('Crm') && auth()->user()->can('crm.view');
        $canManageCrm = $canCrm && auth()->user()->can('crm.manage');

        $query = app(CustomerDirectory::class)->search($this->search);

        if ($this->customerTypeFilter !== 'all') {
            $query->where('customer_type', $this->customerTypeFilter);
        }

        if ($this->cityFilter !== '') {
            $query->where('city', $this->cityFilter);
        }

        if ($canSales) {
            $query->addSelect([
                'last_sale_at' => Sale::query()
                    ->select('created_at')
                    ->whereColumn('sales.customer_id', 'customers.id')
                    ->latest('id')
                    ->limit(1),
            ]);

            if ($this->purchaseFilter === 'with_sales') {
                $query->whereExists(fn ($q) => $q->selectRaw('1')->from('sales')->whereColumn('sales.customer_id', 'customers.id'));
            } elseif ($this->purchaseFilter === 'without_sales') {
                $query->whereNotExists(fn ($q) => $q->selectRaw('1')->from('sales')->whereColumn('sales.customer_id', 'customers.id'));
            }
        }

        if ($canCrm) {
            $query->addSelect([
                'next_follow_up_at' => FollowUp::query()
                    ->select('due_at')
                    ->whereColumn('follow_ups.customer_id', 'customers.id')
                    ->where('status', 'open')
                    ->orderBy('due_at')
                    ->limit(1),
            ]);

            if ($this->followUpFilter !== 'all') {
                $todayStart = now('Asia/Tehran')->startOfDay()->utc();
                $tomorrowStart = $todayStart->copy()->addDay();

                $overdueFollowUps = fn ($q) => $q->selectRaw('1')
                    ->from('follow_ups')
                    ->whereColumn('follow_ups.customer_id', 'customers.id')
                    ->where('follow_ups.status', 'open')
                    ->where('follow_ups.due_at', '<', $todayStart);

                $todayFollowUps = fn ($q) => $q->selectRaw('1')
                    ->from('follow_ups')
                    ->whereColumn('follow_ups.customer_id', 'customers.id')
                    ->where('follow_ups.status', 'open')
                    ->where('follow_ups.due_at', '>=', $todayStart)
                    ->where('follow_ups.due_at', '<', $tomorrowStart);

                $upcomingFollowUps = fn ($q) => $q->selectRaw('1')
                    ->from('follow_ups')
                    ->whereColumn('follow_ups.customer_id', 'customers.id')
                    ->where('follow_ups.status', 'open')
                    ->where('follow_ups.due_at', '>=', $tomorrowStart);

                match ($this->followUpFilter) {
                    'overdue' => $query->whereExists($overdueFollowUps),
                    'today' => $query->whereNotExists($overdueFollowUps)->whereExists($todayFollowUps),
                    'upcoming' => $query->whereNotExists($overdueFollowUps)
                        ->whereNotExists($todayFollowUps)
                        ->whereExists($upcomingFollowUps),
                    'none' => $query->whereNotExists(fn ($q) => $q->selectRaw('1')
                        ->from('follow_ups')
                        ->whereColumn('follow_ups.customer_id', 'customers.id')
                        ->where('follow_ups.status', 'open')),
                    default => null,
                };
            }
        }

        $totalCustomers = (clone $query)->count('customers.id');
        $customers = (clone $query)->limit($this->perPage)->get();
        $activeFilterCount = (int) ($this->customerTypeFilter !== 'all')
            + (int) ($this->cityFilter !== '')
            + (int) ($canSales && $this->purchaseFilter !== 'all')
            + (int) ($canCrm && $this->followUpFilter !== 'all');
        $cities = Customer::query()
            ->whereNotNull('city')
            ->where('city', '<>', '')
            ->distinct()
            ->orderBy('city')
            ->pluck('city');

        return view('customers::livewire.customers', [
            'customers' => $customers,
            'totalCustomers' => $totalCustomers,
            'hasMore' => $customers->count() < $totalCustomers,
            'activeFilterCount' => $activeFilterCount,
            'cities' => $cities,
            'canSales' => $canSales,
            'canCrm' => $canCrm,
            'canManageCrm' => $canManageCrm,
            'followUpCustomer' => $this->followUpCustomerId ? Customer::find($this->followUpCustomerId) : null,
        ])->layoutData(['title' => 'مشتریان']);
    }
}

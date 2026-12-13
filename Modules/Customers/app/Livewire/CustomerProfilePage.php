<?php

namespace Modules\Customers\Livewire;

use App\Support\ModuleAccess;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Modules\Core\Livewire\WorkspacePage;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Crm\Actions\CompleteFollowUp;
use Modules\Crm\Actions\CustomerFollowUps;
use Modules\Crm\Actions\SaveFollowUp;
use Modules\Crm\Livewire\FollowUpActivityForms;
use Modules\Customers\Actions\CustomerDirectory;
use Modules\Customers\Actions\SaveCustomer;
use Modules\Customers\Models\CustomerPhoneNumber;
use Modules\Customers\Support\IranProvinces;
use Modules\Sales\Actions\CustomerSalesHistory;
use Morilog\Jalali\Jalalian;

class CustomerProfilePage extends WorkspacePage
{
    #[Locked]
    public string $followUpRequestToken = '';

    #[Locked]
    public ?int $followUpVersion = null;

    use FollowUpActivityForms;

    protected string $module = 'Customers';

    protected string $permission = 'customers.view';

    #[Locked]
    public int $customerId;

    #[Locked]
    public ?int $selectedSaleId = null;

    #[Locked]
    public ?int $editingPhoneId = null;

    #[Locked]
    public ?int $editingFollowUpId = null;

    #[Locked]
    public ?int $selectedFollowUpId = null;

    public string $followUpFilter = 'open';

    public string $activeTab = 'overview';

    public bool $showFollowUpModal = false;

    public bool $showFollowUpDetailModal = false;

    public bool $showCustomerModal = false;

    public array $customerForm = [
        'name' => '',
        'mobile' => '',
        'customer_type' => 'person',
        'email' => '',
        'province' => '',
        'city' => '',
        'address' => '',
        'note' => '',
    ];

    public array $phoneForm = ['type' => 'mobile', 'number' => '', 'label' => ''];

    public array $followUpForm = ['title' => '', 'due_date' => '', 'note' => ''];

    protected function guard(?string $permission = null): void
    {
        parent::guard($permission);
        if (isset($this->customerId)) {
            app(CustomerDirectory::class)->find($this->customerId);
        }
    }

    public function mount(int $customerId = 0): void
    {
        parent::mount();
        $this->customerId = app(CustomerDirectory::class)->find($customerId)->id;
        $this->followUpRequestToken = (string) Str::uuid();
        $this->followUpForm['kind'] = 'task';
        $this->followUpForm['assigned_user_id'] = (string) auth()->id();
        $this->followUpForm['due_date'] = Jalalian::fromCarbon(now('Asia/Tehran'))->format('Y/m/d');
        if (request()->boolean('followup')) {
            WorkspaceAccess::check('Crm', 'crm.view');
            $this->openFollowUpModal();
        }
    }

    public function setTab(string $tab): void
    {
        $this->guard();
        abort_unless(in_array($tab, ['overview', 'purchases', 'followups', 'details'], true), 422);

        if ($tab === 'purchases') {
            WorkspaceAccess::check('Sales', 'sales.view');
        }

        if ($tab === 'followups') {
            WorkspaceAccess::check('Crm', 'crm.view');
        }

        $this->activeTab = $tab;
    }

    public function openCustomerModal(): void
    {
        $this->guard('customers.manage');
        $customer = app(CustomerDirectory::class)->find($this->customerId);
        $this->customerForm = $customer->only(array_keys($this->customerForm));
        $this->resetValidation();
        $this->showCustomerModal = true;
    }

    public function closeCustomerModal(): void
    {
        $this->guard();
        $this->showCustomerModal = false;
        $this->resetValidation();
    }

    public function saveCustomer(): void
    {
        $this->guard('customers.manage');
        try {
            app(SaveCustomer::class)->handle($this->customerForm, $this->customerId);
        } catch (ValidationException $exception) {
            $errors = [];
            foreach ($exception->errors() as $key => $messages) {
                $errors['customerForm.'.$key] = $messages;
            }
            throw ValidationException::withMessages($errors);
        }

        $this->showCustomerModal = false;
        $this->resetValidation();
        $this->notice = 'اطلاعات مشتری ذخیره شد.';
    }

    public function openFollowUpModal(): void
    {
        $this->guard();
        WorkspaceAccess::check('Crm', 'crm.manage');

        $this->editingFollowUpId = null;
        $this->followUpRequestToken = (string) Str::uuid();
        $this->followUpVersion = null;
        $this->selectedFollowUpId = null;
        $this->showFollowUpDetailModal = false;
        $this->followUpForm = [
            'title' => '',
            'kind' => 'task',
            'assigned_user_id' => (string) auth()->id(),
            'due_date' => Jalalian::fromCarbon(now('Asia/Tehran'))->format('Y/m/d'),
            'note' => '',
        ];
        $this->activeTab = 'followups';
        $this->resetValidation();
        $this->showFollowUpModal = true;
    }

    public function closeFollowUpModal(): void
    {
        $this->guard();
        $this->showFollowUpModal = false;
        $this->editingFollowUpId = null;
        $this->resetValidation();
    }

    public function openFollowUpDetails(int $id): void
    {
        $this->guard();
        WorkspaceAccess::check('Crm', 'crm.view');

        $followUp = app(CustomerFollowUps::class)->find($this->customerId, $id);
        $this->selectedFollowUpId = $followUp->id;
        $this->activeTab = 'followups';
        $this->showFollowUpDetailModal = true;
    }

    public function closeFollowUpDetailModal(): void
    {
        $this->guard();
        $this->showFollowUpDetailModal = false;
        $this->selectedFollowUpId = null;
    }

    public function editFollowUp(int $id): void
    {
        $this->guard();
        WorkspaceAccess::check('Crm', 'crm.manage');

        $followUp = app(CustomerFollowUps::class)->find($this->customerId, $id);
        $this->editingFollowUpId = $followUp->id;
        $this->followUpVersion = $followUp->version;
        $this->followUpForm = [
            'title' => $followUp->title,
            'kind' => $followUp->kind,
            'assigned_user_id' => $followUp->assigned_user_id,
            'due_date' => Jalalian::fromCarbon($followUp->due_at->copy()->timezone('Asia/Tehran'))->format('Y/m/d'),
            'note' => $followUp->note ?? '',
        ];
        $this->showFollowUpDetailModal = false;
        $this->resetValidation();
        $this->showFollowUpModal = true;
    }

    public function newPhone(): void
    {
        $this->guard('customers.manage');
        $this->editingPhoneId = null;
        $this->phoneForm = ['type' => 'mobile', 'number' => '', 'label' => ''];
        $this->resetValidation();
    }

    public function editPhone(int $id): void
    {
        $this->guard('customers.manage');
        $phone = CustomerPhoneNumber::where('customer_id', $this->customerId)->findOrFail($id);
        $this->editingPhoneId = $phone->id;
        $this->phoneForm = ['type' => $phone->type, 'number' => $phone->number_normalized, 'label' => $phone->label ?? ''];
        $this->resetValidation();
    }

    public function savePhone(): void
    {
        $this->guard('customers.manage');
        $customer = app(CustomerDirectory::class)->find($this->customerId);
        $this->phoneForm['number'] = preg_replace('/[\s\-().]/u', '', WorkspaceAccess::digits($this->phoneForm['number'] ?? ''));
        $type = $this->phoneForm['type'] ?? '';
        $rule = $type === 'mobile' ? '/^09[0-9]{9}$/' : '/^0[0-9]{9,11}$/';
        $data = $this->validate([
            'phoneForm.type' => 'required|in:mobile,landline,work,other',
            'phoneForm.number' => ['required', 'regex:'.$rule, Rule::notIn([$customer->mobile]), Rule::unique('customer_phone_numbers', 'number_normalized')->where('customer_id', $customer->id)->ignore($this->editingPhoneId)],
            'phoneForm.label' => 'nullable|string|max:60',
        ])['phoneForm'];
        $phone = $this->editingPhoneId ? $customer->phoneNumbers()->findOrFail($this->editingPhoneId) : new CustomerPhoneNumber;
        $phone->fill(['type' => $data['type'], 'number_normalized' => $data['number'], 'label' => $data['label'] ?? null]);
        $customer->phoneNumbers()->save($phone);
        $this->newPhone();
        $this->notice = 'شماره تماس ذخیره شد.';
    }

    public function removePhone(int $id): void
    {
        $this->guard('customers.manage');
        CustomerPhoneNumber::where('customer_id', $this->customerId)->findOrFail($id)->delete();
        $this->newPhone();
        $this->notice = 'شماره فرعی حذف شد.';
    }

    public function selectReceipt(int $id): void
    {
        $this->guard();
        app(CustomerSalesHistory::class)->receipt($this->customerId, $id);
        $this->selectedSaleId = $id;
    }

    public function closeReceipt(): void
    {
        $this->guard();
        $this->selectedSaleId = null;
    }

    public function saveFollowUp(): void
    {
        $this->guard();
        WorkspaceAccess::check('Crm', 'crm.manage');

        if ($this->editingFollowUpId) {
            app(CustomerFollowUps::class)->find($this->customerId, $this->editingFollowUpId);
        }

        try {
            app(SaveFollowUp::class)->handle(
                [...$this->followUpForm, 'customer_id' => $this->customerId, 'request_token' => $this->followUpRequestToken, 'version' => $this->followUpVersion],
                $this->editingFollowUpId
            );
        } catch (ValidationException $exception) {
            $errors = [];
            foreach ($exception->errors() as $key => $messages) {
                $errors[str_replace('form.', 'followUpForm.', $key)] = $messages;
            }

            throw ValidationException::withMessages($errors);
        }

        $this->showFollowUpModal = false;
        $this->editingFollowUpId = null;
        $this->followUpForm = [
            'title' => '',
            'kind' => 'task',
            'assigned_user_id' => (string) auth()->id(),
            'due_date' => Jalalian::fromCarbon(now('Asia/Tehran'))->format('Y/m/d'),
            'note' => '',
        ];
        $this->followUpFilter = 'open';
        $this->resetPage('followUpsPage');
        $this->resetValidation();
        $this->followUpRequestToken = (string) Str::uuid();
        $this->notice = 'پیگیری در پروندهٔ همین مشتری ثبت شد.';
    }

    public function completeFollowUp(int $id): void
    {
        $this->guard();
        WorkspaceAccess::check('Crm', 'crm.manage');
        app(CompleteFollowUp::class)->handle($id, $this->customerId);
        $this->notice = 'پیگیری انجام شد.';
    }

    public function updatedFollowUpFilter(): void
    {
        $this->guard();
        WorkspaceAccess::check('Crm', 'crm.view');
        $this->validate(['followUpFilter' => 'required|in:all,open,done,overdue,today,upcoming']);
        $this->resetPage('followUpsPage');
    }

    public function render()
    {
        $this->guard();
        $customer = app(CustomerDirectory::class)->find($this->customerId)->load('phoneNumbers');
        $modules = app(ModuleAccess::class);
        $canSales = $modules->available('Sales') && auth()->user()->can('sales.view');
        $canCrm = $modules->available('Crm') && auth()->user()->can('crm.view');
        $canManageCrm = $canCrm && auth()->user()->can('crm.manage');
        $canManageCustomer = auth()->user()->can('customers.manage');

        $summary = null;
        $summaryError = '';

        if ($canSales) {
            try {
                $summary = app(CustomerSalesHistory::class)->summary($customer->id);
            } catch (ValidationException $exception) {
                $summaryError = $exception->errors()['profileTotals'][0] ?? throw $exception;
            }
        }

        $purchases = $canSales ? app(CustomerSalesHistory::class)->purchases($customer->id) : null;
        $refunds = $canSales ? app(CustomerSalesHistory::class)->refunds($customer->id) : null;
        $followUpAction = app(CustomerFollowUps::class);
        $followUpSummary = $canCrm ? $followUpAction->summary($customer->id) : null;
        $followUpFilter = in_array($this->followUpFilter, ['all', 'open', 'done', 'overdue', 'today', 'upcoming'], true)
            ? $this->followUpFilter
            : 'open';
        $followUps = $canCrm ? $followUpAction->paginate($customer->id, $followUpFilter) : null;
        $recentFollowUps = $canCrm ? $followUpAction->recent($customer->id, 5) : collect();
        $selectedFollowUp = $canCrm && $this->showFollowUpDetailModal && $this->selectedFollowUpId
            ? app(CustomerFollowUps::class)->find($customer->id, $this->selectedFollowUpId)
            : null;

        $activities = collect();

        if ($purchases) {
            foreach ($purchases->getCollection()->take(3) as $sale) {
                $activities->push([
                    'kind' => 'sale',
                    'title' => 'ثبت فاکتور شماره '.$sale->invoice_number,
                    'meta' => Jalalian::fromCarbon($sale->created_at->copy()->timezone('Asia/Tehran'))->format('Y/m/d'),
                    'amount' => $sale->total_toman,
                    'status' => null,
                    'occurred_at' => $sale->created_at,
                ]);
            }
        }

        foreach ($recentFollowUps as $followUp) {
            $activities->push([
                'kind' => 'followup',
                'title' => $followUp->title,
                'meta' => 'پیگیری · موعد '.Jalalian::fromCarbon($followUp->due_at->copy()->timezone('Asia/Tehran'))->format('Y/m/d'),
                'amount' => null,
                'status' => $followUp->status,
                'occurred_at' => $followUp->updated_at,
            ]);
        }

        $activities = $activities->sortByDesc('occurred_at')->take(5)->values();

        return view('customers::livewire.customer-profile', [
            'customer' => $customer,
            'provinces' => IranProvinces::all(),
            'canSales' => $canSales,
            'canCreateSales' => $canSales && auth()->user()->can('sales.manage'),
            'canCrm' => $canCrm,
            'canManageCrm' => $canManageCrm,
            'canManageCustomer' => $canManageCustomer,
            'summary' => $summary,
            'summaryError' => $summaryError,
            'purchases' => $purchases,
            'refunds' => $refunds,
            'selectedSale' => $canSales && $this->selectedSaleId
                ? app(CustomerSalesHistory::class)->receipt($customer->id, $this->selectedSaleId)
                : null,
            'followUpSummary' => $followUpSummary,
            'followUps' => $followUps,
            'recentFollowUps' => $recentFollowUps,
            'selectedFollowUp' => $selectedFollowUp,
            'activities' => $activities,
        ])->layoutData(['title' => 'پروندهٔ مشتری']);
    }
}

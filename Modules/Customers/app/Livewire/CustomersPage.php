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

    public string $filter = 'all';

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

    public function updatedFilter(): void
    {
        $this->guard();
        $this->validate(['filter' => 'required|in:all,with_sales,without_sales']);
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

        if ($canSales) {
            $query->addSelect([
                'last_sale_at' => Sale::query()
                    ->select('created_at')
                    ->whereColumn('sales.customer_id', 'customers.id')
                    ->latest('id')
                    ->limit(1),
            ]);

            if ($this->filter === 'with_sales') {
                $query->whereExists(fn ($q) => $q->selectRaw('1')->from('sales')->whereColumn('sales.customer_id', 'customers.id'));
            } elseif ($this->filter === 'without_sales') {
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
        }

        return view('customers::livewire.customers', [
            'customers' => $query->paginate(12),
            'canSales' => $canSales,
            'canCrm' => $canCrm,
            'canManageCrm' => $canManageCrm,
            'followUpCustomer' => $this->followUpCustomerId ? Customer::find($this->followUpCustomerId) : null,
        ])->layoutData(['title' => 'مشتریان']);
    }
}

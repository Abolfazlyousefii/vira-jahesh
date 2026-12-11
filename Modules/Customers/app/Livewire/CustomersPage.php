<?php

namespace Modules\Customers\Livewire;

use App\Support\ModuleAccess;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Modules\Core\Livewire\WorkspacePage;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Crm\Actions\CustomerFollowUps;
use Modules\Crm\Actions\SaveFollowUp;
use Modules\Customers\Actions\CustomerDirectory;
use Modules\Customers\Actions\SaveCustomer;
use Modules\Customers\Support\IranProvinces;
use Modules\Sales\Actions\CustomerSalesHistory;
use Morilog\Jalali\Jalalian;

class CustomersPage extends WorkspacePage
{
    #[Locked]
    public string $followUpRequestToken = '';

    #[Locked]
    public ?int $followUpVersion = null;

    protected string $module = 'Customers';

    protected string $permission = 'customers.view';

    #[Locked]
    public ?int $editingId = null;

    #[Locked]
    public ?int $followUpCustomerId = null;

    public bool $showForm = false;

    public bool $showFollowUpForm = false;

    public string $provinceFilter = '';

    public string $purchaseFilter = 'all';

    public string $followUpFilter = 'all';

    public string $purchaseFrom = '';

    public string $purchaseTo = '';

    public bool $showPurchaseCalendar = false;

    #[Locked]
    public int $purchaseCalendarYear = 1405;

    #[Locked]
    public int $purchaseCalendarMonth = 1;

    #[Locked]
    public string $purchaseRangeStage = 'start';

    #[Locked]
    public int $perPage = 20;

    public array $form = ['name' => '', 'mobile' => '', 'customer_type' => 'person', 'email' => '', 'province' => '', 'city' => '', 'address' => '', 'note' => ''];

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
        try {
            app(SaveCustomer::class)->handle($this->form, $this->editingId);
        } catch (ValidationException $exception) {
            $errors = [];
            foreach ($exception->errors() as $key => $messages) {
                $errors['form.'.$key] = $messages;
            }
            throw ValidationException::withMessages($errors);
        }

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
        $this->followUpRequestToken = (string) Str::uuid();
        $this->followUpForm = [
            'title' => '',
            'kind' => 'task',
            'assigned_user_id' => (string) auth()->id(),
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
                'request_token' => $this->followUpRequestToken,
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

    public function updatedProvinceFilter(): void
    {
        $this->guard();
        $this->validate(['provinceFilter' => [Rule::in(['', ...IranProvinces::all()])]]);
        $this->resetLoadedCustomers();
    }

    public function updatedPurchaseFilter(): void
    {
        $this->guard();
        WorkspaceAccess::check('Sales', 'sales.view');
        $this->validate(['purchaseFilter' => 'required|in:all,with_sales,without_sales']);

        if ($this->purchaseFilter === 'without_sales') {
            $this->purchaseFrom = '';
            $this->purchaseTo = '';
            $this->showPurchaseCalendar = false;
        } elseif ($this->purchaseFrom !== '' || $this->purchaseTo !== '') {
            $this->purchaseFilter = 'with_sales';
        }

        $this->resetLoadedCustomers();
    }

    public function updatedPurchaseFrom($value): void
    {
        $this->guard();
        WorkspaceAccess::check('Sales', 'sales.view');
        $this->purchaseFrom = WorkspaceAccess::digits(is_string($value) ? $value : '');
        $this->validatePurchaseRange();

        if ($this->purchaseFrom !== '') {
            $this->purchaseFilter = 'with_sales';
        }

        $this->resetLoadedCustomers();
    }

    public function updatedPurchaseTo($value): void
    {
        $this->guard();
        WorkspaceAccess::check('Sales', 'sales.view');
        $this->purchaseTo = WorkspaceAccess::digits(is_string($value) ? $value : '');
        $this->validatePurchaseRange();

        if ($this->purchaseTo !== '') {
            $this->purchaseFilter = 'with_sales';
        }

        $this->resetLoadedCustomers();
    }

    public function updatedFollowUpFilter(): void
    {
        $this->guard();
        WorkspaceAccess::check('Crm', 'crm.view');
        $this->validate(['followUpFilter' => 'required|in:all,overdue,today,upcoming,none']);
        $this->resetLoadedCustomers();
    }

    public function openPurchaseCalendar(): void
    {
        $this->guard();
        WorkspaceAccess::check('Sales', 'sales.view');

        $date = $this->purchaseFrom !== ''
            ? Jalalian::fromFormat('Y/m/d', WorkspaceAccess::digits($this->purchaseFrom))
            : Jalalian::fromCarbon(Carbon::now('Asia/Tehran'));

        $this->purchaseCalendarYear = $date->getYear();
        $this->purchaseCalendarMonth = $date->getMonth();
        $this->purchaseRangeStage = $this->purchaseFrom !== '' && $this->purchaseTo === '' ? 'end' : 'start';
        $this->showPurchaseCalendar = true;
    }

    public function closePurchaseCalendar(): void
    {
        $this->guard();
        $this->showPurchaseCalendar = false;
        $this->purchaseRangeStage = 'start';
    }

    public function changePurchaseCalendarMonth(int $direction): void
    {
        $this->guard();
        WorkspaceAccess::check('Sales', 'sales.view');
        abort_unless(in_array($direction, [-1, 1], true), 422);

        $index = $this->purchaseCalendarYear * 12 + $this->purchaseCalendarMonth - 1 + $direction;
        $year = intdiv($index, 12);
        abort_unless($year >= 1300 && $year <= 1499, 422);

        $this->purchaseCalendarYear = $year;
        $this->purchaseCalendarMonth = $index % 12 + 1;
    }

    public function selectPurchaseCalendarDay(int $day): void
    {
        $this->guard();
        WorkspaceAccess::check('Sales', 'sales.view');

        $calendar = $this->purchaseCalendarData();
        abort_unless($day >= 1 && $day <= $calendar['days'], 422);

        $date = sprintf('%04d/%02d/%02d', $this->purchaseCalendarYear, $this->purchaseCalendarMonth, $day);

        if ($this->purchaseRangeStage === 'start' || $this->purchaseFrom === '' || $this->purchaseTo !== '') {
            $this->purchaseFrom = $date;
            $this->purchaseTo = '';
            $this->purchaseRangeStage = 'end';
        } elseif ($date < $this->purchaseFrom) {
            $this->purchaseFrom = $date;
            $this->purchaseTo = '';
        } else {
            $this->purchaseTo = $date;
            $this->purchaseRangeStage = 'start';
            $this->showPurchaseCalendar = false;
        }

        $this->purchaseFilter = 'with_sales';
        $this->validatePurchaseRange();
        $this->resetLoadedCustomers();
    }

    public function setPurchasePreset(string $preset): void
    {
        $this->guard();
        WorkspaceAccess::check('Sales', 'sales.view');

        $today = Carbon::now('Asia/Tehran')->startOfDay();
        $start = match ($preset) {
            'last_7_days' => $today->copy()->subDays(6),
            'last_30_days' => $today->copy()->subDays(29),
            'last_3_months' => $today->copy()->subMonthsNoOverflow(3),
            'this_year' => Carbon::createFromFormat(
                '!Y-m-d',
                Jalalian::fromFormat('Y/m/d', sprintf('%04d/01/01', Jalalian::fromCarbon($today)->getYear()))->toCarbon()->format('Y-m-d'),
                'Asia/Tehran'
            ),
            default => abort(422),
        };

        $this->purchaseFrom = Jalalian::fromCarbon($start)->format('Y/m/d');
        $this->purchaseTo = Jalalian::fromCarbon($today)->format('Y/m/d');
        $this->purchaseFilter = 'with_sales';
        $this->purchaseRangeStage = 'start';
        $this->showPurchaseCalendar = false;
        $this->resetValidation();
        $this->resetLoadedCustomers();
    }

    public function clearPurchaseRange(): void
    {
        $this->guard();
        WorkspaceAccess::check('Sales', 'sales.view');
        $this->purchaseFrom = '';
        $this->purchaseTo = '';
        $this->purchaseRangeStage = 'start';
        $this->showPurchaseCalendar = false;
        $this->resetValidation();
        $this->resetLoadedCustomers();
    }

    public function resetFilters(): void
    {
        $this->guard();
        $this->provinceFilter = '';
        $this->purchaseFilter = 'all';
        $this->purchaseFrom = '';
        $this->purchaseTo = '';
        $this->followUpFilter = 'all';
        $this->showPurchaseCalendar = false;
        $this->purchaseRangeStage = 'start';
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

    private function validatePurchaseRange(): void
    {
        $dateRule = ['regex:/^1[34][0-9]{2}\\/(?:0[1-9]|1[0-2])\\/(?:0[1-9]|[12][0-9]|3[01])$/'];
        $rules = [];

        if ($this->purchaseFrom !== '') {
            $rules['purchaseFrom'] = $dateRule;
        }

        if ($this->purchaseTo !== '') {
            $rules['purchaseTo'] = $dateRule;
        }

        if ($rules !== []) {
            $this->validate($rules);
        }

        $from = $this->purchaseFrom !== '' ? $this->parseJalaliDate($this->purchaseFrom, 'purchaseFrom') : null;
        $to = $this->purchaseTo !== '' ? $this->parseJalaliDate($this->purchaseTo, 'purchaseTo') : null;

        if ($from && $to && $from->gt($to)) {
            throw ValidationException::withMessages(['purchaseTo' => 'تاریخ پایان باید بعد از تاریخ شروع باشد.']);
        }
    }

    private function parseJalaliDate(string $date, string $field): Carbon
    {
        $date = WorkspaceAccess::digits($date);

        try {
            $jalali = Jalalian::fromFormat('Y/m/d', $date);

            if ($jalali->format('Y/m/d') !== $date) {
                throw new \InvalidArgumentException;
            }
        } catch (\Throwable) {
            throw ValidationException::withMessages([$field => 'تاریخ شمسی معتبر وارد کنید.']);
        }

        return Carbon::createFromFormat('!Y-m-d', $jalali->toCarbon()->format('Y-m-d'), 'Asia/Tehran');
    }

    private function purchaseCalendarData(): array
    {
        $date = Jalalian::fromFormat('Y/m/d', sprintf('%04d/%02d/01', $this->purchaseCalendarYear, $this->purchaseCalendarMonth))->toCarbon();
        $nextYear = $this->purchaseCalendarMonth === 12 ? $this->purchaseCalendarYear + 1 : $this->purchaseCalendarYear;
        $nextMonth = $this->purchaseCalendarMonth === 12 ? 1 : $this->purchaseCalendarMonth + 1;
        $next = Jalalian::fromFormat('Y/m/d', sprintf('%04d/%02d/01', $nextYear, $nextMonth))->toCarbon();
        $start = Carbon::createFromFormat('!Y-m-d', $date->format('Y-m-d'), 'Asia/Tehran');
        $end = Carbon::createFromFormat('!Y-m-d', $next->format('Y-m-d'), 'Asia/Tehran');

        return [
            'days' => (int) $start->diffInDays($end),
            'offset' => ($start->dayOfWeek + 1) % 7,
            'year' => $this->purchaseCalendarYear,
            'month' => $this->purchaseCalendarMonth,
        ];
    }

    public function render()
    {
        $this->guard();

        $modules = app(ModuleAccess::class);
        $canSales = $modules->available('Sales') && auth()->user()->can('sales.view');
        $canCrm = $modules->available('Crm') && auth()->user()->can('crm.view');
        $canManageCrm = $canCrm && auth()->user()->can('crm.manage');

        $query = app(CustomerDirectory::class)->search($this->search);

        if ($this->provinceFilter !== '') {
            $query->where('province', $this->provinceFilter);
        }

        if ($canSales) {
            $sales = app(CustomerSalesHistory::class)->directoryQuery()->whereColumn('sales.customer_id', 'customers.id');
            $query->addSelect(['last_sale_at' => (clone $sales)->select('created_at')->latest('id')->limit(1)]);
            if ($this->purchaseFilter === 'with_sales') {
                $query->whereExists((clone $sales)->selectRaw('1')->toBase());
            } elseif ($this->purchaseFilter === 'without_sales') {
                $query->whereNotExists((clone $sales)->selectRaw('1')->toBase());
            }
            if ($this->purchaseFrom !== '' || $this->purchaseTo !== '') {
                $from = $this->purchaseFrom !== '' ? $this->parseJalaliDate($this->purchaseFrom, 'purchaseFrom')->utc() : null;
                $to = $this->purchaseTo !== '' ? $this->parseJalaliDate($this->purchaseTo, 'purchaseTo')->addDay()->utc() : null;
                $query->whereExists((clone $sales)->selectRaw('1')
                    ->when($from, fn ($q) => $q->where('created_at', '>=', $from))
                    ->when($to, fn ($q) => $q->where('created_at', '<', $to))->toBase());
            }
        }
        if ($canCrm) {
            $open = app(CustomerFollowUps::class)->directoryQuery()->whereColumn('follow_ups.customer_id', 'customers.id')->where('status', 'open');
            $query->addSelect(['next_follow_up_at' => (clone $open)->select('due_at')->orderBy('due_at')->limit(1)]);
            if ($this->followUpFilter !== 'all') {
                $todayStart = now('Asia/Tehran')->startOfDay()->utc();
                $tomorrowStart = $todayStart->copy()->addDay();
                $overdue = (clone $open)->selectRaw('1')->where('due_at', '<', $todayStart)->toBase();
                $today = (clone $open)->selectRaw('1')->where('due_at', '>=', $todayStart)->where('due_at', '<', $tomorrowStart)->toBase();
                $future = (clone $open)->selectRaw('1')->where('due_at', '>=', $tomorrowStart)->toBase();
                match ($this->followUpFilter) {
                    'overdue' => $query->whereExists($overdue),
                    'today' => $query->whereNotExists($overdue)->whereExists($today),
                    'upcoming' => $query->whereNotExists($overdue)->whereNotExists($today)->whereExists($future),
                    'none' => $query->whereNotExists((clone $open)->selectRaw('1')->toBase()),
                    default => null,
                };
            }
        }

        $totalCustomers = (clone $query)->count('customers.id');
        $customers = (clone $query)->limit($this->perPage)->get();
        $activeFilterCount = (int) ($this->provinceFilter !== '')
            + (int) ($canSales && ($this->purchaseFilter !== 'all' || $this->purchaseFrom !== '' || $this->purchaseTo !== ''))
            + (int) ($canCrm && $this->followUpFilter !== 'all');
        $purchaseCalendar = $this->showPurchaseCalendar ? $this->purchaseCalendarData() : null;

        return view('customers::livewire.customers', [
            'customers' => $customers,
            'totalCustomers' => $totalCustomers,
            'hasMore' => $customers->count() < $totalCustomers,
            'activeFilterCount' => $activeFilterCount,
            'provinces' => IranProvinces::all(),
            'purchaseCalendar' => $purchaseCalendar,
            'purchaseCalendarMonths' => ['فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور', 'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند'],
            'canSales' => $canSales,
            'canCrm' => $canCrm,
            'canManageCrm' => $canManageCrm,
            'followUpCustomer' => $this->followUpCustomerId ? app(CustomerDirectory::class)->visible()->find($this->followUpCustomerId) : null,
        ])->layoutData(['title' => 'مشتریان']);
    }
}

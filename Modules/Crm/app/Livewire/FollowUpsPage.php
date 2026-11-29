<?php

namespace Modules\Crm\Livewire;

use Illuminate\Support\Carbon;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Modules\Core\Livewire\WorkspacePage;
use Modules\Core\Models\Employee;
use Modules\Core\Support\SalesResponsibilityAccess;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Crm\Actions\CompleteFollowUp;
use Modules\Crm\Actions\SaveFollowUp;
use Modules\Crm\Models\FollowUp;
use Modules\Customers\Actions\CustomerDirectory;
use Morilog\Jalali\Jalalian;

class FollowUpsPage extends WorkspacePage
{
    protected string $module = 'Crm';

    protected string $permission = 'crm.view';

    #[Locked]
    public ?int $editingId = null;

    #[Locked]
    public bool $showForm = false;

    #[Url(as: 'status', except: 'open')]
    public string $filter = 'open';

    #[Url(as: 'scope', except: 'mine')]
    public string $scope = 'mine';

    #[Url(as: 'bucket', except: 'all')]
    public string $bucket = 'all';

    public string $customerSearch = '';

    #[Locked]
    public bool $showCustomerResults = false;

    public int $calendarYear = 1405;

    public int $calendarMonth = 1;

    public ?string $selectedDate = null;

    public array $form = ['customer_id' => '', 'title' => '', 'due_date' => '', 'note' => ''];

    public function mount(): void
    {
        parent::mount();
        $today = Jalalian::fromCarbon(now('Asia/Tehran'));
        $this->calendarYear = (int) $today->format('Y');
        $this->calendarMonth = (int) $today->format('m');
    }

    private function teamUserIds(): array
    {
        $user = auth()->user();
        if ($user?->is_active !== true) {
            return [];
        }

        if ($user->hasRole('owner')) {
            return Employee::where('is_active', true)->whereNotNull('user_id')->where('user_id', '!=', $user->id)
                ->pluck('user_id')->map(fn ($id) => (int) $id)->all();
        }

        $employee = Employee::where('user_id', $user->id)->where('is_active', true)->first();
        if ($employee === null) {
            return [];
        }

        $employees = Employee::where('is_active', true)->get(['id', 'user_id', 'manager_id']);
        $frontier = [(int) $employee->id];
        $descendants = [];
        while ($frontier !== []) {
            $frontier = $employees->whereIn('manager_id', $frontier)->pluck('id')->map(fn ($id) => (int) $id)
                ->diff($descendants)->values()->all();
            $descendants = array_values(array_unique([...$descendants, ...$frontier]));
        }

        return $employees->whereIn('id', $descendants)->pluck('user_id')->filter()
            ->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    private function availableScopes(): array
    {
        $user = auth()->user();
        $scopes = ['mine'];
        if ($this->teamUserIds() !== []) {
            $scopes[] = 'team';
        }

        $employee = $user ? Employee::where('user_id', $user->id)->first() : null;
        $canSeeAll = $user?->is_active && ($user->hasRole('owner') || $employee === null || ($employee->is_active && app(SalesResponsibilityAccess::class)->isSeller($employee) === false));
        if ($canSeeAll) {
            $scopes[] = 'all';
        }

        return $scopes;
    }

    private function scopeQuery()
    {
        abort_unless(in_array($this->scope, $this->availableScopes(), true), 403);
        $query = FollowUp::visible();

        return match ($this->scope) {
            'mine' => $query->where('user_id', auth()->id()),
            'team' => $query->whereIn('user_id', array_values(array_unique([(int) auth()->id(), ...$this->teamUserIds()]))),
            'all' => $query,
            default => abort(403),
        };
    }

    public function create(): void
    {
        $this->guard('crm.manage');
        $this->reset('editingId', 'form', 'notice', 'customerSearch', 'showCustomerResults');
        $this->form['due_date'] = Jalalian::fromCarbon(now('Asia/Tehran'))->format('Y/m/d');
        $this->resetValidation();
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $this->guard('crm.manage');
        $followup = $this->scopeQuery()->findOrFail($id);
        $this->editingId = $id;
        $this->form = $followup->only(['customer_id', 'title', 'note']);
        $this->form['due_date'] = Jalalian::fromCarbon($followup->due_at->timezone('Asia/Tehran'))->format('Y/m/d');
        $this->customerSearch = $followup->customer->name;
        $this->showCustomerResults = false;
        $this->resetValidation();
        $this->showForm = true;
    }

    public function updatedCustomerSearch(): void
    {
        $this->form['customer_id'] = '';
        $this->showCustomerResults = mb_strlen(trim($this->customerSearch)) >= 2;
        $this->resetValidation('form.customer_id');
    }

    public function selectCustomer(int $customerId): void
    {
        $this->guard('crm.manage');
        $customer = app(CustomerDirectory::class)->find($customerId);
        $this->form['customer_id'] = (string) $customer->id;
        $this->customerSearch = $customer->name;
        $this->showCustomerResults = false;
        $this->resetValidation('form.customer_id');
    }

    public function clearCustomerSearch(): void
    {
        $this->customerSearch = '';
        $this->form['customer_id'] = '';
        $this->showCustomerResults = false;
        $this->resetValidation('form.customer_id');
    }

    public function clearSelectedCustomer(): void
    {
        $this->clearCustomerSearch();
    }

    public function closeForm(): void
    {
        $this->showForm = false;
        $this->showCustomerResults = false;
    }

    public function save(): void
    {
        $this->guard('crm.manage');
        if ($this->editingId) {
            $this->scopeQuery()->findOrFail($this->editingId);
        }
        app(SaveFollowUp::class)->handle($this->form, $this->editingId);
        $this->showForm = false;
        $this->showCustomerResults = false;
        $this->customerSearch = '';
        $this->bucket = 'all';
        $this->selectedDate = null;
        $this->filter = 'open';
        $this->notice = 'پیگیری ذخیره شد.';
    }

    public function complete(int $id): void
    {
        $this->guard('crm.manage');
        $this->scopeQuery()->findOrFail($id);
        app(CompleteFollowUp::class)->handle($id);
        $this->notice = 'پیگیری انجام شد.';
    }

    public function setScope(string $scope): void
    {
        abort_unless(in_array($scope, $this->availableScopes(), true), 403);
        $this->scope = $scope;
        $this->resetPage();
    }

    public function selectBucket(string $bucket): void
    {
        abort_unless(in_array($bucket, ['overdue', 'today', 'future'], true), 422);
        $this->bucket = $this->bucket === $bucket ? 'all' : $bucket;
        $this->filter = 'open';
        $this->selectedDate = null;
        $this->resetPage();
    }

    public function changeCalendarMonth(int $direction): void
    {
        abort_unless(in_array($direction, [-1, 1], true), 422);
        $this->calendarMonth += $direction;
        if ($this->calendarMonth < 1) {
            $this->calendarMonth = 12;
            $this->calendarYear--;
        } elseif ($this->calendarMonth > 12) {
            $this->calendarMonth = 1;
            $this->calendarYear++;
        }
        abort_unless($this->calendarYear >= 1300 && $this->calendarYear <= 1499, 422);
        $this->selectedDate = null;
        $this->bucket = 'all';
        $this->resetPage();
    }

    public function selectDate(string $date): void
    {
        $date = WorkspaceAccess::digits($date);
        try {
            abort_unless(Jalalian::fromFormat('Y/m/d', $date)->format('Y/m/d') === $date, 422);
        } catch (\Throwable) {
            abort(422);
        }
        $this->selectedDate = $date;
        $this->bucket = 'all';
        $this->filter = 'open';
        $this->resetPage();
    }

    public function clearDateSelection(): void
    {
        $this->selectedDate = null;
        $this->resetPage();
    }

    public function updatedFilter(): void
    {
        if ($this->filter !== 'open') {
            $this->bucket = 'all';
        }
        $this->resetPage();
    }

    public function updatedScope(): void
    {
        $this->resetPage();
    }

    public function updatedBucket(): void
    {
        $this->resetPage();
    }

    public function render()
    {
        $this->guard();
        abort_if($this->showForm && ! auth()->user()->can('crm.manage'), 403);

        $customerOptions = collect();
        $selectedCustomer = null;
        if ($this->showForm) {
            $customerDirectory = app(CustomerDirectory::class);
            $selectedCustomerId = (int) ($this->form['customer_id'] ?? 0);
            if ($selectedCustomerId > 0) {
                $selectedCustomer = $customerDirectory->find($selectedCustomerId);
            }
            if ($this->showCustomerResults && mb_strlen(trim($this->customerSearch)) >= 2) {
                $customerOptions = $customerDirectory->options($this->customerSearch);
            }
        }

        $availableScopes = $this->availableScopes();
        abort_unless(in_array($this->scope, $availableScopes, true), 403);
        abort_unless(in_array($this->filter, ['open', 'done', 'all'], true), 422);
        abort_unless(in_array($this->bucket, ['all', 'overdue', 'today', 'future'], true), 422);
        abort_unless($this->calendarYear >= 1300 && $this->calendarYear <= 1499 && $this->calendarMonth >= 1 && $this->calendarMonth <= 12, 422);

        $today = Carbon::now('Asia/Tehran')->startOfDay();
        $todayUtc = $today->copy()->utc();
        $tomorrowUtc = $today->copy()->addDay()->utc();
        $todayJalali = Jalalian::fromCarbon($today)->format('Y/m/d');
        $tomorrowJalali = Jalalian::fromCarbon($today->copy()->addDay())->format('Y/m/d');
        $base = $this->scopeQuery();
        $open = (clone $base)->where('status', 'open');
        $metrics = [
            'overdue' => (clone $open)->where('due_at', '<', $todayUtc)->count(),
            'today' => (clone $open)->where('due_at', '>=', $todayUtc)->where('due_at', '<', $tomorrowUtc)->count(),
            'future' => (clone $open)->where('due_at', '>=', $tomorrowUtc)->count(),
        ];

        $query = clone $base;
        if ($this->filter !== 'all') {
            $query->where('status', $this->filter);
        }
        if ($this->bucket !== 'all') {
            $query->where('status', 'open')
                ->when($this->bucket === 'overdue', fn ($q) => $q->where('due_at', '<', $todayUtc))
                ->when($this->bucket === 'today', fn ($q) => $q->where('due_at', '>=', $todayUtc)->where('due_at', '<', $tomorrowUtc))
                ->when($this->bucket === 'future', fn ($q) => $q->where('due_at', '>=', $tomorrowUtc));
        }
        if ($this->selectedDate !== null) {
            try {
                $jalali = Jalalian::fromFormat('Y/m/d', WorkspaceAccess::digits($this->selectedDate));
                abort_unless($jalali->format('Y/m/d') === WorkspaceAccess::digits($this->selectedDate), 422);
                $start = Carbon::createFromFormat('!Y-m-d', $jalali->toCarbon()->format('Y-m-d'), 'Asia/Tehran');
                $query->where('due_at', '>=', $start->copy()->utc())->where('due_at', '<', $start->copy()->addDay()->utc());
            } catch (\Throwable) {
                abort(422);
            }
        }

        $search = str_replace(['%', '_'], '', WorkspaceAccess::digits(mb_substr(trim($this->search), 0, 160)));
        $query->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
            ->where('title', 'like', '%'.$search.'%')
            ->orWhereHas('customer', fn ($customer) => $customer->where('name', 'like', '%'.$search.'%')->orWhere('mobile', 'like', '%'.$search.'%'))
            ->orWhereHas('user', fn ($user) => $user->where('name', 'like', '%'.$search.'%'))
        ));

        $followups = $query->with(['customer', 'user'])->orderBy('due_at')->orderBy('id')->paginate(40);
        $groups = $followups->getCollection()->groupBy(fn (FollowUp $item) => Jalalian::fromCarbon($item->due_at->timezone('Asia/Tehran'))->format('Y/m/d'));
        $labels = [];
        foreach ($groups as $date => $items) {
            $labels[$date] = $date === $todayJalali ? 'امروز' : ($date === $tomorrowJalali ? 'فردا' : ($date < $todayJalali ? 'عقب‌افتاده · '.$date : $date));
        }

        $first = Jalalian::fromFormat('Y/m/d', sprintf('%04d/%02d/01', $this->calendarYear, $this->calendarMonth));
        $start = Carbon::createFromFormat('!Y-m-d', $first->toCarbon()->format('Y-m-d'), 'Asia/Tehran');
        $nextYear = $this->calendarMonth === 12 ? $this->calendarYear + 1 : $this->calendarYear;
        $nextMonth = $this->calendarMonth === 12 ? 1 : $this->calendarMonth + 1;
        $last = Jalalian::fromFormat('Y/m/d', sprintf('%04d/%02d/01', $nextYear, $nextMonth));
        $end = Carbon::createFromFormat('!Y-m-d', $last->toCarbon()->format('Y-m-d'), 'Asia/Tehran');
        $calendarQuery = clone $base;
        if ($this->filter !== 'all') {
            $calendarQuery->where('status', $this->filter);
        }
        $counts = [];
        foreach ($calendarQuery->where('due_at', '>=', $start->copy()->utc())->where('due_at', '<', $end->copy()->utc())->get(['due_at']) as $item) {
            $date = Jalalian::fromCarbon($item->due_at->timezone('Asia/Tehran'))->format('Y/m/d');
            $counts[$date] = ($counts[$date] ?? 0) + 1;
        }
        $days = array_fill(0, ($start->dayOfWeek + 1) % 7, null);
        for ($day = 1, $total = (int) $start->diffInDays($end); $day <= $total; $day++) {
            $date = sprintf('%04d/%02d/%02d', $this->calendarYear, $this->calendarMonth, $day);
            $days[] = ['day' => $day, 'date' => $date, 'count' => $counts[$date] ?? 0, 'selected' => $this->selectedDate === $date, 'today' => $todayJalali === $date];
        }

        return view('crm::livewire.follow-ups', [
            'followups' => $followups, 'followupGroups' => $groups, 'groupLabels' => $labels,
            'metrics' => $metrics, 'availableScopes' => $availableScopes, 'calendarDays' => $days,
            'calendarLabel' => sprintf('%04d/%02d', $this->calendarYear, $this->calendarMonth),
            'calendarWeekdays' => ['ش', 'ی', 'د', 'س', 'چ', 'پ', 'ج'],
            'customerOptions' => $customerOptions,
            'selectedCustomer' => $selectedCustomer,
        ])->layoutData(['title' => 'پیگیری مشتریان']);
    }
}

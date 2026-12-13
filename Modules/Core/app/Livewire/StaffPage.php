<?php

namespace Modules\Core\Livewire;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Modules\Core\Models\Employee;
use Modules\Core\Models\OrganizationUnit;
use Modules\Core\Support\IranianMobile;
use Modules\Core\Support\StaffAccess;

class StaffPage extends WorkspacePage
{
    protected string $module = 'Core';

    protected string $permission = 'users.manage';

    #[Locked]
    public ?int $editingId = null;

    #[Locked]
    public ?int $linkingEmployeeId = null;

    #[Locked]
    public ?int $editingEmployeeId = null;

    #[Locked]
    public ?int $editingUnitId = null;

    #[Locked]
    public ?int $selectedEmployeeId = null;

    public bool $showForm = false;

    public bool $showEmployeeForm = false;

    public bool $showUnitForm = false;

    public string $selectedTab = 'profile';

    public array $form = ['name' => '', 'phone' => '', 'is_active' => true, 'access' => []];

    public array $employeeForm = [
        'name' => '',
        'phone' => '',
        'position_title' => '',
        'organization_unit_id' => '',
        'manager_id' => '',
        'is_active' => true,
    ];

    public array $unitForm = [
        'name' => '',
        'parent_id' => '',
        'manager_employee_id' => '',
        'is_active' => true,
    ];

    public string $password = '';

    public string $password_confirmation = '';

    protected function guard(?string $permission = null): void
    {
        parent::guard($permission);
        abort_unless(auth()->user()->hasRole('owner'), 403);
    }

    public function mount(): void
    {
        parent::mount();
        $this->syncLegacyEmployeeProfiles();
    }

    private function syncLegacyEmployeeProfiles(): void
    {
        $ownerUser = User::role('owner')->orderBy('id')->first();
        $ownerProfile = $ownerUser
            ? Employee::firstOrCreate(
                ['user_id' => $ownerUser->id],
                [
                    'name' => $ownerUser->name,
                    'phone' => $ownerUser->phone,
                    'position_title' => 'مدیر مجموعه',
                    'is_active' => $ownerUser->is_active,
                ]
            )
            : null;

        $unlinkedUsers = User::query()
            ->whereNotIn('id', Employee::query()->select('user_id')->whereNotNull('user_id'))
            ->orderBy('id')
            ->get();

        if ($unlinkedUsers->isEmpty()) {
            return;
        }

        $defaultUnit = $this->defaultUnit();

        foreach ($unlinkedUsers as $user) {
            $isRootOwner = $user->hasRole('owner') && $ownerProfile?->user_id === $user->id;

            Employee::create([
                'user_id' => $user->id,
                'organization_unit_id' => $isRootOwner ? null : $defaultUnit->id,
                'manager_id' => $isRootOwner ? null : $ownerProfile?->id,
                'name' => $user->name,
                'phone' => $user->phone,
                'position_title' => $isRootOwner ? 'مدیر مجموعه' : 'همکار',
                'is_active' => $user->is_active,
            ]);
        }
    }

    private function defaultUnit(): OrganizationUnit
    {
        return OrganizationUnit::firstOrCreate(
            ['name' => 'بدون واحد سازمانی', 'parent_id' => null],
            ['sort_order' => 999, 'is_active' => true]
        );
    }

    public function createEmployee(?int $unitId = null): void
    {
        $this->guard();
        $unit = $unitId ? OrganizationUnit::findOrFail($unitId) : $this->defaultUnit();
        $this->reset('editingEmployeeId', 'employeeForm', 'notice');
        $this->employeeForm = [
            'name' => '',
            'phone' => '',
            'position_title' => '',
            'organization_unit_id' => (string) $unit->id,
            'manager_id' => $unit->manager_employee_id ? (string) $unit->manager_employee_id : '',
            'is_active' => true,
        ];
        $this->resetValidation();
        $this->showEmployeeForm = true;
    }

    public function editEmployee(int $id): void
    {
        $this->guard();
        $employee = Employee::findOrFail($id);
        $this->editingEmployeeId = $employee->id;
        $this->employeeForm = [
            'name' => $employee->name,
            'phone' => $employee->phone ?? '',
            'position_title' => $employee->position_title ?? '',
            'organization_unit_id' => $employee->organization_unit_id ? (string) $employee->organization_unit_id : '',
            'manager_id' => $employee->manager_id ? (string) $employee->manager_id : '',
            'is_active' => $employee->is_active,
        ];
        $this->resetValidation();
        $this->showEmployeeForm = true;
    }

    public function closeEmployeeForm(): void
    {
        $this->guard();
        $this->showEmployeeForm = false;
        $this->resetValidation();
    }

    public function saveEmployee(): void
    {
        $this->guard();

        $existing = $this->editingEmployeeId
            ? Employee::with('user')->findOrFail($this->editingEmployeeId)
            : null;

        $this->employeeForm['name'] = trim((string) ($this->employeeForm['name'] ?? ''));
        $this->employeeForm['phone'] = filled($this->employeeForm['phone'] ?? '') ? IranianMobile::normalize((string) $this->employeeForm['phone']) : null;
        $this->employeeForm['position_title'] = trim((string) ($this->employeeForm['position_title'] ?? ''));
        $this->employeeForm['organization_unit_id'] = $this->employeeForm['organization_unit_id'] ?: null;
        $this->employeeForm['manager_id'] = $this->employeeForm['manager_id'] ?: null;
        $isSyntheticAlias = $existing?->user
            && preg_match('/^09[0-9]{9}@vira\.local$/', $existing->user->email) === 1;

        $data = $this->validate([
            'employeeForm.name' => 'required|string|max:120',
            'employeeForm.phone' => [$isSyntheticAlias ? 'required' : 'nullable', 'regex:/^09[0-9]{9}$/', Rule::unique('employees', 'phone')->ignore($existing?->id), Rule::unique('users', 'phone')->ignore($existing?->user_id)],
            'employeeForm.position_title' => 'nullable|string|max:120',
            'employeeForm.organization_unit_id' => ['nullable', 'integer', Rule::exists('organization_units', 'id')],
            'employeeForm.manager_id' => ['nullable', 'integer', Rule::exists('employees', 'id')],
            'employeeForm.is_active' => 'required|boolean',
        ])['employeeForm'];

        $managerId = $data['manager_id'] ? (int) $data['manager_id'] : null;
        $unitId = $data['organization_unit_id'] ? (int) $data['organization_unit_id'] : null;
        $isOwner = $existing?->user?->hasRole('owner') ?? false;
        if ($unitId === null && $isOwner === false) {
            $unitId = $this->defaultUnit()->id;
        }

        if ($unitId && $managerId === null) {
            $unitManagerId = (int) OrganizationUnit::whereKey($unitId)->value('manager_employee_id');
            if ($unitManagerId > 0 && $unitManagerId !== ($existing?->id ?? 0)) {
                $managerId = (int) $unitManagerId;
            }
        }

        if ($existing && $managerId === $existing->id) {
            throw ValidationException::withMessages(['employeeForm.manager_id' => 'یک نفر نمی‌تواند مدیر مستقیم خودش باشد.']);
        }
        $this->assertNoReportingCycle($existing?->id, $managerId);

        if ($managerId && Employee::whereKey($managerId)->where('is_active', true)->exists() === false) {
            throw ValidationException::withMessages(['employeeForm.manager_id' => 'مدیر انتخاب‌شده فعال نیست.']);
        }

        DB::transaction(function () use ($data, $existing, $unitId, $managerId): void {
            $employee = $existing ?? new Employee;
            $employee->fill([
                'name' => $data['name'],
                'phone' => $data['phone'] ?: null,
                'position_title' => $data['position_title'] ?: null,
                'organization_unit_id' => $unitId,
                'manager_id' => $managerId,
                'is_active' => $data['is_active'],
            ]);
            $employee->save();

            if ($employee->user) {
                $userAttributes = ['name' => $employee->name, 'phone' => $employee->phone];
                if (preg_match('/^09[0-9]{9}@vira\.local$/', $employee->user->email) === 1 && $employee->phone) {
                    $userAttributes['email'] = $employee->phone.'@vira.local';
                }
                $employee->user->forceFill($userAttributes)->save();
            }

            activity()
                ->causedBy(auth()->user())
                ->performedOn($employee)
                ->withProperties(['attributes' => $employee->only(['name', 'position_title', 'organization_unit_id', 'manager_id', 'is_active'])])
                ->log($existing ? 'employee.updated' : 'employee.created');

            $this->selectedEmployeeId = $employee->id;
        });

        $this->showEmployeeForm = false;
        $this->selectedTab = 'profile';
        $this->notice = 'اطلاعات پرسنل ذخیره شد.';
    }

    private function assertNoReportingCycle(?int $employeeId, ?int $managerId): void
    {
        $visited = [];
        $currentId = $managerId;

        while ($currentId) {
            if ($currentId === $employeeId) {
                throw ValidationException::withMessages(['employeeForm.manager_id' => 'این انتخاب باعث ایجاد چرخه در چارت سازمانی می‌شود.']);
            }

            if (isset($visited[$currentId])) {
                break;
            }

            $visited[$currentId] = true;
            $currentId = Employee::whereKey($currentId)->value('manager_id');
        }
    }

    public function deactivateEmployee(int $id): void
    {
        $this->guard();
        $employee = Employee::findOrFail($id);
        $employee->is_active = $employee->is_active === false;
        $employee->save();

        activity()
            ->causedBy(auth()->user())
            ->performedOn($employee)
            ->withProperties(['attributes' => ['is_active' => $employee->is_active]])
            ->log($employee->is_active ? 'employee.activated' : 'employee.deactivated');

        $this->selectedEmployeeId = $employee->id;
        $this->notice = $employee->is_active ? 'پرسنل دوباره فعال شد.' : 'پرسنل غیرفعال شد؛ حساب کاربری او جداگانه باقی می‌ماند.';
    }

    public function createUnit(): void
    {
        $this->guard();
        $this->reset('editingUnitId', 'unitForm', 'notice');
        $this->unitForm = ['name' => '', 'parent_id' => '', 'manager_employee_id' => '', 'is_active' => true];
        $this->resetValidation();
        $this->showUnitForm = true;
    }

    public function editUnit(int $id): void
    {
        $this->guard();
        $unit = OrganizationUnit::findOrFail($id);
        $this->editingUnitId = $unit->id;
        $this->unitForm = [
            'name' => $unit->name,
            'parent_id' => $unit->parent_id ? (string) $unit->parent_id : '',
            'manager_employee_id' => $unit->manager_employee_id ? (string) $unit->manager_employee_id : '',
            'is_active' => $unit->is_active,
        ];
        $this->resetValidation();
        $this->showUnitForm = true;
    }

    public function closeUnitForm(): void
    {
        $this->guard();
        $this->showUnitForm = false;
        $this->resetValidation();
    }

    public function saveUnit(): void
    {
        $this->guard();
        $existing = $this->editingUnitId ? OrganizationUnit::findOrFail($this->editingUnitId) : null;
        $this->unitForm['name'] = trim((string) ($this->unitForm['name'] ?? ''));
        $this->unitForm['parent_id'] = $this->unitForm['parent_id'] ?: null;
        $this->unitForm['manager_employee_id'] = $this->unitForm['manager_employee_id'] ?: null;

        $parentId = $this->unitForm['parent_id'] ? (int) $this->unitForm['parent_id'] : null;
        $managerId = $this->unitForm['manager_employee_id'] ? (int) $this->unitForm['manager_employee_id'] : null;

        $this->validate([
            'unitForm.name' => [
                'required',
                'string',
                'max:120',
                Rule::unique('organization_units', 'name')
                    ->where(fn ($query) => $query->where('parent_id', $parentId))
                    ->ignore($this->editingUnitId),
            ],
            'unitForm.parent_id' => ['nullable', 'integer', Rule::exists('organization_units', 'id')],
            'unitForm.manager_employee_id' => ['nullable', 'integer', Rule::exists('employees', 'id')],
            'unitForm.is_active' => 'required|boolean',
        ]);

        $this->assertNoUnitCycle($existing?->id, $parentId);

        if ($managerId && Employee::whereKey($managerId)->where('is_active', true)->exists() === false) {
            throw ValidationException::withMessages(['unitForm.manager_employee_id' => 'مدیر واحد باید از میان پرسنل فعال انتخاب شود.']);
        }

        $unit = $existing ?? new OrganizationUnit;
        $unit->fill([
            'name' => $this->unitForm['name'],
            'parent_id' => $parentId,
            'manager_employee_id' => $managerId,
            'is_active' => $this->unitForm['is_active'],
        ]);
        $unit->save();

        activity()
            ->causedBy(auth()->user())
            ->performedOn($unit)
            ->withProperties(['attributes' => $unit->only(['name', 'parent_id', 'manager_employee_id', 'is_active'])])
            ->log($existing ? 'organization_unit.updated' : 'organization_unit.created');

        $this->showUnitForm = false;
        $this->notice = 'واحد سازمانی ذخیره شد.';
    }

    private function assertNoUnitCycle(?int $unitId, ?int $parentId): void
    {
        $visited = [];
        $currentId = $parentId;

        while ($currentId) {
            if ($currentId === $unitId) {
                throw ValidationException::withMessages(['unitForm.parent_id' => 'این انتخاب باعث ایجاد چرخه در ساختار واحدها می‌شود.']);
            }

            if (isset($visited[$currentId])) {
                break;
            }

            $visited[$currentId] = true;
            $currentId = OrganizationUnit::whereKey($currentId)->value('parent_id');
        }
    }

    public function openEmployee(int $id): void
    {
        $this->guard();
        Employee::findOrFail($id);
        $this->selectedEmployeeId = $id;
        $this->selectedTab = 'profile';
    }

    public function closeEmployee(): void
    {
        $this->guard();
        $this->selectedEmployeeId = null;
        $this->selectedTab = 'profile';
    }

    public function setEmployeeTab(string $tab): void
    {
        $this->guard();
        abort_unless(in_array($tab, ['profile', 'organization', 'access'], true), 422);
        abort_unless($this->selectedEmployeeId && Employee::whereKey($this->selectedEmployeeId)->exists(), 404);
        $this->selectedTab = $tab;
    }

    public function createAccountForEmployee(int $id): void
    {
        $this->guard();
        $employee = Employee::findOrFail($id);
        abort_if($employee->user_id, 409, 'برای این پرسنل حساب کاربری متصل است.');

        $this->checkBaseRole();
        $this->selectedEmployeeId = $employee->id;
        $this->selectedTab = 'access';
        $this->linkingEmployeeId = $employee->id;
        $this->editingId = null;
        $this->form = [
            'name' => $employee->name,
            'phone' => $employee->phone ?? '',
            'is_active' => true,
            'access' => StaffAccess::empty(),
        ];
        $this->reset('password', 'password_confirmation', 'notice');
        $this->resetValidation();
        $this->showForm = true;
    }

    public function create(): void
    {
        $this->guard();
        $this->checkBaseRole();
        $this->reset('editingId', 'linkingEmployeeId', 'form', 'password', 'password_confirmation', 'notice');
        $this->form['access'] = StaffAccess::empty();
        $this->resetValidation();
        $this->showForm = true;
    }

    public function applyPreset(string $preset): void
    {
        $this->guard();
        $this->form['access'] = $this->presetAccess($preset);
    }

    private function presetAccess(string $preset): array
    {
        return match ($preset) {
            'cashier' => [...StaffAccess::empty(), 'pos' => 'manage', 'customers' => 'view'],
            'warehouse' => [...StaffAccess::empty(), 'inventory' => 'manage', 'catalog' => 'view'],
            'viewer' => [...StaffAccess::empty(), 'customers' => 'view', 'catalog' => 'view', 'inventory' => 'view', 'sales' => 'view'],
            'empty' => StaffAccess::empty(),
            default => abort(422),
        };
    }

    public function edit(int $id): void
    {
        $this->guard();
        $user = $this->editableUser($id);
        $this->editingId = $id;
        $this->linkingEmployeeId = null;
        $this->form = [...$user->only(['name', 'phone', 'is_active']), 'access' => StaffAccess::empty()];
        foreach ($this->form['access'] as $section => $level) {
            $prefix = StaffAccess::permissionPrefix($section);
            $this->form['access'][$section] = match ($section) {
                'settings' => $user->can('settings.manage') ? 'manage' : 'none',
                default => $user->can($prefix.'.manage') ? 'manage' : ($user->can($prefix.'.view') ? 'view' : 'none'),
            };
        }
        $this->reset('password', 'password_confirmation', 'notice');
        $this->resetValidation();
        $this->showForm = true;
    }

    private function editableUser(int $id): User
    {
        $user = User::findOrFail($id);
        abort_unless(StaffAccess::editable($user) && $user->id !== auth()->id(), 403);

        return $user;
    }

    public function save(): void
    {
        $this->guard();
        $this->checkBaseRole();
        $existing = $this->editingId ? $this->editableUser($this->editingId) : null;
        $linkedEmployee = $this->linkingEmployeeId ? Employee::findOrFail($this->linkingEmployeeId) : null;

        $this->form['name'] = trim($this->form['name'] ?? '');
        $this->form['phone'] = filled($this->form['phone'] ?? '') ? IranianMobile::normalize((string) $this->form['phone']) : null;
        $employeeProfile = $existing ? Employee::where('user_id', $existing->id)->first() : null;
        $isSyntheticAlias = $existing
            && preg_match('/^09[0-9]{9}@vira\.local$/', $existing->email) === 1;

        $rules = [
            'form.name' => 'required|string|max:120',
            'form.phone' => [
                $existing && ! $isSyntheticAlias ? 'nullable' : 'required',
                'regex:/^09[0-9]{9}$/',
                Rule::unique('users', 'phone')->ignore($this->editingId),
                Rule::unique('employees', 'phone')->ignore($linkedEmployee?->id ?? $employeeProfile?->id),
            ],
            'form.is_active' => 'required|boolean',
            'form.access' => ['required', 'array:'.implode(',', array_keys(StaffAccess::sections()))],
            'password' => [$existing ? 'nullable' : 'required', 'string', 'min:12', 'max:128', 'confirmed'],
        ];
        foreach (StaffAccess::sections() as $section => $label) {
            if (StaffAccess::ownerControlled($section) && ! isset($this->form['access'][$section])) {
                $prefix = StaffAccess::permissionPrefix($section);
                $this->form['access'][$section] = $existing?->can($prefix.'.manage') ? 'manage' : ($existing?->can($prefix.'.view') ? 'view' : 'none');
            }
            $rules['form.access.'.$section] = ['required', Rule::in($section === 'settings' ? ['none', 'manage'] : ['none', 'view', 'manage'])];
        }

        $data = $this->validate($rules, [
            'password.required' => 'برای حساب جدید رمز اختصاصی تعیین کنید.',
            'password.min' => 'رمز باید حداقل ۱۲ نویسه باشد.',
            'password.confirmed' => 'تکرار رمز یکسان نیست.',
            'form.phone.required' => 'شماره موبایل ورود را وارد کنید.',
            'form.phone.regex' => 'شماره موبایل معتبر وارد کنید.',
            'form.phone.unique' => 'این شماره موبایل قبلاً برای حساب یا پرسنل دیگری ثبت شده است.',
        ]);

        $roles = $this->rolesForAccess($data['form']['access']);

        DB::transaction(function () use ($data, $existing, $roles, $linkedEmployee, $isSyntheticAlias): void {
            $user = $existing ?? new User;
            $old = $existing ? [
                'is_active' => $existing->is_active,
                'permissions' => $existing->getAllPermissions()->pluck('name')->all(),
            ] : [];

            $user->fill([
                'name' => $data['form']['name'],
                'phone' => $data['form']['phone'] ?: null,
            ]);
            if ($existing === null || $isSyntheticAlias) {
                $user->email = $data['form']['phone'].'@vira.local';
            }
            $user->is_active = $data['form']['is_active'];
            if ($this->password !== '') {
                $user->password = $this->password;
            }
            if ($user->is_active === false || $this->password !== '') {
                $user->remember_token = Str::random(60);
            }
            $user->save();
            $user->syncRoles($roles);
            $user->syncPermissions(StaffAccess::permissions($data['form']['access']));

            if ($linkedEmployee) {
                abort_if($linkedEmployee->user_id, 409, 'این پرسنل قبلاً حساب کاربری گرفته است.');
                $linkedEmployee->user_id = $user->id;
                $linkedEmployee->name = $user->name;
                $linkedEmployee->phone = $user->phone;
                $linkedEmployee->save();
                $this->selectedEmployeeId = $linkedEmployee->id;
            } else {
                $profile = Employee::where('user_id', $user->id)->first();
                if ($profile) {
                    $profile->name = $user->name;
                    $profile->phone = $user->phone;
                    $profile->save();
                } elseif ($existing === null) {
                    $this->createEmployeeProfileForUser($user);
                }
            }

            activity()
                ->causedBy(auth()->user())
                ->performedOn($user)
                ->withProperties([
                    'old' => $old,
                    'attributes' => [
                        'is_active' => $user->is_active,
                        'permissions' => $user->getAllPermissions()->pluck('name')->all(),
                    ],
                ])
                ->log($existing ? 'staff.updated' : 'staff.created');
        });

        $this->reset('password', 'password_confirmation', 'linkingEmployeeId');
        $this->showForm = false;
        $this->notice = 'اطلاعات و دسترسی‌های حساب کاربری ذخیره شد.';
    }

    private function createEmployeeProfileForUser(User $user): void
    {
        $ownerProfileId = Employee::whereHas('user', fn ($query) => $query->role('owner'))->value('id');
        $isOwner = $user->hasRole('owner');
        $unit = $isOwner ? null : $this->defaultUnit();

        Employee::create([
            'user_id' => $user->id,
            'organization_unit_id' => $unit?->id,
            'manager_id' => $isOwner ? null : $ownerProfileId,
            'name' => $user->name,
            'phone' => $user->phone,
            'position_title' => $isOwner ? 'مدیر مجموعه' : 'همکار',
            'is_active' => $user->is_active,
        ]);
    }

    private function rolesForAccess(array $access): array
    {
        $erpSections = ['customers', 'catalog', 'inventory', 'sales', 'pos', 'crm', 'settings', ...array_keys(StaffAccess::FULFILLMENT_PERMISSIONS)];
        foreach ($erpSections as $section) {
            if (($access[$section] ?? 'none') !== 'none') {
                return ['operator'];
            }
        }

        return ['staff'];
    }

    private function checkBaseRole(): void
    {
        if (StaffAccess::operatorRoleReady() === false || StaffAccess::staffRoleReady() === false) {
            throw ValidationException::withMessages(['form.access' => 'نقش پایهٔ کارکنان دسترسی سفارشی دارد؛ پیش از ساخت یا ویرایش همکار، تنظیم نقش را بررسی کنید.']);
        }
    }

    private function buildEmployeeNode(Employee $employee, Collection $allowedEmployees, array $path = [], bool $includeUnassigned = false): array
    {
        if (in_array($employee->id, $path, true)) {
            return ['employee' => $employee, 'children' => []];
        }

        $path[] = $employee->id;
        $children = $allowedEmployees
            ->filter(fn (Employee $item) => $item->id !== $employee->id && ($item->manager_id === $employee->id || ($includeUnassigned && $item->manager_id === null)))
            ->sortBy(fn (Employee $item) => sprintf('%08d-%s', $item->sort_order, $item->name))
            ->values()
            ->map(fn (Employee $child) => $this->buildEmployeeNode($child, $allowedEmployees, $path))
            ->all();

        return ['employee' => $employee, 'children' => $children];
    }

    private function buildUnitNode(OrganizationUnit $unit, Collection $employees, Collection $units, ?int $rootEmployeeId, array $unitPath = []): array
    {
        if (in_array($unit->id, $unitPath, true)) {
            return ['unit' => $unit, 'manager' => null, 'members' => [], 'memberCount' => 0, 'children' => []];
        }

        $unitPath[] = $unit->id;
        $members = $employees->where('organization_unit_id', $unit->id)->values();
        $memberIds = $members->pluck('id')->all();
        $manager = $unit->manager_employee_id ? $employees->firstWhere('id', $unit->manager_employee_id) : null;
        $managerNode = null;

        if ($manager && $manager->id !== $rootEmployeeId) {
            $managerNode = $this->buildEmployeeNode($manager, $members, [], true);
        }

        $memberRoots = $members->filter(function (Employee $employee) use ($memberIds, $manager, $managerNode): bool {
            if ($managerNode && $employee->id === $manager?->id) {
                return false;
            }
            if ($managerNode && ($employee->manager_id === $manager?->id || $employee->manager_id === null)) {
                return false;
            }

            return $employee->manager_id === null || in_array($employee->manager_id, $memberIds, true) === false;
        })->values();

        if ($memberRoots->isEmpty() && $members->isNotEmpty() && $managerNode === null) {
            $memberRoots = $members->take(1);
        }

        $memberNodes = $memberRoots
            ->map(fn (Employee $employee) => $this->buildEmployeeNode($employee, $members))
            ->all();

        $children = $units
            ->where('parent_id', $unit->id)
            ->sortBy(fn (OrganizationUnit $item) => sprintf('%08d-%s', $item->sort_order, $item->name))
            ->values()
            ->map(fn (OrganizationUnit $child) => $this->buildUnitNode($child, $employees, $units, $rootEmployeeId, $unitPath))
            ->all();

        return [
            'unit' => $unit,
            'manager' => $managerNode,
            'members' => $memberNodes,
            'memberCount' => $members->count() + ($managerNode && $members->contains('id', $managerNode['employee']->id) === false ? 1 : 0),
            'children' => $children,
        ];
    }

    private function filterEmployeeNode(array $node, string $search): ?array
    {
        if ($search === '') {
            return $node;
        }

        $children = collect($node['children'])
            ->map(fn (array $child) => $this->filterEmployeeNode($child, $search))
            ->filter()
            ->values()
            ->all();

        $employee = $node['employee'];
        $haystack = mb_strtolower(implode(' ', [
            $employee->name,
            $employee->phone,
            $employee->position_title,
            $employee->user?->email,
        ]));

        return str_contains($haystack, $search) || $children !== []
            ? ['employee' => $employee, 'children' => $children]
            : null;
    }

    private function filterUnitNode(array $node, string $search): ?array
    {
        if ($search === '') {
            return $node;
        }

        $unitMatches = str_contains(mb_strtolower($node['unit']->name), $search);
        $manager = $node['manager'] ? $this->filterEmployeeNode($node['manager'], $search) : null;
        $members = collect($node['members'])
            ->map(fn (array $member) => $this->filterEmployeeNode($member, $search))
            ->filter()
            ->values()
            ->all();
        $children = collect($node['children'])
            ->map(fn (array $child) => $this->filterUnitNode($child, $search))
            ->filter()
            ->values()
            ->all();

        if ($unitMatches) {
            return $node;
        }

        return $manager || $members !== [] || $children !== []
            ? ['unit' => $node['unit'], 'manager' => $manager, 'members' => $members, 'memberCount' => $node['memberCount'], 'children' => $children]
            : null;
    }

    public function render()
    {
        $this->guard();
        $employees = Employee::with('user')->orderBy('sort_order')->orderBy('name')->get();
        $units = OrganizationUnit::orderBy('sort_order')->orderBy('name')->get();
        $rootEmployee = $employees->first(fn (Employee $employee) => $employee->user?->hasRole('owner'))
            ?? $employees->first(fn (Employee $employee) => $employee->manager_id === null && $employee->organization_unit_id === null);

        $search = mb_strtolower(trim(mb_substr($this->search, 0, 120)));
        $unitTree = $units
            ->whereNull('parent_id')
            ->sortBy(fn (OrganizationUnit $unit) => sprintf('%08d-%s', $unit->sort_order, $unit->name))
            ->values()
            ->map(fn (OrganizationUnit $unit) => $this->buildUnitNode($unit, $employees, $units, $rootEmployee?->id))
            ->map(fn (array $node) => $this->filterUnitNode($node, $search))
            ->filter()
            ->values();

        $selectedEmployee = $this->selectedEmployeeId
            ? Employee::with(['user.roles.permissions', 'organizationUnit', 'manager.user'])->find($this->selectedEmployeeId)
            : null;

        return view('core::livewire.staff', [
            'rootEmployee' => $rootEmployee,
            'unitTree' => $unitTree,
            'units' => $units,
            'employees' => $employees,
            'selectedEmployee' => $selectedEmployee,
            'sections' => StaffAccess::sections(),
        ])->layoutData(['title' => 'چارت سازمانی']);
    }
}

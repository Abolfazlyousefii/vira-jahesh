<?php

namespace Modules\Core\Support;

use Illuminate\Database\Eloquent\Builder;
use Modules\Core\Models\Employee;

final class SalesResponsibilityAccess
{
    private const MANAGERS = ['مدیر فروش', 'مدیر داخلی', 'مدیر اجرایی', 'مدیر عامل', 'مدیرعامل', 'مدیر مجموعه'];

    public function employee(): ?Employee
    {
        return auth()->id() ? Employee::where('user_id', auth()->id())->first() : null;
    }

    private function title(Employee $employee): string
    {
        return trim(preg_replace('/[\s\x{200c}]+/u', ' ', strtr((string) $employee->position_title, ['ي' => 'ی', 'ك' => 'ک'])));
    }

    public function isSalesManager(Employee $employee): bool
    {
        return $employee->is_active && $this->title($employee) === 'مدیر فروش';
    }

    public function isManagement(Employee $employee): bool
    {
        return $employee->is_active && in_array($this->title($employee), self::MANAGERS, true);
    }

    public function isSeller(Employee $employee): bool
    {
        $title = $this->title($employee);
        if (in_array($title, self::MANAGERS, true)) {
            return false;
        }

        return $title === 'فروشنده' || $employee->manager && $this->title($employee->manager) === 'مدیر فروش';
    }

    public function canTransfer(?string $type = null): bool
    {
        $user = auth()->user();
        if (! $user?->is_active) {
            return false;
        }
        $canWrite = match ($type) {
            'customers' => $user->can('customers.manage'),
            'sales' => $user->can('sales.manage') && $user->can('sales.view'),
            null => $user->can('customers.manage') || ($user->can('sales.manage') && $user->can('sales.view')),
            default => false,
        };
        if (! $canWrite) {
            return false;
        }

        if ($user->hasRole('owner')) {
            return true;
        }

        $employee = $this->employee();

        return $employee !== null && $this->isSalesManager($employee);
    }

    public function initialAssigneeId(): ?int
    {
        $employee = $this->employee();

        return $employee && $employee->is_active ? $employee->id : null;
    }

    public function assignmentCandidates()
    {
        if (! $this->canTransfer('customers')) {
            return collect();
        }

        return $this->employees()->where('is_active', true)->whereHas('user', fn ($query) => $query->where('is_active', true))
            ->with(['user.permissions', 'user.roles.permissions'])->orderBy('name')->get()
            ->filter(fn (Employee $employee) => $employee->user->can('panel.access') && $employee->user->can('customers.view'));
    }

    /** Null is installation-wide; [] denies access. Never cache across requests or users. */
    public function employeeIds(): ?array
    {
        if (! auth()->user()?->is_active) {
            return [];
        }
        if (auth()->user()->hasRole('owner')) {
            return null;
        }
        $employee = $this->employee();
        // Preserve explicit module grants for legacy accounts without an employee profile.
        if (! $employee) {
            return null;
        }
        if (! $employee->is_active) {
            return [];
        }
        $ids = [(int) $employee->id];
        if (! $this->isManagement($employee)) {
            return $ids;
        }
        $front = $ids;
        while ($front !== []) {
            $next = Employee::whereIn('manager_id', $front)->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
            $front = array_values(array_diff($next, $ids));
            $ids = array_merge($ids, $front);
            abort_if(count($ids) > 10000, 422, 'ساختار کارکنان بیش از حد بزرگ است.');
        }

        return $ids;
    }

    public function employees(): Builder
    {
        $ids = $this->employeeIds();

        return Employee::query()->when($ids !== null, fn ($q) => $q->whereIn('id', $ids));
    }

    public function allowsEmployee(?int $id): bool
    {
        $ids = $this->employeeIds();

        return $ids === null || ($id !== null && in_array($id, $ids, true));
    }

    public function userIds(): ?array
    {
        $ids = $this->employeeIds();
        if ($ids === null) {
            return null;
        }
        if ($ids === []) {
            return [];
        }

        return array_values(array_unique([(int) auth()->id(), ...Employee::whereIn('id', $ids)->whereNotNull('user_id')->pluck('user_id')->map(fn ($id) => (int) $id)->all()]));
    }

    public function scope(Builder $query): Builder
    {
        $ids = $this->employeeIds();

        return $query->when($ids !== null, fn ($q) => $q->whereIn($query->getModel()->qualifyColumn('assigned_employee_id'), $ids));
    }

    public function scopeUsers(Builder $query, string $column = 'user_id'): Builder
    {
        $ids = $this->userIds();

        return $query->when($ids !== null, fn ($q) => $q->whereIn($query->getModel()->qualifyColumn($column), $ids));
    }
}

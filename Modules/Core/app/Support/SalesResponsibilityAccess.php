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

    public function canTransfer(): bool
    {
        $user = auth()->user();
        if (! $user?->is_active) {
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

        return $employee && $employee->is_active && $this->isSeller($employee) ? $employee->id : null;
    }

    public function scope(Builder $query): Builder
    {
        if (! auth()->user()?->is_active) {
            return $query->whereRaw('1 = 0');
        }

        if (auth()->user()->hasRole('owner')) {
            return $query;
        }

        $employee = $this->employee();
        if ($employee && ! $employee->is_active) {
            return $query->whereRaw('1 = 0');
        }

        if ($employee && $this->isSeller($employee)) {
            return $query->where($query->getModel()->qualifyColumn('assigned_employee_id'), $employee->id);
        }

        // Existing non-sales staff keep their explicit module permissions.
        return $query;
    }
}

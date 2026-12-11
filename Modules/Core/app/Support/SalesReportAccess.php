<?php

namespace Modules\Core\Support;

use Illuminate\Database\Eloquent\Builder;
use Modules\Core\Models\Employee;

/** Reporting follows current responsibility, never a job title granting global access. */
final class SalesReportAccess
{
    public function employeeIds(): ?array
    {
        WorkspaceAccess::check('Sales', 'sales.view');

        return app(SalesResponsibilityAccess::class)->employeeIds();
    }

    public function scope(Builder $query): Builder
    {
        $ids = $this->employeeIds();

        return $query->when($ids !== null, fn ($q) => $q->whereIn('sales.assigned_employee_id', $ids));
    }

    public function employees()
    {
        $ids = $this->employeeIds();

        return Employee::query()->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))->orderBy('name')->get(['id', 'name', 'manager_id', 'organization_unit_id', 'is_active']);
    }
}

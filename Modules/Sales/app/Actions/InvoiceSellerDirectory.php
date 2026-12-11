<?php

namespace Modules\Sales\Actions;

use Illuminate\Support\Collection;
use Modules\Core\Models\Employee;
use Modules\Core\Support\SalesResponsibilityAccess;
use Modules\Core\Support\WorkspaceAccess;

/** Issuance attribution is separate from the current responsibility used by reports. */
final class InvoiceSellerDirectory
{
    public function options(): Collection
    {
        WorkspaceAccess::check('Sales', 'sales.manage');

        return app(SalesResponsibilityAccess::class)->employees()->where('is_active', true)
            ->with(['user', 'organizationUnit'])->orderBy('name')->get()
            ->filter(fn (Employee $employee) => $this->eligible($employee, 'direct'))->values();
    }

    private function eligible(Employee $employee, string $channel): bool
    {
        return $employee->is_active && $employee->user?->is_active
            && $employee->user->can('panel.access')
            && $employee->user->can($channel === 'pos' ? 'pos.manage' : 'sales.manage');
    }

    /** Called within the sale transaction; no client-supplied snapshot is accepted. */
    public function resolve(?int $selected, string $channel): array
    {
        $access = app(SalesResponsibilityAccess::class);
        $own = $access->employee();
        abort_if($own && ! $own->is_active, 403);
        $id = $selected ?? $access->initialAssigneeId();
        abort_unless($access->allowsEmployee($id), 403);
        if ($channel === 'pos') {
            abort_unless($selected === null || $selected === $own?->id, 403);
        }
        $snapshot = ['source' => 'no_employee_profile', 'employee_id' => null, 'employee_name' => null,
            'organization_unit_id' => null, 'organization_unit_name' => null,
            'manager_chain' => [], 'recorded_at' => now()->utc()->toIso8601String()];
        if ($id === null) {
            return ['employee_id' => null, 'snapshot' => $snapshot];
        }
        $employee = $access->employees()->whereKey($id)->lockForUpdate()->first();
        abort_unless($employee && $this->eligible($employee, $channel), 403);
        $chain = [];
        $seen = [$employee->id];
        $managerId = $employee->manager_id;
        while ($managerId !== null && ! in_array($managerId, $seen, true)) {
            abort_if(count($seen) > 10000, 422, 'ساختار کارکنان بیش از حد بزرگ است.');
            $manager = Employee::find($managerId);
            if (! $manager) {
                break;
            }
            $chain[] = ['id' => $manager->id, 'name' => $manager->name];
            $seen[] = $manager->id;
            $managerId = $manager->manager_id;
        }

        return ['employee_id' => $employee->id, 'snapshot' => array_replace($snapshot, [
            'source' => 'employee', 'employee_id' => $employee->id, 'employee_name' => $employee->name,
            'organization_unit_id' => $employee->organization_unit_id,
            'organization_unit_name' => $employee->organizationUnit?->name, 'manager_chain' => $chain,
        ])];
    }
}

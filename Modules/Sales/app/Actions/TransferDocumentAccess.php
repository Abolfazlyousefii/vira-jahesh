<?php

namespace Modules\Sales\Actions;

use App\Support\ModuleAccess;
use Modules\Core\Support\SalesResponsibilityAccess;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Sales\Models\TransferDocument;

final class TransferDocumentAccess
{
    public function checkDownload(TransferDocument $document): void
    {
        WorkspaceAccess::check('Customers', 'customers.view');
        abort_unless(app(ModuleAccess::class)->available('Sales'), 404);
        if ($document->type === TransferDocument::TYPE_SALES) {
            WorkspaceAccess::check('Sales', 'sales.view');
        }
        abort_unless(in_array($document->type, [TransferDocument::TYPE_CUSTOMERS, TransferDocument::TYPE_SALES], true), 404);

        if (auth()->user()->hasRole('owner')) {
            return;
        }

        $access = app(SalesResponsibilityAccess::class);
        $employee = $access->employee();
        abort_if($employee && ! $employee->is_active, 403);

        if ($employee && $access->isManagement($employee)) {
            return;
        }

        abort_unless($employee && $access->isSeller($employee), 403);

        if ($document->to_employee_id === $employee->id) {
            return;
        }

        // A batch attachment may contain information about every row.
        $items = $document->type === TransferDocument::TYPE_CUSTOMERS ? $document->customers() : $document->sales();
        abort_unless((clone $items)->exists() && ! $items->where(fn ($query) => $query
            ->whereNull('from_employee_id')->orWhere('from_employee_id', '!=', $employee->id))->exists(), 403);
    }
}

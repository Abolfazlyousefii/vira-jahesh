<?php

namespace Modules\Sales\Actions;

use Illuminate\Database\Eloquent\Builder;
use Modules\Core\Support\SalesResponsibilityAccess;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Sales\Models\Sale;
use Modules\Sales\Support\FulfillmentAccess;

final class MyInvoiceDirectory
{
    public function query(bool $inProgress): Builder
    {
        WorkspaceAccess::check('Sales', 'sales.view');
        $fulfillmentAvailable = FulfillmentAccess::available();
        abort_if($inProgress && ! $fulfillmentAvailable, 404);
        $employee = app(SalesResponsibilityAccess::class)->employee();

        // A transfer changes whose worklist the invoice belongs to. Historical unassigned
        // invoices are shown only to the account that actually issued them.
        $query = Sale::query()->where(function (Builder $mine) use ($employee): void {
            $mine->whereNull('assigned_employee_id')->where('user_id', auth()->id());
            if ($employee?->is_active) {
                $mine->orWhere('assigned_employee_id', $employee->id);
            }
        });
        if ($employee && ! $employee->is_active) {
            $query->whereRaw('1 = 0');
        }
        if ($fulfillmentAvailable) {
            $query->with('fulfillmentOrder:id,sale_id,status');
        }
        if ($inProgress) {
            $query->whereHas('fulfillmentOrder', fn (Builder $flow) => $flow->whereIn('status', FulfillInvoice::OPEN_STATES));
        }

        return $query;
    }
}

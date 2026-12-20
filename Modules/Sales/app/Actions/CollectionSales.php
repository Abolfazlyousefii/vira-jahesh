<?php

namespace Modules\Sales\Actions;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Sales\Models\Sale;

/** Invoice attribution and the initial payment belong to Sales. The current assignee gates every read. */
final class CollectionSales
{
    public function get(array $saleIds, bool $lock = false): Collection
    {
        WorkspaceAccess::check('Sales', 'sales.view');
        abort_if($lock && DB::transactionLevel() === 0, 422);

        return Sale::visible()->whereIntegerInRaw('sales.id', $saleIds)
            ->leftJoin('employees as e', 'e.id', '=', 'sales.assigned_employee_id')
            ->leftJoin('customers as c', 'c.id', '=', 'sales.customer_id')
            ->select(['sales.id', 'sales.customer_id', 'sales.customer_name', 'sales.total_toman',
                'sales.received_toman', 'sales.payment_method', 'sales.payment_terms_note', 'sales.channel',
                'c.party_id', 'e.name as seller'])
            ->withSum('returns as returned', 'refund_toman')
            ->orderBy('sales.id')->when($lock, fn ($q) => $q->lockForUpdate())
            ->get()->keyBy('id');
    }
}

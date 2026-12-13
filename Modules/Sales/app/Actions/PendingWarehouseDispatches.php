<?php

namespace Modules\Sales\Actions;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class PendingWarehouseDispatches
{
    /** A direct sale has already reduced book stock before the physical dispatch. */
    public function overlapsStocktake(int $warehouse, ?Builder $products): bool
    {
        if (! Schema::hasTable('fulfillment_orders')) {
            return false;
        }

        return DB::table('fulfillment_orders as task')
            ->join('sales as invoice', 'invoice.id', '=', 'task.sale_id')
            ->join('sale_items as line', 'line.sale_id', '=', 'invoice.id')
            ->where('invoice.warehouse_id', $warehouse)
            ->whereIn('task.status', FulfillInvoice::OPEN_STATES)
            ->when($products, fn (Builder $query) => $query->whereIn('line.product_id', $products))
            ->exists();
    }
}

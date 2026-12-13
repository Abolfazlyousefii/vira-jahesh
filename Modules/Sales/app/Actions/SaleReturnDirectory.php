<?php

namespace Modules\Sales\Actions;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Sales\Models\Sale;

final class SaleReturnDirectory
{
    public function forWarehouseArchive(): Builder
    {
        WorkspaceAccess::check('Sales', 'sales.view');

        $number = match (DB::getDriverName()) {
            'sqlite' => "printf('%05d', s.id)",
            'pgsql' => "LPAD(CAST(s.id AS text), GREATEST(5, LENGTH(CAST(s.id AS text))), '0')",
            'sqlsrv' => "CONCAT(REPLICATE('0', CASE WHEN LEN(s.id) < 5 THEN 5 - LEN(s.id) ELSE 0 END), s.id)",
            default => "LPAD(CAST(s.id AS CHAR), GREATEST(5, LENGTH(CAST(s.id AS CHAR))), '0')",
        };

        return DB::table('sale_returns as r')
            ->join('sale_items as i', 'i.id', '=', 'r.sale_item_id')
            ->joinSub(Sale::visible()->select('sales.id', 'sales.warehouse_id', 'sales.customer_name'), 's', 's.id', '=', 'i.sale_id')
            ->leftJoin('users as u', 'u.id', '=', 'r.user_id')
            ->select('r.id', 's.warehouse_id', 's.customer_name', 'r.reason', 'r.created_at', 'r.user_id', 'u.name as actor', 'i.name as product_name', 'i.sku', 'r.quantity', 's.id as sale_id')
            ->selectRaw($number.' as invoice_number');
    }
}

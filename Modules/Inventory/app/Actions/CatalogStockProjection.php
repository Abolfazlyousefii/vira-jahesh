<?php

namespace Modules\Inventory\Actions;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Inventory\Models\StockBalance;
use Modules\Inventory\Models\Warehouse;

final class CatalogStockProjection
{
    public function apply(Builder $products, ?int $warehouse, string $filter): Builder
    {
        WorkspaceAccess::check('Inventory', 'inventory.view');
        if ($warehouse) {
            Warehouse::findOrFail($warehouse);
        }
        $balance = StockBalance::whereColumn('product_id', 'products.id')->when($warehouse, fn ($q) => $q->where('warehouse_id', $warehouse));
        $products->selectSub((clone $balance)->selectRaw('COALESCE(SUM(quantity),0)'), 'physical')
            ->selectSub((clone $balance)->selectRaw('COALESCE(SUM(blocked),0)'), 'blocked')
            ->selectSub((clone $balance)->sumFree(), 'free');
        if ($filter !== '') {
            $free = (clone $balance)->sumFree();
            if ($filter === 'available') {
                $products->where($free, '>', 0);
            } elseif ($filter === 'empty') {
                $products->where($free, '<=', 0);
            } elseif ($filter === 'low') {
                $products->where($free, '>', 0)->where($free, '<=', DB::raw('products.minimum_stock'));
            } elseif ($filter === 'enough') {
                $products->where($free, '>', DB::raw('products.minimum_stock'));
            } elseif ($filter === 'blocked') {
                $products->where((clone $balance)->selectRaw('COALESCE(SUM(blocked),0)'), '>', 0);
            } elseif ($filter === 'reserved') {
                $products->where((clone $balance)->sumReserved(), '>', 0);
            }
        }

        return $products;
    }
}

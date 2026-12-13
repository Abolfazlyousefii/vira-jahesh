<?php

namespace Modules\Inventory\Actions;

use Modules\Core\Support\WorkspaceAccess;
use Modules\Inventory\Models\StockBalance;
use Modules\Inventory\Models\StockMovement;
use Modules\Inventory\Models\Warehouse;

final class ProductStockSnapshot
{
    public function warehouses()
    {
        WorkspaceAccess::check('Inventory', 'inventory.view');

        return Warehouse::orderBy('name')->get();
    }

    public function for(array $ids, ?int $warehouse = null): array
    {
        WorkspaceAccess::check('Inventory', 'inventory.view');
        if ($warehouse) {
            Warehouse::findOrFail($warehouse);
        }
        $rows = StockBalance::whereIn('product_id', $ids)->when($warehouse, fn ($q) => $q->where('warehouse_id', $warehouse))
            ->select('stock_balances.*')->withFree()->get();

        return collect($ids)->mapWithKeys(fn ($id) => [$id => [
            'physical' => (int) $rows->where('product_id', $id)->sum('quantity'),
            'blocked' => (int) $rows->where('product_id', $id)->sum('blocked'),
            'free' => (int) $rows->where('product_id', $id)->sum('free_quantity'),
            'version' => $warehouse ? (int) ($rows->firstWhere('product_id', $id)?->version ?? 0) : null,
        ]])->all();
    }

    public function ledger(array $ids, ?int $warehouse = null)
    {
        WorkspaceAccess::check('Inventory', 'inventory.view');

        return StockMovement::with('warehouse', 'user')->whereIn('product_id', $ids)
            ->when($warehouse, fn ($q) => $q->where('warehouse_id', $warehouse))->orderByDesc('id');
    }

    public function breakdown(array $ids)
    {
        WorkspaceAccess::check('Inventory', 'inventory.view');
        $balances = StockBalance::whereIn('product_id', $ids)->select('stock_balances.*')->withFree()->get()->groupBy('warehouse_id');

        // Reading a missing balance is zero; never create a balance on a read path.
        return $this->warehouses()->map(fn ($warehouse) => [
            'warehouse' => $warehouse,
            'stocks' => ($balances->get($warehouse->id) ?? collect())->mapWithKeys(fn ($row) => [$row->product_id => [
                'physical' => (int) $row->quantity,
                'blocked' => (int) $row->blocked,
                'free' => (int) $row->free_quantity,
            ]])->all(),
        ]);
    }
}

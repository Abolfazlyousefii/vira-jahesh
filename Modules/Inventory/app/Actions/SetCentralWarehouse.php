<?php

namespace Modules\Inventory\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Inventory\Models\Warehouse;

final class SetCentralWarehouse
{
    public function handle(int $id): void
    {
        WorkspaceAccess::check('Inventory', 'inventory.manage');
        WorkspaceAccess::check('Inventory', 'settings.manage');
        DB::transaction(function () use ($id): void {
            $current = Warehouse::central()->lockForUpdate()->first();
            $warehouse = Warehouse::lockForUpdate()->findOrFail($id);
            if ($warehouse->id === $current?->id) {
                return;
            }
            if ($warehouse->purpose !== null) {
                throw ValidationException::withMessages(['centralWarehouseId' => 'انبار مرجوعی یا ضایعات نمی‌تواند مقصد خرید باشد.']);
            }
            $current?->update(['purpose' => null]);
            $warehouse->update(['purpose' => 'central']);
            activity('inventory')->performedOn($warehouse)->withProperties(['previous_id' => $current?->id])->log('warehouse.central.changed');
        }, 3);
    }
}

<?php

namespace Modules\Inventory\Actions;

use Illuminate\Support\Facades\Validator;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Inventory\Models\Warehouse;

final class CreateWarehouse
{
    public function handle(array $input): Warehouse
    {
        WorkspaceAccess::check('Inventory', 'inventory.manage');
        $input = array_map(fn ($v) => is_string($v) ? trim($v) : $v, $input);
        $data = Validator::make($input, ['name' => 'required|string|max:100|unique:warehouses,name', 'location' => 'nullable|string|max:255', 'custodian' => 'nullable|string|max:100'], [], ['name' => 'نام انبار', 'location' => 'محل انبار', 'custodian' => 'مسئول انبار'])->validate();

        return Warehouse::create($data);
    }
}

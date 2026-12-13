<?php

namespace Modules\Inventory\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Inventory\Models\Warehouse;

final class CreateWarehouse
{
    public function handle(array $input, ?int $id = null): Warehouse
    {
        WorkspaceAccess::check('Inventory', 'inventory.manage');
        WorkspaceAccess::check('Inventory', 'settings.manage');
        $warehouse = $id ? Warehouse::findOrFail($id) : new Warehouse;
        $input = array_map(fn ($v) => is_string($v) ? trim($v) : $v, $input);
        $input['purpose'] = $id ? $warehouse->purpose : (($input['purpose'] ?? '') ?: null);
        $data = Validator::make($input, [
            'name' => ['required', 'string', 'max:100', Rule::unique('warehouses')->ignore($warehouse)],
            'location' => 'nullable|string|max:255',
            'custodian' => 'nullable|string|max:100',
            'purpose' => ['nullable', Rule::in(array_keys(Warehouse::PURPOSES)), Rule::unique('warehouses')->ignore($warehouse)],
        ], [], ['name' => 'نام انبار', 'location' => 'محل انبار', 'custodian' => 'مسئول انبار', 'purpose' => 'کاربری انبار'])->validate();

        return DB::transaction(function () use ($warehouse, $data, $id): Warehouse {
            $warehouse->fill($id ? array_diff_key($data, ['purpose' => true]) : $data)->save();
            activity('inventory')->performedOn($warehouse)->withProperties(['changes' => array_keys($warehouse->getChanges())])->log($id ? 'warehouse.updated' : 'warehouse.created');

            return $warehouse;
        });
    }
}

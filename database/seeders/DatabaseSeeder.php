<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Accounting\Support\AccountingAccess;
use Modules\Core\Support\StaffAccess;
use Modules\Inventory\Support\StocktakeAccess;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $permissions = [
            'panel.access',
            'modules.manage',
            'settings.manage',
            'users.manage',
        ];
        foreach (['customers', 'catalog', 'inventory', 'sales', 'crm', 'pos', ...array_keys(StaffAccess::FULFILLMENT_PERMISSIONS), ...array_keys(StocktakeAccess::SECTIONS), ...array_keys(AccountingAccess::SECTIONS)] as $module) {
            $permissions[] = $module.'.view';
            $permissions[] = $module.'.manage';
        }
        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        Role::findOrCreate('owner', 'web')->syncPermissions($permissions);
        Role::findOrCreate('operator', 'web')->syncPermissions(['panel.access']);
        Role::findOrCreate('staff', 'web')->syncPermissions([]);
    }
}

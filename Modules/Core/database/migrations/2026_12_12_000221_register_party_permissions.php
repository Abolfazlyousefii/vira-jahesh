<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['bank', 'official', 'documents'] as $area) {
            foreach (['view', 'manage'] as $level) {
                Permission::findOrCreate('parties.'.$area.'.'.$level, 'web');
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Preserve administrator-assigned permission records if the workspace is rolled back.
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};

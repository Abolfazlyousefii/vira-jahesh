<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organization_units', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('organization_units')->nullOnDelete();
            $table->unsignedBigInteger('manager_employee_id')->nullable()->index();
            $table->string('name', 120);
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('employees', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->unique()->constrained('users')->nullOnDelete();
            $table->foreignId('organization_unit_id')->nullable()->constrained('organization_units')->nullOnDelete();
            $table->foreignId('manager_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->string('name', 120);
            $table->string('phone', 30)->nullable();
            $table->string('position_title', 120)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['organization_unit_id', 'manager_id']);
            $table->index(['is_active', 'sort_order']);
        });

        Schema::table('organization_units', function (Blueprint $table): void {
            $table->foreign('manager_employee_id')
                ->references('id')
                ->on('employees')
                ->nullOnDelete();
        });

        // Preserve the existing staff accounts by creating their personnel profiles.
        $ownerUserId = DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('roles.name', 'owner')
            ->where('roles.guard_name', 'web')
            ->where('model_has_roles.model_type', 'App\\Models\\User')
            ->value('model_has_roles.model_id');

        $owner = $ownerUserId ? DB::table('users')->where('id', $ownerUserId)->first() : null;
        $ownerEmployeeId = null;

        if ($owner) {
            $ownerEmployeeId = DB::table('employees')->insertGetId([
                'user_id' => $owner->id,
                'name' => $owner->name,
                'position_title' => 'مدیر مجموعه',
                'is_active' => (bool) $owner->is_active,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $otherUsers = DB::table('users')
            ->when($ownerUserId, fn ($query) => $query->where('id', '!=', $ownerUserId))
            ->orderBy('id')
            ->get();

        if ($otherUsers->isNotEmpty()) {
            $defaultUnitId = DB::table('organization_units')->insertGetId([
                'name' => 'بدون واحد سازمانی',
                'sort_order' => 999,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach ($otherUsers as $user) {
                DB::table('employees')->insert([
                    'user_id' => $user->id,
                    'organization_unit_id' => $defaultUnitId,
                    'manager_id' => $ownerEmployeeId,
                    'name' => $user->name,
                    'position_title' => 'همکار',
                    'is_active' => (bool) $user->is_active,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('organization_units', function (Blueprint $table): void {
            $table->dropForeign(['manager_employee_id']);
        });

        Schema::dropIfExists('employees');
        Schema::dropIfExists('organization_units');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stocktake_sessions', function (Blueprint $table): void {
            $table->id();
            $table->uuid('request_token')->unique();
            $table->string('request_hash', 64);
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->string('warehouse_name');
            $table->string('title', 120);
            $table->string('scope', 16);
            $table->string('selector')->nullable();
            $table->text('cutoff')->nullable();
            $table->string('status', 16);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('counter_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('recount_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('shortage_operation_id')->nullable()->unique()->constrained('product_stock_operations')->restrictOnDelete();
            $table->foreignId('surplus_operation_id')->nullable()->unique()->constrained('product_stock_operations')->restrictOnDelete();
            $table->timestamps();
            $table->index(['warehouse_id', 'status']);
        });
        Schema::create('stocktake_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('stocktake_session_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('sku');
            $table->string('barcode')->nullable();
            $table->string('unit')->nullable();
            $table->text('variant')->nullable();
            $table->unsignedInteger('expected');
            $table->unsignedInteger('blocked');
            $table->unsignedBigInteger('balance_version');
            $table->unsignedInteger('first_count')->nullable();
            $table->unsignedInteger('second_count')->nullable();
            $table->unsignedInteger('resolved_count')->nullable();
            $table->string('reason', 500)->nullable();
            $table->unsignedBigInteger('version')->default(0);
            $table->unique(['stocktake_session_id', 'product_id']);
            $table->index(['stocktake_session_id', 'barcode']);
            $table->index(['stocktake_session_id', 'sku']);
        });
        Schema::create('stocktake_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('stocktake_session_id')->constrained()->restrictOnDelete();
            $table->foreignId('stocktake_line_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('actor_name');
            $table->string('kind', 20);
            $table->json('details');
            $table->timestamp('created_at');
            $table->index(['stocktake_session_id', 'id']);
        });
        Schema::create('stocktake_exceptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('stocktake_session_id')->constrained()->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('code', 64);
            $table->string('note', 500)->nullable();
            $table->string('resolution', 500)->nullable();
            $table->timestamps();
        });

        $permissions = [];
        foreach (['stocktake-session', 'stocktake-count', 'stocktake-review'] as $prefix) {
            foreach (['view', 'manage'] as $level) {
                $permissions[] = Permission::findOrCreate($prefix.'.'.$level, 'web');
            }
        }
        Role::findOrCreate('owner', 'web')->givePermissionTo($permissions);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('stocktake_exceptions');
        Schema::dropIfExists('stocktake_events');
        Schema::dropIfExists('stocktake_lines');
        Schema::dropIfExists('stocktake_sessions');
        Permission::whereIn('name', ['stocktake-session.view', 'stocktake-session.manage', 'stocktake-count.view', 'stocktake-count.manage', 'stocktake-review.view', 'stocktake-review.manage'])->get()->each->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};

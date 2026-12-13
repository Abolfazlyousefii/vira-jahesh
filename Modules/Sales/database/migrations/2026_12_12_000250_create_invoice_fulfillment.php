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
        Schema::create('fulfillment_orders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('sale_id')->unique()->constrained()->restrictOnDelete();
            $table->string('status', 20);
            $table->unsignedInteger('version')->default(1);
            $table->json('history');
            $table->string('finance_review', 500)->nullable();
            $table->string('finance_reference', 100)->nullable();
            $table->unsignedSmallInteger('packages')->nullable();
            $table->string('packing_note', 500)->nullable();
            $table->string('shipping_method', 20)->nullable();
            $table->string('tracking', 100)->nullable();
            $table->timestamps();
            $table->index(['status', 'id']);
        });

        Schema::create('fulfillment_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('fulfillment_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sale_item_id')->unique()->constrained()->restrictOnDelete();
            $table->string('barcode', 64)->nullable();
            $table->string('unit', 50)->nullable();
            $table->text('variant')->nullable();
            $table->unsignedInteger('picked')->default(0);
        });

        $permissions = [];
        foreach (['fulfillment-finance', 'fulfillment-picking', 'fulfillment-packing', 'fulfillment-shipping'] as $prefix) {
            foreach (['view', 'manage'] as $level) {
                $permissions[] = Permission::findOrCreate($prefix.'.'.$level, 'web');
            }
        }
        Role::findOrCreate('owner', 'web')->givePermissionTo($permissions);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('fulfillment_lines');
        Schema::dropIfExists('fulfillment_orders');
    }
};

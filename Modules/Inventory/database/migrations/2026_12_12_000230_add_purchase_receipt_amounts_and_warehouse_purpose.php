<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('warehouses', function (Blueprint $table): void {
            $table->string('purpose', 16)->nullable()->unique();
        });

        Schema::table('warehouse_documents', function (Blueprint $table): void {
            $table->unsignedBigInteger('discount_toman')->default(0);
            $table->unsignedBigInteger('shipping_toman')->default(0);
            $table->unsignedBigInteger('tax_toman')->default(0);
            $table->unsignedBigInteger('subtotal_toman')->nullable();
            $table->unsignedBigInteger('total_toman')->nullable();
            $table->index(['supplier_id', 'kind', 'status', 'reference'], 'warehouse_docs_supplier_reference_idx');
        });
    }

    public function down(): void
    {
        Schema::table('warehouse_documents', function (Blueprint $table): void {
            $table->dropIndex('warehouse_docs_supplier_reference_idx');
            $table->dropColumn(['discount_toman', 'shipping_toman', 'tax_toman', 'subtotal_toman', 'total_toman']);
        });
        Schema::table('warehouses', function (Blueprint $table): void {
            $table->dropUnique(['purpose']);
            $table->dropColumn('purpose');
        });
    }
};

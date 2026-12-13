<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_proformas', function (Blueprint $table): void {
            $table->id();
            $table->uuid('request_token')->unique();
            $table->string('request_hash', 64);
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('assigned_employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->foreignId('sale_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->string('customer_name');
            $table->string('warehouse_name');
            $table->string('payment_method', 12);
            $table->string('status', 12);
            $table->unsignedInteger('version');
            $table->unsignedBigInteger('total_toman');
            $table->json('attribution')->nullable();
            $table->json('lines');
            $table->json('details');
            $table->json('history');
            $table->uuid('reservation_source')->nullable()->unique();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'expires_at', 'id']);
        });
        Schema::table('fulfillment_orders', function (Blueprint $table): void {
            $table->foreignId('dispatch_document_id')->nullable()->unique()->constrained('warehouse_documents')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('fulfillment_orders', fn (Blueprint $table) => $table->dropConstrainedForeignId('dispatch_document_id'));
        Schema::dropIfExists('sales_proformas');
    }
};

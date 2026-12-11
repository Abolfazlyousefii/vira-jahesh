<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('warehouses', function (Blueprint $table): void {
            $table->string('location', 255)->nullable();
            $table->string('custodian', 100)->nullable();
        });
        Schema::create('warehouse_documents', function (Blueprint $table): void {
            $table->id();
            $table->uuid('request_token')->unique();
            $table->string('request_hash', 64);
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('kind', 16);
            $table->string('status', 10)->default('draft');
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->foreignId('target_warehouse_id')->nullable()->constrained('warehouses')->restrictOnDelete();
            $table->foreignId('supplier_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('warehouse_name', 100);
            $table->string('target_warehouse_name', 100)->nullable();
            $table->string('supplier_name', 120)->nullable();
            $table->string('reference', 100)->nullable();
            $table->string('reason', 255)->nullable();
            $table->json('lines');
            $table->timestamp('posted_at')->nullable();
            $table->foreignId('posted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['status', 'kind', 'id']);
        });
        Schema::table('stock_documents', fn (Blueprint $table) => $table->foreignId('warehouse_document_id')->nullable()->constrained()->restrictOnDelete());
    }

    public function down(): void
    {
        Schema::table('stock_documents', fn (Blueprint $table) => $table->dropConstrainedForeignId('warehouse_document_id'));
        Schema::dropIfExists('warehouse_documents');
        Schema::table('warehouses', fn (Blueprint $table) => $table->dropColumn(['location', 'custodian']));
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_balances', function (Blueprint $table): void {
            $table->unsignedBigInteger('blocked')->default(0);
            $table->unsignedBigInteger('version')->default(0);
        });
        Schema::table('stock_movements', function (Blueprint $table): void {
            $table->bigInteger('blocked_delta')->default(0);
        });
        Schema::create('product_stock_operations', function (Blueprint $table): void {
            $table->id();
            $table->uuid('request_token')->unique();
            $table->string('request_hash', 64);
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('kind', 16);
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->foreignId('target_warehouse_id')->nullable()->constrained('warehouses')->restrictOnDelete();
            $table->string('reason', 255);
            $table->json('lines');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_stock_operations');
        Schema::table('stock_movements', fn (Blueprint $table) => $table->dropColumn('blocked_delta'));
        Schema::table('stock_balances', fn (Blueprint $table) => $table->dropColumn(['blocked', 'version']));
    }
};

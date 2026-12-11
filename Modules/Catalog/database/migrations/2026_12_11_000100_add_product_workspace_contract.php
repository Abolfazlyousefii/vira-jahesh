<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['products', 'product_groups'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->unsignedInteger('version')->default(0);
                $table->string('lifecycle', 16)->default('active')->index();
                $table->boolean('sale_enabled')->default(true);
                $table->string('mpn', 100)->nullable();
            });
        }
        Schema::table('products', function (Blueprint $table): void {
            $table->string('gtin', 14)->nullable()->unique();
            $table->unsignedInteger('minimum_stock')->default(0);
            $table->unsignedBigInteger('price_toman')->nullable()->default(null)->change();
        });
        Schema::create('catalog_operations', function (Blueprint $table): void {
            $table->id();
            $table->uuid('request_token')->unique();
            $table->string('request_hash', 64);
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('kind', 16);
            $table->string('reason', 255);
            $table->json('payload');
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog_operations');
        // Empty prices cannot safely be changed to zero by rollback. Keep the nullable column.
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn(['gtin', 'minimum_stock']));
        foreach (['products', 'product_groups'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn(['version', 'lifecycle', 'sale_enabled', 'mpn']));
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounting_sale_return_baselines', function (Blueprint $table) {
            $table->unsignedBigInteger('last_legacy_id')->primary();
        });
        // Previous refunds could have been corrected manually. Never repost them automatically.
        DB::table('accounting_sale_return_baselines')->insert(['last_legacy_id' => Schema::hasTable('sale_returns') ? (int) DB::table('sale_returns')->max('id') : 0]);

        Schema::create('accounting_sale_returns', function (Blueprint $table) {
            $table->id();
            $table->uuid('request_token')->unique();
            $table->string('request_hash', 64);
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            // The Sales module is optional and its historical IDs are immutable.
            $table->unsignedBigInteger('return_id')->unique();
            $table->unsignedBigInteger('sale_id')->index();
            $table->foreignId('sale_journal_id')->constrained('accounting_journals')->restrictOnDelete();
            $table->foreignId('journal_id')->unique()->constrained('accounting_journals')->restrictOnDelete();
            $table->date('document_date')->index();
            $table->string('method', 8);
            $table->unsignedBigInteger('bank_id')->nullable();
            $table->string('tracking', 100)->nullable();
            $table->unique(['document_date', 'bank_id', 'tracking'], 'sale_refund_trace');
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('amount');
            $table->unsignedBigInteger('cost')->nullable();
            $table->foreignId('issue_id')->nullable()->constrained('accounting_valuation_issues')->restrictOnDelete();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        if (DB::table('accounting_sale_returns')->exists()) {
            throw new RuntimeException('سابقهٔ مالی مرجوعی فروش قابل حذف نیست.');
        }
        Schema::dropIfExists('accounting_sale_returns');
        Schema::dropIfExists('accounting_sale_return_baselines');
    }
};

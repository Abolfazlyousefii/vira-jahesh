<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounting_liquidity_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('book_id')->constrained('accounting_books')->restrictOnDelete();
            $table->foreignId('year_id')->constrained('accounting_years')->restrictOnDelete();
            $table->uuid('token')->unique();
            $table->char('fingerprint', 64);
            $table->string('kind', 3);
            $table->string('title', 120);
            $table->date('due');
            $table->unsignedBigInteger('amount');
            $table->string('reason', 500);
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');
            $table->string('status', 12)->default('open');
            $table->foreignId('finished_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('finished_at')->nullable();
            $table->string('finish_reason', 500)->nullable();
            $table->index(['book_id', 'status', 'due']);
            $table->index(['book_id', 'fingerprint']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accounting_liquidity_plans');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounting_statement_batches', function (Blueprint $t) {
            $t->id();
            $t->foreignId('year_id')->constrained('accounting_years')->restrictOnDelete();
            $t->foreignId('detail_id')->constrained('accounting_dimensions')->restrictOnDelete();
            $t->string('method', 8);
            $t->index(['year_id', 'detail_id', 'method'], 'statement_fund');
            $t->uuid('token')->unique();
            $t->char('digest', 64);
            $t->bigInteger('opening')->nullable();
            $t->bigInteger('closing')->nullable();
            $t->unsignedInteger('count');
            $t->bigInteger('total');
            $t->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $t->timestamp('created_at');
            $t->foreignId('voided_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamp('voided_at')->nullable();
            $t->string('void_reason')->nullable();
        });
        Schema::create('accounting_statement_rows', function (Blueprint $t) {
            $t->id();
            $t->foreignId('batch_id')->constrained('accounting_statement_batches')->restrictOnDelete();
            $t->date('date');
            $t->bigInteger('amount');
            $t->string('reference', 100);
            $t->string('description');
            $t->char('fingerprint', 64);
            // Only active records occupy a unique slot. Voided records retain the full original data.
            $t->boolean('active')->nullable()->default(true);
            $t->unique(['fingerprint', 'active'], 'statement_active_row');
        });
        Schema::create('accounting_bank_matches', function (Blueprint $t) {
            $t->id();
            $t->foreignId('row_id')->constrained('accounting_statement_rows')->restrictOnDelete();
            $t->uuid('token')->unique();
            $t->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $t->timestamp('created_at');
            $t->foreignId('undone_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamp('undone_at')->nullable();
            $t->string('reason')->nullable();
            $t->boolean('active')->nullable()->default(true);
            $t->unique(['row_id', 'active'], 'bank_active_match');
        });
        Schema::create('accounting_bank_match_lines', function (Blueprint $t) {
            $t->foreignId('match_id')->constrained('accounting_bank_matches')->restrictOnDelete();
            $t->foreignId('line_id')->constrained('accounting_lines')->restrictOnDelete();
            $t->primary(['match_id', 'line_id']);
            $t->boolean('active')->nullable()->default(true);
            $t->unique(['line_id', 'active'], 'bank_active_line');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accounting_bank_match_lines');
        Schema::dropIfExists('accounting_bank_matches');
        Schema::dropIfExists('accounting_statement_rows');
        Schema::dropIfExists('accounting_statement_batches');
    }
};

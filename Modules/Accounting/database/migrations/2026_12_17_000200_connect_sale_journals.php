<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accounting_rule_versions', function (Blueprint $t) {
            // A saved phase-one simulation must never silently become a live sales rule.
            $t->boolean('sale_approved')->default(false);
        });
        Schema::table('accounting_journals', function (Blueprint $t) {
            // Sales is optional and its tables need not be installed with the book.
            $t->unsignedBigInteger('sale_id')->nullable()->unique();
            $t->foreignId('sale_receipt_rule_id')->nullable()->constrained('accounting_rule_versions')->restrictOnDelete();
            $t->foreignId('sale_terminal_id')->nullable()->constrained('accounting_dimensions')->restrictOnDelete();
            $t->string('sale_tracking', 64)->nullable();
            $t->unique(['document_date', 'sale_terminal_id', 'sale_tracking'], 'sale_daily_trace');
        });
    }

    public function down(): void
    {
        if (DB::table('accounting_journals')->whereNotNull('sale_id')->exists() || DB::table('accounting_rule_versions')->where('sale_approved', true)->exists()) {
            throw new RuntimeException('پیوند اسناد و قواعد تأییدشدهٔ فروش قابل حذف نیست.');
        }
        Schema::table('accounting_journals', function (Blueprint $t) {
            $t->dropUnique('sale_daily_trace');
            $t->dropUnique(['sale_id']);
            $t->dropConstrainedForeignId('sale_receipt_rule_id');
            $t->dropConstrainedForeignId('sale_terminal_id');
            $t->dropColumn(['sale_id', 'sale_tracking']);
        });
        Schema::table('accounting_rule_versions', fn (Blueprint $t) => $t->dropColumn('sale_approved'));
    }
};

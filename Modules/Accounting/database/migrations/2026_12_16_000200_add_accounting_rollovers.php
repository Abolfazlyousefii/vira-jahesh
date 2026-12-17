<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accounting_journals', function (Blueprint $table) {
            $table->string('fiscal_kind', 12)->nullable();
            $table->unique(['year_id', 'fiscal_kind']);
        });
        Schema::create('accounting_rollovers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('source_id')->unique()->constrained('accounting_years')->restrictOnDelete();
            $table->foreignId('target_id')->unique()->constrained('accounting_years')->restrictOnDelete();
            $table->foreignId('equity_id')->constrained('accounting_accounts')->restrictOnDelete();
            $table->bigInteger('result');
            $table->string('digest', 64);
            foreach (['result_id', 'closing_id', 'opening_id'] as $name) {
                $table->foreignId($name)->nullable()->unique()->constrained('accounting_journals')->restrictOnDelete();
            }
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        if (DB::table('accounting_rollovers')->exists()) {
            throw new RuntimeException('عملیات پایان سال ثبت شده است و سوابق آن قابل حذف نیست.');
        }
        Schema::dropIfExists('accounting_rollovers');
        Schema::table('accounting_journals', function (Blueprint $table) {
            $table->dropUnique(['year_id', 'fiscal_kind']);
            $table->dropColumn('fiscal_kind');
        });
    }
};

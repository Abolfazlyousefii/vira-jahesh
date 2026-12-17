<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounting_rule_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('book_id')->constrained('accounting_books')->restrictOnDelete();
            $table->string('operation', 32);
            $table->unsignedInteger('revision');
            $table->boolean('enabled');
            $table->string('prefix', 60)->nullable();
            $table->json('accounts');
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->timestamp('created_at');
            $table->unique(['book_id', 'operation', 'revision'], 'accounting_rule_revision');
        });
        Schema::table('accounting_journals', function (Blueprint $table): void {
            $table->foreignId('rule_version_id')->nullable()->constrained('accounting_rule_versions')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('accounting_rule_versions')->exists()) {
            throw new RuntimeException('سابقهٔ قواعد صدور سند قابل حذف نیست.');
        }
        Schema::table('accounting_journals', fn (Blueprint $table) => $table->dropConstrainedForeignId('rule_version_id'));
        Schema::drop('accounting_rule_versions');
    }
};

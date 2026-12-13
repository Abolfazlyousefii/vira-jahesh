<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accounting_journals', function (Blueprint $table): void {
            $table->string('reference', 120)->nullable();
            $table->string('evidence_path', 255)->nullable();
            $table->string('evidence_name', 180)->nullable();
        });
        Schema::table('accounting_lines', function (Blueprint $table): void {
            $table->index('journal_id');
        });
    }

    public function down(): void
    {
        Schema::table('accounting_lines', function (Blueprint $table): void {
            $table->dropIndex(['journal_id']);
        });
        Schema::table('accounting_journals', function (Blueprint $table): void {
            $table->dropColumn(['reference', 'evidence_path', 'evidence_name']);
        });
    }
};

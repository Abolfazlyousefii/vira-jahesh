<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounting_pos_queue', function (Blueprint $table) {
            // Sales is optional. Only new cash-register transactions populate this queue.
            $table->unsignedBigInteger('sale_id')->primary();
            $table->foreignId('year_id')->constrained('accounting_years')->restrictOnDelete();
            $table->date('document_date');
            $table->foreignId('journal_id')->nullable()->unique()->constrained('accounting_journals')->restrictOnDelete();
            $table->string('request_hash', 64)->nullable();
            $table->index(['year_id', 'journal_id']);
        });
    }

    public function down(): void
    {
        if (DB::table('accounting_pos_queue')->exists()) {
            throw new RuntimeException('فروش‌های صندوق در انتظار ثبت یا دارای سند هستند. حذف سابقه مجاز نیست.');
        }
        Schema::dropIfExists('accounting_pos_queue');
    }
};

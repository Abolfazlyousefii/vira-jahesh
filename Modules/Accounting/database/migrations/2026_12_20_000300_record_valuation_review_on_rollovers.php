<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accounting_rollovers', fn (Blueprint $table) => $table->string('valuation_review', 500)->nullable());
    }

    public function down(): void
    {
        if (DB::table('accounting_rollovers')->whereNotNull('valuation_review')->exists()) {
            throw new RuntimeException('سابقهٔ تأیید مغایرت بهای فروش وجود دارد. بازگشت خودکار مجاز نیست.');
        }

        Schema::table('accounting_rollovers', fn (Blueprint $table) => $table->dropColumn('valuation_review'));
    }
};

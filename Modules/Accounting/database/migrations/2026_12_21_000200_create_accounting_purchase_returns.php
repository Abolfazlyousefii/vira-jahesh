<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accounting_purchases', fn (Blueprint $t) => $t->unsignedBigInteger('returned')->default(0));
        Schema::create('accounting_purchase_returns', function (Blueprint $t) {
            $t->id();
            $t->foreignId('purchase_id')->constrained('accounting_purchases')->restrictOnDelete();
            $t->unsignedBigInteger('receipt_id')->index();
            $t->unsignedBigInteger('warehouse_id');
            $t->foreignId('journal_id')->unique()->constrained('accounting_journals')->restrictOnDelete();
            $t->date('date');
            $t->string('reference', 64)->nullable();
            $t->string('reason', 500);
            $t->json('lines');
            foreach (['total', 'cost', 'tax', 'credit'] as $field) {
                $t->unsignedBigInteger($field);
            }
            $t->bigInteger('variance');
            $t->uuid('token')->unique();
            $t->char('fingerprint', 64);
            $t->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $t->timestamp('created_at');
        });
    }

    public function down(): void
    {
        if (DB::table('accounting_purchase_returns')->exists()) {
            throw new RuntimeException('برگشت خرید ثبت شده است و سوابق متصل به انبار و دفتر نباید حذف شوند.');
        }
        Schema::dropIfExists('accounting_purchase_returns');
        Schema::table('accounting_purchases', fn (Blueprint $t) => $t->dropColumn('returned'));
    }
};

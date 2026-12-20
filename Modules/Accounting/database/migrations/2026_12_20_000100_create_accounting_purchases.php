<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accounting_rule_versions', fn (Blueprint $t) => $t->boolean('purchase_approved')->default(false));
        Schema::create('accounting_purchases', function (Blueprint $t) {
            $t->id();
            $t->foreignId('year_id')->constrained('accounting_years')->restrictOnDelete();
            $t->foreignId('party_id')->constrained('parties')->restrictOnDelete();
            $t->unsignedBigInteger('supplier_id');
            $t->string('supplier_name');
            $t->string('reference', 64);
            $t->string('reference_key', 64)->nullable();
            $t->unique(['year_id', 'supplier_id', 'reference_key'], 'purchase_supplier_reference');
            $t->date('date');
            $t->date('due');
            $t->json('lines');
            foreach (['discount', 'freight', 'tax', 'total', 'paid'] as $field) {
                $t->unsignedBigInteger($field)->default(0);
            }
            $t->string('note', 500)->nullable();
            $t->string('proof')->nullable();
            $t->timestamp('cancelled_at')->nullable();
            $t->foreignId('journal_id')->nullable()->unique()->constrained('accounting_journals')->restrictOnDelete();
            $t->unsignedInteger('version');
            $t->timestamps();
        });
        Schema::create('accounting_purchase_receipts', function (Blueprint $t) {
            $t->unsignedBigInteger('receipt_id')->primary();
            $t->foreignId('purchase_id')->constrained('accounting_purchases')->restrictOnDelete();
        });
        Schema::create('accounting_purchase_payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('purchase_id')->constrained('accounting_purchases')->restrictOnDelete();
            $t->foreignId('voucher_id')->nullable()->unique()->constrained('accounting_vouchers')->restrictOnDelete();
            $t->foreignId('cheque_id')->nullable()->unique()->constrained('accounting_cheques')->restrictOnDelete();
            $t->foreignId('journal_id')->constrained('accounting_journals')->restrictOnDelete();
            $t->date('date');
            $t->unsignedBigInteger('amount');
            $t->timestamp('released_at')->nullable();
        });
        Schema::create('accounting_purchase_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('purchase_id')->constrained('accounting_purchases')->restrictOnDelete();
            $t->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $t->uuid('token')->unique();
            $t->string('fingerprint', 64)->nullable();
            $t->string('title');
            $t->timestamp('created_at');
        });
        $parent = DB::table('accounting_accounts')->where('book_id', 1)->where('code', '12')->where('level', 2)->value('id');
        if ($parent && ! DB::table('accounting_accounts')->where('book_id', 1)->where('code', '1206')->exists()) {
            DB::table('accounting_accounts')->insert(['book_id' => 1, 'parent_id' => $parent, 'code' => '1206', 'name' => 'اعتبار مالیات بر ارزش افزوده خرید', 'level' => 3, 'kind' => 'asset', 'party_required' => false]);
        }
        Role::findOrCreate('owner', 'web')->givePermissionTo([Permission::findOrCreate('accounting-purchases.view', 'web'), Permission::findOrCreate('accounting-purchases.manage', 'web')]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        if (DB::table('accounting_purchases')->exists() || DB::table('accounting_rule_versions')->where('purchase_approved', true)->exists()) {
            throw new RuntimeException('ابتدا سوابق خرید و قواعد دفتر را بررسی کنید. بازگشت خودکار مجاز نیست.');
        }
        foreach (['accounting_purchase_events', 'accounting_purchase_payments', 'accounting_purchase_receipts', 'accounting_purchases'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('accounting_rule_versions', fn (Blueprint $t) => $t->dropColumn('purchase_approved'));
        Permission::whereIn('name', ['accounting-purchases.view', 'accounting-purchases.manage'])->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        // Keep 1206 intact because other journals may already use it.
    }
};

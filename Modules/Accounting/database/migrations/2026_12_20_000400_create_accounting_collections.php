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
        Schema::create('accounting_collections', function (Blueprint $t) {
            $t->id();
            $t->foreignId('year_id')->constrained('accounting_years')->restrictOnDelete();
            $t->foreignId('party_id')->constrained('parties')->restrictOnDelete();
            $t->date('date');
            $t->string('reference', 80)->nullable();
            $t->string('note', 500)->nullable();
            $t->unsignedBigInteger('amount');
            $t->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $t->uuid('token')->unique();
            $t->string('fingerprint', 64);
            $t->string('digest', 64);
            $t->timestamp('created_at');
            $t->index(['party_id', 'date']);
        });
        Schema::create('accounting_collection_allocations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('collection_id')->constrained('accounting_collections')->restrictOnDelete();
            // The immutable sales amount lets Treasury undo a receipt even while Sales is disabled.
            $t->unsignedBigInteger('sale_id');
            $t->unsignedBigInteger('invoice_total');
            $t->foreignId('voucher_id')->nullable()->constrained('accounting_vouchers')->restrictOnDelete();
            $t->foreignId('cheque_id')->nullable()->constrained('accounting_cheques')->restrictOnDelete();
            $t->foreignId('journal_id')->constrained('accounting_journals')->restrictOnDelete();
            $t->unsignedBigInteger('amount');
            $t->timestamp('released_at')->nullable();
            $t->timestamp('created_at');
            $t->index(['sale_id', 'released_at'], 'collection_sale_active');
            $t->index(['voucher_id', 'released_at'], 'collection_voucher_active');
            $t->index(['cheque_id', 'released_at'], 'collection_cheque_active');
        });
        Role::findOrCreate('owner', 'web')->givePermissionTo([
            Permission::findOrCreate('accounting-collections.view', 'web'),
            Permission::findOrCreate('accounting-collections.manage', 'web'),
        ]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        if (DB::table('accounting_collections')->exists()) {
            throw new RuntimeException('به دلیل وجود سوابق وصول، بازگشت این تغییر مجاز نیست.');
        }
        Schema::dropIfExists('accounting_collection_allocations');
        Schema::dropIfExists('accounting_collections');
        Permission::where('guard_name', 'web')->whereIn('name', ['accounting-collections.view', 'accounting-collections.manage'])->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};

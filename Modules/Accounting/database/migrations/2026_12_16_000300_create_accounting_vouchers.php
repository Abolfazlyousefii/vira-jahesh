<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accounting_journals', function (Blueprint $t) {
            $t->string('treasury_kind', 12)->nullable();
        });
        Schema::create('accounting_vouchers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('year_id')->constrained('accounting_years')->restrictOnDelete();
            $t->uuid('token')->unique();
            $t->char('payload_hash', 64);
            $t->unsignedInteger('version');
            $t->string('kind', 12);
            $t->date('date');
            $t->foreignId('party_id')->constrained('parties')->restrictOnDelete();
            $t->string('party_name', 180);
            $t->string('description', 250);
            $t->string('reference', 80)->nullable();
            $t->unsignedBigInteger('amount');
            $t->foreignId('author_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('editor_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('journal_id')->nullable()->unique()->constrained('accounting_journals')->restrictOnDelete();
            $t->string('cancel_reason', 250)->nullable();
            $t->timestamps();
            $t->index(['year_id', 'date', 'kind']);
        });
        Schema::create('accounting_voucher_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('voucher_id')->constrained('accounting_vouchers')->restrictOnDelete();
            $t->string('method', 12);
            $t->foreignId('account_id')->constrained('accounting_accounts')->restrictOnDelete();
            $t->foreignId('detail_id')->nullable()->constrained('accounting_dimensions')->restrictOnDelete();
            $t->string('title', 145);
            $t->string('tracking', 64)->nullable()->index();
            $t->unsignedBigInteger('amount');
        });
        Role::findOrCreate('owner', 'web')->givePermissionTo([
            Permission::findOrCreate('accounting-treasury.view', 'web'),
            Permission::findOrCreate('accounting-treasury.manage', 'web'),
        ]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('accounting_voucher_lines');
        Schema::dropIfExists('accounting_vouchers');
        Schema::table('accounting_journals', fn (Blueprint $t) => $t->dropColumn('treasury_kind'));
        Permission::query()->whereIn('name', ['accounting-treasury.view', 'accounting-treasury.manage'])->get()->each->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};

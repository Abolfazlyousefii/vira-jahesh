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
        Schema::create('accounting_expense_categories', function (Blueprint $t) {
            $t->id();
            $t->foreignId('account_id')->constrained('accounting_accounts')->restrictOnDelete();
            $t->foreignId('parent_id')->nullable()->constrained('accounting_expense_categories')->restrictOnDelete();
            $t->string('name', 100);
            $t->boolean('active')->default(true);
            $t->unique(['parent_id', 'name']);
        });
        Schema::create('accounting_funds', function (Blueprint $t) {
            $t->id();
            $t->foreignId('detail_id')->unique()->constrained('accounting_dimensions')->restrictOnDelete();
            $t->foreignId('party_id')->constrained('parties')->restrictOnDelete();
            $t->string('party_name', 180);
            $t->unsignedBigInteger('ceiling');
            $t->foreignId('author_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('closed_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamp('closed_at')->nullable();
            $t->timestamp('created_at');
        });
        Schema::create('accounting_expenses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('year_id')->constrained('accounting_years')->restrictOnDelete();
            $t->uuid('token')->unique();
            $t->char('fingerprint', 64);
            $t->unsignedInteger('version');
            $t->string('kind', 12);
            $t->string('status', 12);
            $t->date('date');
            $t->string('title', 180);
            $t->foreignId('category_id')->nullable()->constrained('accounting_expense_categories')->restrictOnDelete();
            $t->string('category_name', 210)->nullable();
            $t->foreignId('fund_id')->nullable()->constrained('accounting_funds')->restrictOnDelete();
            $t->foreignId('party_id')->nullable()->constrained('parties')->restrictOnDelete();
            $t->string('party_name', 180)->nullable();
            $t->unsignedBigInteger('amount');
            $t->string('reference', 80)->nullable();
            $t->string('method', 12);
            $t->foreignId('detail_id')->nullable()->constrained('accounting_dimensions')->restrictOnDelete();
            $t->string('tracking', 64)->nullable();
            $t->json('payload');
            $t->json('preview');
            $t->string('proof_path')->nullable();
            $t->string('proof_hash', 64)->nullable();
            $t->foreignId('author_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('journal_id')->nullable()->unique()->constrained('accounting_journals')->restrictOnDelete();
            $t->timestamps();
            $t->index(['year_id', 'kind', 'status', 'date'], 'ae_period');
            $t->index(['fund_id', 'status']);
            $t->index(['detail_id', 'date', 'tracking'], 'ae_tracking');
        });
        Schema::create('accounting_expense_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('expense_id')->constrained('accounting_expenses')->restrictOnDelete();
            $t->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $t->string('action', 20);
            $t->string('note', 400)->nullable();
            $t->json('snapshot')->nullable();
            $t->timestamp('created_at');
        });
        Schema::create('accounting_expense_links', function (Blueprint $t) {
            $t->id();
            $t->foreignId('expense_id')->constrained('accounting_expenses')->restrictOnDelete();
            $t->foreignId('voucher_id')->nullable()->constrained('accounting_vouchers')->restrictOnDelete();
            $t->foreignId('cheque_id')->nullable()->constrained('accounting_cheques')->restrictOnDelete();
            $t->unsignedBigInteger('amount');
            $t->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $t->timestamp('created_at');
            $t->timestamp('released_at')->nullable();
            $t->index(['expense_id', 'released_at']);
        });
        foreach (DB::table('accounting_accounts')->where('book_id', 1)->where('kind', 'expense')->where('level', 3)->whereIn('code', ['6001', '6002', '6003', '6004'])->get() as $a) {
            DB::table('accounting_expense_categories')->insert(['account_id' => $a->id, 'name' => mb_substr($a->name, 0, 100)]);
        }
        Role::findOrCreate('owner', 'web')->givePermissionTo([Permission::findOrCreate('accounting-expenses.view', 'web'), Permission::findOrCreate('accounting-expenses.manage', 'web')]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        foreach (['expense_links', 'expense_events', 'expenses', 'funds', 'expense_categories'] as $name) {
            Schema::dropIfExists('accounting_'.$name);
        }
        Permission::query()->whereIn('name', ['accounting-expenses.view', 'accounting-expenses.manage'])->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};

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
        // Historical simulation rules must be reviewed again before affecting the live ledger.
        Schema::table('accounting_rule_versions', fn (Blueprint $t) => $t->boolean('cost_approved')->default(false));
        Schema::create('accounting_valuation_bases', function (Blueprint $t) {
            $t->id();
            $t->foreignId('year_id')->constrained('accounting_years')->restrictOnDelete();
            // The book remains installable independently of Inventory, Sales and Catalog.
            $t->unsignedBigInteger('movement_id')->unique();
            $t->unsignedBigInteger('warehouse_id');
            $t->unsignedBigInteger('product_id');
            $t->unsignedBigInteger('quantity');
            $t->unsignedBigInteger('unit_toman');
            $t->string('note', 500);
            $t->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $t->timestamp('created_at');
        });
        Schema::create('accounting_valuation_issues', function (Blueprint $t) {
            $t->id();
            $t->foreignId('year_id')->constrained('accounting_years')->restrictOnDelete();
            $t->foreignId('journal_id')->constrained('accounting_journals')->restrictOnDelete();
            $t->unsignedBigInteger('movement_id')->unique();
            $t->unsignedBigInteger('warehouse_id');
            $t->unsignedBigInteger('product_id');
            $t->unsignedBigInteger('sale_id');
            $t->index(['year_id', 'sale_id']);
            $t->unsignedBigInteger('quantity');
            $t->unsignedBigInteger('cost_toman');
            $t->unsignedBigInteger('sale_toman');
            $t->string('digest', 64)->index();
            $t->json('snapshot');
            $t->timestamp('created_at');
        });
        Role::findOrCreate('owner', 'web')->givePermissionTo([
            Permission::findOrCreate('accounting-valuation.view', 'web'),
            Permission::findOrCreate('accounting-valuation.manage', 'web'),
        ]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        if (DB::table('accounting_valuation_bases')->exists() || DB::table('accounting_valuation_issues')->exists()
            || DB::table('accounting_rule_versions')->where('cost_approved', true)->exists()) {
            throw new RuntimeException('سابقهٔ ارزش‌گذاری، سند بها یا قاعدهٔ فعال وجود دارد. بازگشت خودکار مجاز نیست.');
        }
        Schema::dropIfExists('accounting_valuation_issues');
        Schema::dropIfExists('accounting_valuation_bases');
        Schema::table('accounting_rule_versions', fn (Blueprint $t) => $t->dropColumn('cost_approved'));
        Permission::where('guard_name', 'web')->whereIn('name', ['accounting-valuation.view', 'accounting-valuation.manage'])->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};

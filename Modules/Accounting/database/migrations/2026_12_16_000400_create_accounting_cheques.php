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
        Schema::create('accounting_cheques', function (Blueprint $t) {
            $t->id();
            $t->foreignId('book_id')->constrained('accounting_books')->restrictOnDelete();
            $t->string('kind', 4);
            $t->string('purpose', 12);
            $t->foreignId('party_id')->constrained('parties')->restrictOnDelete();
            $t->string('party_name');
            $t->string('issuer', 150);
            $t->string('serial', 20);
            $t->string('series', 16);
            $t->string('bank', 100);
            $t->string('branch', 100);
            $t->string('location', 120);
            $t->string('format', 12);
            $t->text('sayad_secret')->nullable();
            $t->char('sayad_last', 4)->nullable();
            $t->char('identity_hash', 64)->nullable()->unique();
            $t->boolean('verified')->default(false);
            $t->date('issued');
            $t->date('due');
            $t->unsignedBigInteger('amount');
            $t->string('state', 20);
            $t->foreignId('account_id')->nullable()->constrained('accounting_dimensions')->restrictOnDelete();
            $t->foreignId('recipient_id')->nullable()->constrained('parties')->restrictOnDelete();
            $t->date('last_date');
            $t->unsignedInteger('version');
            $t->timestamps();
            $t->index(['book_id', 'state', 'due']);
            $t->index(['book_id', 'due']);
        });
        Schema::create('accounting_cheque_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cheque_id')->constrained('accounting_cheques')->restrictOnDelete();
            $t->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('journal_id')->nullable()->unique()->constrained('accounting_journals')->restrictOnDelete();
            $t->uuid('token')->unique();
            $t->char('fingerprint', 64);
            $t->string('operation', 20);
            $t->string('state', 20);
            $t->date('date');
            $t->string('reference', 100)->nullable();
            $t->string('note', 400)->nullable();
            $t->string('holder');
            $t->json('prior')->nullable();
            $t->timestamp('created_at');
            $t->index(['cheque_id', 'id']);
        });
        Schema::create('accounting_cheque_access', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cheque_id')->constrained('accounting_cheques')->restrictOnDelete();
            $t->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $t->timestamp('created_at');
        });
        $parent = DB::table('accounting_accounts')->where('book_id', 1)->where('code', '12')->where('level', 2)->where('kind', 'asset')->value('id');
        if ($parent && ! DB::table('accounting_accounts')->where('book_id', 1)->where('code', '1204')->exists()) {
            DB::table('accounting_accounts')->insert(['book_id' => 1, 'parent_id' => $parent, 'code' => '1204', 'name' => 'اسناد در جریان وصول', 'level' => 3, 'kind' => 'asset', 'party_required' => true]);
            DB::table('accounting_books')->where('id', 1)->increment('chart_version');
        }
        Role::findOrCreate('owner', 'web')->givePermissionTo([Permission::findOrCreate('accounting-cheques.view', 'web'), Permission::findOrCreate('accounting-cheques.manage', 'web')]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('accounting_cheque_access');
        Schema::dropIfExists('accounting_cheque_events');
        Schema::dropIfExists('accounting_cheques');
        // Keep account 1204: historical journal lines may still refer to it.
        Permission::query()->whereIn('name', ['accounting-cheques.view', 'accounting-cheques.manage'])->get()->each->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};

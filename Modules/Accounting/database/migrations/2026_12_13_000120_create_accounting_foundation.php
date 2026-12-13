<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Accounting\Support\AccountingAccess;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounting_books', function (Blueprint $table): void {
            $table->id();
            $table->string('amount_unit', 16);
        });
        DB::table('accounting_books')->insert(['id' => 1, 'amount_unit' => 'toman']);

        Schema::create('accounting_years', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('book_id')->constrained('accounting_books')->restrictOnDelete();
            $table->string('name', 80);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->unsignedBigInteger('next_number')->default(1);
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('closing_reason', 500)->nullable();
            $table->unique(['book_id', 'starts_on']);
        });
        Schema::create('accounting_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('book_id')->constrained('accounting_books')->restrictOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('accounting_accounts')->restrictOnDelete();
            $table->string('code', 16);
            $table->string('name', 100);
            $table->string('kind', 20);
            $table->unsignedTinyInteger('level');
            $table->boolean('party_required')->default(false);
            $table->boolean('active')->default(true);
            $table->unique(['book_id', 'code']);
        });
        Schema::create('accounting_journals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('year_id')->constrained('accounting_years')->restrictOnDelete();
            $table->uuid('request_token')->unique();
            $table->string('request_hash', 64);
            $table->date('document_date');
            $table->string('description', 500);
            $table->string('status', 10)->default('draft');
            $table->unsignedBigInteger('number')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('reverses_id')->nullable()->unique()->constrained('accounting_journals')->restrictOnDelete();
            $table->foreignId('author_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('posted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();
            $table->unique(['year_id', 'number']);
            $table->index(['year_id', 'status', 'document_date']);
        });
        Schema::create('accounting_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('journal_id')->constrained('accounting_journals')->restrictOnDelete();
            $table->foreignId('account_id')->constrained('accounting_accounts')->restrictOnDelete();
            $table->foreignId('party_id')->nullable()->constrained('parties')->restrictOnDelete();
            $table->string('party_name', 180)->nullable();
            $table->string('note', 200)->nullable();
            $table->unsignedBigInteger('debit')->default(0);
            $table->unsignedBigInteger('credit')->default(0);
            $table->index(['account_id', 'journal_id']);
        });
        $permissions = [];
        foreach (array_keys(AccountingAccess::SECTIONS) as $prefix) {
            foreach (['view', 'manage'] as $level) {
                $permissions[] = Permission::findOrCreate($prefix.'.'.$level, 'web');
            }
        }
        Role::findOrCreate('owner', 'web')->givePermissionTo($permissions);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        foreach (['lines', 'journals', 'accounts', 'years', 'books'] as $table) {
            Schema::dropIfExists('accounting_'.$table);
        }
        Permission::query()->whereIn('name', collect(array_keys(AccountingAccess::SECTIONS))
            ->flatMap(fn ($prefix) => [$prefix.'.view', $prefix.'.manage']))->get()->each->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};

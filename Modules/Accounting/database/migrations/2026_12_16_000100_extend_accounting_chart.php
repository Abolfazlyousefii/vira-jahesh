<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accounting_books', function (Blueprint $t) {
            $t->unsignedBigInteger('chart_version')->default(0);
            $t->json('account_defaults')->nullable();
        });
        Schema::table('accounting_accounts', function (Blueprint $t) {
            $t->string('nature', 12)->nullable();
            $t->string('detail_rule', 12)->nullable();
            $t->string('center_rule', 12)->nullable();
            $t->json('detail_groups')->nullable();
        });
        Schema::create('accounting_dimensions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('book_id')->constrained('accounting_books')->restrictOnDelete();
            $t->string('type', 12);
            $t->string('code', 16);
            $t->string('name', 100);
            $t->string('kind', 16)->nullable();
            $t->string('extra', 120)->nullable();
            $t->json('detail_groups')->nullable();
            $t->unique(['book_id', 'type', 'code']);
        });
        Schema::table('accounting_lines', function (Blueprint $t) {
            foreach (['detail', 'center'] as $name) {
                $t->foreignId($name.'_id')->nullable()->constrained('accounting_dimensions')->restrictOnDelete();
                $t->string($name.'_name', 100)->nullable();
            }
        });
        Schema::create('accounting_chart_changes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('book_id')->constrained('accounting_books')->restrictOnDelete();
            $t->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $t->unsignedBigInteger('revision');
            $t->string('operation', 20);
            $t->json('changes');
            $t->timestamp('created_at');
            $t->unique(['book_id', 'revision']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accounting_chart_changes');
        Schema::table('accounting_lines', function (Blueprint $t) {
            $t->dropConstrainedForeignId('detail_id');
            $t->dropConstrainedForeignId('center_id');
            $t->dropColumn(['detail_name', 'center_name']);
        });
        Schema::dropIfExists('accounting_dimensions');
        Schema::table('accounting_accounts', fn (Blueprint $t) => $t->dropColumn(['nature', 'detail_rule', 'center_rule', 'detail_groups']));
        Schema::table('accounting_books', fn (Blueprint $t) => $t->dropColumn(['chart_version', 'account_defaults']));
    }
};

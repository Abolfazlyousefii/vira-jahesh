<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounting_statement_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('book_id')->constrained('accounting_books')->restrictOnDelete();
            $table->foreignId('year_id')->constrained('accounting_years')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->char('digest', 64);
            $table->string('note');
            $table->timestamp('created_at');
            $table->unique(['year_id', 'digest']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accounting_statement_reviews');
    }
};

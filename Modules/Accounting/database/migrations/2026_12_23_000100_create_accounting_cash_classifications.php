<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['accounting_cash_classifications', 'accounting_cash_classification_log'] as $name) {
            Schema::create($name, function (Blueprint $table) use ($name) {
                $table->id();
                $table->foreignId('journal_id')->constrained('accounting_journals')->restrictOnDelete();
                $table->string('category', 16);
                $table->string('reason');
                $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
                $table->timestamps();
                if ($name === 'accounting_cash_classifications') {
                    $table->unique('journal_id');
                } else {
                    $table->index(['journal_id', 'id']);
                }
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('accounting_cash_classification_log');
        Schema::dropIfExists('accounting_cash_classifications');
    }
};

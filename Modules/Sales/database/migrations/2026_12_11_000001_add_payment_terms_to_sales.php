<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table): void {
            // Null preserves historical full-payment behavior without rewriting records.
            $table->unsignedBigInteger('received_toman')->nullable();
            $table->text('payment_terms_note')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sales', fn (Blueprint $table) => $table->dropColumn(['received_toman', 'payment_terms_note']));
    }
};

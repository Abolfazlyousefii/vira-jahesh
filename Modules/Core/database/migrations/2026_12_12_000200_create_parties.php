<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('parties', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120);
            $table->string('kind', 16)->nullable();
            $table->timestamps();
            $table->index(['name', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('parties');
    }
};

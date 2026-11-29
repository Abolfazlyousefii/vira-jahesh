<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crm_followup_reminder_views', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('reminder_date');
            $table->timestamps();
            $table->unique(['user_id', 'reminder_date'], 'crm_followup_reminder_user_date_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_followup_reminder_views');
    }
};

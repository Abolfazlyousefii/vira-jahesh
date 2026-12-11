<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transfer_documents', function (Blueprint $table): void {
            $table->uuid('request_token')->nullable()->unique();
            $table->string('request_hash', 64)->nullable();
            $table->string('follow_up_policy', 16)->nullable();
            $table->unsignedInteger('follow_up_count')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('transfer_documents', function (Blueprint $table): void {
            $table->dropUnique(['request_token']);
            $table->dropColumn(['request_token', 'request_hash', 'follow_up_policy', 'follow_up_count']);
        });
    }
};

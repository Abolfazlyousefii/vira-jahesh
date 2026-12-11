<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('follow_ups', function (Blueprint $table): void {
            $table->foreignId('assigned_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->boolean('retained_access')->default(false);
            $table->string('kind', 16)->default('task');
            $table->uuid('request_token')->nullable()->unique();
            $table->string('request_hash', 64)->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->string('outcome', 24)->nullable();
            $table->text('result_note')->nullable();
            $table->string('completion_hash', 64)->nullable();
            $table->foreignId('parent_follow_up_id')->nullable()->unique()->constrained('follow_ups')->restrictOnDelete();
            $table->index(['assigned_user_id', 'status', 'due_at'], 'follow_ups_assignee_queue');
            $table->index(['customer_id', 'status', 'id'], 'follow_ups_customer_queue');
        });
        // Historical authors remain unchanged; their old implicit responsibility becomes explicit.
        DB::table('follow_ups')->update(['assigned_user_id' => DB::raw('user_id')]);
        Schema::create('follow_up_activities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('follow_up_id')->constrained('follow_ups')->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('actor_name');
            $table->string('event', 24);
            $table->json('before')->nullable();
            $table->json('after');
            $table->timestamp('created_at');
            $table->index(['follow_up_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('follow_up_activities');
        Schema::table('follow_ups', function (Blueprint $table): void {
            $table->dropForeign(['assigned_user_id']);
            $table->dropForeign(['parent_follow_up_id']);
            $table->dropIndex('follow_ups_assignee_queue');
            $table->dropIndex('follow_ups_customer_queue');
            $table->dropUnique(['request_token']);
            $table->dropUnique(['parent_follow_up_id']);
            $table->dropColumn(['assigned_user_id', 'retained_access', 'kind', 'request_token', 'request_hash', 'version', 'outcome', 'result_note', 'completion_hash', 'parent_follow_up_id']);
        });
    }
};

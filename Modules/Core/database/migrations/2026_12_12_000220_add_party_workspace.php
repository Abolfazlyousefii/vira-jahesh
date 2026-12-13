<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('party_profiles', function (Blueprint $table): void {
            $table->foreignId('party_id')->primary()->constrained()->restrictOnDelete();
            $table->unsignedInteger('version')->default(0);
            $table->timestamp('archived_at')->nullable()->index();
            $table->text('identity')->nullable();
            $table->text('contacts')->nullable();
            $table->text('addresses')->nullable();
            $table->text('related')->nullable();
            $table->text('customer')->nullable();
            $table->text('supplier')->nullable();
            $table->text('bank')->nullable();
            $table->text('official')->nullable();
            $table->text('notes')->nullable();
            $table->string('province', 64)->nullable()->index();
            $table->string('primary_contact', 190)->nullable();
            $table->string('city', 100)->nullable();
            $table->string('customer_group', 100)->nullable();
            $table->string('supplier_group', 100)->nullable();
            $table->text('search_text')->nullable();
        });
        Schema::create('party_official_identifiers', function (Blueprint $table): void {
            $table->foreignId('party_id')->constrained()->restrictOnDelete();
            $table->string('kind', 20);
            $table->char('fingerprint', 64)->unique();
            $table->primary(['party_id', 'kind']);
        });
        Schema::create('party_changes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('party_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('event', 32);
            $table->string('reason', 300)->nullable();
            $table->uuid('request_token')->nullable()->unique();
            $table->char('request_fingerprint', 64)->nullable();
            $table->timestamp('created_at');
            $table->index(['party_id', 'id']);
        });
        Schema::create('party_files', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('party_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 24);
            $table->string('name', 180);
            $table->string('path')->unique();
            $table->timestamp('archived_at')->nullable();
            $table->timestamp('created_at');
            $table->index(['party_id', 'kind', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('party_files');
        Schema::dropIfExists('party_changes');
        Schema::dropIfExists('party_official_identifiers');
        Schema::dropIfExists('party_profiles');
    }
};

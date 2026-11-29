<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transfer_document_sequences', function (Blueprint $table): void {
            $table->unsignedSmallInteger('document_year')->primary();
            $table->unsignedInteger('last_number')->default(0);
        });

        Schema::create('transfer_documents', function (Blueprint $table): void {
            $table->id();
            $table->string('document_number', 32)->unique();
            $table->string('type', 20);
            $table->foreignId('to_employee_id')
                ->nullable()
                ->constrained('employees')
                ->nullOnDelete();
            $table->string('to_employee_name', 120);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->text('reason')->nullable();
            $table->timestamps();

            $table->index(['type', 'created_at']);
        });

        Schema::create('transfer_document_customers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('transfer_document_id')
                ->constrained('transfer_documents')
                ->cascadeOnDelete();
            $table->foreignId('customer_id')
                ->constrained('customers')
                ->restrictOnDelete();
            $table->foreignId('from_employee_id')
                ->nullable()
                ->constrained('employees')
                ->nullOnDelete();
            $table->string('from_employee_name', 120)->nullable();
            $table->timestamps();

            $table->unique(
                ['transfer_document_id', 'customer_id'],
                'transfer_doc_customers_document_customer_unique'
            );
            $table->index('customer_id');
        });

        Schema::create('transfer_document_sales', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('transfer_document_id')
                ->constrained('transfer_documents')
                ->cascadeOnDelete();
            $table->foreignId('sale_id')
                ->constrained('sales')
                ->restrictOnDelete();
            $table->foreignId('from_employee_id')
                ->nullable()
                ->constrained('employees')
                ->nullOnDelete();
            $table->string('from_employee_name', 120)->nullable();
            $table->timestamps();

            $table->unique(
                ['transfer_document_id', 'sale_id'],
                'transfer_doc_sales_document_sale_unique'
            );
            $table->index('sale_id');
        });

        Schema::create('transfer_document_attachments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('transfer_document_id')
                ->constrained('transfer_documents')
                ->cascadeOnDelete();
            $table->string('disk', 40)->default('local');
            $table->string('path', 1024);
            $table->string('original_name', 255);
            $table->string('mime_type', 127);
            $table->unsignedBigInteger('size_bytes');
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['transfer_document_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transfer_document_attachments');
        Schema::dropIfExists('transfer_document_sales');
        Schema::dropIfExists('transfer_document_customers');
        Schema::dropIfExists('transfer_documents');
        Schema::dropIfExists('transfer_document_sequences');
    }
};

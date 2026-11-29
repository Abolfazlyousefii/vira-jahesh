<?php

namespace Tests\Feature;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Modules\Customers\Models\Customer;
use Modules\Sales\Models\Sale;
use Modules\Sales\Models\TransferDocument;
use Modules\Sales\Models\TransferDocumentAttachment;
use Modules\Sales\Models\TransferDocumentCustomer;
use Modules\Sales\Models\TransferDocumentSale;
use Tests\TestCase;

class TransferInfrastructureSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_and_sale_assignment_columns_are_nullable_for_legacy_records(): void
    {
        $this->assertColumnIsNullable('customers', 'assigned_employee_id');
        $this->assertColumnIsNullable('sales', 'assigned_employee_id');
    }

    public function test_transfer_documents_store_number_type_target_and_creator(): void
    {
        $this->assertTrue(Schema::hasColumns('transfer_documents', [
            'id',
            'document_number',
            'type',
            'to_employee_id',
            'to_employee_name',
            'created_by',
            'reason',
            'created_at',
            'updated_at',
        ]));
    }

    public function test_customer_and_sale_transfer_rows_keep_the_previous_assignment(): void
    {
        $this->assertTrue(Schema::hasColumns('transfer_document_customers', [
            'id',
            'transfer_document_id',
            'customer_id',
            'from_employee_id',
            'from_employee_name',
            'created_at',
            'updated_at',
        ]));

        $this->assertTrue(Schema::hasColumns('transfer_document_sales', [
            'id',
            'transfer_document_id',
            'sale_id',
            'from_employee_id',
            'from_employee_name',
            'created_at',
            'updated_at',
        ]));
    }

    public function test_attachments_and_yearly_document_sequences_have_dedicated_tables(): void
    {
        $this->assertTrue(Schema::hasColumns('transfer_document_attachments', [
            'id',
            'transfer_document_id',
            'disk',
            'path',
            'original_name',
            'mime_type',
            'size_bytes',
            'uploaded_by',
            'created_at',
            'updated_at',
        ]));

        $this->assertTrue(Schema::hasColumns('transfer_document_sequences', [
            'document_year',
            'last_number',
        ]));
    }

    public function test_transfer_models_expose_the_expected_eloquent_relationships(): void
    {
        $this->assertInstanceOf(BelongsTo::class, (new Customer)->assignedEmployee());
        $this->assertInstanceOf(BelongsTo::class, (new Sale)->assignedEmployee());

        $document = new TransferDocument;
        $this->assertInstanceOf(BelongsTo::class, $document->targetEmployee());
        $this->assertInstanceOf(BelongsTo::class, $document->creator());
        $this->assertInstanceOf(HasMany::class, $document->customers());
        $this->assertInstanceOf(HasMany::class, $document->sales());
        $this->assertInstanceOf(HasMany::class, $document->attachments());

        $this->assertInstanceOf(BelongsTo::class, (new TransferDocumentCustomer)->document());
        $this->assertInstanceOf(BelongsTo::class, (new TransferDocumentCustomer)->customer());
        $this->assertInstanceOf(BelongsTo::class, (new TransferDocumentCustomer)->fromEmployee());
        $this->assertInstanceOf(BelongsTo::class, (new TransferDocumentSale)->document());
        $this->assertInstanceOf(BelongsTo::class, (new TransferDocumentSale)->sale());
        $this->assertInstanceOf(BelongsTo::class, (new TransferDocumentSale)->fromEmployee());
        $this->assertInstanceOf(BelongsTo::class, (new TransferDocumentAttachment)->document());
        $this->assertInstanceOf(BelongsTo::class, (new TransferDocumentAttachment)->uploadedBy());
    }

    private function assertColumnIsNullable(string $table, string $column): void
    {
        $definition = collect(Schema::getColumns($table))->firstWhere('name', $column);

        $this->assertNotNull($definition, "The {$table}.{$column} column must exist.");
        $this->assertTrue($definition['nullable'], "The {$table}.{$column} column must be nullable.");
    }
}

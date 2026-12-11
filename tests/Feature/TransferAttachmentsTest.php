<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Core\Models\Employee;
use Modules\Customers\Models\Customer;
use Modules\Sales\Actions\RecordTransfer;
use Modules\Sales\Models\TransferDocumentAttachment;
use RuntimeException;
use Tests\TestCase;

class TransferAttachmentsTest extends TestCase
{
    use RefreshDatabase;

    private function staff(string $title, ?Employee $manager = null): Employee
    {
        $user = User::factory()->create();
        $user->givePermissionTo(['panel.access', 'customers.view', 'sales.view']);
        if ($title === 'مدیر فروش') {
            $user->givePermissionTo(['customers.manage', 'sales.manage']);
        }

        return Employee::create([
            'user_id' => $user->id,
            'name' => $user->name,
            'position_title' => $title,
            'manager_id' => $manager?->id,
            'is_active' => true,
        ]);
    }

    private function customer(string $mobile, Employee $employee): Customer
    {
        $customer = Customer::create(['name' => 'مشتری '.$mobile, 'mobile' => $mobile]);
        $customer->forceFill(['assigned_employee_id' => $employee->id])->save();

        return $customer;
    }

    private function pdf(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('document.pdf', "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n");
    }

    public function test_keyed_attachment_retry_preserves_one_document_and_one_private_file(): void
    {
        $this->seed();
        Storage::fake('transfer_documents');
        $manager = $this->staff('مدیر فروش');
        $source = $this->staff('فروشنده', $manager);
        $target = $this->staff('فروشنده', $manager);
        $customer = $this->customer('09120000001', $source);
        $this->actingAs($manager->user);
        $token = (string) Str::uuid();
        $document = app(RecordTransfer::class)->handle('customers', [$customer->id], $target->id, 'واگذاری', [$this->pdf()], $source->id, null, $token);
        $again = app(RecordTransfer::class)->handle('customers', [$customer->id], $target->id, 'واگذاری', [$this->pdf()], $source->id, null, $token);
        $this->assertSame($document->id, $again->id);
        $this->assertDatabaseCount('transfer_documents', 1);
        $this->assertDatabaseCount('transfer_document_attachments', 1);
        $this->assertCount(1, Storage::disk('transfer_documents')->allFiles());
    }

    public function test_pdf_and_image_are_stored_privately_with_document_metadata(): void
    {
        $this->seed();
        Storage::fake('transfer_documents');
        $manager = $this->staff('مدیر فروش');
        $source = $this->staff('فروشنده', $manager);
        $target = $this->staff('فروشنده', $manager);
        $customer = $this->customer('09120000001', $source);
        $this->actingAs($manager->user);

        $document = app(RecordTransfer::class)->handle('customers', [$customer->id], $target->id, 'واگذاری', [
            $this->pdf(),
            UploadedFile::fake()->image('image.png', 20, 20),
        ]);

        $this->assertCount(2, $document->attachments);
        foreach ($document->attachments as $attachment) {
            $this->assertSame('transfer_documents', $attachment->disk);
            $this->assertSame($manager->user_id, $attachment->uploaded_by);
            Storage::disk('transfer_documents')->assertExists($attachment->path);
            $this->assertGreaterThan(0, $attachment->size_bytes);
        }
        $this->assertSame(['application/pdf', 'image/png'], $document->attachments->pluck('mime_type')->all());
        $this->assertSame($target->id, $customer->fresh()->assigned_employee_id);
        $this->assertFalse(config('filesystems.disks.transfer_documents.serve'));
    }

    public function test_invalid_file_or_failed_transfer_leaves_no_files_or_documents(): void
    {
        $this->seed();
        Storage::fake('transfer_documents');
        $manager = $this->staff('مدیر فروش');
        $source = $this->staff('فروشنده', $manager);
        $target = $this->staff('فروشنده', $manager);
        $customer = $this->customer('09120000001', $source);
        $this->actingAs($manager->user);

        foreach ([
            [[$customer->id], [UploadedFile::fake()->createWithContent('fake.pdf', '<html>Not a PDF</html>')]],
            [[$customer->id], [$this->pdf()->size(5121)]],
            [[$customer->id], array_fill(0, 6, $this->pdf())],
            [[$customer->id, $customer->id + 1000], [$this->pdf()]],
        ] as [$ids, $files]) {
            try {
                app(RecordTransfer::class)->handle('customers', $ids, $target->id, 'واگذاری', $files);
                $this->fail('Invalid transfer was accepted.');
            } catch (ValidationException) {
                $this->assertSame($source->id, $customer->fresh()->assigned_employee_id);
                $this->assertDatabaseCount('transfer_documents', 0);
                $this->assertDatabaseCount('transfer_document_attachments', 0);
                $this->assertSame([], Storage::disk('transfer_documents')->allFiles());
            }
        }
    }

    public function test_download_checks_document_membership_and_role_on_every_request(): void
    {
        $this->seed();
        Storage::fake('transfer_documents');
        $director = $this->staff('مدیر اجرایی');
        $manager = $this->staff('مدیر فروش', $director);
        $source = $this->staff('فروشنده', $manager);
        $target = $this->staff('فروشنده', $manager);
        $other = $this->staff('فروشنده', $manager);
        $customer = $this->customer('09120000001', $source);
        $second = $this->customer('09120000002', $other);
        $this->actingAs($manager->user);
        $document = app(RecordTransfer::class)->handle('customers', [$customer->id, $second->id], $target->id, 'واگذاری', [$this->pdf()]);
        $attachment = $document->attachments()->firstOrFail();
        $url = route('panel.transfers.attachments.download', [$document->id, $attachment->id]);

        $this->get($url)->assertOk()->assertDownload('document.pdf')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->actingAs($director->user)->get($url)->assertOk();
        $this->actingAs($target->user)->get($url)->assertOk();
        $this->actingAs($source->user)->get($url)->assertForbidden();
        $this->actingAs($other->user)->get($url)->assertForbidden();
        $this->actingAs($manager->user)->get(route('panel.transfers.attachments.download', [$document->id + 1000, $attachment->id]))->assertNotFound();
        config(['vira.modules.Sales.enabled' => false]);
        $this->get($url)->assertNotFound();
    }

    public function test_attachment_metadata_failure_rolls_back_assignment_document_and_files(): void
    {
        $this->seed();
        Storage::fake('transfer_documents');
        $manager = $this->staff('مدیر فروش');
        $source = $this->staff('فروشنده', $manager);
        $target = $this->staff('فروشنده', $manager);
        $customer = $this->customer('09120000001', $source);
        $this->actingAs($manager->user);
        TransferDocumentAttachment::creating(fn () => throw new RuntimeException('Simulated attachment metadata failure'));

        try {
            app(RecordTransfer::class)->handle('customers', [$customer->id], $target->id, 'واگذاری', [$this->pdf()]);
            $this->fail('The simulated write failure was not propagated.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated attachment metadata failure', $exception->getMessage());
        }

        $this->assertSame($source->id, $customer->fresh()->assigned_employee_id);
        $this->assertDatabaseCount('transfer_documents', 0);
        $this->assertDatabaseCount('transfer_document_customers', 0);
        $this->assertDatabaseCount('transfer_document_attachments', 0);
        $this->assertDatabaseCount('transfer_document_sequences', 0);
        $this->assertSame([], Storage::disk('transfer_documents')->allFiles());
    }

    public function test_single_source_may_download_but_mismatched_attachment_or_missing_file_is_not_found(): void
    {
        $this->seed();
        Storage::fake('transfer_documents');
        $manager = $this->staff('مدیر فروش');
        $source = $this->staff('فروشنده', $manager);
        $target = $this->staff('فروشنده', $manager);
        $outsider = $this->staff('فروشنده', $manager);
        $customer = $this->customer('09120000001', $source);
        $this->actingAs($manager->user);
        $document = app(RecordTransfer::class)->handle('customers', [$customer->id], $target->id, 'واگذاری', [$this->pdf()]);
        $other = app(RecordTransfer::class)->handle('customers', [$customer->id], $source->id, 'بازگشت', [$this->pdf()]);
        $attachment = $document->attachments()->firstOrFail();
        $otherAttachment = $other->attachments()->firstOrFail();
        $url = route('panel.transfers.attachments.download', [$document->id, $attachment->id]);

        $this->actingAs($source->user)->get($url)->assertOk();
        $this->actingAs($outsider->user)->get($url)->assertForbidden();
        $this->actingAs($manager->user)->get(route('panel.transfers.attachments.download', [$document->id, $otherAttachment->id]))->assertNotFound();
        Storage::disk('transfer_documents')->delete($attachment->path);
        $this->get($url)->assertNotFound();
    }
}

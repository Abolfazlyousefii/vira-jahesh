<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Modules\Core\Models\Employee;
use Modules\Customers\Models\Customer;
use Modules\Sales\Actions\RecordTransfer;
use Modules\Sales\Livewire\TransfersPage;
use Tests\TestCase;

class TransferWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    private function staff(string $title, ?Employee $manager = null): Employee
    {
        $user = User::factory()->create();
        $user->givePermissionTo(['panel.access', 'customers.view', 'sales.view']);

        return Employee::create([
            'user_id' => $user->id,
            'name' => $user->name,
            'position_title' => $title,
            'manager_id' => $manager?->id,
            'is_active' => true,
        ]);
    }

    private function customer(string $name, string $mobile, Employee $seller): Customer
    {
        $customer = Customer::create(compact('name', 'mobile'));
        $customer->forceFill(['assigned_employee_id' => $seller->id])->save();

        return $customer;
    }

    public function test_manager_can_open_workspace_and_submit_group_transfer_with_attachment(): void
    {
        $this->seed();
        Storage::fake('transfer_documents');
        $manager = $this->staff('مدیر فروش');
        $source = $this->staff('فروشنده', $manager);
        $target = $this->staff('فروشنده', $manager);
        $first = $this->customer('مشتری اول', '09120000001', $source);
        $second = $this->customer('مشتری دوم', '09120000002', $source);
        $this->actingAs($manager->user)->get(route('panel.customers.transfers'))->assertOk()->assertSee('مدیریت انتقالات');

        Livewire::test(TransfersPage::class)
            ->call('selectPage')
            ->set('targetId', (string) $target->id)
            ->set('reason', 'توزیع مشتریان')
            ->set('files', [UploadedFile::fake()->image('proof.png', 20, 20)])
            ->call('submitTransfer')
            ->assertHasNoErrors()
            ->assertSet('tab', 'documents')
            ->assertSee('سند انتقال ثبت شد');

        $this->assertSame($target->id, $first->fresh()->assigned_employee_id);
        $this->assertSame($target->id, $second->fresh()->assigned_employee_id);
        $this->assertDatabaseCount('transfer_documents', 1);
        $this->assertDatabaseCount('transfer_document_attachments', 1);
    }

    public function test_read_only_manager_and_seller_cannot_submit_through_livewire(): void
    {
        $this->seed();
        $director = $this->staff('مدیر اجرایی');
        $manager = $this->staff('مدیر فروش', $director);
        $source = $this->staff('فروشنده', $manager);
        $target = $this->staff('فروشنده', $manager);
        $customer = $this->customer('مشتری اول', '09120000001', $source);

        foreach ([$source, $director] as $actor) {
            $this->actingAs($actor->user);
            Livewire::test(TransfersPage::class)
                ->assertSet('tab', 'documents')
                ->call('submitTransfer')
                ->assertForbidden();
        }
        $this->assertSame($source->id, $customer->fresh()->assigned_employee_id);
        $this->assertDatabaseCount('transfer_documents', 0);
    }

    public function test_archive_and_print_restrict_mixed_source_documents(): void
    {
        $this->seed();
        $manager = $this->staff('مدیر فروش');
        $source = $this->staff('فروشنده', $manager);
        $other = $this->staff('فروشنده', $manager);
        $target = $this->staff('فروشنده', $manager);
        $first = $this->customer('مشتری اول', '09120000001', $source);
        $second = $this->customer('مشتری دوم', '09120000002', $other);
        $this->actingAs($manager->user);
        $document = app(RecordTransfer::class)->handle('customers', [$first->id, $second->id], $target->id, 'واگذاری');

        $this->actingAs($source->user);
        Livewire::test(TransfersPage::class)
            ->assertDontSee($document->document_number)
            ->call('openDocument', $document->id)
            ->assertNotFound();
        $this->get(route('panel.customers.transfers.print', $document->id))->assertNotFound();

        $this->actingAs($target->user);
        Livewire::test(TransfersPage::class)
            ->assertSee($document->document_number)
            ->call('openDocument', $document->id)
            ->assertSee('مشتری دوم');
        $this->get(route('panel.customers.transfers.print', $document->id))->assertOk()->assertSee($document->document_number);
    }

    public function test_disabled_sales_module_prevents_workspace_access(): void
    {
        $this->seed();
        $manager = $this->staff('مدیر فروش');
        config(['vira.modules.Sales.enabled' => false]);
        $this->actingAs($manager->user)->get(route('panel.customers.transfers'))->assertNotFound();
    }
}

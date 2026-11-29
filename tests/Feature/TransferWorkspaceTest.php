<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Modules\Core\Models\Employee;
use Modules\Customers\Models\Customer;
use Modules\Inventory\Models\Warehouse;
use Modules\Sales\Actions\RecordTransfer;
use Modules\Sales\Livewire\TransfersPage;
use Modules\Sales\Models\Sale;
use Modules\Sales\Models\TransferDocument;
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

    public function test_transfer_workspace_opens_on_archive_and_manager_can_open_new_transfer_modal(): void
    {
        $this->seed();
        $manager = $this->staff('مدیر فروش');
        $this->actingAs($manager->user);

        Livewire::test(TransfersPage::class)
            ->assertSet('tab', 'documents')
            ->assertSet('modalOpen', false)
            ->assertSee('آرشیو اسناد انتقال')
            ->assertSee('ثبت انتقال جدید')
            ->call('openTransferModal', 'customers')
            ->assertSet('modalOpen', true)
            ->assertSet('tab', 'customers')
            ->assertSee('موارد انتخاب‌شده')
            ->call('closeTransferModal')
            ->assertSet('modalOpen', false)
            ->assertSet('tab', 'documents');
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
            ->call('openTransferModal', 'customers')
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

    public function test_invoice_tab_changes_only_the_invoice_responsibility(): void
    {
        $this->seed();
        $manager = $this->staff('مدیر فروش');
        $source = $this->staff('فروشنده', $manager);
        $target = $this->staff('فروشنده', $manager);
        $customer = $this->customer('مشتری فاکتور', '09120000001', $source);
        $warehouse = Warehouse::create(['name' => 'انبار انتقال']);
        $sale = Sale::create([
            'request_token' => (string) Str::uuid(),
            'request_hash' => str_repeat('a', 64),
            'customer_id' => $customer->id,
            'customer_name' => $customer->name,
            'warehouse_id' => $warehouse->id,
            'user_id' => $source->user_id,
            'channel' => 'direct',
            'payment_method' => 'cash',
            'total_toman' => 100000,
        ]);
        $sale->forceFill(['assigned_employee_id' => $source->id])->save();
        $this->actingAs($manager->user);

        Livewire::test(TransfersPage::class)
            ->call('openTransferModal', 'sales')
            ->call('toggleRecord', $sale->id)
            ->set('targetId', (string) $target->id)
            ->set('reason', 'تغییر مسئول فاکتور')
            ->call('submitTransfer')
            ->assertHasNoErrors()
            ->assertSee('سند انتقال ثبت شد');

        $this->assertSame($source->id, $customer->fresh()->assigned_employee_id);
        $this->assertSame($target->id, $sale->fresh()->assigned_employee_id);
        $this->assertSame($source->user_id, $sale->fresh()->user_id);
        $this->assertSame(100000, $sale->fresh()->total_toman);
    }

    public function test_selection_remains_across_filters_but_is_reset_when_switching_tabs(): void
    {
        $this->seed();
        $manager = $this->staff('مدیر فروش');
        $source = $this->staff('فروشنده', $manager);
        $first = $this->customer('آریا', '09120000001', $source);
        $second = $this->customer('پارس', '09120000002', $source);
        $this->actingAs($manager->user);

        Livewire::test(TransfersPage::class)
            ->call('openTransferModal', 'customers')
            ->set('search', 'آریا')
            ->call('selectPage')
            ->assertSet('selected', [$first->id])
            ->set('search', 'پارس')
            ->call('selectPage')
            ->assertSet('selected', [$first->id, $second->id])
            ->call('openTransferModal', 'sales')
            ->assertSet('selected', []);
    }

    public function test_system_owner_can_access_all_transfer_sections_without_an_active_employee_profile(): void
    {
        $this->seed();
        Storage::fake('transfer_documents');

        $owner = User::factory()->create();
        $owner->assignRole('owner');
        Employee::create([
            'user_id' => $owner->id,
            'name' => 'مدیر سیستم',
            'position_title' => 'مدیر سیستم',
            'is_active' => false,
        ]);

        $firstSeller = $this->staff('فروشنده');
        $secondSeller = $this->staff('فروشنده');
        $target = $this->staff('فروشنده');
        $first = $this->customer('مشتری اول', '09120000001', $firstSeller);
        $second = $this->customer('مشتری دوم', '09120000002', $secondSeller);

        $this->actingAs($owner);
        $this->get(route('panel.customers.transfers'))->assertOk();

        Livewire::test(TransfersPage::class)
            ->assertSet('tab', 'documents')
            ->call('openTransferModal', 'sales')
            ->assertSet('tab', 'sales')
            ->call('openTransferModal', 'customers')
            ->call('selectPage')
            ->assertSet('selected', [$first->id, $second->id])
            ->set('targetId', (string) $target->id)
            ->set('reason', 'انتقال مدیریتی')
            ->set('files', [UploadedFile::fake()->image('owner-proof.png', 20, 20)])
            ->call('submitTransfer')
            ->assertHasNoErrors()
            ->assertSet('tab', 'documents')
            ->assertSee('سند انتقال ثبت شد');

        $this->assertSame($target->id, $first->fresh()->assigned_employee_id);
        $this->assertSame($target->id, $second->fresh()->assigned_employee_id);
        $this->assertDatabaseCount('transfer_documents', 1);

        $document = TransferDocument::query()->firstOrFail();
        $attachment = $document->attachments()->firstOrFail();
        $this->get(route('panel.transfers.attachments.download', [$document->id, $attachment->id]))
            ->assertOk()
            ->assertDownload('owner-proof.png');

        Livewire::test(TransfersPage::class)
            ->call('openDocument', $document->id)
            ->assertSee('مشتری دوم');
    }
}

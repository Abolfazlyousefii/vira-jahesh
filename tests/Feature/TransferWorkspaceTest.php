<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
            ->assertSee('مسئول مبدأ')
            ->call('closeTransferModal')
            ->assertSet('modalOpen', false)
            ->assertSet('tab', 'documents');
    }

    public function test_transfer_modal_has_clear_required_labels_and_separate_customer_invoice_styles(): void
    {
        $this->seed();
        $manager = $this->staff('مدیر فروش');
        $this->actingAs($manager->user);

        Livewire::test(TransfersPage::class)
            ->call('openTransferModal', 'customers')
            ->assertSee('vt-modal--customers', false)
            ->assertSee('class="vt-field-label"', false)
            ->assertSee('class="vt-required"', false)
            ->assertSee('vt-modal-scroll-region', false)
            ->call('openTransferModal', 'sales')
            ->assertSee('vt-modal--sales', false);
    }

    public function test_manager_can_submit_group_transfer_without_an_attachment(): void
    {
        $this->seed();
        $manager = $this->staff('مدیر فروش');
        $source = $this->staff('فروشنده', $manager);
        $target = $this->staff('فروشنده', $manager);
        $first = $this->customer('مشتری اول', '09120000001', $source);
        $second = $this->customer('مشتری دوم', '09120000002', $source);
        $this->actingAs($manager->user)->get(route('panel.customers.transfers'))->assertOk()->assertSee('مدیریت انتقالات');

        Livewire::test(TransfersPage::class)
            ->call('openTransferModal', 'customers')
            ->set('sourceId', (string) $source->id)
            ->set('recordSearch', 'مشتری')
            ->call('selectSearchResults')
            ->set('targetId', (string) $target->id)
            ->set('reason', 'توزیع مشتریان')
            ->call('submitTransfer')
            ->assertHasNoErrors()
            ->assertSet('tab', 'documents')
            ->assertSee('سند انتقال ثبت شد');

        $this->assertSame($target->id, $first->fresh()->assigned_employee_id);
        $this->assertSame($target->id, $second->fresh()->assigned_employee_id);
        $this->assertDatabaseCount('transfer_documents', 1);
        $this->assertDatabaseCount('transfer_document_attachments', 0);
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
            ->set('sourceId', (string) $source->id)
            ->set('recordSearch', (string) $sale->id)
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
            ->set('sourceId', (string) $source->id)
            ->set('recordSearch', 'آریا')
            ->call('selectSearchResults')
            ->assertSet('selected', [$first->id])
            ->set('recordSearch', 'پارس')
            ->call('selectSearchResults')
            ->assertSet('selected', [$first->id, $second->id])
            ->call('openTransferModal', 'sales')
            ->assertSet('selected', []);
    }

    public function test_system_owner_can_access_all_transfer_sections_without_an_active_employee_profile(): void
    {
        $this->seed();
        $owner = User::factory()->create();
        $owner->assignRole('owner');
        Employee::create([
            'user_id' => $owner->id,
            'name' => 'مدیر سیستم',
            'position_title' => 'مدیر سیستم',
            'is_active' => false,
        ]);

        $firstSeller = $this->staff('فروشنده');
        $target = $this->staff('فروشنده');
        $first = $this->customer('مشتری اول', '09120000001', $firstSeller);
        $second = $this->customer('مشتری دوم', '09120000002', $firstSeller);

        $this->actingAs($owner);
        $this->get(route('panel.customers.transfers'))->assertOk();

        Livewire::test(TransfersPage::class)
            ->assertSet('tab', 'documents')
            ->call('openTransferModal', 'sales')
            ->assertSet('tab', 'sales')
            ->call('openTransferModal', 'customers')
            ->set('sourceId', (string) $firstSeller->id)
            ->set('recordSearch', 'مشتری')
            ->call('selectSearchResults')
            ->assertSet('selected', [$first->id, $second->id])
            ->set('targetId', (string) $target->id)
            ->set('reason', 'انتقال مدیریتی')
            ->call('submitTransfer')
            ->assertHasNoErrors()
            ->assertSet('tab', 'documents')
            ->assertSee('سند انتقال ثبت شد');

        $this->assertSame($target->id, $first->fresh()->assigned_employee_id);
        $this->assertSame($target->id, $second->fresh()->assigned_employee_id);
        $this->assertDatabaseCount('transfer_documents', 1);

        $document = TransferDocument::query()->firstOrFail();
        Livewire::test(TransfersPage::class)
            ->call('openDocument', $document->id)
            ->assertSee('مشتری دوم');
    }

    public function test_customer_transfer_search_matches_customer_code_name_and_phone_for_the_selected_source(): void
    {
        $this->seed();
        $manager = $this->staff('مدیر فروش');
        $source = $this->staff('فروشنده', $manager);
        $other = $this->staff('فروشنده', $manager);
        $byCode = $this->customer('مشتری کددار', '09120000011', $source);
        $byPhone = $this->customer('مشتری تلفنی', '09120000012', $source);
        $byName = $this->customer('مشتری نامی', '09120000013', $source);
        $foreign = $this->customer('مشتری فروشنده دیگر', '09120000014', $other);
        $this->actingAs($manager->user);

        $page = Livewire::test(TransfersPage::class)
            ->call('openTransferModal', 'customers')
            ->set('sourceId', (string) $source->id)
            ->set('recordSearch', (string) $byCode->id)
            ->assertSee('مشتری کددار')
            ->assertDontSee('مشتری فروشنده دیگر')
            ->set('recordSearch', '09120000012')
            ->assertSee('مشتری تلفنی')
            ->set('recordSearch', 'مشتری نامی')
            ->assertSee('مشتری نامی');

        $this->assertNotSame($byPhone->id, $byName->id);
        $this->assertNotSame($foreign->id, $byCode->id);
        $page->assertDontSee('بارگذاری فایل')
            ->assertDontSee('انتخاب همین صفحه')
            ->assertDontSee('قبلی')
            ->assertDontSee('بعدی');
    }

    public function test_invoice_transfer_search_uses_the_invoice_number_not_the_customer_name(): void
    {
        $this->seed();
        $manager = $this->staff('مدیر فروش');
        $source = $this->staff('فروشنده', $manager);
        $target = $this->staff('فروشنده', $manager);
        $customer = $this->customer('مشتری فاکتور', '09120000021', $source);
        $warehouse = Warehouse::create(['name' => 'انبار جست‌وجوی فاکتور']);
        $sale = Sale::create([
            'request_token' => (string) Str::uuid(),
            'request_hash' => str_repeat('b', 64),
            'customer_id' => $customer->id,
            'customer_name' => $customer->name,
            'warehouse_id' => $warehouse->id,
            'user_id' => $source->user_id,
            'channel' => 'direct',
            'payment_method' => 'cash',
            'total_toman' => 250000,
        ]);
        $sale->forceFill(['assigned_employee_id' => $source->id])->save();
        $this->actingAs($manager->user);

        Livewire::test(TransfersPage::class)
            ->call('openTransferModal', 'sales')
            ->set('sourceId', (string) $source->id)
            ->set('recordSearch', (string) $sale->invoice_number)
            ->assertSee('#'.number_format((int) $sale->invoice_number))
            ->set('recordSearch', $customer->name)
            ->assertDontSee('#'.number_format((int) $sale->invoice_number));
    }

    public function test_transfer_requires_a_source_seller_and_the_new_form_has_no_attachment_or_pagination_controls(): void
    {
        $this->seed();
        $manager = $this->staff('مدیر فروش');
        $target = $this->staff('فروشنده', $manager);
        $this->actingAs($manager->user);

        Livewire::test(TransfersPage::class)
            ->call('openTransferModal', 'customers')
            ->assertDontSee('بارگذاری فایل')
            ->assertDontSee('انتخاب همین صفحه')
            ->assertDontSee('قبلی')
            ->assertDontSee('بعدی')
            ->set('targetId', (string) $target->id)
            ->set('reason', 'تغییر مسئولیت')
            ->call('submitTransfer')
            ->assertHasErrors(['sourceId']);

        $this->assertDatabaseCount('transfer_documents', 0);
    }

    public function test_transfer_rejects_a_customer_that_no_longer_belongs_to_the_selected_source(): void
    {
        $this->seed();
        $manager = $this->staff('مدیر فروش');
        $source = $this->staff('فروشنده', $manager);
        $other = $this->staff('فروشنده', $manager);
        $target = $this->staff('فروشنده', $manager);
        $customer = $this->customer('مشتری تغییر مسئول داده‌شده', '09120000031', $source);
        $this->actingAs($manager->user);

        $page = Livewire::test(TransfersPage::class)
            ->call('openTransferModal', 'customers')
            ->set('sourceId', (string) $source->id)
            ->set('recordSearch', 'مشتری تغییر مسئول داده‌شده')
            ->assertSee('مشتری تغییر مسئول داده‌شده')
            ->call('toggleRecord', $customer->id)
            ->set('targetId', (string) $target->id)
            ->set('reason', 'تغییر مسئولیت');

        $customer->forceFill(['assigned_employee_id' => $other->id])->save();

        $page->call('submitTransfer')->assertHasErrors(['sourceId']);
        $this->assertSame($other->id, $customer->fresh()->assigned_employee_id);
        $this->assertDatabaseCount('transfer_documents', 0);
    }
}

<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Core\Models\Employee;
use Modules\Crm\Actions\CompleteFollowUp;
use Modules\Crm\Models\FollowUp;
use Modules\Customers\Actions\CustomerDirectory;
use Modules\Customers\Livewire\CustomerProfilePage;
use Modules\Customers\Livewire\CustomersPage;
use Modules\Customers\Models\Customer;
use Modules\Inventory\Models\Warehouse;
use Modules\Sales\Actions\RecordTransfer;
use Modules\Sales\Models\Sale;
use Modules\Sales\Models\TransferDocument;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class TransferOperationsTest extends TestCase
{
    use RefreshDatabase;

    private function staff(string $title, ?Employee $manager = null): Employee
    {
        $user = User::factory()->create();
        $user->givePermissionTo(['panel.access', 'customers.view', 'customers.manage', 'sales.view', 'sales.manage']);

        return Employee::create([
            'user_id' => $user->id,
            'name' => $user->name,
            'position_title' => $title,
            'manager_id' => $manager?->id,
            'is_active' => true,
        ]);
    }

    private function customer(string $mobile, ?Employee $employee = null): Customer
    {
        $customer = Customer::create(['name' => 'مشتری '.$mobile, 'mobile' => $mobile]);
        $customer->forceFill(['assigned_employee_id' => $employee?->id])->save();

        return $customer;
    }

    public function test_seller_directory_and_direct_profile_are_limited_to_own_customers(): void
    {
        $this->seed();
        $director = $this->staff('مدیر اجرایی');
        $manager = $this->staff('مدیر فروش', $director);
        $seller = $this->staff('فروشنده', $manager);
        $other = $this->staff('فروشنده', $manager);
        $own = $this->customer('09120000001', $seller);
        $foreign = $this->customer('09120000002', $other);
        $this->customer('09120000003');

        $this->actingAs($seller->user);
        $directory = app(CustomerDirectory::class);
        $this->assertSame([$own->id], $directory->search()->pluck('id')->all());
        $this->assertFalse($directory->options('', $foreign->id)->contains('id', $foreign->id));
        $this->get('/panel/customers/'.$foreign->id)->assertNotFound();

        $this->actingAs($manager->user);
        $this->assertCount(2, $directory->search()->get());
        $this->actingAs($director->user);
        $this->assertCount(2, $directory->search()->get());
    }

    public function test_sales_manager_can_transfer_multiple_customers_in_one_document(): void
    {
        $this->seed();
        $manager = $this->staff('مدیر فروش');
        $source = $this->staff('فروشنده', $manager);
        $target = $this->staff('فروشنده', $manager);
        $first = $this->customer('09120000001', $source);
        $second = $this->customer('09120000002', $source);
        $phone = $first->phoneNumbers()->create(['type' => 'work', 'number_normalized' => '02112345678']);
        $this->actingAs($manager->user);

        $document = app(RecordTransfer::class)->handle('customers', [$first->id, $second->id], $target->id, 'توزیع مشتریان');
        $this->assertSame($target->id, $first->fresh()->assigned_employee_id);
        $this->assertSame($target->id, $second->fresh()->assigned_employee_id);
        $this->assertSame($manager->user_id, $document->created_by);
        $this->assertMatchesRegularExpression('/^TR-14[0-9]{2}-[0-9]{6}$/', $document->document_number);
        $this->assertDatabaseCount('transfer_documents', 1);
        $this->assertDatabaseHas('transfer_document_customers', ['transfer_document_id' => $document->id, 'customer_id' => $first->id, 'from_employee_id' => $source->id]);
        $this->assertDatabaseHas('transfer_document_customers', ['transfer_document_id' => $document->id, 'customer_id' => $second->id, 'from_employee_id' => $source->id]);
        $this->assertDatabaseHas('customer_phone_numbers', ['id' => $phone->id, 'customer_id' => $first->id]);

        $this->actingAs($source->user);
        $this->assertCount(0, app(CustomerDirectory::class)->search()->get());
        $this->actingAs($target->user);
        $this->assertCount(2, app(CustomerDirectory::class)->search()->get());
    }

    public function test_seller_and_higher_manager_cannot_record_transfers(): void
    {
        $this->seed();
        $director = $this->staff('مدیر اجرایی');
        $manager = $this->staff('مدیر فروش', $director);
        $source = $this->staff('فروشنده', $manager);
        $target = $this->staff('فروشنده', $manager);
        $customer = $this->customer('09120000001', $source);

        foreach ([$source, $director] as $actor) {
            $this->actingAs($actor->user);
            try {
                app(RecordTransfer::class)->handle('customers', [$customer->id], $target->id, 'آزمایش');
                $this->fail('Unauthorized transfer was accepted.');
            } catch (HttpException $exception) {
                $this->assertSame(403, $exception->getStatusCode());
            }
        }

        $this->assertSame($source->id, $customer->fresh()->assigned_employee_id);
        $this->assertDatabaseCount('transfer_documents', 0);
    }

    public function test_invalid_batch_does_not_move_any_customer_or_create_a_document(): void
    {
        $this->seed();
        $manager = $this->staff('مدیر فروش');
        $source = $this->staff('فروشنده', $manager);
        $target = $this->staff('فروشنده', $manager);
        $customer = $this->customer('09120000001', $source);
        $this->actingAs($manager->user);

        try {
            app(RecordTransfer::class)->handle('customers', [$customer->id, $customer->id + 1000], $target->id, 'آزمایش');
            $this->fail('Invalid transfer was accepted.');
        } catch (ValidationException) {
            $this->assertSame($source->id, $customer->fresh()->assigned_employee_id);
            $this->assertDatabaseCount('transfer_documents', 0);
            $this->assertDatabaseCount('transfer_document_sequences', 0);
        }
    }

    public function test_invoice_transfer_preserves_original_creator_amount_customer_and_request(): void
    {
        $this->seed();
        $manager = $this->staff('مدیر فروش');
        $source = $this->staff('فروشنده', $manager);
        $target = $this->staff('فروشنده', $manager);
        $customer = $this->customer('09120000001', $source);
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
        $before = $sale->fresh()->getAttributes();
        $this->actingAs($manager->user);

        $document = app(RecordTransfer::class)->handle('sales', [$sale->id], $target->id, 'تغییر مسئول');
        $after = $sale->fresh()->getAttributes();
        unset($before['assigned_employee_id'], $before['updated_at'], $after['assigned_employee_id'], $after['updated_at']);
        $this->assertSame($before, $after);
        $this->assertSame($target->id, $sale->fresh()->assigned_employee_id);
        $this->assertSame($source->id, $customer->fresh()->assigned_employee_id);
        $this->assertDatabaseHas('transfer_document_sales', ['transfer_document_id' => $document->id, 'sale_id' => $sale->id, 'from_employee_id' => $source->id]);
        $second = app(RecordTransfer::class)->handle('sales', [$sale->id], $source->id, 'اصلاح');
        $this->assertNotSame($document->document_number, $second->document_number);
        $this->assertSame(2, TransferDocument::count());
        $this->assertSame(2, (int) DB::table('transfer_document_sequences')->value('last_number'));
    }

    public function test_new_customer_created_by_seller_is_assigned_to_that_seller(): void
    {
        $this->seed();
        $manager = $this->staff('مدیر فروش');
        $seller = $this->staff('فروشنده', $manager);
        $this->actingAs($seller->user);

        Livewire::test(CustomersPage::class)
            ->call('create')
            ->set('form.name', 'مشتری جدید')
            ->set('form.mobile', '09120000004')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('customers', ['mobile' => '09120000004', 'assigned_employee_id' => $seller->id]);
    }

    public function test_stale_customer_profile_cannot_remove_a_phone_after_transfer(): void
    {
        $this->seed();
        $manager = $this->staff('مدیر فروش');
        $source = $this->staff('فروشنده', $manager);
        $target = $this->staff('فروشنده', $manager);
        $customer = $this->customer('09120000001', $source);
        $phone = $customer->phoneNumbers()->create(['type' => 'work', 'number_normalized' => '02112345678']);
        $this->actingAs($source->user);
        $profile = Livewire::test(CustomerProfilePage::class, ['customerId' => $customer->id]);

        $customer->forceFill(['assigned_employee_id' => $target->id])->save();
        $profile->call('removePhone', $phone->id)->assertNotFound();
        $this->assertDatabaseHas('customer_phone_numbers', ['id' => $phone->id]);
    }

    public function test_seller_cannot_complete_follow_up_of_another_customer(): void
    {
        $this->seed();
        $manager = $this->staff('مدیر فروش');
        $seller = $this->staff('فروشنده', $manager);
        $other = $this->staff('فروشنده', $manager);
        $seller->user->givePermissionTo(['crm.view', 'crm.manage']);
        $customer = $this->customer('09120000001', $other);
        $followUp = FollowUp::create([
            'customer_id' => $customer->id,
            'user_id' => $other->user_id,
            'title' => 'پیگیری محرمانه',
            'due_at' => now(),
            'status' => 'open',
        ]);

        $this->actingAs($seller->user);
        $this->assertFalse(FollowUp::visible()->whereKey($followUp->id)->exists());

        try {
            app(CompleteFollowUp::class)->handle($followUp->id);
            $this->fail('Unauthorized follow-up completion was accepted.');
        } catch (ModelNotFoundException) {
            $this->assertSame('open', $followUp->fresh()->status);
        }
    }

    public function test_inactive_target_and_disabled_customer_module_reject_transfer(): void
    {
        $this->seed();
        $manager = $this->staff('مدیر فروش');
        $target = $this->staff('فروشنده', $manager);
        $target->update(['is_active' => false]);
        $customer = $this->customer('09120000001');
        $this->actingAs($manager->user);

        try {
            app(RecordTransfer::class)->handle('customers', [$customer->id], $target->id, 'آزمایش');
            $this->fail('Inactive seller was accepted.');
        } catch (ValidationException) {
            $this->assertNull($customer->fresh()->assigned_employee_id);
        }

        $target->update(['is_active' => true]);
        config(['vira.modules.Customers.enabled' => false]);
        try {
            app(RecordTransfer::class)->handle('customers', [$customer->id], $target->id, 'آزمایش');
            $this->fail('Disabled customer module accepted transfer.');
        } catch (HttpException $exception) {
            $this->assertSame(404, $exception->getStatusCode());
        }
        $this->assertDatabaseCount('transfer_documents', 0);
    }
}

<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Catalog\Models\Product;
use Modules\Core\Models\Employee;
use Modules\Core\Support\SalesReportAccess;
use Modules\Core\Support\SalesResponsibilityAccess;
use Modules\Crm\Livewire\FollowUpsPage;
use Modules\Crm\Models\FollowUp;
use Modules\Customers\Actions\CustomerDirectory;
use Modules\Customers\Actions\QuickCreateCustomer;
use Modules\Customers\Actions\SaveCustomer;
use Modules\Customers\Livewire\CustomerProfilePage;
use Modules\Customers\Livewire\CustomersPage;
use Modules\Customers\Models\Customer;
use Modules\Inventory\Models\Warehouse;
use Modules\Sales\Actions\CustomerSalesHistory;
use Modules\Sales\Actions\CustomerYearlyActivity;
use Modules\Sales\Actions\RecordTransfer;
use Modules\Sales\Actions\TransferDocumentDirectory;
use Modules\Sales\Dashboard\SalesDashboardData;
use Modules\Sales\Livewire\TransfersPage;
use Modules\Sales\Models\Sale;
use Modules\Sales\Models\TransferDocument;
use Morilog\Jalali\Jalalian;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class CommerceAccessPhaseOneTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $this->seed();
        $staff = function (string $title, ?Employee $manager = null): Employee {
            $user = User::factory()->create();
            $user->givePermissionTo(['panel.access', 'customers.view', 'customers.manage', 'sales.view', 'sales.manage', 'crm.view', 'crm.manage']);

            return Employee::create(['user_id' => $user->id, 'name' => $user->name, 'position_title' => $title, 'manager_id' => $manager?->id, 'is_active' => true]);
        };
        $manager = $staff('مدیر فروش');
        $seller = $staff('فروشنده', $manager);
        $childManager = $staff('مدیر فروش', $manager);
        $grandchild = $staff('فروشنده', $childManager);
        $outsider = $staff('فروشنده');
        $own = Customer::create(['name' => 'مشتری تیم مجاز', 'mobile' => '09121112233']);
        $own->forceFill(['assigned_employee_id' => $seller->id])->save();
        $hidden = Customer::create(['name' => 'مشتری تیم پنهان', 'mobile' => '09121112234']);
        $hidden->forceFill(['assigned_employee_id' => $outsider->id])->save();
        $warehouse = Warehouse::create(['name' => 'انبار']);
        $product = Product::create(['name' => 'کالا', 'sku' => 'AUDIT-1', 'price_toman' => 100]);
        $sale = Sale::create(['request_token' => (string) Str::uuid(), 'request_hash' => 'audit', 'warehouse_id' => $warehouse->id, 'customer_id' => $own->id, 'customer_name' => $own->name, 'user_id' => $seller->user_id, 'channel' => 'direct', 'payment_method' => 'cash', 'total_toman' => 100]);
        $sale->forceFill(['assigned_employee_id' => $seller->id])->save();
        $sale->items()->create(['product_id' => $product->id, 'name' => 'کالا', 'sku' => $product->sku, 'quantity' => 1, 'unit_price_toman' => 100]);
        $foreignSale = $sale->replicate();
        $foreignSale->request_token = (string) Str::uuid();
        $foreignSale->assigned_employee_id = $outsider->id;
        $foreignSale->save();
        $foreignSale->items()->create(['product_id' => $product->id, 'name' => 'محرمانه خارج تیم', 'sku' => 'HIDDEN', 'quantity' => 1, 'unit_price_toman' => 100]);
        $this->actingAs($manager->user);

        return compact('manager', 'seller', 'childManager', 'grandchild', 'outsider', 'own', 'hidden', 'sale', 'foreignSale');
    }

    public function test_manager_and_report_share_recursive_scope_and_cannot_open_foreign_records(): void
    {
        $f = $this->fixture();
        $ids = app(SalesResponsibilityAccess::class)->employeeIds();
        $this->assertEqualsCanonicalizing([$f['manager']->id, $f['seller']->id, $f['childManager']->id, $f['grandchild']->id], $ids);
        $this->assertSame($ids, app(SalesReportAccess::class)->employeeIds());
        $this->assertFalse(app(CustomerDirectory::class)->visible()->whereKey($f['hidden']->id)->exists());
        $this->assertSame([$f['sale']->id], Sale::visible()->pluck('id')->all());
        $this->assertSame(100, array_sum(array_column(app(SalesDashboardData::class)->trend()['month'], 'amount')));
        $this->get('/panel/customers/'.$f['hidden']->id)->assertNotFound();
        $this->get('/panel/sales/'.$f['foreignSale']->id)->assertNotFound();
        $this->get('/panel/sales/'.$f['foreignSale']->id.'/print')->assertNotFound();
        $this->get('/panel/sales/print-list')->assertOk()->assertDontSee('>'.$f['foreignSale']->invoice_number.'<', false);
        $this->get('/panel/reports/dashboard/print?from=1405/01/01&to=1405/12/29')->assertOk()->assertDontSee('محرمانه خارج تیم');
    }

    public function test_customer_profile_totals_yearly_chart_and_receipt_filter_each_transaction(): void
    {
        $f = $this->fixture();
        $history = app(CustomerSalesHistory::class);
        $this->assertSame(100, $history->summary($f['own']->id)['gross']);
        $this->assertSame(1, $history->purchases($f['own']->id)->total());
        $year = Jalalian::fromCarbon(now('Asia/Tehran'))->getYear();
        $this->assertSame(100, app(CustomerYearlyActivity::class)->handle($f['own']->id, $year)['gross']);
        $this->assertCount(1, app(CustomerYearlyActivity::class)->favoriteProducts($f['own']->id));
        Livewire::test(CustomerProfilePage::class, ['customerId' => $f['own']->id])->call('selectReceipt', $f['foreignSale']->id)->assertNotFound();
        // Moving only the identity never grants the former seller's transactions.
        $f['own']->forceFill(['assigned_employee_id' => $f['outsider']->id])->save();
        $this->actingAs($f['outsider']->user);
        $this->assertSame([$f['foreignSale']->id], $history->purchases($f['own']->id)->pluck('id')->all());
    }

    public function test_crm_scopes_and_profile_actions_cannot_bypass_author_or_customer_scope(): void
    {
        $f = $this->fixture();
        $open = FollowUp::create(['customer_id' => $f['own']->id, 'user_id' => $f['seller']->user_id, 'title' => 'پیگیری مجاز تیم', 'due_at' => now(), 'status' => 'open']);
        $hidden = FollowUp::create(['customer_id' => $f['own']->id, 'user_id' => $f['outsider']->user_id, 'title' => 'پیگیری محرمانه تیم دیگر', 'due_at' => now(), 'status' => 'open']);
        Livewire::test(FollowUpsPage::class)->call('setScope', 'team')->assertSee($open->title)->assertDontSee($hidden->title);
        Livewire::test(FollowUpsPage::class)->set('scope', 'all')->assertForbidden();
        Livewire::test(CustomerProfilePage::class, ['customerId' => $f['own']->id])->call('openFollowUpDetails', $hidden->id)->assertNotFound();
        Livewire::test(CustomerProfilePage::class, ['customerId' => $f['own']->id])->call('completeFollowUp', $hidden->id)->assertNotFound();
        $this->assertSame('open', $hidden->fresh()->status);
    }

    public function test_transfer_options_and_forged_target_remain_within_manager_tree(): void
    {
        $f = $this->fixture();
        Livewire::test(TransfersPage::class)->call('openTransferModal', 'customers')
            ->assertViewHas('sellers', fn ($rows) => $rows->contains('id', $f['seller']->id) && ! $rows->contains('id', $f['outsider']->id))
            ->assertDontSee('<option value="unassigned">', false);
        try {
            app(RecordTransfer::class)->handle('customers', [$f['own']->id], $f['outsider']->id, 'خارج دامنه', [], $f['seller']->id);
            $this->fail('Foreign target accepted.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->assertSame($f['seller']->id, $f['own']->fresh()->assigned_employee_id);
        $this->assertDatabaseCount('transfer_documents', 0);
    }

    public function test_transfer_archive_and_print_hide_foreign_whole_documents(): void
    {
        $f = $this->fixture();
        $d = TransferDocument::create(['document_number' => 'TR-AUDIT-1', 'type' => 'customers', 'to_employee_id' => $f['outsider']->id, 'to_employee_name' => 'پنهان', 'created_by' => $f['outsider']->user_id, 'reason' => 'خصوصی']);
        $d->customers()->create(['customer_id' => $f['hidden']->id, 'from_employee_id' => $f['outsider']->id, 'from_employee_name' => 'پنهان']);
        $this->assertFalse(app(TransferDocumentDirectory::class)->query()->whereKey($d->id)->exists());
        $this->get('/panel/customers/transfers/'.$d->id.'/print')->assertNotFound();
    }

    public function test_all_customer_editors_share_normalization_and_generic_duplicate_feedback(): void
    {
        $f = $this->fixture();
        $page = Livewire::test(CustomersPage::class)->call('create')->set('form.name', '  مشتری تازه  ')->set('form.mobile', '+۹۸ ۹۱۲ ۳۴۵ ۶۷۸۹')->call('save')->assertHasNoErrors();
        $c = Customer::where('mobile', '09123456789')->firstOrFail();
        $this->assertSame($f['manager']->id, $c->assigned_employee_id);
        $this->assertSame('مشتری تازه', $c->name);
        Livewire::test(CustomerProfilePage::class, ['customerId' => $c->id])->call('openCustomerModal')->set('customerForm.mobile', '۰۰۹۸۹۱۲۳۴۵۶۷۸۹')->call('saveCustomer')->assertHasNoErrors();
        $this->assertSame($c->id, app(QuickCreateCustomer::class)->handle('نام دیگر', '9123456789')->id);
        $page->call('create')->set('form.name', 'نباید ذخیره شود')->set('form.mobile', $f['hidden']->mobile)->call('save')->assertHasErrors('form.mobile')->assertSet('showForm', true);
        $this->assertDatabaseCount('customers', 3);
        try {
            app(QuickCreateCustomer::class)->handle('دور زدن', $f['hidden']->mobile);
            $this->fail('Hidden duplicate returned.');
        } catch (ValidationException $e) {
            $this->assertStringNotContainsString($f['hidden']->name, json_encode($e->errors(), JSON_UNESCAPED_UNICODE));
        }
    }

    public function test_disabled_modules_and_nonemployee_legacy_grants_preserve_contract(): void
    {
        $f = $this->fixture();
        config(['vira.modules.Crm.enabled' => false]);
        Livewire::test(CustomerProfilePage::class, ['customerId' => $f['own']->id])->assertOk()->assertViewHas('canCrm', false);
        $this->get('/panel/sales')->assertOk();
        $legacy = User::factory()->create();
        $legacy->givePermissionTo(['panel.access', 'customers.view', 'sales.view']);
        $this->actingAs($legacy);
        $this->assertNull(app(SalesResponsibilityAccess::class)->employeeIds());
        $this->assertCount(2, app(CustomerDirectory::class)->visible()->get());
        config(['vira.modules.Customers.enabled' => false]);
        $this->get('/panel/customers')->assertNotFound();
        $this->get('/panel/reports')->assertNotFound();
    }

    public function test_scoped_customer_filters_ignore_hidden_sales_and_followups(): void
    {
        $f = $this->fixture();
        $f['sale']->forceFill(['assigned_employee_id' => $f['outsider']->id])->save();
        FollowUp::create(['customer_id' => $f['own']->id, 'user_id' => $f['outsider']->user_id, 'title' => 'پنهان', 'due_at' => now()->subDays(3), 'status' => 'open']);
        Livewire::test(CustomersPage::class)->set('purchaseFilter', 'without_sales')
            ->assertViewHas('customers', fn ($rows) => $rows->contains('id', $f['own']->id) && $rows->first()->last_sale_at === null);
        Livewire::test(CustomersPage::class)->set('followUpFilter', 'none')->assertViewHas('customers', fn ($rows) => $rows->contains('id', $f['own']->id));
    }

    public function test_inactive_employee_is_denied_and_tree_cycles_terminate(): void
    {
        $f = $this->fixture();
        $f['manager']->manager_id = $f['childManager']->id;
        $f['manager']->save();
        $this->assertCount(4, app(SalesResponsibilityAccess::class)->employeeIds());
        $f['manager']->is_active = false;
        $f['manager']->save();
        $this->assertSame([], app(SalesResponsibilityAccess::class)->employeeIds());
        $this->assertCount(0, app(CustomerDirectory::class)->visible()->get());
        $this->assertCount(0, Sale::visible()->get());
        $this->assertCount(0, FollowUp::visible()->get());
    }

    public function test_new_manager_owned_customer_can_transfer_to_their_seller_without_forging_assignment(): void
    {
        $f = $this->fixture();
        $customer = app(SaveCustomer::class)->handle(['name' => 'ساخته مدیر', 'mobile' => '09125556677', 'assigned_employee_id' => $f['outsider']->id]);
        $this->assertSame($f['manager']->id, $customer->assigned_employee_id);
        app(RecordTransfer::class)->handle('customers', [$customer->id], $f['seller']->id, 'تخصیص به فروشنده', [], $f['manager']->id);
        $this->assertSame($f['seller']->id, $customer->fresh()->assigned_employee_id);
    }

    public function test_unique_constraint_race_returns_generic_error_without_revealing_hidden_identity(): void
    {
        $f = $this->fixture();
        // Simulate a conflict after lookup. Both test inserts share the same transaction.
        Customer::creating(function (Customer $customer) use ($f): void {
            if ($customer->mobile === '09125558899') {
                DB::table('customers')->insert(['name' => 'هویت محرمانه رقیب', 'mobile' => $customer->mobile, 'assigned_employee_id' => $f['outsider']->id]);
            }
        });
        try {
            app(SaveCustomer::class)->handle(['name' => 'درخواست من', 'mobile' => '09125558899']);
            $this->fail('A duplicate identity was created.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('mobile', $e->errors());
            $this->assertStringNotContainsString('هویت محرمانه', json_encode($e->errors(), JSON_UNESCAPED_UNICODE));
        }
        $this->assertSame(0, Customer::where('mobile', '09125558899')->count());
        $this->assertDatabaseCount('parties', 0);
    }

    public function test_customer_mutation_rechecks_permission_and_disabled_module(): void
    {
        $f = $this->fixture();
        $f['manager']->user->revokePermissionTo('customers.manage');
        Livewire::test(CustomersPage::class)->call('save')->assertForbidden();
        $f['manager']->user->givePermissionTo('customers.manage');
        config(['vira.modules.Customers.enabled' => false]);
        try {
            app(SaveCustomer::class)->handle(['name' => 'غیرمجاز', 'mobile' => '09125550099']);
            $this->fail('Disabled module accepted a mutation.');
        } catch (HttpException $e) {
            $this->assertSame(404, $e->getStatusCode());
        }
        $this->assertDatabaseMissing('customers', ['mobile' => '09125550099']);
    }

    public function test_read_only_sales_manager_cannot_transfer_and_sales_write_does_not_grant_customer_write(): void
    {
        $f = $this->fixture();
        $f['manager']->user->revokePermissionTo(['customers.manage', 'sales.manage']);
        Livewire::test(TransfersPage::class)->call('openTransferModal', 'customers')->assertForbidden();
        $f['manager']->user->givePermissionTo('sales.manage');
        Livewire::test(TransfersPage::class)->call('openTransferModal', 'sales')->assertSet('modalOpen', true);
        Livewire::test(TransfersPage::class)->call('openTransferModal', 'customers')->assertForbidden();
        try {
            app(RecordTransfer::class)->handle('customers', [$f['own']->id], $f['grandchild']->id, 'غیرمجاز', [], $f['seller']->id);
            $this->fail('Sales write granted customer mutation.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }
}

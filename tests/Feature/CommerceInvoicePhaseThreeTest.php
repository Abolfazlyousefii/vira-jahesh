<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Catalog\Models\Product;
use Modules\Core\Models\Employee;
use Modules\Core\Models\OrganizationUnit;
use Modules\Customers\Livewire\CustomerProfilePage;
use Modules\Customers\Models\Customer;
use Modules\Inventory\Actions\StockLedger;
use Modules\Inventory\Models\Warehouse;
use Modules\Sales\Actions\ManageProforma;
use Modules\Sales\Actions\RecordSale;
use Modules\Sales\Actions\RecordTransfer;
use Modules\Sales\Livewire\InvoiceWorkspace;
use Modules\Sales\Models\Proforma;
use Modules\Sales\Models\Sale;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class CommerceInvoicePhaseThreeTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $this->seed();
        $staff = function (string $name, ?Employee $manager = null): Employee {
            $user = User::factory()->create(['name' => $name]);
            $user->givePermissionTo(['panel.access', 'sales.view', 'sales.manage', 'customers.view', 'customers.manage', 'inventory.manage', 'pos.manage']);

            return Employee::create(['name' => $name, 'user_id' => $user->id, 'manager_id' => $manager?->id, 'position_title' => $manager ? 'فروشنده' : 'مدیر فروش', 'is_active' => true]);
        };
        $manager = $staff('مدیر تیم');
        $seller = $staff('فروشنده تیم', $manager);
        $unit = OrganizationUnit::create(['name' => 'تیم فروش اول']);
        $seller->update(['organization_unit_id' => $unit->id]);
        $outside = $staff('فروشنده بیرون');
        $customer = Customer::create(['name' => 'مشتری منتخب', 'mobile' => '09123456789']);
        $customer->forceFill(['assigned_employee_id' => $seller->id])->save();
        $this->actingAs($manager->user);
        $warehouse = Warehouse::create(['name' => 'انبار']);
        $product = Product::create(['name' => 'کالا', 'sku' => 'PHASE3', 'price_toman' => 120001, 'is_active' => true]);
        app(StockLedger::class)->adjust($warehouse->id, $product->id, 10, 'اولیه');

        return compact('manager', 'seller', 'outside', 'customer', 'warehouse', 'product');
    }

    private function record(array $f, ?int $seller, ?string $token = null): Sale
    {
        return app(RecordSale::class)->handle($token ?? (string) Str::uuid(), $f['warehouse']->id, $f['customer']->id,
            [['product_id' => $f['product']->id, 'quantity' => 1]], 'direct', 'cash', null, [], $seller);
    }

    public function test_customer_profile_opens_composer_with_authorized_customer_and_write_gate(): void
    {
        $f = $this->fixture();
        $this->get(route('panel.sales.create', ['customer' => $f['customer']->id]))->assertOk();
        Livewire::withQueryParams(['customer' => $f['customer']->id])->test(InvoiceWorkspace::class)
            ->assertSet('customerId', (string) $f['customer']->id)->assertSet('sellerEmployeeId', (string) $f['manager']->id);
        $this->get('/panel/customers/'.$f['customer']->id)->assertSee('صدور فاکتور')->assertSee('customer='.$f['customer']->id, false);
        $f['customer']->forceFill(['assigned_employee_id' => $f['outside']->id])->save();
        $this->get(route('panel.sales.create', ['customer' => $f['customer']->id]))->assertNotFound();
        $this->get(route('panel.sales.create', ['customer' => 'invalid']))->assertNotFound();
        config(['vira.modules.Sales.enabled' => false]);
        $this->get('/panel/sales/create')->assertNotFound();
        $this->get('/panel/customers/'.$f['customer']->id)->assertNotFound();
    }

    public function test_seller_is_independent_from_issuer_and_snapshot_survives_transfer_and_chart_changes(): void
    {
        $f = $this->fixture();
        $sale = $this->record($f, $f['seller']->id);
        $this->assertSame($f['manager']->user_id, $sale->user_id);
        $this->assertSame($f['seller']->id, $sale->assigned_employee_id);
        $this->assertSame($f['seller']->id, $sale->issuance_attribution['employee_id']);
        $this->assertSame('فروشنده تیم', $sale->issuance_seller_name);
        $this->assertSame('تیم فروش اول', $sale->issuance_attribution['organization_unit_name']);
        $this->assertSame($f['manager']->id, $sale->issuance_attribution['manager_chain'][0]['id']);
        $snapshot = $sale->issuance_attribution;
        $sale->assigned_employee_id = $f['outside']->id;
        $sale->save();
        $f['seller']->update(['name' => 'نام تازه', 'manager_id' => $f['outside']->id]);
        $this->assertSame($snapshot, $sale->fresh()->issuance_attribution);
        $this->assertFalse(Sale::visible()->whereKey($sale->id)->exists());
        $owner = User::factory()->create();
        $owner->assignRole('owner');
        $this->actingAs($owner);
        $this->get('/panel/sales/'.$sale->id)->assertOk()->assertSee('فروشنده زمان صدور')->assertSee('فروشنده تیم')->assertSee('مسئول جاری')->assertSee('ثبت‌کننده');
        $this->get('/panel/sales/'.$sale->id.'/print')->assertOk()->assertSee('فروشنده تیم');
    }

    public function test_forged_inactive_and_unprivileged_sellers_cannot_change_stock_or_create_invoices(): void
    {
        $f = $this->fixture();
        foreach (['foreign', 'inactive', 'permission', 'user'] as $case) {
            $id = $case === 'foreign' ? $f['outside']->id : $f['seller']->id;
            $f['seller']->update(['is_active' => $case !== 'inactive']);
            $f['seller']->user->forceFill(['is_active' => true])->save();
            $f['seller']->user->givePermissionTo('sales.manage');
            if ($case === 'permission') {
                $f['seller']->user->revokePermissionTo('sales.manage');
            }
            if ($case === 'user') {
                $f['seller']->user->forceFill(['is_active' => false])->save();
            }
            try {
                $this->record($f, $id);
                $this->fail('Invalid seller accepted: '.$case);
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
        }
        $this->assertDatabaseCount('sales', 0);
        $this->assertSame(10, app(StockLedger::class)->quantities($f['warehouse']->id, [$f['product']->id])[$f['product']->id]);
    }

    public function test_retry_is_idempotent_but_changing_seller_with_same_token_is_rejected(): void
    {
        $f = $this->fixture();
        $token = (string) Str::uuid();
        $sale = $this->record($f, $f['seller']->id, $token);
        $f['seller']->update(['is_active' => false]);
        $this->assertSame($sale->id, $this->record($f, $f['seller']->id, $token)->id);
        try {
            $this->record($f, $f['manager']->id, $token);
            $this->fail('Conflicting retry accepted');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('items', $e->errors());
        }
        $this->assertDatabaseCount('sales', 1);
        $this->assertSame(9, app(StockLedger::class)->quantities($f['warehouse']->id, [$f['product']->id])[$f['product']->id]);
    }

    public function test_composer_options_are_scoped_and_confirmation_resets_on_seller_change(): void
    {
        $f = $this->fixture();
        Livewire::test(InvoiceWorkspace::class)->assertViewHas('sellers', fn ($rows) => $rows->contains('id', $f['seller']->id) && ! $rows->contains('id', $f['outside']->id))
            ->set('paymentConfirmed', true)->set('sellerEmployeeId', (string) $f['seller']->id)->assertSet('paymentConfirmed', false);
        $f['manager']->user->revokePermissionTo('sales.manage');
        $this->get('/panel/customers/'.$f['customer']->id)->assertOk()->assertDontSee('customer='.$f['customer']->id, false);
        $this->get('/panel/sales/create')->assertForbidden();
    }

    public function test_legacy_attribution_is_unknown_and_invoice_number_contract_is_shared(): void
    {
        $f = $this->fixture();
        $sale = Sale::create(['request_token' => (string) Str::uuid(), 'request_hash' => 'legacy', 'warehouse_id' => $f['warehouse']->id, 'customer_id' => $f['customer']->id, 'customer_name' => $f['customer']->name, 'user_id' => $f['manager']->user_id, 'channel' => 'direct', 'payment_method' => 'cash', 'total_toman' => 0]);
        $sale->forceFill(['assigned_employee_id' => $f['seller']->id])->save();
        $this->assertNull($sale->fresh()->issuance_attribution);
        $this->assertSame('ثبت نشده', $sale->issuance_seller_name);
        $this->assertSame($sale->invoice_number, Sale::invoiceNumberFor($sale->id));
        $this->assertSame($sale->id, Sale::idForInvoiceNumber($sale->invoice_number));
        $this->get('/panel/customers/'.$f['customer']->id)->assertSee('ثبت فاکتور شماره '.$sale->invoice_number);
        $this->get('/panel/sales/'.$sale->id)->assertOk()->assertSee('ثبت نشده');
    }

    public function test_actual_invoice_transfer_preserves_issuance_and_export_contains_both_attributions(): void
    {
        $f = $this->fixture();
        $sale = $this->record($f, $f['seller']->id);
        $targetUser = User::factory()->create(['name' => 'مسئول تازه']);
        $targetUser->givePermissionTo(['panel.access', 'sales.view', 'sales.manage']);
        $target = Employee::create(['name' => $targetUser->name, 'user_id' => $targetUser->id, 'manager_id' => $f['manager']->id, 'position_title' => 'فروشنده', 'is_active' => true]);
        $snapshot = $sale->issuance_attribution;
        app(RecordTransfer::class)->handle('sales', [$sale->id], $target->id, 'واگذاری مسئولیت', [], $f['seller']->id);
        $this->assertSame($snapshot, $sale->fresh()->issuance_attribution);
        $this->assertSame($target->id, $sale->fresh()->assigned_employee_id);
        $this->assertSame($f['manager']->user_id, $sale->fresh()->user_id);
        $this->get('/panel/customers/'.$f['customer']->id)->assertSee('<strong>'.$sale->invoice_number.'</strong>', false)->assertDontSee('<strong>#'.$sale->id.'</strong>', false);
        Livewire::test(CustomerProfilePage::class, ['customerId' => $f['customer']->id])
            ->call('selectReceipt', $sale->id)->assertSee('فروشنده زمان صدور: فروشنده تیم')->assertSee('مسئول جاری: مسئول تازه');
        $response = $this->get('/panel/sales/export')->assertOk();
        $path = tempnam(sys_get_temp_dir(), 'phase3-');
        file_put_contents($path, $response->streamedContent());
        $zip = new \ZipArchive;
        try {
            $this->assertTrue($zip->open($path));
            $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
            foreach (['فروشنده تیم', 'تیم فروش اول', 'مسئول تازه', 'اثر مرجوعی', 'A1:O'] as $label) {
                $this->assertStringContainsString($label, $sheet);
            }
        } finally {
            $zip->close();
            unlink($path);
        }
    }

    public function test_composer_records_selected_seller_and_terms_without_crm(): void
    {
        $f = $this->fixture();
        config(['vira.modules.Crm.enabled' => false]);
        Livewire::withQueryParams(['customer' => $f['customer']->id])->test(InvoiceWorkspace::class)
            ->set('sellerEmployeeId', (string) $f['seller']->id)->call('addItem', $f['product']->id)
            ->set('paymentMethod', 'terms')->set('termsNote', 'پرداخت پس از تحویل')->call('completeSale')->assertHasNoErrors();
        $this->assertDatabaseCount('sales', 0);
        $document = Proforma::sole();
        $this->actingAs(User::factory()->create()->givePermissionTo(['panel.access', 'fulfillment-finance.view', 'fulfillment-finance.manage']));
        app(ManageProforma::class)->review($document->id, $document->version, 'approve', 'شرایط بررسی شد');
        $sale = Sale::sole();
        $this->assertSame($f['customer']->id, $sale->customer_id);
        $this->assertSame($f['seller']->id, $sale->assigned_employee_id);
        $this->assertSame(120001, $sale->balance_toman);
        $this->assertSame(0, $sale->received_toman);
        $this->assertDatabaseCount('follow_ups', 0);
    }

    public function test_pos_rejects_foreign_seller_and_immutable_attribution_cannot_be_rewritten(): void
    {
        $f = $this->fixture();
        try {
            app(RecordSale::class)->handle((string) Str::uuid(), $f['warehouse']->id, null, [['product_id' => $f['product']->id, 'quantity' => 1]], 'pos', 'cash', null, [], $f['seller']->id);
            $this->fail('POS accepted another seller');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $sale = $this->record($f, null);
        foreach (['issuance_attribution' => ['employee_id' => $f['outside']->id], 'user_id' => $f['outside']->user_id] as $field => $value) {
            try {
                $sale->fresh()->forceFill([$field => $value])->save();
                $this->fail('Immutable issuance changed');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('invoice', $e->errors());
            }
        }
        $this->assertSame($f['manager']->id, $sale->fresh()->issuance_attribution['employee_id']);
        $this->assertDatabaseCount('sales', 1);
    }

    public function test_owner_without_employee_is_explicit_and_disabled_sales_rejects_record_action(): void
    {
        $f = $this->fixture();
        $owner = User::factory()->create();
        $owner->assignRole('owner');
        $this->actingAs($owner);
        $sale = $this->record($f, null);
        $this->assertSame('no_employee_profile', $sale->issuance_attribution['source']);
        $this->assertNull($sale->assigned_employee_id);
        $this->assertSame('بدون پروفایل پرسنلی', $sale->issuance_seller_name);
        config(['vira.modules.Sales.enabled' => false]);
        try {
            $this->record($f, null);
            $this->fail('Disabled sales accepted a sale');
        } catch (HttpException $e) {
            $this->assertSame(404, $e->getStatusCode());
        }
        $this->get('/panel/customers/'.$f['customer']->id)->assertOk()->assertDontSee('صدور فاکتور');
        $this->assertDatabaseCount('sales', 1);
    }
}

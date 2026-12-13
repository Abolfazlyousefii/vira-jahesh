<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Catalog\Models\Product;
use Modules\Core\Actions\AttachPartySupplier;
use Modules\Core\Livewire\PartyEditor;
use Modules\Core\Models\Employee;
use Modules\Core\Models\Party;
use Modules\Customers\Actions\SaveCustomer;
use Modules\Customers\Models\Customer;
use Modules\Inventory\Actions\SaveWarehouseDocument;
use Modules\Inventory\Livewire\WarehouseDocumentEditor;
use Modules\Inventory\Models\StockBalance;
use Modules\Inventory\Models\Supplier;
use Modules\Inventory\Models\Warehouse;
use Tests\TestCase;

class PartyFoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_preview_does_not_write_and_backfill_is_repeatable_without_merging_contacts(): void
    {
        $customer = Customer::create(['name' => 'شرکت آزمون', 'mobile' => '09120000011']);
        $supplier = Supplier::create(['name' => 'شرکت آزمون', 'phone' => '۰۹۱۲۰۰۰۰۰۱۱']);

        $this->artisan('vira:parties:backfill')->expectsOutputToContain('برخورد احتمالی')->assertSuccessful();
        $this->assertDatabaseCount('parties', 0);
        $this->artisan('vira:parties:backfill --apply')->assertSuccessful();
        $this->artisan('vira:parties:backfill --apply')->assertSuccessful();
        $this->assertDatabaseCount('parties', 2);
        $this->assertNotSame($customer->fresh()->party_id, $supplier->fresh()->party_id);
        $this->assertSame('09120000011', $customer->fresh()->mobile);
        $this->assertSame('۰۹۱۲۰۰۰۰۰۱۱', $supplier->fresh()->phone);
    }

    public function test_dual_role_preserves_identity_and_restricts_shared_name_edit(): void
    {
        $this->seed();
        $owner = User::factory()->create();
        $owner->assignRole('owner');
        $this->actingAs($owner);
        $data = ['name' => 'طرف‌حساب مشترک', 'mobile' => '09120000012'];
        $customer = app(SaveCustomer::class)->handle($data);
        $party = Party::findOrFail($customer->party_id);
        $supplier = app(AttachPartySupplier::class)->handle($party->id);
        $this->assertSame($supplier->id, app(AttachPartySupplier::class)->handle($party->id)->id);
        $this->assertDatabaseCount('parties', 1);
        $this->assertSame($party->id, $supplier->party_id);

        app(SaveCustomer::class)->handle([...$data, 'name' => 'عنوان اصلاح‌شده'], $customer->id);
        $this->assertSame('عنوان اصلاح‌شده', $supplier->fresh()->name);
        $this->assertSame($party->code, $party->fresh()->code);

        $seller = User::factory()->create();
        $seller->givePermissionTo(['panel.access', 'customers.view', 'customers.manage']);
        $this->actingAs($seller)->get(route('panel.parties.show', $party))->assertOk()->assertDontSee('ثبت خرید');
        $this->expectException(ValidationException::class);
        app(SaveCustomer::class)->handle([...$data, 'name' => 'تغییر غیرمجاز'], $customer->id);
    }

    public function test_parties_directory_filters_roles_and_respects_customer_scope_and_disabled_modules(): void
    {
        $this->seed();
        $owner = User::factory()->create();
        $owner->assignRole('owner');
        $this->actingAs($owner);
        $visible = app(SaveCustomer::class)->handle(['name' => 'پرونده مشترک آزمایش', 'mobile' => '09120000013']);
        $hidden = app(SaveCustomer::class)->handle(['name' => 'پرونده خارج از تیم', 'mobile' => '09120000014']);
        app(AttachPartySupplier::class)->handle($visible->party_id);
        $seller = User::factory()->create();
        $seller->givePermissionTo(['panel.access', 'customers.view']);
        $employee = Employee::create(['name' => 'فروشنده', 'user_id' => $seller->id]);
        $visible->forceFill(['assigned_employee_id' => $employee->id])->save();

        $this->actingAs($seller)->get('/panel/parties')->assertOk()->assertSee('اشخاص و طرف‌حساب‌ها')->assertSee($visible->name)->assertDontSee($hidden->name);
        $this->get(route('panel.parties.show', $hidden->party_id))->assertNotFound();
        $buyer = User::factory()->create();
        $buyer->givePermissionTo(['panel.access', 'inventory.view']);
        $this->actingAs($buyer)->get('/panel/parties')->assertOk()->assertSee($visible->name)->assertDontSee($hidden->name);
        $this->get(route('panel.parties.show', $visible->party_id))->assertOk()->assertDontSee('سوابق مشتری');
        config(['vira.modules.Inventory.enabled' => false]);
        $this->get('/panel/parties')->assertForbidden();
    }

    public function test_supplier_can_gain_customer_role_and_open_filtered_real_purchase_history(): void
    {
        $this->seed();
        $owner = User::factory()->create();
        $owner->assignRole('owner');
        $this->actingAs($owner)->get('/panel/parties/create')->assertOk();
        Livewire::test(PartyEditor::class)->set('role', 'supplier')->set('name', 'تأمین‌کننده آزمون')->set('phone', '۰۲۱۱۲۳۴۵۶۷۸')
            ->call('save')->assertHasNoErrors()->assertRedirect(route('panel.parties'));
        $party = Party::sole();
        $supplier = Supplier::sole();
        $this->assertSame('02112345678', $supplier->phone);
        Livewire::test(PartyEditor::class, ['partyId' => $party->id])->set('phone', '09120000015')->call('save')->assertHasNoErrors();
        $this->assertDatabaseCount('parties', 1);
        $this->assertSame($party->id, Customer::sole()->party_id);
        $this->assertDatabaseCount('stock_movements', 0);

        $warehouse = Warehouse::create(['name' => 'انبار آزمون', 'purpose' => 'central']);
        $product = Product::create(['name' => 'کالای آزمون', 'sku' => '0101212']);
        $purchase = app(SaveWarehouseDocument::class)->handle((string) Str::uuid(), [
            'kind' => 'purchase', 'warehouse_id' => $warehouse->id, 'supplier_id' => $supplier->id,
            'reason' => 'رسید مورد انتظار', 'lines' => [['product_id' => $product->id, 'quantity' => 2, 'unit_cost_toman' => 5000]],
        ], finalize: true);
        $this->get(route('panel.inventory.purchases', ['supplier' => $supplier->id, 'kind' => 'transfer']))->assertOk()->assertSee($purchase->number);
        $this->get(route('panel.inventory.documents.create', ['kind' => 'purchase', 'supplier' => $supplier->id]))->assertOk()->assertSee('ثبت خرید کالا');
        Livewire::withQueryParams(['kind' => 'purchase', 'supplier' => (string) $supplier->id])->test(WarehouseDocumentEditor::class)
            ->assertSet('supplierId', (string) $supplier->id)->set('supplierSearch', $party->code)->assertSee($supplier->name);
        $this->assertSame(2, StockBalance::where('product_id', $product->id)->value('quantity'));
    }
}

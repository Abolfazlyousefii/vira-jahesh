<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Catalog\Models\Product;
use Modules\Catalog\Models\ProductGroup;
use Modules\Customers\Models\Customer;
use Modules\Inventory\Actions\StockLedger;
use Modules\Inventory\Models\Warehouse;
use Modules\Sales\Actions\ManageProforma;
use Modules\Sales\Actions\RecordReturn;
use Modules\Sales\Actions\RecordSale;
use Modules\Sales\Livewire\InvoiceWorkspace;
use Modules\Sales\Models\Proforma;
use Modules\Sales\Models\Sale;
use Tests\TestCase;

class InvoiceComposerV3Test extends TestCase
{
    use RefreshDatabase;

    private function fixture(int $count = 80): array
    {
        $this->seed();
        $owner = User::factory()->create();
        $owner->assignRole('owner');
        $this->actingAs($owner);
        $warehouse = Warehouse::create(['name' => 'اصلی']);
        $group = ProductGroup::create(['name' => 'گارد', 'sku' => '111000001']);
        $products = collect(range(1, $count))->map(function ($i) use ($warehouse, $group) {
            $p = Product::create(['name' => 'گارد '.$i, 'sku' => '111000001'.str_pad((string) $i, 2, '0', STR_PAD_LEFT),
                'group_id' => $group->id, 'price_toman' => 100001, 'size' => 'مدل '.$i, 'color' => $i % 2 ? 'آبی' : 'قرمز', 'is_active' => true]);
            app(StockLedger::class)->adjust($warehouse->id, $p->id, 10, 'اولیه');

            return $p;
        });

        return compact('owner', 'warehouse', 'group', 'products');
    }

    public function test_twenty_of_eighty_variants_replace_atomically_without_duplicates_and_cancel_keeps_cart(): void
    {
        $f = $this->fixture();
        $first = $f['products']->first();
        $quantities = $f['products']->take(20)->mapWithKeys(fn ($p) => [$p->id => '۲'])->all();
        $page = Livewire::test(InvoiceWorkspace::class)->call('openProduct', $first->id)
            ->assertViewHas('variants', fn ($v) => $v->count() === 80)
            ->call('applyVariants', $quantities)->assertHasNoErrors()->assertSet('catalogOpen', true)
            ->assertSet('items', fn ($v) => count($v) === 20 && array_sum(array_column($v, 'quantity')) === 40)
            ->assertViewHas('total', 4000040);
        $page->call('openProduct', $first->id)->call('applyVariants', $quantities)
            ->assertSet('items', fn ($v) => count($v) === 20 && array_sum(array_column($v, 'quantity')) === 40)
            ->call('openProduct', $first->id)->call('closeProduct')->assertSet('items', fn ($v) => count($v) === 20);
        $this->assertDatabaseCount('sales', 0);
        $this->assertSame(10, app(StockLedger::class)->quantities($f['warehouse']->id, [$first->id])[$first->id]);
        $page->call('openProduct', $first->id)->call('applyVariants', [])->assertSet('items', []);
    }

    public function test_proforma_scanner_selects_only_exact_sellable_items_and_uses_the_central_warehouse(): void
    {
        $fixture = $this->fixture(2);
        $fixture['warehouse']->update(['name' => 'مرکزی', 'purpose' => 'central']);
        Warehouse::create(['name' => 'آغاز فهرست', 'purpose' => 'returns']);
        [$first, $second] = $fixture['products'];
        $first->update(['barcode' => '2000000000015']);
        $second->update(['barcode' => '2000000000022', 'sale_enabled' => false]);

        $page = Livewire::test(InvoiceWorkspace::class)
            ->assertSet('warehouseId', (string) $fixture['warehouse']->id)
            ->call('scanBarcode', '۲۰۰۰۰۰۰۰۰۰۰۱۵')
            ->assertHasNoErrors()
            ->assertSet('items.0.product_id', $first->id)
            ->assertSet('items.0.quantity', 1)
            ->call('scanBarcode', $fixture['group']->sku)
            ->assertSet('detailProductId', $first->id)
            ->assertSet('items.0.quantity', 1)
            ->call('scanBarcode', '20000')
            ->assertHasErrors('barcode')
            ->call('scanBarcode', $second->barcode)
            ->assertHasErrors('barcode')
            ->assertSet('items.0.quantity', 1);
        $this->assertSame('draft', Proforma::sole()->status);
        $this->assertSame(10, app(StockLedger::class)->quantities($fixture['warehouse']->id, [$first->id])[$first->id]);
        config(['vira.modules.Catalog.enabled' => false]);
        $page->call('scanBarcode', $first->barcode)->assertNotFound();
        config(['vira.modules.Catalog.enabled' => true, 'vira.proformas.enabled' => false]);
        Livewire::test(InvoiceWorkspace::class)->call('scanBarcode', $first->barcode)->assertNotFound();
    }

    public function test_hidden_invalid_foreign_and_short_stock_quantities_cannot_partially_replace_cart(): void
    {
        $f = $this->fixture(2);
        [$a, $b] = $f['products'];
        $other = Product::create(['name' => 'دیگر', 'sku' => '999', 'price_toman' => 1, 'is_active' => true]);
        $page = Livewire::test(InvoiceWorkspace::class)->call('addItem', $a->id)->call('openProduct', $a->id);
        foreach ([[$a->id => 2, $b->id => 'x'], [$a->id => 11], [$other->id => 1], [$a->id => -1]] as $input) {
            $page->call('applyVariants', $input)->assertHasErrors('variantDraft')->assertSet('items.0.quantity', 1);
        }
        $warehouse = Warehouse::create(['name' => 'خالی']);
        $page->set('warehouseId', (string) $warehouse->id)->call('applyVariants', [$a->id => 1])->assertHasErrors('variantDraft');
        $this->assertDatabaseCount('sales', 0);
    }

    public function test_live_customer_selection_and_quick_creation_use_real_normalized_unique_identity(): void
    {
        $f = $this->fixture(1);
        $customer = Customer::create(['name' => 'آبان', 'mobile' => '09123456789']);
        $page = Livewire::test(InvoiceWorkspace::class)->set('customerSearch', 'آ')->assertViewHas('customers', fn ($v) => $v->isEmpty())
            ->set('customerSearch', 'آب')->assertViewHas('customers', fn ($v) => $v->contains('id', $customer->id))
            ->call('selectCustomer', $customer->id)->set('customerSearch', 'عبارت دیگر')->assertSet('customerId', (string) $customer->id)
            ->call('addItem', $f['products']->first()->id)->set('newCustomerName', 'نام تازه')->set('newCustomerMobile', '+۹۸۹۱۲۳۴۵۶۷۸۹')
            ->call('createCustomer')->assertHasNoErrors()->assertSet('customerId', (string) $customer->id);
        $this->assertDatabaseCount('customers', 1);
        $page->set('newCustomerName', 'جدید')->set('newCustomerMobile', '۰۹۱۲ ۱۱۱ ۲۲۳۳')->call('createCustomer')
            ->assertHasNoErrors()->assertSet('items.0.quantity', 1);
        $this->assertDatabaseCount('customers', 2);
        $this->assertSame('09121112233', Customer::latest('id')->first()->mobile);
    }

    public function test_terms_sale_requires_named_customer_and_note_records_zero_received_and_replays_once(): void
    {
        $f = $this->fixture(1);
        $p = $f['products']->first();
        $customer = Customer::create(['name' => 'مشتری', 'mobile' => '09123456789']);
        $page = Livewire::test(InvoiceWorkspace::class)->call('addItem', $p->id)->set('paymentMethod', 'terms')
            ->call('completeSale')->assertHasErrors(['termsNote', 'customerId']);
        $page->update(calls: [['method' => 'completeSale', 'params' => [], 'path' => '']], updates: ['termsNote' => 'پرداخت پس از تحویل'])
            ->assertHasErrors('customerId')->assertSee('مشتری فروش شرایطی را انتخاب کنید.');
        $page->call('selectCustomer', $customer->id)->call('completeSale')->assertHasNoErrors();
        $this->assertDatabaseCount('sales', 0);
        $document = Proforma::sole();
        app(ManageProforma::class)->review($document->id, $document->version, 'approve', 'شرایط فروش تأیید شد');
        $sale = Sale::firstOrFail();
        $this->assertSame(0, $sale->received_toman);
        $this->assertSame(100001, $sale->balance_toman);
        $this->assertSame('پرداخت پس از تحویل', $sale->payment_terms_note);
        $page->call('completeSale');
        $this->assertDatabaseCount('sales', 1);
        $this->assertSame(9, app(StockLedger::class)->quantities($f['warehouse']->id, [$p->id])[$p->id]);
        $this->get('/panel/sales/'.$sale->id)->assertOk()->assertSee('شرایطی')->assertSee('ماندهٔ پرداخت');
        $this->get('/panel/sales/'.$sale->id.'/print')->assertOk()->assertSee('100,001');
        $this->expectException(ValidationException::class);
        app(RecordReturn::class)->handle((string) Str::uuid(), $sale->items->first()->id, 1, 'آزمون', 'cash', true);
    }

    public function test_historical_paid_sales_keep_full_received_and_actions_obey_permissions_and_disabled_modules(): void
    {
        $f = $this->fixture(1);
        $sale = app(RecordSale::class)->handle((string) Str::uuid(), $f['warehouse']->id, null, [['product_id' => $f['products']->first()->id, 'quantity' => 1]], 'direct');
        $sale->update(['received_toman' => null]);
        $sale->refresh();
        $this->assertSame($sale->total_toman, $sale->received_toman);
        $this->assertSame(0, $sale->balance_toman);
        $page = Livewire::test(InvoiceWorkspace::class);
        config(['vira.modules.Catalog.enabled' => false]);
        $page->call('openProduct', $f['products']->first()->id)->assertNotFound();
        config(['vira.modules.Catalog.enabled' => true]);
        $viewer = User::factory()->create();
        $viewer->givePermissionTo(['panel.access', 'sales.view']);
        Livewire::actingAs($viewer)->test(InvoiceWorkspace::class)->assertForbidden();
    }

    public function test_group_removal_preserves_other_products_and_visit_editing_preserves_the_address(): void
    {
        $f = $this->fixture(2);
        $other = Product::create(['name' => 'دیگر', 'sku' => '999', 'price_toman' => 1, 'is_active' => true]);
        app(StockLedger::class)->adjust($f['warehouse']->id, $other->id, 3, 'اولیه');
        Livewire::test(InvoiceWorkspace::class)->call('addItem', $other->id)->call('addItem', $f['products']->first()->id)
            ->call('openProduct', $f['products']->first()->id)->call('applyVariants', [])
            ->assertSet('items', [['product_id' => $other->id, 'quantity' => 1]])
            ->set('visitAddress', 'خیابان آزمون')->set('visitProvince', 'تهران')->set('visitCity', 'تهران')
            ->set('visitProvince', 'گیلان')->assertSet('visitCity', '')->assertSet('visitAddress', 'خیابان آزمون');
    }

    public function test_quick_customer_creation_requires_its_own_permission_and_international_search_is_normalized(): void
    {
        $this->fixture(1);
        $customer = Customer::create(['name' => 'مشتری', 'mobile' => '09123456789']);
        Livewire::test(InvoiceWorkspace::class)->set('customerSearch', '+۹۸۹۱۲۳۴۵۶۷۸۹')
            ->assertViewHas('customers', fn ($rows) => $rows->contains('id', $customer->id));
        $sales = User::factory()->create();
        $sales->givePermissionTo(['panel.access', 'sales.view', 'sales.manage']);
        Livewire::actingAs($sales)->test(InvoiceWorkspace::class)->set('newCustomerName', 'جدید')->set('newCustomerMobile', '09121112233')
            ->call('createCustomer')->assertForbidden();
        $this->assertDatabaseCount('customers', 1);
    }
}

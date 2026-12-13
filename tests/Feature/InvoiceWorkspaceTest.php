<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Catalog\Models\Product;
use Modules\Catalog\Models\ProductGroup;
use Modules\Inventory\Actions\StockLedger;
use Modules\Inventory\Models\Warehouse;
use Modules\Sales\Actions\ManageProforma;
use Modules\Sales\Actions\RecordSale;
use Modules\Sales\Livewire\InvoiceWorkspace;
use Modules\Sales\Models\Proforma;
use Modules\Sales\Models\Sale;
use Tests\TestCase;

class InvoiceWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $this->seed();
        $owner = User::factory()->create();
        $owner->assignRole('owner');
        $this->actingAs($owner);
        $warehouse = Warehouse::create(['name' => 'اصلی']);
        $group = ProductGroup::create(['name' => 'هدفون', 'sku' => '101000001', 'category' => 'دیجیتال']);
        $a = Product::create(['name' => 'هدفون روشن', 'sku' => '10100000101', 'group_id' => $group->id, 'color' => 'روشن', 'price_toman' => 100001, 'category' => 'دیجیتال', 'is_active' => true]);
        $b = Product::create(['name' => 'هدفون تیره', 'sku' => '10100000102', 'group_id' => $group->id, 'color' => 'تیره', 'price_toman' => 200003, 'category' => 'دیجیتال', 'is_active' => true]);
        app(StockLedger::class)->adjust($warehouse->id, $a->id, 3, 'اولیه');
        app(StockLedger::class)->adjust($warehouse->id, $b->id, 2, 'اولیه');

        return compact('owner', 'warehouse', 'group', 'a', 'b');
    }

    public function test_grouped_picker_selects_a_real_variant_and_saves_exact_sale_with_visit_snapshot(): void
    {
        $f = $this->fixture();
        $page = Livewire::test(InvoiceWorkspace::class)->assertSet('step', 1)
            ->assertViewHas('cards', fn ($cards) => $cards->count() === 1)
            ->call('goToStep', 2)->call('openProduct', $f['a']->id)->call('chooseVariant', $f['b']->id)
            ->call('addSelectedVariant')->assertSet('items.0.product_id', $f['b']->id)
            ->set('items.0.quantity', '۲')->set('invoiceNote', 'تحویل پس از تماس')
            ->set('visitEnabled', true)->set('visitName', 'مغازه مشتری')->set('visitAddress', 'نشانی آزمون')
            ->set('visitLatitude', '35.700100')->set('visitLongitude', '51.405700')
            ->call('goToStep', 3)->set('paymentConfirmed', true)->call('completeSale')->assertHasNoErrors();
        $this->assertDatabaseCount('sales', 0);
        $document = Proforma::sole();
        app(ManageProforma::class)->review($document->id, $document->version, 'approve', 'دریافت بررسی شد', received: true);
        $sale = Sale::firstOrFail();
        $this->assertSame(400006, $sale->total_toman);
        $this->assertSame('تحویل پس از تماس', $sale->invoice_note);
        $this->assertSame('مغازه مشتری', $sale->visit_location['name']);
        $this->assertSame('35.700100', $sale->visit_location['latitude']);
        $this->assertSame(0, app(StockLedger::class)->quantities($f['warehouse']->id, [$f['b']->id])[$f['b']->id]);
        $page->call('completeSale');
        $this->assertDatabaseCount('sales', 1);
    }

    public function test_confirmation_stock_and_price_changes_are_enforced_before_posting(): void
    {
        config(['vira.proformas.enabled' => false]);
        $f = $this->fixture();
        $page = Livewire::test(InvoiceWorkspace::class)->call('addItem', $f['a']->id);
        $page->call('completeSale')->assertHasErrors('paymentConfirmed');
        $page->set('items.0.quantity', 4)->set('paymentConfirmed', true)->call('completeSale')->assertHasErrors('items');
        $this->assertDatabaseCount('sales', 0);
        $f['a']->update(['price_toman' => 100002]);
        $page->set('items.0.quantity', 1)->set('paymentConfirmed', true)->call('completeSale')->assertHasErrors('items');
        $this->assertDatabaseCount('sales', 0);
    }

    public function test_create_route_and_mutations_require_write_access_and_enabled_modules(): void
    {
        $f = $this->fixture();
        $viewer = User::factory()->create();
        $viewer->givePermissionTo(['panel.access', 'sales.view']);
        $this->actingAs($viewer)->get('/panel/sales/create')->assertForbidden();
        Livewire::actingAs($viewer)->test(InvoiceWorkspace::class)->assertForbidden();
        $this->actingAs($f['owner']);
        config(['vira.modules.Inventory.enabled' => false]);
        $this->get('/panel/sales/create')->assertNotFound();
    }

    public function test_visit_validation_and_payment_replay_do_not_silently_change_a_posted_invoice(): void
    {
        $f = $this->fixture();
        $token = (string) Str::uuid();
        $action = app(RecordSale::class);
        $details = ['note' => 'الف', 'visit' => ['name' => 'محل', 'address' => '', 'latitude' => '35.700100', 'longitude' => '51.405700']];
        $action->handle($token, $f['warehouse']->id, null, [['product_id' => $f['a']->id, 'quantity' => 1]], 'direct', 'cash', null, $details);
        $details['note'] = 'ب';
        try {
            $action->handle($token, $f['warehouse']->id, null, [['product_id' => $f['a']->id, 'quantity' => 1]], 'direct', 'cash', null, $details);
            $this->fail('Changed replay must be rejected');
        } catch (ValidationException) {
            $this->assertDatabaseCount('sales', 1);
        }
        Livewire::test(InvoiceWorkspace::class)->set('visitEnabled', true)->set('visitLatitude', '99')->set('visitLongitude', '51')
            ->call('goToStep', 2)->assertHasErrors('visitLatitude');
    }

    public function test_a_sibling_from_another_group_cannot_be_chosen_and_unbuilt_terms_are_rejected(): void
    {
        $f = $this->fixture();
        $other = Product::create(['name' => 'دیگر', 'sku' => '999', 'price_toman' => 1, 'is_active' => true]);
        Livewire::test(InvoiceWorkspace::class)->call('openProduct', $f['a']->id)->call('chooseVariant', $other->id)->assertNotFound();
        Livewire::test(InvoiceWorkspace::class)->call('addItem', $f['a']->id)->set('paymentTerms', 'credit')->set('paymentConfirmed', true)
            ->call('completeSale')->assertHasErrors('paymentTerms');
        $this->assertDatabaseCount('sales', 0);
    }

    public function test_filters_are_server_side_and_crm_is_not_a_sales_dependency(): void
    {
        $f = $this->fixture();
        $simple = Product::create(['name' => 'کالای ناموجود', 'sku' => '123456789', 'price_toman' => 999999, 'category' => 'اداری', 'is_active' => true]);
        config(['vira.modules.Crm.enabled' => false]);
        $page = Livewire::test(InvoiceWorkspace::class)->set('onlyAvailable', true)
            ->assertViewHas('cards', fn ($cards) => $cards->count() === 1)
            ->set('onlyAvailable', false)->set('sort', 'high')->assertViewHas('cards', fn ($cards) => $cards->first()->id === $simple->id)
            ->set('category', 'اداری')->assertViewHas('cards', fn ($cards) => $cards->count() === 1)
            ->set('category', '')->call('addFirstMatch', '۱۰۱۰۰۰۰۰۱۰۲')->assertSet('detailProductId', $f['b']->id);
        $page->call('closeProduct');
        config(['vira.modules.Sales.enabled' => false]);
        $page->call('addItem', $f['a']->id)->assertNotFound();
    }

    public function test_large_or_invalid_preview_amounts_are_not_rendered_as_approximate_totals(): void
    {
        $f = $this->fixture();
        $f['a']->update(['price_toman' => 1000000000000]);
        Livewire::test(InvoiceWorkspace::class)->call('addItem', $f['a']->id)
            ->set('items.0.quantity', 1000000)->assertViewHas('total', fn ($total) => $total === null)
            ->set('items.0.quantity', 'abc')->assertViewHas('total', fn ($total) => $total === null);
    }

    public function test_removing_items_and_refreshing_prices_clear_the_payment_confirmation(): void
    {
        $f = $this->fixture();
        $page = Livewire::test(InvoiceWorkspace::class)->call('addItem', $f['a']->id)->set('paymentConfirmed', true)
            ->call('refreshPrices')->assertSet('paymentConfirmed', false)->set('paymentConfirmed', true)
            ->call('removeItem', 0)->assertSet('paymentConfirmed', false);
        $this->assertDatabaseCount('sales', 0);
    }
}

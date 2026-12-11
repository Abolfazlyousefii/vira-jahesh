<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Modules\Catalog\Models\Product;
use Modules\Inventory\Models\Warehouse;
use Modules\Pos\Livewire\PosPage;
use Modules\Sales\Livewire\SalesPage;
use Modules\Sales\Models\Sale;
use Tests\TestCase;

class SalesDirectoryExperienceTest extends TestCase
{
    use RefreshDatabase;

    public function test_invoice_filters_are_independent_of_product_search_and_reset_pagination(): void
    {
        $this->seed();
        $owner = User::factory()->create();
        $owner->assignRole('owner');
        $this->actingAs($owner);
        $warehouse = Warehouse::create(['name' => 'انبار آزمون']);
        $first = $this->sale($owner, $warehouse, 'مشتری آفتاب', 'direct');
        $this->sale($owner, $warehouse, 'مشتری باران', 'pos');

        Livewire::test(SalesPage::class)
            ->set('invoiceSearch', 'آفتاب')->assertViewHas('sales', fn ($sales) => $sales->count() === 1 && $sales->first()->id === $first->id)
            ->set('search', 'کالای ناموجود')->assertViewHas('sales', fn ($sales) => $sales->total() === 1)
            ->set('invoiceSearch', strtr((string) $first->id, ['0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹']))->assertViewHas('sales', fn ($sales) => $sales->total() === 1)
            ->set('invoiceChannel', 'pos')->assertViewHas('sales', fn ($sales) => $sales->total() === 0)
            ->call('resetInvoiceFilters')->assertViewHas('sales', fn ($sales) => $sales->total() === 2)
            ->call('setPage', 2)->set('invoiceSearch', 'باران')->assertSet('paginators.page', 1);
    }

    public function test_filters_do_not_bypass_cashier_scope_or_disabled_module(): void
    {
        $this->seed();
        $cashier = User::factory()->create();
        $cashier->givePermissionTo(['panel.access', 'pos.view']);
        $other = User::factory()->create();
        $warehouse = Warehouse::create(['name' => 'انبار آزمون']);
        $hidden = $this->sale($other, $warehouse, 'مشتری پنهان', 'pos');
        Livewire::actingAs($cashier)->test(PosPage::class)
            ->set('invoiceSearch', (string) $hidden->id)
            ->assertViewHas('sales', fn ($sales) => $sales->total() === 0);
        config(['vira.modules.Sales.enabled' => false]);
        Livewire::actingAs($cashier)->test(PosPage::class)->assertNotFound();
    }

    public function test_cancel_draft_clears_only_unsaved_state_and_preserves_invoice_filters(): void
    {
        $this->seed();
        $owner = User::factory()->create();
        $owner->assignRole('owner');
        $this->actingAs($owner);
        Livewire::test(SalesPage::class)
            ->call('newSale')
            ->set('items', [['product_id' => 999, 'quantity' => 2]])
            ->set('customerSearch', 'مشتری')
            ->set('paymentMethod', 'card')
            ->set('invoiceSearch', '۱۲۳')
            ->call('cancelSale')
            ->assertSet('showForm', false)->assertSet('items', [])
            ->assertSet('quotedPrices', [])->assertSet('customerSearch', '')
            ->assertSet('paymentMethod', 'cash')->assertSet('invoiceSearch', '۱۲۳');
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_cancel_draft_requires_write_access_and_an_enabled_module(): void
    {
        $this->seed();
        $viewer = User::factory()->create();
        $viewer->givePermissionTo(['panel.access', 'sales.view']);
        Livewire::actingAs($viewer)->test(SalesPage::class)->call('cancelSale')->assertForbidden();
        $owner = User::factory()->create();
        $owner->assignRole('owner');
        $page = Livewire::actingAs($owner)->test(SalesPage::class)->call('newSale');
        config(['vira.modules.Sales.enabled' => false]);
        $page->call('cancelSale')->assertNotFound();
    }

    public function test_archive_filters_sort_counts_and_reset_use_real_visible_records(): void
    {
        $this->seed();
        $owner = User::factory()->create();
        $owner->assignRole('owner');
        $this->actingAs($owner);
        $warehouse = Warehouse::create(['name' => 'انبار آزمون']);
        $old = $this->sale($owner, $warehouse, 'قدیمی', 'direct');
        $old->forceFill(['created_at' => now()->subDays(40)])->save();
        $recent = $this->sale($owner, $warehouse, 'جدید', 'pos');
        $recent->update(['payment_method' => 'card']);
        $product = Product::create(['name' => 'آزمون', 'sku' => '999', 'price_toman' => 100000, 'is_active' => true]);
        $line = $recent->items()->create(['product_id' => $product->id, 'name' => $product->name, 'sku' => $product->sku, 'quantity' => 1, 'unit_price_toman' => 100000]);
        $line->forceFill(['returned_quantity' => 1])->save();

        Livewire::test(SalesPage::class)
            ->assertViewHas('archiveStats', ['count' => 2, 'returned' => 1, 'pos' => 1])
            ->set('invoicePayment', 'card')->assertViewHas('sales', fn ($sales) => $sales->total() === 1 && $sales->first()->id === $recent->id)
            ->set('invoiceReturns', 'none')->assertViewHas('sales', fn ($sales) => $sales->total() === 0)
            ->call('resetInvoiceFilters')->set('invoicePeriod', '7')->assertViewHas('sales', fn ($sales) => $sales->total() === 1)
            ->set('invoicePeriod', '')->set('invoiceSort', 'oldest')->assertViewHas('sales', fn ($sales) => $sales->first()->id === $old->id)
            ->call('setPage', 2)->set('invoiceReturns', 'with')->assertSet('paginators.page', 1)
            ->assertViewHas('archiveStats', ['count' => 1, 'returned' => 1, 'pos' => 1])
            ->call('resetInvoiceFilters')->assertSet('invoiceReturns', '')->assertSet('invoicePayment', '')->assertSet('invoiceSort', 'newest')
            ->set('invoicePayment', 'unbuilt-credit')->assertViewHas('sales', fn ($sales) => $sales->total() === 0);
    }

    public function test_archive_counts_do_not_leak_other_cashiers_sales_and_filters_remain_guarded(): void
    {
        $this->seed();
        $cashier = User::factory()->create();
        $cashier->givePermissionTo(['panel.access', 'pos.view']);
        $other = User::factory()->create();
        $warehouse = Warehouse::create(['name' => 'انبار آزمون']);
        $this->sale($other, $warehouse, 'پنهان', 'pos');
        $page = Livewire::actingAs($cashier)->test(PosPage::class)
            ->set('invoicePeriod', '30')->set('invoicePayment', 'cash')
            ->assertViewHas('archiveStats', ['count' => 0, 'returned' => 0, 'pos' => 0]);
        config(['vira.modules.Sales.enabled' => false]);
        $page->call('resetInvoiceFilters')->assertNotFound();
    }

    private function sale(User $user, Warehouse $warehouse, string $name, string $channel): Sale
    {
        return Sale::create(['request_token' => (string) Str::uuid(), 'request_hash' => str_repeat('a', 64), 'customer_name' => $name, 'warehouse_id' => $warehouse->id, 'user_id' => $user->id, 'channel' => $channel, 'payment_method' => 'cash', 'total_toman' => 100000]);
    }
}

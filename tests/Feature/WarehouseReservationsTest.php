<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Modules\Catalog\Models\Product;
use Modules\Inventory\Actions\StockLedger;
use Modules\Inventory\Livewire\WarehouseReservationsPage;
use Modules\Inventory\Models\Warehouse;
use Modules\Sales\Actions\ManageProforma;
use Tests\TestCase;

class WarehouseReservationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_active_view_uses_the_same_expiry_boundary_as_free_stock_and_keeps_history(): void
    {
        $this->seed();
        $this->actingAs(User::factory()->create()->assignRole('owner'));
        $warehouse = Warehouse::create(['name' => 'انبار مرکزی']);
        $product = Product::create(['name' => 'کابل آزمایشی', 'sku' => '000123', 'price_toman' => 1000, 'is_active' => true]);
        app(StockLedger::class)->adjust($warehouse->id, $product->id, 12, 'اولیه');
        $pending = app(ManageProforma::class)->save((string) Str::uuid(), null, 0, $warehouse->id, null,
            [['product_id' => $product->id, 'quantity' => 2]], 'cash', submit: true);

        $otherWarehouse = Warehouse::create(['name' => 'انبار شعبه']);
        $batch = ['warehouse_id' => $otherWarehouse->id, 'product_id' => $product->id, 'quantity' => 1];
        DB::table('inventory_reservations')->insert([
            $batch + ['source' => Str::uuid(), 'expires_at' => null, 'closed_at' => null, 'outcome' => null],
            $batch + ['source' => Str::uuid(), 'expires_at' => now(), 'closed_at' => null, 'outcome' => null],
            $batch + ['source' => Str::uuid(), 'expires_at' => null, 'closed_at' => now(), 'outcome' => 'consumed'],
        ]);
        $expected = ['pending' => 1, 'committed' => 1, 'history' => 2];
        $page = Livewire::test(WarehouseReservationsPage::class)->assertViewHas('counts', $expected)
            ->assertSee($pending->number)->assertSee('تأییدشده برای تحویل')
            ->assertDontSee('مهلت تمام شده')->assertDontSee('خروج ثبت شد');
        $page->set('search', '۰۰۰۱۲۳')->set('warehouse', (string) $otherWarehouse->id)
            ->assertViewHas('counts', ['pending' => 0, 'committed' => 1, 'history' => 2]);
        $page->set('status', 'history')->assertSee('مهلت تمام شده')->assertSee('خروج ثبت شد');

        $this->travel(24)->hours();
        $page->set('warehouse', '')->set('status', 'active')->assertViewHas('counts', ['pending' => 0, 'committed' => 1, 'history' => 3]);
        $this->assertSame(12, app(StockLedger::class)->quantities($warehouse->id, [$product->id])[$product->id]);
        $this->assertDatabaseCount('inventory_reservations', 4);
    }

    public function test_inventory_permission_gates_the_page_and_sales_permission_gates_source_documents(): void
    {
        $this->seed();
        $this->actingAs(User::factory()->create()->assignRole('owner'));
        $warehouse = Warehouse::create(['name' => 'انبار آزمون']);
        $product = Product::create(['name' => 'کالای قابل رزرو', 'sku' => '90001', 'price_toman' => 1000, 'is_active' => true]);
        app(StockLedger::class)->adjust($warehouse->id, $product->id, 2, 'اولیه');
        $document = app(ManageProforma::class)->save((string) Str::uuid(), null, 0, $warehouse->id, null,
            [['product_id' => $product->id, 'quantity' => 1]], 'cash', submit: true);

        $staff = User::factory()->create()->givePermissionTo(['panel.access', 'inventory.view']);
        $url = route('panel.inventory.reservations');
        $this->actingAs($staff)->get($url)->assertOk()->assertSee($product->name)->assertDontSee($document->number);
        $this->get(route('panel.sales.proformas', ['document' => $document->id]))->assertForbidden();

        config(['vira.modules.Sales.enabled' => false]);
        $this->get($url)->assertOk()->assertSee($product->name)->assertDontSee($document->number);
        config(['vira.modules.Sales.enabled' => true]);
        config(['vira.reservation_overview.enabled' => false]);
        $this->get($url)->assertNotFound();
        $this->get(route('panel.inventory'))->assertOk()->assertDontSee('href="'.$url.'"', false);
        $this->assertDatabaseCount('inventory_reservations', 1);
        config(['vira.reservation_overview.enabled' => true, 'vira.modules.Inventory.enabled' => false]);
        $this->get($url)->assertNotFound();
        config(['vira.modules.Inventory.enabled' => true]);
        $withoutInventory = User::factory()->create()->givePermissionTo('panel.access');
        $this->actingAs($withoutInventory)->get($url)->assertForbidden();
    }
}

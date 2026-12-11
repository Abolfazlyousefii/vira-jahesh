<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Catalog\Actions\CatalogOutput;
use Modules\Catalog\Actions\CatalogProductQuery;
use Modules\Catalog\Livewire\ProductQuickView;
use Modules\Catalog\Models\Product;
use Modules\Catalog\Models\ProductGroup;
use Modules\Inventory\Models\StockBalance;
use Modules\Inventory\Models\StockMovement;
use Modules\Inventory\Models\Warehouse;
use Tests\TestCase;

class ProductInventoryProfileTest extends TestCase
{
    use RefreshDatabase;

    private function owner(): User
    {
        $this->seed();
        $user = User::factory()->create();
        $user->assignRole('owner');
        $this->actingAs($user);

        return $user;
    }

    public function test_profile_breaks_down_real_warehouses_including_zero_and_never_changes_balances(): void
    {
        $this->owner();
        $product = Product::create(['name' => 'پارچه', 'sku' => 'OLD', 'unit' => 'متر']);
        $one = Warehouse::create(['name' => 'مرکزی']);
        Warehouse::create(['name' => 'زاهدان']);
        StockBalance::create(['warehouse_id' => $one->id, 'product_id' => $product->id, 'quantity' => 12])->forceFill(['blocked' => 4])->save();
        Livewire::test(ProductQuickView::class)->call('show', $product->id)
            ->assertSee('موجودی انبارها')->assertSee('زاهدان')
            ->assertViewHas('stockTotals', fn ($totals) => $totals['متر'] === ['physical' => 12, 'blocked' => 4, 'free' => 8])
            ->assertViewHas('warehouseRows', fn ($rows) => $rows->count() === 2 && $rows->contains(fn ($row) => $row['warehouse']->name === 'زاهدان' && $row['totals']['متر']['physical'] === 0));
        $this->assertDatabaseCount('stock_balances', 1);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_variant_focus_and_warehouse_scope_change_only_profile_numbers(): void
    {
        $this->owner();
        $group = ProductGroup::create(['name' => 'گروه', 'sku' => 'GROUP']);
        $a = $group->variants()->create(['name' => 'الف', 'sku' => 'A', 'unit' => 'عدد']);
        $b = $group->variants()->create(['name' => 'ب', 'sku' => 'B', 'unit' => 'عدد']);
        $outside = Product::create(['name' => 'دیگر', 'sku' => 'OUT']);
        $one = Warehouse::create(['name' => 'یک']);
        $two = Warehouse::create(['name' => 'دو']);
        foreach ([[$one, $a, 4], [$two, $a, 7], [$one, $b, 8]] as [$w, $p, $qty]) {
            StockBalance::create(['warehouse_id' => $w->id, 'product_id' => $p->id, 'quantity' => $qty]);
        }
        $profile = Livewire::test(ProductQuickView::class)->call('show', $a->id)
            ->assertViewHas('stockTotals', fn ($t) => $t['عدد']['free'] === 19)
            ->call('focusVariant', $a->id)->assertSet('exactSku', true)
            ->assertViewHas('stockTotals', fn ($t) => $t['عدد']['free'] === 11)
            ->call('chooseWarehouse', $two->id)->assertViewHas('stockTotals', fn ($t) => $t['عدد']['free'] === 7)
            ->call('showFamily')->assertViewHas('stockTotals', fn ($t) => $t['عدد']['free'] === 7);
        $profile->call('focusVariant', $outside->id)->assertNotFound();
    }

    public function test_profile_streams_variant_presentation_and_searches_all_eighty_members(): void
    {
        $this->owner();
        $group = ProductGroup::create(['name' => 'خانواده', 'sku' => 'GROUP']);
        foreach (range(1, 80) as $i) {
            $p = $group->variants()->create(['name' => 'قلم '.$i, 'sku' => 'SKU'.$i, 'options' => ['رنگ' => $i <= 20 ? 'مشکی' : 'آبی', 'مدل' => 'مدل '.$i]]);
        }
        Livewire::test(ProductQuickView::class)->call('show', $p->id, 'variants')
            ->assertSet('tab', 'variants')->assertViewHas('visibleMembers', fn ($m) => $m->count() === 20)
            ->call('moreVariants')->assertViewHas('visibleMembers', fn ($m) => $m->count() === 40)
            ->set('search', 'مشکی')->assertViewHas('visibleMembers', fn ($m) => $m->count() === 20)
            ->set('search', 'مدل ۸۰')->assertSee('SKU80')->assertViewHas('visibleMembers', fn ($m) => $m->count() === 1);
    }

    public function test_history_is_paged_and_scoped_to_the_family_exact_sku_and_warehouse(): void
    {
        $user = $this->owner();
        $p = Product::create(['name' => 'کالا', 'sku' => 'P']);
        $other = Product::create(['name' => 'دیگر', 'sku' => 'OTHER']);
        $w = Warehouse::create(['name' => 'انبار']);
        $w2 = Warehouse::create(['name' => 'انبار دوم']);
        foreach (range(1, 18) as $i) {
            StockMovement::create(['product_id' => $p->id, 'warehouse_id' => $w->id, 'user_id' => $user->id, 'delta' => 1, 'reason' => 'گردش '.$i]);
        }
        StockMovement::create(['product_id' => $other->id, 'warehouse_id' => $w->id, 'user_id' => $user->id, 'delta' => 99, 'reason' => 'گردش نامرتبط']);
        StockMovement::create(['product_id' => $p->id, 'warehouse_id' => $w2->id, 'user_id' => $user->id, 'delta' => 0, 'blocked_delta' => 2, 'reason' => 'مسدودی واقعی']);
        Livewire::test(ProductQuickView::class)->call('show', $p->id, 'history')
            ->assertSee('مسدودی واقعی')->assertDontSee('گردش نامرتبط')
            ->assertViewHas('ledger', fn ($l) => $l->count() === 15 && $l->hasMorePages())
            ->call('nextPage', 'productHistoryPage')->assertViewHas('ledger', fn ($l) => $l->count() === 4)
            ->call('chooseWarehouse', $w->id)->assertViewHas('ledger', fn ($l) => $l->total() === 18 && $l->currentPage() === 1)
            ->assertDontSee('مسدودی واقعی');
    }

    public function test_stock_filters_use_free_quantities_and_output_uses_identical_scope(): void
    {
        $this->owner();
        $w = Warehouse::create(['name' => 'انبار']);
        $blocked = Product::create(['name' => 'مسدود', 'sku' => 'B', 'minimum_stock' => 3]);
        $enough = Product::create(['name' => 'کافی', 'sku' => 'E', 'minimum_stock' => 3]);
        StockBalance::create(['product_id' => $blocked->id, 'warehouse_id' => $w->id, 'quantity' => 10])->forceFill(['blocked' => 8])->save();
        StockBalance::create(['product_id' => $enough->id, 'warehouse_id' => $w->id, 'quantity' => 4]);
        $q = app(CatalogProductQuery::class);
        $this->assertSame([$blocked->id], $q->skus(['stock' => 'blocked'])->pluck('id')->all());
        $this->assertSame([$blocked->id], $q->skus(['stock' => 'low'])->pluck('id')->all());
        $this->assertSame([$enough->id], $q->skus(['stock' => 'enough'])->pluck('id')->all());
        $this->assertSame([$blocked->id], app(CatalogOutput::class)->query(['stock' => 'blocked'])->pluck('id')->all());
    }

    public function test_inventory_tabs_and_data_require_the_module_and_permission(): void
    {
        $this->owner();
        $p = Product::create(['name' => 'کالا', 'sku' => 'P']);
        $viewer = User::factory()->create();
        $viewer->givePermissionTo(['panel.access', 'catalog.view']);
        $this->actingAs($viewer);
        Livewire::test(ProductQuickView::class)->call('show', $p->id)->assertSet('tab', 'variants')
            ->assertDontSee('موجودی انبارها')->assertDontSee('ویرایش محصول')
            ->call('chooseWarehouse', 1)->assertForbidden();
        Livewire::test(ProductQuickView::class)->call('show', $p->id)->call('changeTab', 'history')->assertForbidden();
        $viewer->assignRole('owner');
        config(['vira.modules.Inventory.enabled' => false]);
        Livewire::test(ProductQuickView::class)->call('show', $p->id)->assertDontSee('موجودی انبارها')
            ->assertViewHas('stockTotals', [])->assertViewHas('warehouseRows', fn ($r) => $r->isEmpty());
    }

    public function test_historical_mixed_units_are_never_added_into_one_total(): void
    {
        $this->owner();
        $group = ProductGroup::create(['name' => 'قدیمی', 'sku' => 'LEGACY']);
        $piece = $group->variants()->create(['name' => 'عددی', 'sku' => 'PIECE', 'unit' => 'عدد']);
        $metre = $group->variants()->create(['name' => 'متری', 'sku' => 'METRE', 'unit' => 'متر']);
        $w = Warehouse::create(['name' => 'انبار']);
        foreach ([$piece, $metre] as $p) {
            StockBalance::create(['warehouse_id' => $w->id, 'product_id' => $p->id, 'quantity' => 10]);
        }
        Livewire::test(ProductQuickView::class)->call('show', $piece->id)
            ->assertViewHas('stockTotals', fn ($t) => count($t) === 2 && $t['عدد']['physical'] === 10 && $t['متر']['physical'] === 10);
    }
}

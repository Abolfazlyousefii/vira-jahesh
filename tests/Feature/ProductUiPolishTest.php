<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportReactiveProps\CannotMutateReactivePropException;
use Livewire\Livewire;
use Modules\Catalog\Actions\CatalogProductQuery;
use Modules\Catalog\Livewire\ProductQuickView;
use Modules\Catalog\Livewire\ProductsPage;
use Modules\Catalog\Models\Product;
use Modules\Catalog\Models\ProductGroup;
use Modules\Inventory\Models\StockBalance;
use Modules\Inventory\Models\Warehouse;
use Tests\TestCase;

class ProductUiPolishTest extends TestCase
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

    public function test_directory_uses_the_new_name_and_truthful_counts_in_both_modes(): void
    {
        $this->owner();
        $group = ProductGroup::create(['name' => 'محصول گروهی', 'sku' => '001000001']);
        foreach (range(1, 3) as $i) {
            $group->variants()->create(['name' => 'مدل '.$i, 'sku' => '0010000010'.$i, 'price_toman' => 100]);
        }
        Product::create(['name' => 'محصول ساده', 'sku' => 'OLD', 'price_toman' => null]);
        Livewire::test(ProductsPage::class)->assertSee('کالاهای انبار')
            ->assertViewHas('productCount', 2)->assertViewHas('skuCount', 4)
            ->assertSee('بدون تنوع')->assertSee('قیمت ثبت نشده')
            ->set('mode', 'variants')->assertViewHas('productCount', 2)->assertViewHas('skuCount', 4);
        $this->get('/panel/catalog/create')->assertOk()->assertSee('افزودن محصول جدید');
    }

    public function test_low_stock_is_counted_per_matching_sku_in_the_selected_warehouse(): void
    {
        $this->owner();
        $group = ProductGroup::create(['name' => 'گروه', 'sku' => '001000001']);
        $low = $group->variants()->create(['name' => 'کم', 'sku' => 'LOW', 'minimum_stock' => 5]);
        $enough = $group->variants()->create(['name' => 'کافی', 'sku' => 'ENOUGH', 'minimum_stock' => 2]);
        $warehouse = Warehouse::create(['name' => 'انبار']);
        StockBalance::create(['warehouse_id' => $warehouse->id, 'product_id' => $low->id, 'quantity' => 4])->forceFill(['blocked' => 1])->save();
        StockBalance::create(['warehouse_id' => $warehouse->id, 'product_id' => $enough->id, 'quantity' => 30]);
        $query = app(CatalogProductQuery::class);
        $filters = ['warehouse' => (string) $warehouse->id];
        $summary = $query->summary($filters, $query->rows($filters)->get()->all());
        $this->assertSame(1, (int) $summary['g'.$group->id]->low_count);
        $this->assertSame(33, (int) $summary['g'.$group->id]->free);
    }

    public function test_quick_panel_searches_all_eighty_variants_and_their_real_attributes(): void
    {
        $this->owner();
        $group = ProductGroup::create(['name' => 'خانواده هشتاد', 'sku' => '001000001']);
        foreach (range(1, 80) as $i) {
            $p = $group->variants()->create(['name' => 'قلم '.$i, 'sku' => 'SKU'.$i, 'options' => ['مدل' => 'گزینه '.$i], 'mpn' => 'MP-'.$i]);
        }
        Livewire::test(ProductQuickView::class)->call('show', $p->id, 'variants')
            ->assertViewHas('members', fn ($members) => $members->count() === 80)
            ->set('search', 'گزینه ۸۰')->assertSee('MP-80')
            ->assertViewHas('members', fn ($members) => $members->count() === 1);
        config(['vira.modules.Inventory.enabled' => false]);
        Livewire::test(ProductQuickView::class)->call('show', $p->id)->assertDontSee('فیزیکی');
        $viewer = User::factory()->create();
        $viewer->givePermissionTo(['panel.access', 'catalog.view']);
        $this->actingAs($viewer);
        Livewire::test(ProductQuickView::class)->call('show', $p->id)->assertDontSee('ویرایش محصول');
        config(['vira.modules.Catalog.enabled' => false]);
        Livewire::test(ProductQuickView::class)->assertNotFound();
    }

    public function test_quick_panel_context_cannot_be_changed_by_the_client(): void
    {
        $this->owner();
        $this->expectException(CannotMutateReactivePropException::class);
        Livewire::test(ProductQuickView::class)->set('context', ['warehouse' => '999']);
    }

    public function test_ranked_search_can_load_every_cursor_page_without_duplicates(): void
    {
        $this->owner();
        foreach (range(1, 35) as $i) {
            Product::create(['name' => 'قلم '.$i, 'sku' => $i === 1 ? 'قلم' : 'OLD'.$i, 'price_toman' => 100]);
        }
        foreach (['products', 'variants'] as $mode) {
            $cursor = null;
            $ids = [];
            do {
                $page = app(CatalogProductQuery::class)->rows(['mode' => $mode, 'search' => 'قلم'])->cursorPaginate(25, ['*'], 'cursor', $cursor);
                $ids = [...$ids, ...$page->pluck('id')->all()];
                $cursor = $page->nextCursor();
            } while ($cursor && count($ids) < 70);
            $this->assertSame(1, $ids[0]);
            $this->assertCount(35, $ids);
            $this->assertCount(35, array_unique($ids));
        }
    }
}

<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Modules\Catalog\Actions\CatalogProductQuery;
use Modules\Catalog\Livewire\ProductQuickView;
use Modules\Catalog\Livewire\ProductsPage;
use Modules\Catalog\Models\Product;
use Modules\Catalog\Models\ProductGroup;
use Modules\Inventory\Models\StockBalance;
use Modules\Inventory\Models\Warehouse;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class CatalogSurfaceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::factory()->create()->assignRole('owner'));
    }

    public function test_live_directory_orders_by_matching_free_stock_and_only_filters_current_reservations(): void
    {
        $w = Warehouse::create(['name' => 'مرکزی']);
        $group = ProductGroup::create(['name' => 'گل', 'sku' => 'G']);
        foreach ([10, 8, 7] as $i => $qty) {
            $p = Product::create(['sku' => 'SKU'.$i, 'name' => 'کالا '.$i, 'group_id' => $i < 2 ? $group->id : null]);
            $ids[] = $p->id;
            $keys = ['warehouse_id' => $w->id, 'product_id' => $p->id, 'quantity' => $qty];
            StockBalance::create($keys);
            DB::table('inventory_reservations')->insert(['source' => Str::uuid(), ...$keys, 'quantity' => 2, 'closed_at' => $i === 1 ? now() : null, 'expires_at' => $i === 2 ? now()->subMinute() : null]);
        }
        $query = app(CatalogProductQuery::class);
        $this->assertSame([$ids[0]], $query->skus(['stock' => 'reserved'])->get()->modelKeys());
        $this->assertSame([$ids[2], $ids[0]], $query->rows(['sort' => 'least'])->get()->modelKeys());
        $this->assertSame([$ids[0], $ids[1], $ids[2]], $query->rows(['mode' => 'variants', 'sort' => 'most'])->get()->modelKeys());
        Livewire::test(ProductQuickView::class, ['filters' => ['stock' => 'reserved']])
            ->call('show', $ids[0], 'variants')->assertViewHas('memberCount', 1)->assertSee('رزرو فعال')
            ->assertViewHas('stockTotals', fn ($s) => $s['عدد']['free'] === 8)
            ->call('showFamily')->assertViewHas('memberCount', 2)
            ->set('search', 'sku۱')->assertViewHas('members', fn ($members) => $members->pluck('id')->all() === [$ids[1]]);
        foreach (['products', 'variants'] as $mode) {
            $firstPage = $query->rows(['mode' => $mode, 'sort' => 'most'])->cursorPaginate(1);
            $nextPage = $query->rows(['mode' => $mode, 'sort' => 'most'])->cursorPaginate(1, ['*'], 'cursor', $firstPage->nextCursor());
            $this->assertSame($ids[0], $firstPage->items()[0]->id);
            $this->assertSame($ids[$mode === 'products' ? 2 : 1], $nextPage->items()[0]->id);
        }
        $this->get('/panel/catalog')->assertOk()->assertSee('نمایش فشرده')->assertDontSee('دموی تعاملی');
    }

    public function test_price_updates_use_all_matching_rows_across_pages_and_protect_zero(): void
    {
        $component = Livewire::test(ProductsPage::class)->call('create')->call('chooseKind', 'variants')
            ->set('variantFeatures', [['name' => 'گنجایش', 'values' => implode('، ', range(1, 35))]])
            ->call('generateVariants')->set('variants.0.price_toman', '0')
            ->set('onlyUnpriced', true)->set('bulkPrice', '۱۲۳۴۵')->call('applyMatchingPrices')
            ->assertHasNoErrors()->assertSet('variants.0.price_toman', '0')->assertSet('variants.34.price_toman', '12345');
        $component->set('variantSearch', '35')->set('bulkPrice', '۲۲')->call('applyMatchingPrices')
            ->assertSet('variants.34.price_toman', '22')->assertSet('variants.33.price_toman', '12345');
        $this->assertSame(0, Product::count());
    }

    public function test_restricted_viewer_has_no_inventory_controls_or_price_mutations(): void
    {
        $viewer = User::factory()->create();
        $viewer->givePermissionTo(['panel.access', 'catalog.view']);
        $this->actingAs($viewer);
        $this->get('/panel/catalog')->assertOk()->assertDontSee('دارای رزرو فعال')->assertDontSee('افزودن کالا</a>', false);
        Livewire::test(ProductsPage::class)->call('applyMatchingPrices')->assertForbidden();
        $this->expectException(HttpException::class);
        app(CatalogProductQuery::class)->rows(['sort' => 'most']);
    }
}

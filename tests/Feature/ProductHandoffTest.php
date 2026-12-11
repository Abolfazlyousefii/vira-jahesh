<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Catalog\Livewire\ProductsPage;
use Modules\Catalog\Models\Product;
use Modules\Inventory\Actions\ProductStockOperation;
use Modules\Inventory\Models\StockBalance;
use Modules\Inventory\Models\Warehouse;
use Tests\TestCase;

class ProductHandoffTest extends TestCase
{
    use RefreshDatabase;

    private function owner(): void
    {
        $this->seed();
        $user = User::factory()->create();
        $user->assignRole('owner');
        $this->actingAs($user);
    }

    public function test_eighty_variants_keep_identity_and_only_twenty_selected_prices_change(): void
    {
        $this->owner();
        $values = implode('،', range(1, 80));
        $ui = Livewire::test(ProductsPage::class)->call('create')->call('chooseKind', 'variants')
            ->set('form.name', 'محصول پرتعداد')->set('form.price_toman', '12000')
            ->set('variantFeatures', [['name' => 'مدل', 'values' => $values]])
            ->call('generateVariants')->assertHasNoErrors();
        $this->assertCount(80, $ui->get('variants'));
        $ui->call('save')->assertHasNoErrors();
        $skus = Product::orderBy('id')->pluck('sku')->all();
        $this->assertCount(80, array_unique($skus));
        $ui->call('edit', Product::first()->id)->set('selectedVariants', range(0, 19))
            ->set('bulkPrice', '۱۸۰۰۰')->call('applyVariantBulk')->call('save')->assertHasNoErrors();
        $this->assertSame(20, Product::where('price_toman', 18000)->count());
        $this->assertSame($skus, Product::orderBy('id')->pluck('sku')->all());
        $this->assertDatabaseCount('stock_balances', 0);
    }

    public function test_stock_block_retries_once_and_stale_count_cannot_overwrite_movements(): void
    {
        $this->owner();
        $p = Product::create(['name' => 'کالا', 'sku' => 'LEGACY', 'price_toman' => 100]);
        $w = Warehouse::create(['name' => 'انبار آزمون']);
        StockBalance::create(['product_id' => $p->id, 'warehouse_id' => $w->id, 'quantity' => 10]);
        $action = app(ProductStockOperation::class);
        $token = (string) Str::uuid();
        $lines = [['product_id' => $p->id, 'quantity' => 3]];
        $first = $action->handle($token, 'block', $w->id, null, $lines, 'کالای آسیب‌دیده');
        $this->assertSame($first->id, $action->handle($token, 'block', $w->id, null, $lines, 'کالای آسیب‌دیده')->id);
        $this->assertDatabaseHas('stock_balances', ['product_id' => $p->id, 'quantity' => 10, 'blocked' => 3]);
        $this->expectException(ValidationException::class);
        $action->handle((string) Str::uuid(), 'count', $w->id, null, [['product_id' => $p->id, 'quantity' => 9, 'version' => 0]], 'شمارش قدیمی');
    }

    public function test_new_routes_and_mutations_reject_read_only_and_disabled_module(): void
    {
        $this->owner();
        $p = Product::create(['name' => 'کالا', 'sku' => 'LEGACY', 'price_toman' => 100]);
        $this->get('/panel/catalog/'.$p->id.'/edit')->assertOk();
        $viewer = User::factory()->create();
        $viewer->givePermissionTo(['panel.access', 'catalog.view']);
        $this->actingAs($viewer)->get('/panel/catalog/'.$p->id.'/edit')->assertForbidden();
        Livewire::test(ProductsPage::class)->call('edit', $p->id)->assertForbidden();
        config(['vira.modules.Inventory.enabled' => false]);
        $this->get('/panel/catalog')->assertOk()->assertDontSee('انتخاب انبار');
        config(['vira.modules.Catalog.enabled' => false]);
        $this->get('/panel/catalog')->assertNotFound();
    }
}

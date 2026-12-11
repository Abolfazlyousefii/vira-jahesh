<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Catalog\Actions\CatalogProductQuery;
use Modules\Catalog\Actions\CatalogWorkspaceDirectory;
use Modules\Catalog\Livewire\ProductsPage;
use Modules\Catalog\Models\Product;
use Modules\Catalog\Models\ProductGroup;
use Tests\TestCase;

class CatalogWorkspaceV2Test extends TestCase
{
    use RefreshDatabase;

    private function loginOwner(): void
    {
        $this->seed();
        $owner = User::factory()->create();
        $owner->assignRole('owner');
        $this->actingAs($owner);
    }

    public function test_new_codes_are_automatically_generated_and_ignore_client_input(): void
    {
        $this->loginOwner();
        Livewire::test(ProductsPage::class)
            ->call('create')
            ->set('form.name', 'کلید مینیاتوری')
            ->set('form.sku', '۰۰۰۰۱۲۳۴')
            ->set('form.price_toman', '۲۵۰۰۰۰')
            ->set('form.brand', 'پارس')
            ->call('save')->assertHasNoErrors();

        $this->assertDatabaseHas('products', [
            'sku' => '001000001', 'name' => 'کلید مینیاتوری', 'price_toman' => 250000, 'brand' => 'پارس',
        ]);
        Livewire::test(ProductsPage::class)
            ->call('create')->set('form.name', 'کالای دوم')
            ->set('form.sku', 'ITEM-22')->set('form.price_toman', '5000')
            ->call('save')->assertHasNoErrors();
        $this->assertDatabaseHas('products', ['name' => 'کالای دوم', 'sku' => '001000002']);
    }

    public function test_allocator_skips_codes_already_in_use_by_products_and_groups(): void
    {
        $this->loginOwner();
        Product::create(['name' => 'اول', 'sku' => '001000001', 'price_toman' => 12000]);
        ProductGroup::create(['name' => 'گروه', 'sku' => '001000002']);
        Livewire::test(ProductsPage::class)
            ->call('create')->set('form.name', 'دوم')->set('form.sku', '001000001')
            ->set('form.price_toman', '2000')->call('save')->assertHasNoErrors();

        $this->assertDatabaseHas('products', ['name' => 'دوم', 'sku' => '001000003']);
    }

    public function test_custom_attributes_generate_sellable_variants_without_creating_stock(): void
    {
        $this->loginOwner();
        Livewire::test(ProductsPage::class)
            ->call('create')->call('chooseKind', 'variants')
            ->set('form.name', 'فیوز صنعتی')
            ->set('form.sku', '000030')
            ->set('form.category', 'لوازم برقی')
            ->set('form.price_toman', '180000')
            ->set('variantFeatures', [
                ['name' => 'آمپر', 'values' => '۱۶، ۲۵'],
                ['name' => 'پل', 'values' => 'تک، سه'],
            ])
            ->call('generateVariants')
            ->assertSet('variants.0.sku', '')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseCount('product_groups', 1);
        $this->assertDatabaseCount('products', 4);
        $this->assertDatabaseCount('stock_balances', 0);
        $group = ProductGroup::firstOrFail();
        $this->assertSame('001000001', $group->sku);
        $this->assertSame('آمپر', $group->attributes[0]['name']);
        $this->assertSame(['آمپر' => '۱۶', 'پل' => 'تک'], $group->variants()->orderBy('id')->firstOrFail()->options);
    }

    public function test_invalid_attribute_cross_product_is_rejected_before_saving(): void
    {
        $this->loginOwner();
        Livewire::test(ProductsPage::class)
            ->call('create')->call('chooseKind', 'variants')
            ->set('form.name', 'فیوز')
            ->set('form.sku', '000031')
            ->set('form.price_toman', '150000')
            ->set('variantFeatures', [['name' => 'آمپر', 'values' => '۱۰، ۲۰'], ['name' => 'پل', 'values' => 'تک، سه']])
            ->call('generateVariants')
            ->set('variants.0.options.آمپر', '۴۰')
            ->call('save')->assertHasErrors('variants');

        $this->assertDatabaseCount('product_groups', 0);
    }

    public function test_directory_searches_a_group_by_any_variant_sku_and_filters_by_category(): void
    {
        $this->loginOwner();
        $group = ProductGroup::create(['name' => 'چراغ', 'sku' => '000040', 'category' => 'روشنایی']);
        $group->variants()->create(['name' => 'چراغ · سفید', 'sku' => '00004001', 'price_toman' => 10000, 'category' => 'روشنایی']);
        $group->variants()->create(['name' => 'چراغ · آبی', 'sku' => '00004002', 'price_toman' => 11000, 'category' => 'روشنایی']);
        Product::create(['name' => 'پیچ گوشتی', 'sku' => '00005000', 'price_toman' => 30000, 'category' => 'ابزار']);

        $directory = app(CatalogWorkspaceDirectory::class);
        $this->assertSame(1, $directory->query('۰۰۰۰۴۰۰۲')->count());
        $this->assertSame(1, $directory->query('', 'روشنایی')->count());
        $this->assertSame(2, $directory->statistics()['total']);
        Livewire::test(ProductsPage::class)->set('search', '۰۰۰۰۴۰۰۲')->assertSee('چراغ')->assertDontSee('پیچ گوشتی');
    }

    public function test_list_is_row_numbered_incremental_and_never_contains_a_pagination_widget(): void
    {
        $this->loginOwner();
        Product::create(['name' => 'کالای خیلی قدیمی', 'sku' => '00006000', 'price_toman' => 1000]);
        for ($i = 1; $i <= 30; $i++) {
            Product::create(['name' => 'محصول '.$i, 'sku' => str_pad((string) (6100 + $i), 8, '0', STR_PAD_LEFT), 'price_toman' => 1000]);
        }

        $page = Livewire::test(ProductsPage::class)
            ->assertSee('محصول 30')->assertDontSee('کالای خیلی قدیمی')
            ->assertSee('بارگیری بیشتر');
        ob_start();
        try {
            $page->call('loadMore')->assertDispatched('catalog-chunk', more: false, count: 31)->assertDontSee('pagination');
            $chunk = ob_get_contents();
        } finally {
            ob_end_clean();
        }
        $query = app(CatalogProductQuery::class)->rows(['sort' => 'newest']);
        $first = $query->cursorPaginate(25);
        $second = app(CatalogProductQuery::class)->rows(['sort' => 'newest'])->cursorPaginate(25, ['*'], 'cursor', $first->nextCursor());
        $this->assertSame('کالای خیلی قدیمی', $second->last()->name);
        $this->assertEmpty($first->pluck('id')->intersect($second->pluck('id'))->all());
    }

    public function test_unchanged_historical_alphanumeric_code_can_be_edited_without_renumbering_sales(): void
    {
        $this->loginOwner();
        $product = Product::create(['name' => 'کالای قدیمی', 'sku' => 'legacy-a', 'price_toman' => 1000]);
        Livewire::test(ProductsPage::class)
            ->call('edit', $product->id)->set('form.price_toman', '2000')->call('save')->assertHasNoErrors();
        $this->assertDatabaseHas('products', ['id' => $product->id, 'sku' => 'legacy-a', 'price_toman' => 2000]);
        Livewire::test(ProductsPage::class)
            ->call('edit', $product->id)->set('form.sku', 'OTHER-1')->call('save')->assertHasNoErrors();
        $this->assertSame('legacy-a', $product->fresh()->sku);
    }

    public function test_readonly_staff_cannot_mutate_or_expand_an_unavailable_module(): void
    {
        $this->loginOwner();
        $staff = User::factory()->create();
        $staff->givePermissionTo(['panel.access', 'catalog.view']);
        Livewire::actingAs($staff)->test(ProductsPage::class)->call('generateCode')->assertForbidden();
        $page = Livewire::test(ProductsPage::class);
        config(['vira.modules.Catalog.enabled' => false]);
        $page->call('loadMore')->assertNotFound();
    }
}

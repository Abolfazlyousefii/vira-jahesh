<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Catalog\Actions\CatalogProductQuery;
use Modules\Catalog\Actions\InvoiceProductDirectory;
use Modules\Catalog\Livewire\CatalogSettingsPage;
use Modules\Catalog\Livewire\ProductsPage;
use Modules\Catalog\Models\CatalogDefinition;
use Modules\Catalog\Models\Product;
use Tests\TestCase;

class CatalogDefinitionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::factory()->create()->assignRole('owner'));
    }

    private function entry(string $kind, string $name, array $extra = []): CatalogDefinition
    {
        Livewire::test(CatalogSettingsPage::class)->call('section', $kind)->call('begin')
            ->set('entry', array_merge(['name' => $name], $extra))->call('save')->assertHasNoErrors();

        return CatalogDefinition::where('name', $name)->firstOrFail();
    }

    public function test_picker_offers_list_features_and_preserves_a_sparse_selection_and_its_prices(): void
    {
        $size = $this->entry('attribute', 'حجم بسته', ['type' => 'list', 'values' => 'کوچک، بزرگ']);
        $pack = $this->entry('attribute', 'نوع بسته', ['type' => 'list', 'values' => 'کارتن، پاکت']);
        $editor = Livewire::test(ProductsPage::class)->call('create')->call('chooseKind', 'variants')
            ->assertSee('کالا چه تفاوت‌هایی دارد؟')->assertSee('حجم بسته')
            ->call('useAttribute', $size->id, 'axis')->call('useAttribute', $pack->id, 'axis')
            ->call('prepareMatrix')->assertSee('انتخاب تکی')->assertSee('انتخاب گروهی')
            ->assertViewHas('matrix', fn ($m) => $m['selected'] === [])
            ->call('applyMatrix', [[0, 0], [1, 1]])->set('variants.0.price_toman', '45000')
            ->call('prepareMatrix')->assertViewHas('matrix', fn ($m) => $m['selected'] === [[0, 0], [1, 1]])
            ->call('applyMatrix', [[1, 1], [0, 0], [1, 0]])->assertHasNoErrors()
            ->assertCount('variants', 3)->assertSet('variants.0.price_toman', '45000');
        $this->assertDatabaseCount('products', 0);
        $this->actingAs(User::factory()->create()->assignRole('operator')->givePermissionTo('catalog.view'));
        $editor->call('prepareMatrix')->assertForbidden();
    }

    public function test_custom_template_selective_matrix_and_shared_stock_lookup(): void
    {
        $root = $this->entry('category', 'روشنایی');
        $cat = $this->entry('category', 'چراغ', ['parent_id' => $root->id]);
        $a = $this->entry('attribute', 'توان', ['values' => 'صفر، کم، زیاد', 'type' => 'list']);
        $b = $this->entry('attribute', 'پایه', ['values' => 'E14، E27', 'type' => 'list']);
        $c = $this->entry('attribute', 'ولتاژ', ['values' => '۱۲، ۲۴', 'type' => 'list']);
        $d = $this->entry('attribute', 'جنس', ['type' => 'text']);
        $t = $this->entry('template', 'چراغ‌های دیواری', ['parent_id' => $cat->id, 'axes' => [$a->id, $b->id, $c->id], 'specs' => [$d->id]]);
        Livewire::test(ProductsPage::class)->call('create')->set('form.name', 'چراغ مات')->set('form.price_toman', '600')
            ->set('form.category', $cat->name)->assertSet('kind', 'variants')->assertSet('variantFeatures.0.name', 'توان')
            ->set('form.specs.0.value', 'برنج')->call('prepareMatrix')
            ->call('applyMatrix', [[0, 0, 0], [2, 1, 1], [1, 1, 1]])->assertHasNoErrors()->assertCount('variants', 3)
            ->set('variants.0.aliases', 'ZZ15، ZZ17')->call('save')->assertHasNoErrors();
        $product = Product::firstOrFail();
        $this->assertSame('برنج', $product->specs[0]['value']);
        $this->assertSame(3, Product::count());
        $this->assertSame(3, app(CatalogProductQuery::class)->skus(['category' => 'روشنایی'])->count());
        $this->assertSame($product->id, app(CatalogProductQuery::class)->skus(['search' => 'ZZ15'])->sole()->id);
        $this->assertSame($product->id, app(InvoiceProductDirectory::class)->query('ZZ17', '', '')->sole()->id);
        $this->assertDatabaseCount('stock_movements', 0);
        $this->assertContains($root->name, app(InvoiceProductDirectory::class)->categories());
        $this->assertSame([$a->id, $b->id, $c->id], $t->axes);
        Livewire::test(ProductsPage::class)->call('edit', $product->id)->call('prepareMatrix')
            ->call('applyMatrix', [[0, 0, 0], [0, 0, 1]])->assertCount('variants', 4)->call('save')->assertHasNoErrors();
        $this->assertSame($product->sku, $product->fresh()->sku);
        $this->assertSame(4, Product::count());
    }

    public function test_hierarchy_and_rename_preserve_numbering_and_prevent_cycles(): void
    {
        $r = $this->entry('category', 'پوشاک');
        $c = $this->entry('category', 'تیشرت', ['parent_id' => $r->id]);
        Livewire::test(CatalogSettingsPage::class)->call('begin', $r->id)->set('entry.parent_id', $c->id)->call('save')->assertHasErrors('entry.parent_id');
        Livewire::test(ProductsPage::class)->call('create')->set('form.name', 'اول')->set('form.category', 'تیشرت')->call('save')->assertHasNoErrors();
        Livewire::test(CatalogSettingsPage::class)->call('begin', $c->id)->set('entry.name', 'تی‌شرت')->call('save')->assertHasNoErrors();
        Livewire::test(ProductsPage::class)->call('create')->set('form.name', 'دوم')->set('form.category', 'تی‌شرت')->call('save')->assertHasNoErrors();
        $this->assertSame(['001000001', '001000002'], Product::where('category', 'تی‌شرت')->orderBy('id')->pluck('sku')->all());
    }

    public function test_installation_gate_beats_owner_switch_and_deactivation_keeps_data(): void
    {
        $this->entry('category', 'پوشاک');
        $this->get('/panel/settings/catalog')->assertOk()->assertSee('اطلاعات پایه کالا');
        Livewire::test(CatalogSettingsPage::class)->call('toggleFeature', 'matrix');
        Livewire::test(ProductsPage::class)->call('create')->call('chooseKind', 'variants')->call('prepareMatrix')->assertNotFound();
        config(['vira.catalog_features.matrix' => false]);
        Livewire::test(CatalogSettingsPage::class)->call('toggleFeature', 'matrix')->assertForbidden();
        $this->actingAs(User::factory()->create()->assignRole('operator')->givePermissionTo(['catalog.view', 'catalog.manage']));
        $this->get('/panel/settings/catalog')->assertForbidden();
        $this->get('/panel/catalog')->assertDontSee('href="'.url('/panel/settings/catalog').'"', false);
        config(['vira.modules.Catalog.enabled' => false]);
        $this->get('/panel/settings/catalog')->assertNotFound();
        $this->assertSame(1, CatalogDefinition::count());
    }

    public function test_local_features_zero_values_and_illegal_selections(): void
    {
        $p = Livewire::test(ProductsPage::class)->call('create')->set('form.name', 'نمونه')->call('chooseKind', 'variants')
            ->set('variantFeatures', [['name' => 'درجه', 'values' => '0، 1']])->call('prepareMatrix')
            ->call('applyMatrix', [[3]])->assertHasErrors('variantFeatures')->assertCount('variants', 0);
        $p->call('applyMatrix', [[0], [1]])->assertHasNoErrors()->call('save')->assertHasNoErrors();
        $this->assertSame('0', Product::first()->options['درجه']);
        $this->assertSame(0, CatalogDefinition::where('kind', 'attribute')->count());
    }

    public function test_one_thousand_real_variants_keep_numeric_codes_across_pages(): void
    {
        $p = Livewire::test(ProductsPage::class)->call('create')->set('form.name', 'نمونه')->call('chooseKind', 'variants')
            ->set('variantFeatures', [['name' => 'شماره', 'values' => implode('، ', range(1, 1000))]])->call('generateVariants')
            ->assertHasNoErrors()->assertCount('variants', 1000)->set('variantPage', 40)->set('variants.999.price_toman', '۷۸۰')->call('save')->assertHasNoErrors();
        $this->assertSame(1000, Product::count());
        $this->assertSame('00100000199', Product::orderBy('id')->skip(98)->firstOrFail()->sku);
        $this->assertSame('001000001100', Product::orderBy('id')->skip(99)->firstOrFail()->sku);
        $this->assertSame(780, Product::where('sku', '0010000011000')->sole()->price_toman);
        $this->assertSame(1000, Product::distinct()->count('barcode'));
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_disabled_controls_do_not_drop_metadata_or_allow_a_forged_change(): void
    {
        $c = $this->entry('category', 'کابل');
        Livewire::test(ProductsPage::class)->call('create')->set('form.name', 'داده')->set('form.category', $c->name)
            ->set('form.aliases', 'LINK12')->set('form.specs', [['name' => 'طول', 'type' => 'number', 'value' => '۵']])->call('save')->assertHasNoErrors();
        $p = Product::sole();
        Livewire::test(CatalogSettingsPage::class)->call('begin', $c->id)->set('entry.is_active', false)->call('save')->assertHasNoErrors();
        Livewire::test(ProductsPage::class)->call('create')->set('form.name', 'نو')->set('form.category', $c->name)->call('save')->assertHasErrors('form.category');
        config(['vira.catalog_features.library' => false, 'vira.catalog_features.compatibility' => false]);
        Livewire::test(ProductsPage::class)->call('edit', $p->id)->set('form.aliases', 'forged')->set('form.specs', [])->call('save')->assertHasNoErrors();
        $this->assertSame('LINK12', $p->refresh()->aliases);
        $this->assertSame('۵', $p->specs[0]['value']);
        $this->assertSame(0, app(CatalogProductQuery::class)->skus(['search' => 'LINK12'])->count());
        config(['vira.catalog_features.matrix' => false]);
        $this->get('/panel/settings/catalog')->assertNotFound();
        $this->get('/panel/catalog')->assertDontSee('href="'.url('/panel/settings/catalog').'"', false);
    }

    public function test_templates_reject_conflicts_and_preserve_local_choices(): void
    {
        $a = $this->entry('attribute', 'طول', ['type' => 'list', 'values' => '۱۲، ۲۰']);
        $b = $this->entry('attribute', 'آب‌بندی', ['type' => 'boolean']);
        $edit = Livewire::test(CatalogSettingsPage::class)->call('section', 'template')->call('begin')
            ->set('entry.name', 'متعلقات')->set('entry.axes', [$b->id])->call('save')->assertHasErrors('entry.axes');
        $edit->set('entry.axes', [$a->id])->set('entry.specs', [$a->id])->call('save')->assertHasErrors('entry.axes');
        $edit->set('entry.specs', [$b->id])->call('save')->assertHasNoErrors();
        $template = CatalogDefinition::where('kind', 'template')->sole();
        $form = Livewire::test(ProductsPage::class)->call('create')->call('applyTemplate', $template->id)
            ->set('form.name', 'کالا')->set('form.specs.0.value', 'بله')->set('variantFeatures.0.values', '۱۲، ۲۰، ۳۰')->call('prepareMatrix')
            ->call('applyMatrix', [[0], [2]])->call('save')->assertHasNoErrors();
        $this->assertSame(['۱۲', '۲۰'], $a->fresh()->values);
        $product = Product::firstOrFail();
        $copy = Livewire::test(ProductsPage::class)->call('create')->call('applyTemplate', $template->id)->call('prepareMatrix');
        $copy->call('copyCoordinates', $product->group_id)->assertReturned([[0]]);
        config(['vira.catalog_features.templates' => false]);
        Livewire::test(ProductsPage::class)->call('create')->call('applyTemplate', $template->id)->assertNotFound();
        $this->actingAs(User::factory()->create()->assignRole('operator')->givePermissionTo(['settings.manage', 'catalog.view', 'catalog.manage']));
        Livewire::test(CatalogSettingsPage::class)->call('toggleFeature', 'library')->assertForbidden();
    }

    public function test_matrix_additions_are_local_unless_explicitly_saved_by_a_settings_manager(): void
    {
        $a = $this->entry('attribute', 'قطر', ['type' => 'list', 'values' => '۱۰، ۱۲']);
        $form = Livewire::test(ProductsPage::class)->call('create')->call('chooseKind', 'variants')
            ->call('useAttribute', $a->id, 'axis')->call('prepareMatrix')
            ->call('appendMatrixValue', 0, '۱۴', false)->assertSet('matrixAxes.0.values.2', '۱۴')
            ->call('appendMatrixValue', 0, '۱۶', true)->assertSet('matrixAxes.0.values.3', '۱۶');
        $this->assertSame(['۱۰', '۱۲', '۱۶'], $a->fresh()->values);
        $form->call('applyMatrix', [[0], [2], [3]])->assertHasNoErrors()->assertCount('variants', 3);
        $this->actingAs(User::factory()->create()->assignRole('operator')->givePermissionTo(['catalog.view', 'catalog.manage']));
        Livewire::test(ProductsPage::class)->call('create')->call('chooseKind', 'variants')
            ->call('useAttribute', $a->id, 'axis')->call('prepareMatrix')->call('appendMatrixValue', 0, '۱۸', true)->assertForbidden();
        $this->assertSame(['۱۰', '۱۲', '۱۶'], $a->fresh()->values);
    }
}

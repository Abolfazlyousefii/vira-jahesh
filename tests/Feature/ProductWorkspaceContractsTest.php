<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Catalog\Actions\CatalogOutput;
use Modules\Catalog\Actions\CatalogProductQuery;
use Modules\Catalog\Actions\CatalogSkuAllocator;
use Modules\Catalog\Actions\ChangeProductStatus;
use Modules\Catalog\Actions\ProductDirectory;
use Modules\Catalog\Livewire\ProductOperationPage;
use Modules\Catalog\Livewire\ProductsPage;
use Modules\Catalog\Models\Product;
use Modules\Catalog\Models\ProductGroup;
use Modules\Catalog\Rules\Gtin;
use Modules\Inventory\Actions\ProductStockOperation;
use Modules\Inventory\Actions\StockLedger;
use Modules\Inventory\Models\StockBalance;
use Modules\Inventory\Models\Warehouse;
use Modules\Sales\Actions\RecordSale;
use Tests\TestCase;

class ProductWorkspaceContractsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $owner = User::factory()->create();
        $owner->assignRole('owner');
        $this->actingAs($owner);
    }

    public function test_combined_filters_match_the_same_variant_and_summary_uses_only_matches(): void
    {
        $group = ProductGroup::create(['name' => 'پیراهن', 'sku' => '001000001']);
        $blue = $group->variants()->create(['name' => 'پیراهن آبی', 'sku' => '00100000101', 'price_toman' => 1000]);
        $black = $group->variants()->create(['name' => 'پیراهن مشکی', 'sku' => '00100000102', 'price_toman' => 100]);
        $action = app(CatalogProductQuery::class);
        $this->assertSame(0, $action->rows(['search' => 'آبی', 'max' => '200'])->count());
        $rows = $action->rows(['search' => 'مشکی', 'max' => '200'])->get();
        $summary = $action->summary(['search' => 'مشکی', 'max' => '200'], $rows->all());
        $this->assertCount(1, $rows);
        $this->assertSame(1, (int) $summary['g'.$group->id]->matching);
        $this->assertSame(100, (int) $summary['g'.$group->id]->low);
        $this->assertSame([$black->id], app(CatalogOutput::class)->query(['search' => 'مشکی', 'max' => '200'])->pluck('id')->all());
    }

    public function test_query_normalization_identifier_priority_and_two_character_threshold(): void
    {
        Product::create(['name' => 'کالا يک', 'sku' => '00990001', 'price_toman' => 10]);
        Product::create(['name' => 'کالا 00990001 دیگر', 'sku' => 'OTHER', 'price_toman' => 20]);
        $action = app(CatalogProductQuery::class);
        $this->assertSame('00990001', $action->rows(['search' => '۰۰۹۹۰۰۰۱'])->first()->sku);
        $this->assertSame(1, $action->rows(['search' => 'كالا یک'])->count());
        $this->assertSame(2, $action->rows(['search' => 'ک'])->count());
    }

    public function test_export_is_not_limited_to_first_chunk_and_variant_selection_is_exact(): void
    {
        for ($i = 0; $i < 32; $i++) {
            Product::create(['name' => 'قلم '.$i, 'sku' => 'SKU'.$i, 'price_toman' => 100]);
        }
        $action = app(CatalogOutput::class);
        $this->assertSame(32, $action->query([])->count());
        $selected = Product::firstOrFail();
        $this->assertSame([$selected->id], $action->query(['mode' => 'variants'], [$selected->id])->pluck('id')->all());
        $this->assertSame(31, $action->query([], [], true, [$selected->id])->count());
        $response = $action->csv([]);
        ob_start();
        $response->sendContent();
        $csv = ob_get_clean();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('SKU31', $csv);
    }

    public function test_stale_product_edit_is_rejected_without_overwriting_other_user(): void
    {
        $p = Product::create(['name' => 'اصلی', 'sku' => 'OLD', 'price_toman' => 100]);
        $one = Livewire::test(ProductsPage::class)->call('edit', $p->id);
        $two = Livewire::test(ProductsPage::class)->call('edit', $p->id);
        $one->set('form.name', 'کاربر اول')->call('save')->assertHasNoErrors();
        $two->set('form.name', 'کاربر دوم')->call('save')->assertHasErrors('form.name');
        $this->assertSame('کاربر اول', $p->fresh()->name);
    }

    public function test_blank_price_draft_and_copy_do_not_fabricate_price_stock_or_external_ids(): void
    {
        Livewire::test(ProductsPage::class)->call('create')->set('form.name', 'پیش‌نویس')->call('saveDraft')->assertHasNoErrors();
        $draft = Product::firstOrFail();
        $this->assertNull($draft->price_toman);
        $this->assertSame('draft', $draft->lifecycle);
        $p = Product::create(['name' => 'محصول', 'sku' => 'EXTERNAL', 'barcode' => '123456', 'mpn' => 'PART', 'gtin' => '00012345600012', 'price_toman' => 100]);
        Livewire::test(ProductsPage::class)->call('duplicate', $p->id)->assertSet('form.gtin', '')->assertSet('form.mpn', '')->call('saveDraft')->assertHasNoErrors();
        $copy = Product::latest('id')->first();
        $this->assertNotSame($copy->sku, $p->sku);
        $this->assertNotSame($copy->barcode, $p->barcode);
        $this->assertNull($copy->gtin);
        $this->assertDatabaseCount('stock_balances', 0);
    }

    public function test_gtin_preserves_leading_zero_and_invalid_checksums_are_rejected(): void
    {
        $this->assertFalse(Validator::make(['gtin' => '00012345600012'], ['gtin' => new Gtin])->fails());
        $this->assertTrue(Validator::make(['gtin' => '00012345600013'], ['gtin' => new Gtin])->fails());
        $this->assertNotNull(app(CatalogOutput::class)->barcode('2000000000015'));
        $this->assertNull(app(CatalogOutput::class)->barcode('2000000000016'));
    }

    public function test_variant_gtin_validation_and_status_audit_are_enforced_on_save(): void
    {
        $page = Livewire::test(ProductsPage::class)->call('create')->call('chooseKind', 'variants')->set('form.name', 'کالا')->set('variantFeatures', [['name' => 'مدل', 'values' => 'الف،ب']])->call('generateVariants');
        $page->set('variants.0.gtin', '00012345600013')->call('save')->assertHasErrors('variants.0.gtin');
        $this->assertDatabaseCount('products', 0);
        $page->set('variants.0.gtin', '00012345600012')->set('variants.1.gtin', '00012345600012')->call('save')->assertHasErrors();
        $page->set('variants.1.gtin', '')->call('save')->assertHasNoErrors();
        $p = Product::firstOrFail();
        Livewire::test(ProductsPage::class)->call('edit', $p->id)->set('variants.0.is_active', false)->call('save')->assertHasErrors('form.status_reason')->set('form.status_reason', 'توقف فروش این مدل')->call('save')->assertHasNoErrors();
        $this->assertDatabaseHas('catalog_operations', ['kind' => 'sale', 'reason' => 'توقف فروش این مدل']);
    }

    public function test_invalid_price_range_and_warehouse_are_rejected(): void
    {
        foreach ([['min' => '100', 'max' => '10'], ['warehouse' => 'invalid']] as $filters) {
            try {
                app(CatalogProductQuery::class)->skus($filters);
                $this->fail('Invalid filters accepted');
            } catch (ValidationException) {
            }
        }
        $this->addToAssertionCount(2);
    }

    public function test_block_and_stop_are_checked_at_final_sale_and_pos_and_leave_no_invoice(): void
    {
        $p = Product::create(['name' => 'قلم', 'sku' => 'SALE', 'price_toman' => 100]);
        $w = Warehouse::create(['name' => 'انبار']);
        StockBalance::create(['product_id' => $p->id, 'warehouse_id' => $w->id, 'quantity' => 5]);
        app(ProductStockOperation::class)->handle((string) Str::uuid(), 'block', $w->id, null, [['product_id' => $p->id, 'quantity' => 4]], 'آسیب');
        foreach (['direct', 'pos'] as $channel) {
            try {
                app(RecordSale::class)->handle((string) Str::uuid(), $w->id, null, [['product_id' => $p->id, 'quantity' => 2]], $channel);
                $this->fail('Blocked sale accepted');
            } catch (ValidationException) {
            }
        }
        app(ChangeProductStatus::class)->handle((string) Str::uuid(), $p->id, 'sale', false, [], 'توقف');
        foreach (['direct', 'pos'] as $channel) {
            try {
                app(RecordSale::class)->handle((string) Str::uuid(), $w->id, null, [['product_id' => $p->id, 'quantity' => 1]], $channel);
                $this->fail('Stopped sale accepted');
            } catch (ValidationException) {
            }
        }
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('sale_items', 0);
        $this->assertDatabaseHas('stock_balances', ['quantity' => 5, 'blocked' => 4]);
    }

    public function test_output_authorization_formula_protection_and_label_context(): void
    {
        $p = Product::create(['name' => '=1+1', 'sku' => 'LABEL', 'price_toman' => 0]);
        $response = app(CatalogOutput::class)->csv([]);
        ob_start();
        $response->sendContent();
        $csv = ob_get_clean();
        $this->assertStringContainsString("'=1+1", $csv);
        $this->get(route('panel.catalog.output', ['output' => 'labels', 'filters' => ['search' => 'LABEL'], 'selected' => [$p->id], 'copies' => 2, 'format' => '50x30']))->assertOk()->assertSee('filters[search]', false)->assertSee('50mm', false);
        $viewer = User::factory()->create();
        $viewer->givePermissionTo(['panel.access', 'catalog.view']);
        $this->actingAs($viewer)->get(route('panel.catalog.output'))->assertForbidden();
    }

    public function test_product_operations_enforce_module_and_mutation_permissions(): void
    {
        $p = Product::create(['name' => 'قلم', 'sku' => 'OPS', 'price_toman' => 100]);
        $w = Warehouse::create(['name' => 'انبار']);
        foreach (['ledger', 'count', 'transfer', 'block', 'sale', 'archive'] as $operation) {
            $this->get(route('panel.catalog.operation', [$p->id, $operation]))->assertOk();
        }
        $viewer = User::factory()->create();
        $viewer->givePermissionTo(['panel.access', 'catalog.view', 'inventory.view']);
        $this->actingAs($viewer);
        $this->get(route('panel.catalog.operation', [$p->id, 'ledger']))->assertOk();
        foreach (['count', 'transfer', 'block', 'sale', 'archive'] as $operation) {
            $this->get(route('panel.catalog.operation', [$p->id, $operation]))->assertForbidden();
        }
        config(['vira.modules.Inventory.enabled' => false]);
        $this->get(route('panel.catalog.operation', [$p->id, 'ledger']))->assertNotFound();
        $this->get('/panel/catalog')->assertOk()->assertDontSee('انتخاب انبار');
    }

    public function test_variant_status_bumps_family_version_and_empty_selection_cannot_toggle_parent(): void
    {
        $g = ProductGroup::create(['name' => 'خانواده', 'sku' => '001000001']);
        $p = $g->variants()->create(['name' => 'مدل', 'sku' => '00100000101', 'price_toman' => 100, 'options' => ['مدل' => 'الف'], 'color' => '', 'size' => '']);
        $editor = Livewire::test(ProductsPage::class)->call('edit', $p->id);
        Livewire::test(ProductOperationPage::class, ['product' => $p->id, 'operation' => 'sale'])->set('scope', 'variants')->set('reason', 'توقف')->call('post')->assertHasErrors('selected');
        $this->assertTrue($g->fresh()->sale_enabled);
        app(ChangeProductStatus::class)->handle((string) Str::uuid(), $p->id, 'sale', false, [$p->id], 'توقف یک تنوع');
        $editor->set('form.name', 'ویرایش قدیمی')->call('save')->assertHasErrors('form.name');
        $this->assertFalse($p->fresh()->is_active);
    }

    public function test_suffix_capacity_stops_at_99_and_does_not_consume_sequence_on_failure(): void
    {
        DB::transaction(function (): void {
            $this->assertSame('001000001', app(CatalogSkuAllocator::class)->next('دسته', 99));
        });
        $this->expectException(ValidationException::class);
        DB::transaction(fn () => app(CatalogSkuAllocator::class)->next('دسته', 100));
    }

    public function test_transfer_second_line_failure_rolls_back_first_line_and_all_documents(): void
    {
        $from = Warehouse::create(['name' => 'مبدا']);
        $to = Warehouse::create(['name' => 'مقصد']);
        $p = Product::create(['name' => 'اول', 'sku' => 'A', 'price_toman' => 1]);
        $p2 = Product::create(['name' => 'دوم', 'sku' => 'B', 'price_toman' => 1]);
        StockBalance::create(['product_id' => $p->id, 'warehouse_id' => $from->id, 'quantity' => 5]);
        try {
            app(ProductStockOperation::class)->handle((string) Str::uuid(), 'transfer', $from->id, $to->id, [['product_id' => $p->id, 'quantity' => 2], ['product_id' => $p2->id, 'quantity' => 2]], 'انتقال');
            $this->fail('Must reject');
        } catch (ValidationException) {
        }
        $this->assertSame(5, (int) StockBalance::where('product_id', $p->id)->sum('quantity'));
        $this->assertDatabaseCount('stock_documents', 0);
        $this->assertDatabaseCount('product_stock_operations', 0);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_blocked_units_cannot_be_consumed_and_group_enable_keeps_variant_stop(): void
    {
        $g = ProductGroup::create(['name' => 'خانواده', 'sku' => '001000001']);
        $p = $g->variants()->create(['name' => 'تنوع', 'sku' => '00100000101', 'price_toman' => 1, 'is_active' => false]);
        $action = app(ChangeProductStatus::class);
        $action->handle((string) Str::uuid(), $p->id, 'sale', false, [], 'توقف');
        $action->handle((string) Str::uuid(), $p->id, 'sale', true, [], 'فعال‌سازی');
        $this->assertFalse($p->fresh()->is_active);
        try {
            app(ProductDirectory::class)->forSale($p->id);
            $this->fail('Stopped variant');
        } catch (ValidationException) {
        }
        $w = Warehouse::create(['name' => 'انبار']);
        StockBalance::create(['product_id' => $p->id, 'warehouse_id' => $w->id, 'quantity' => 5]);
        app(ProductStockOperation::class)->handle((string) Str::uuid(), 'block', $w->id, null, [['product_id' => $p->id, 'quantity' => 4]], 'آسیب');
        try {
            app(StockLedger::class)->adjust($w->id, $p->id, -2, 'خروج');
            $this->fail('Blocked units');
        } catch (ValidationException) {
        }
        $this->assertDatabaseHas('stock_balances', ['product_id' => $p->id, 'quantity' => 5, 'blocked' => 4]);
    }
}

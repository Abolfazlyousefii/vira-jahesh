<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Catalog\Models\Product;
use Modules\Catalog\Models\ProductGroup;
use Modules\Inventory\Actions\RunStocktake;
use Modules\Inventory\Actions\StockLedger;
use Modules\Inventory\Livewire\StocktakePage;
use Modules\Inventory\Models\StockBalance;
use Modules\Inventory\Models\Warehouse;
use Modules\Sales\Actions\RecordSale;
use Tests\TestCase;

class WarehouseStocktakeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_count_and_independent_recount_post_one_linked_adjustment(): void
    {
        [$warehouse, $product, $owner, $counter, $recount] = $this->fixture();
        $this->actingAs($owner);
        $stocktake = app(RunStocktake::class);
        $token = (string) Str::uuid();
        $start = ['warehouse' => $warehouse->id, 'scope' => 'warehouse', 'counter' => $counter->id, 'title' => 'شمارش پایان ماه', 'ready' => true];
        $session = $stocktake->start($token, $start);
        $this->assertSame($session->id, $stocktake->start($token, $start)->id);
        $line = $session->lines()->sole();
        $this->assertSame(120, $line->expected);
        $this->rejected(fn () => app(StockLedger::class)->adjust($warehouse->id, $product->id, 1, 'رسید هم‌زمان'));

        $this->actingAs($counter);
        $this->rejected(fn () => $stocktake->submit($session->id));
        $stocktake->scan($session->id, '۰۲۰۱۲۳۴۵۶۷۸۹۰');
        $stocktake->saveCount($session->id, $line->id, 118, 1);
        $this->rejected(fn () => $stocktake->saveCount($session->id, $line->id, 113, 1));
        $stocktake->submit($session->id);
        $this->get(route('panel.inventory.stocktakes.print', $session))->assertOk()->assertDontSee('120')->assertDontSee('118');
        $this->get(route('panel.inventory.stocktakes.print', [$session, 'result' => 1]))->assertForbidden();

        $this->actingAs($owner);
        $this->rejected(fn () => $stocktake->close($session->id));
        $this->rejected(fn () => $stocktake->requestRecount($session->id, $counter->id));
        $stocktake->requestRecount($session->id, $recount->id);
        $this->actingAs($recount);
        $stocktake->saveCount($session->id, $line->id, 118, 2);
        $stocktake->submit($session->id);

        $this->actingAs($owner);
        $stocktake->resolve($session->id, $line->id, 118, 'کسری پس از دو شمارش تأیید شد');
        $closed = $stocktake->close($session->id);
        $this->assertSame($closed->shortage_operation_id, $stocktake->close($session->id)->shortage_operation_id);
        $this->assertNull($closed->surplus_operation_id);
        $this->assertDatabaseHas('stock_balances', ['product_id' => $product->id, 'quantity' => 118]);
        $this->assertSame(1, DB::table('stock_movements')->where('reference', 'product-operation:'.$closed->shortage_operation_id)->count());
        $this->get(route('panel.inventory.documents.show', ['stock-count', $closed->shortage_operation_id]))->assertOk()->assertSee($session->number);
        app(StockLedger::class)->adjust($warehouse->id, $product->id, 1, 'رسید پس از بستن');
    }

    public function test_scoped_freeze_controls_sales_preserves_other_stock_and_survives_disabling(): void
    {
        [$warehouse, $product, $owner, $counter] = $this->fixture();
        $this->actingAs($owner);
        $other = Product::create(['name' => 'کالای دیگر', 'sku' => 'T-02', 'price_toman' => 1000]);
        $sale = app(RecordSale::class)->handle((string) Str::uuid(), $warehouse->id, null, [['product_id' => $product->id, 'quantity' => 1]], 'direct');
        $stocktake = app(RunStocktake::class);
        $scope = ['warehouse' => $warehouse->id, 'scope' => 'sku', 'selector' => $product->sku, 'counter' => $counter->id, 'title' => 'شمارش یک کالا', 'ready' => true];
        $this->rejected(fn () => $stocktake->start((string) Str::uuid(), $scope));
        $sale->fulfillmentOrder()->update(['status' => 'shipped']);
        $session = $stocktake->start((string) Str::uuid(), $scope);
        $this->rejected(fn () => app(RecordSale::class)->handle((string) Str::uuid(), $warehouse->id, null, [['product_id' => $product->id, 'quantity' => 1]], 'direct'));
        app(StockLedger::class)->adjust($warehouse->id, $other->id, 2, 'ورود کالای خارج از محدوده');
        config(['vira.stocktake.enabled' => false]);
        $this->get(route('panel.inventory.stocktakes'))->assertNotFound();
        $this->rejected(fn () => app(StockLedger::class)->adjust($warehouse->id, $product->id, 1, 'ورود حین توقف'));
        config(['vira.stocktake.enabled' => true]);
        $stocktake->cancel($session->id, 'لغو و ادامه عملیات انبار');
        app(StockLedger::class)->adjust($warehouse->id, $product->id, 1, 'ورود پس از لغو');
    }

    public function test_unassigned_user_cannot_read_or_count_and_counter_payload_is_blind(): void
    {
        [$warehouse, , $owner, $counter, $other] = $this->fixture();
        $this->actingAs($owner);
        $session = app(RunStocktake::class)->start((string) Str::uuid(), ['warehouse' => $warehouse->id, 'scope' => 'warehouse', 'counter' => $counter->id, 'title' => 'شمارش مرکزی', 'ready' => true]);
        $this->actingAs($other)->get(route('panel.inventory.stocktakes.show', $session))->assertNotFound();
        $this->actingAs($counter)->get(route('panel.inventory.stocktakes.show', $session))->assertOk()->assertSee('شمارش مرکزی')->assertDontSee('مقدار مبنا');
        Livewire::test(StocktakePage::class, ['stocktake' => $session->id])->call('record', $session->lines()->sole()->id, '۰', 0)->assertHasNoErrors();
        $this->assertDatabaseHas('stocktake_lines', ['stocktake_session_id' => $session->id, 'first_count' => 0]);
        $this->get(route('panel.inventory.stocktakes.show', $session))->assertOk()->assertDontSee('مقدار مبنا');
        Livewire::test(StocktakePage::class, ['stocktake' => $session->id])->call('showAudit', $session->lines()->sole()->id)->assertForbidden();
        config(['vira.modules.Inventory.enabled' => false]);
        $this->get(route('panel.inventory.stocktakes.print', $session))->assertNotFound();
    }

    public function test_large_session_posts_both_directions_atomically_and_keeps_exceptions_out_of_stock(): void
    {
        [$warehouse, $product, $owner, $counter, $second] = $this->fixture();
        $this->actingAs($owner);
        for ($i = 1; $i <= 104; $i++) {
            $item = Product::create(['name' => 'کالا '.$i, 'sku' => 'B-'.$i, 'price_toman' => 1000]);
            StockBalance::create(['warehouse_id' => $warehouse->id, 'product_id' => $item->id, 'quantity' => 5]);
        }
        $action = app(RunStocktake::class);
        $input = ['warehouse' => $warehouse->id, 'scope' => 'warehouse', 'counter' => $counter->id, 'title' => 'انبارگردانی گسترده', 'ready' => true];
        $session = $action->start((string) Str::uuid(), $input);
        $this->rejected(fn () => $action->start((string) Str::uuid(), $input));
        $lines = $session->lines()->get();
        $this->assertCount(105, $lines);
        $this->actingAs($counter);
        foreach ($lines as $line) {
            $action->saveCount($session->id, $line->id, $line->expected + ($line->product_id === $product->id ? -1 : 1), 0);
        }
        $action->reportException($session->id, 'UNRECOGNIZED', 'کالای بدون برچسب');
        $action->submit($session->id);
        $this->actingAs($owner);
        $action->requestRecount($session->id, $second->id);
        $this->actingAs($second);
        foreach ($session->lines()->get() as $line) {
            $action->saveCount($session->id, $line->id, $line->first_count, 1);
        }
        $action->submit($session->id);
        $this->actingAs($owner);
        foreach ($session->lines()->get() as $line) {
            $action->resolve($session->id, $line->id, $line->first_count, 'نتیجهٔ بازشماری بررسی شد');
        }
        $this->rejected(fn () => $action->close($session->id));
        $this->assertDatabaseCount('stock_movements', 0);
        $entry = $session->exceptions()->sole();
        $action->resolveException($session->id, $entry->id, 'برای شناسایی کالا به انبار ارجاع شد.');
        $closed = $action->close($session->id);
        $this->assertNotNull($closed->shortage_operation_id);
        $this->assertNotNull($closed->surplus_operation_id);
        $this->assertDatabaseCount('stock_movements', 105);
        $this->assertDatabaseHas('stock_balances', ['product_id' => $product->id, 'quantity' => 119]);
    }

    public function test_product_family_preview_search_and_start_include_all_variants_without_balance(): void
    {
        [$warehouse, , $owner, $counter] = $this->fixture();
        $family = ProductGroup::create(['name' => 'محافظ گوشی آزمایش', 'sku' => 'G-100', 'category' => 'لوازم موبایل']);
        for ($i = 1; $i <= 85; $i++) {
            Product::create(['group_id' => $family->id, 'name' => 'محافظ مدل '.$i, 'sku' => 'G-100-'.$i, 'price_toman' => 1000, 'unit' => 'عدد']);
        }
        $this->actingAs($owner);
        $form = Livewire::test(StocktakePage::class, ['editor' => true])
            ->set('form.warehouse', (string) $warehouse->id)
            ->call('chooseScope', 'category')
            ->assertSee($family->category)
            ->set('form.selector', $family->category)
            ->assertSee('85 ردیف')
            ->call('chooseScope', 'product')
            ->set('lookup', 'محافظ گوشی')
            ->assertSee($family->name)
            ->call('chooseProduct', 'group', $family->id)
            ->assertSee('85')
            ->assertDontSee('محافظ مدل 85')
            ->set('search', 'G-100-85')
            ->assertSee('محافظ مدل 85')
            ->assertDontSee('مقدار مبنا');
        $form->set('form.counter', (string) $counter->id)->set('form.title', 'انبارگردانی خانواده')->set('form.ready', true)
            ->call('start')->assertHasNoErrors();
        $this->assertDatabaseCount('stocktake_lines', 85);
        $this->assertDatabaseHas('stocktake_sessions', ['scope' => 'group', 'selector' => 'G-100']);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_bulk_zero_is_audited_and_review_can_apply_agreement_or_keep_basis(): void
    {
        [$warehouse, $product, $owner, $counter, $second] = $this->fixture();
        $other = Product::create(['name' => 'اقلام فرعی', 'sku' => 'BULK-02', 'price_toman' => 1000]);
        StockBalance::create(['warehouse_id' => $warehouse->id, 'product_id' => $other->id, 'quantity' => 5]);
        $action = app(RunStocktake::class);
        $this->actingAs($owner);
        $session = $action->start((string) Str::uuid(), ['warehouse' => $warehouse->id, 'scope' => 'warehouse', 'counter' => $counter->id, 'title' => 'عملیات گروهی', 'ready' => true]);
        $line = $session->lines()->where('product_id', $product->id)->sole();
        $otherLine = $session->lines()->where('product_id', $other->id)->sole();
        $this->actingAs($counter);
        $action->saveCount($session->id, $line->id, 3, 0);
        $this->assertSame(1, $action->zeroCounts($session->id, false));
        $this->assertSame(3, $line->fresh()->first_count);
        $this->assertSame(1, $action->zeroCounts($session->id, true));
        $this->assertSame(0, $line->fresh()->first_count);
        $this->assertSame(0, $action->zeroCounts($session->id, true));
        $this->assertDatabaseCount('stock_movements', 0);
        $action->submit($session->id);
        $this->actingAs($owner);
        $action->requestRecount($session->id, $second->id);
        $this->actingAs($second);
        $action->saveCount($session->id, $line->id, 4, $line->fresh()->version);
        $action->zeroCounts($session->id, false);
        $action->submit($session->id);
        $this->actingAs($owner);
        $this->assertSame(1, $action->resolveMatching($session->id, 'نتایج برابر بررسی شد'));
        $this->assertNull($line->fresh()->resolved_count);
        $this->assertSame(0, $otherLine->fresh()->resolved_count);
        $action->resolve($session->id, $line->id, null, 'مدرک ورود و خروج بازبینی شد');
        $this->assertSame(120, $line->fresh()->resolved_count);
        $this->assertDatabaseCount('stock_movements', 0);
        $action->close($session->id);
        $this->assertDatabaseHas('stock_balances', ['product_id' => $product->id, 'quantity' => 120]);
        $this->assertDatabaseHas('stock_balances', ['product_id' => $other->id, 'quantity' => 0]);
        $this->assertDatabaseCount('stock_movements', 1);
        $this->assertSame(3, $session->events()->where('kind', 'bulk_zero')->count());
    }

    private function fixture(): array
    {
        $owner = User::factory()->create()->assignRole('owner');
        $grants = ['panel.access', 'stocktake-count.view', 'stocktake-count.manage'];
        $counter = User::factory()->create()->givePermissionTo($grants);
        $recount = User::factory()->create()->givePermissionTo($grants);
        $warehouse = Warehouse::create(['name' => 'انبار مرکزی آزمایش']);
        $product = Product::create(['name' => 'چراغ آزمون', 'sku' => 'T-01', 'barcode' => '0201234567890', 'price_toman' => 1000, 'is_active' => true, 'unit' => 'عدد']);
        StockBalance::create(['warehouse_id' => $warehouse->id, 'product_id' => $product->id, 'quantity' => 120]);

        return [$warehouse, $product, $owner, $counter, $recount];
    }

    private function rejected(callable $action): void
    {
        try {
            $action();
            $this->fail('The stocktake operation should have been rejected.');
        } catch (ValidationException $exception) {
            $this->assertNotEmpty($exception->errors());
        }
    }
}

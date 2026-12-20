<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Catalog\Models\Product;
use Modules\Core\Models\Employee;
use Modules\Inventory\Actions\ProductStockOperation;
use Modules\Inventory\Actions\RecordStockDocument;
use Modules\Inventory\Actions\SaveSupplier;
use Modules\Inventory\Actions\SaveWarehouseDocument;
use Modules\Inventory\Actions\StockLedger;
use Modules\Inventory\Actions\ValuationSources;
use Modules\Inventory\Models\Warehouse;
use Modules\Sales\Actions\FulfillInvoice;
use Modules\Sales\Actions\ManageProforma;
use Modules\Sales\Actions\RecordReturn;
use Modules\Sales\Actions\RecordSale;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class ValuationSourcesTest extends TestCase
{
    use RefreshDatabase;

    private Warehouse $warehouse;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now('UTC')->setDate(2026, 12, 19)->setTime(20, 29));
        $this->seed();
        $this->actingAs(User::factory()->create()->assignRole('owner'));
        $this->warehouse = Warehouse::firstOrCreate(['name' => 'انبار مرکزی']);
        $this->warehouse->forceFill(['purpose' => 'central'])->save();
        $this->product = Product::create(['sku' => '10100000201', 'name' => 'گارد', 'brand' => 'آرکا', 'unit' => 'عدد', 'category' => 'محافظ', 'options' => ['مدل' => 'A15', 'رنگ' => 'مشکی'], 'price_toman' => 200000, 'is_active' => true]);
        app(StockLedger::class)->adjust($this->warehouse->id, $this->product->id, 100, 'موجودی آغاز');
    }

    public function test_feed_matches_multiline_receipts_once_and_pairs_transfers_without_counting_blocks(): void
    {
        $other = Product::create(['sku' => '10100000202', 'name' => 'گارد دوم', 'is_active' => true]);
        $target = Warehouse::create(['name' => 'شعبه']);
        $supplier = app(SaveSupplier::class)->handle('پخش لوازم');
        $wh = $this->warehouse->id;
        $item = $this->product->id;
        $this->travel(2)->minutes();
        $header = app(SaveWarehouseDocument::class)->handle((string) Str::uuid(), ['kind' => 'purchase', 'warehouse_id' => $wh, 'supplier_id' => $supplier->id, 'reason' => 'خرید', 'lines' => [
            ['product_id' => $item, 'quantity' => 100, 'unit_cost_toman' => 140000],
            ['product_id' => $other->id, 'quantity' => 5, 'unit_cost_toman' => 90000],
        ]], finalize: true);
        $legacy = app(RecordStockDocument::class)->handle((string) Str::uuid(), 'purchase', $wh, $item, 1, 'خرید قبل', null, $supplier->id, 42000);
        $transfer = app(RecordStockDocument::class)->handle((string) Str::uuid(), 'transfer', $wh, $item, 8, 'ارسال شعبه', $target->id);
        app(ProductStockOperation::class)->handle((string) Str::uuid(), 'block', $wh, null, [['product_id' => $item, 'quantity' => 2]], 'مسدود');
        $query = app(ValuationSources::class);
        $this->assertCount(1, $query->get('2026-12-19')['movements']);
        $before = DB::table('stock_balances')->orderBy('id')->get()->toJson();
        $data = $query->get('2026-12-20', true);
        $movements = $data['movements'];
        $this->assertSame(['adjustment', 'buy', 'buy', 'buy', 'transfer', 'transfer'], array_column($movements, 'kind'));
        $this->assertSame([100, 100, 5, 1, -8, 8], array_column($movements, 'delta'));
        $this->assertSame([null, $header->id, $header->id, null, null, null], array_column($movements, 'receipt'));
        $this->assertSame([null, 140000, 90000, 42000, null, null], array_column($movements, 'price'));
        $this->assertSame('2026-12-20', $movements[1]['day']);
        $this->assertSame($header->number, $movements[2]['ref']);
        $this->assertSame('SD-'.str_pad((string) $legacy->id, 6, '0', STR_PAD_LEFT), $movements[3]['ref']);
        $this->assertSame([$transfer->id, $transfer->id], array_column(array_slice($movements, 4), 'transfer'));
        $this->assertSame('آرکا', $data['products'][$item]['brand']);
        $this->assertSame('A15 · مشکی', $data['products'][$item]['variant']);
        $this->assertSame('شعبه', $data['warehouses'][$target->id]);
        $this->assertSame($before, DB::table('stock_balances')->orderBy('id')->get()->toJson());
        $this->assertDatabaseCount('stock_movements', 7);
    }

    public function test_direct_pos_and_partial_return_use_signed_snapshot_amounts_not_current_prices(): void
    {
        $wh = $this->warehouse->id;
        $lines = [['product_id' => $this->product->id, 'quantity' => 3]];
        $direct = app(RecordSale::class)->handle((string) Str::uuid(), $wh, null, $lines, 'direct');
        $pos = app(RecordSale::class)->handle((string) Str::uuid(), $wh, null, $lines, 'pos');
        $this->product->update(['price_toman' => 1, 'name' => 'نام جدید', 'is_active' => false]);
        $returned = app(RecordReturn::class)->handle((string) Str::uuid(), $pos->items()->sole()->id, 1, 'آزمایش', 'cash', true);
        $data = app(ValuationSources::class)->get('2026-12-19');
        $this->assertSame([], $data['waiting']);
        $rows = array_slice($data['movements'], 1);
        $this->assertSame(['sale', 'sale', 'return'], array_column($rows, 'kind'));
        $this->assertSame(['direct', 'pos', 'pos'], array_column($rows, 'channel'));
        $this->assertSame([600000, 600000, -200000], array_column($rows, 'revenue'));
        $this->assertSame([$direct->id, $pos->id, $pos->id], array_column($rows, 'sale'));
        $this->assertSame($pos->invoice_number, $rows[1]['invoice']);
        $this->assertSame($returned->id, $rows[2]['return']);
        $this->assertSame($rows[1]['line'], $rows[2]['line']);
        $this->assertSame('گارد', $rows[2]['name']);
    }

    public function test_approved_unshipped_sale_is_waiting_until_physical_dispatch_even_when_consulting_earlier_date(): void
    {
        $wh = $this->warehouse->id;
        $action = app(ManageProforma::class);
        $pending = $action->save((string) Str::uuid(), null, 0, $wh, null, [['product_id' => $this->product->id, 'quantity' => 2]], 'cash', submit: true);
        $query = app(ValuationSources::class);
        $this->assertSame([], $query->get('2026-12-19')['waiting']);
        $approved = $action->review($pending->id, $pending->version, 'approve', 'تأیید پرداخت', 'R-1', true);
        $waiting = $query->get('2026-12-19')['waiting'];
        $this->assertCount(1, $waiting);
        $this->assertSame(400000, $waiting[0]['revenue']);
        $this->assertSame($approved->sale_id, $waiting[0]['sale']);
        $this->travel(5)->minutes();
        $f = app(FulfillInvoice::class);
        $order = $approved->sale->fulfillmentOrder;
        $order = $f->change($order->id, $order->version, 'start');
        $order = $f->change($order->id, $order->version, 'quantity', ['line' => $order->lines()->sole()->id, 'quantity' => 2]);
        $order = $f->change($order->id, $order->version, 'finish');
        $order = $f->change($order->id, $order->version, 'pack', ['packages' => 1]);
        $order = $f->change($order->id, $order->version, 'ship', ['method' => 'pickup']);
        $this->assertSame($waiting, $query->get('2026-12-19')['waiting']);
        $data = $query->get('2026-12-20');
        $this->assertSame([], $data['waiting']);
        $this->assertCount(2, $data['movements']);
        $row = $data['movements'][1];
        $this->assertSame('sale', $row['kind']);
        $this->assertSame($approved->sale_id, $row['sale']);
        $this->assertSame($waiting[0]['line'], $row['line']);
        $this->assertSame($waiting[0]['invoice'], $row['invoice']);
        $this->assertSame('2026-12-20', $row['day']);
        $this->assertSame('WH-'.str_pad((string) $order->dispatch_document_id, 6, '0', STR_PAD_LEFT), $row['ref']);
        $this->assertFalse($query->hasUnpricedIssues([$approved->sale_id], '2026-12-19', '2026-12-19'));
        $this->assertTrue($query->hasUnpricedIssues([$approved->sale_id], '2026-12-20', '2026-12-20'));
        $this->assertFalse($query->hasUnpricedIssues([$approved->sale_id], '2026-12-20', '2026-12-20', [$row['id']]));
    }

    public function test_closing_can_check_only_a_boolean_for_selected_sales_without_sales_or_stock_detail_access(): void
    {
        $sale = app(RecordSale::class)->handle((string) Str::uuid(), $this->warehouse->id, null, [
            ['product_id' => $this->product->id, 'quantity' => 3],
        ], 'direct');
        $issue = DB::table('stock_movements')->where('reference', 'sale:'.$sale->id)->sole();
        $query = app(ValuationSources::class);
        $closer = User::factory()->create()->givePermissionTo(['panel.access', 'accounting.view', 'accounting-settings.manage', 'accounting-posting.manage']);
        $this->actingAs($closer);
        $this->denied(403);
        $this->assertTrue($query->hasUnpricedIssues([$sale->id], '2026-12-19', '2026-12-19', [], true));
        $this->assertFalse($query->hasUnpricedIssues([$sale->id + 1], '2026-12-19', '2026-12-19'));
        $this->assertFalse($query->hasUnpricedIssues([$sale->id], '2026-12-19', '2026-12-19', [$issue->id]));
        $this->assertFalse($query->hasUnpricedIssues([$sale->id], '2026-12-20', '2026-12-20'));
        config(['vira.modules.Inventory.enabled' => false]);
        try {
            $query->hasUnpricedIssues([], '2026-12-19', '2026-12-19');
            $this->fail('Disabled inventory must not be interpreted as no unpriced issues.');
        } catch (HttpException $e) {
            $this->assertSame(404, $e->getStatusCode());
        }
        config(['vira.modules.Inventory.enabled' => true]);
        $closer->revokePermissionTo('accounting-posting.manage');
        $this->expectException(HttpException::class);
        $query->hasUnpricedIssues([], '2026-12-19', '2026-12-19');
    }

    public function test_rejects_scoped_sales_permissions_and_disabled_modules_even_for_empty_periods(): void
    {
        $owner = auth()->user();
        $seller = User::factory()->create()->givePermissionTo(['panel.access', 'inventory.view', 'sales.view']);
        Employee::create(['user_id' => $seller->id, 'name' => $seller->name, 'position_title' => 'فروشنده', 'is_active' => true]);
        $this->actingAs($seller);
        $this->denied(403);
        $this->actingAs(User::factory()->create()->givePermissionTo(['panel.access', 'inventory.view']));
        $this->denied(403);
        $this->actingAs(User::factory()->create()->givePermissionTo(['panel.access', 'sales.view']));
        $this->denied(403);
        $this->actingAs($owner);
        config(['vira.modules.Sales.enabled' => false]);
        $this->denied(404);
        config(['vira.modules.Sales.enabled' => true, 'vira.modules.Inventory.enabled' => false]);
        $this->denied(404);
    }

    private function denied(int $status): void
    {
        try {
            app(ValuationSources::class)->get('2026-01-01');
            $this->fail('Restricted feed was returned.');
        } catch (HttpException $e) {
            $this->assertSame($status, $e->getStatusCode());
        }
    }
}

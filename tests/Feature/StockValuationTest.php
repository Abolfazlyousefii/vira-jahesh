<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Accounting\Actions\Ledger;
use Modules\Accounting\Actions\PurchaseBook;
use Modules\Accounting\Actions\StockValuation;
use Modules\Accounting\Actions\ValuationMath;
use Modules\Accounting\Actions\ValuationPosting;
use Modules\Catalog\Models\Product;
use Modules\Inventory\Actions\RecordStockDocument;
use Modules\Inventory\Actions\SaveSupplier;
use Modules\Inventory\Actions\SaveWarehouseDocument;
use Modules\Inventory\Actions\StockLedger;
use Modules\Inventory\Models\Warehouse;
use Modules\Sales\Actions\ManageProforma;
use Modules\Sales\Actions\RecordReturn;
use Modules\Sales\Actions\RecordSale;
use Modules\Sales\Livewire\FulfillmentDesk;
use Modules\Sales\Livewire\ProformaDesk;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class StockValuationTest extends TestCase
{
    use RefreshDatabase;

    private int $year;

    private int $wh;

    private int $vendor;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now('Asia/Tehran')->setDate(2026, 12, 20)->setTime(12, 0));
        $this->seed();
        $this->actingAs(User::factory()->create()->assignRole('owner'));
        $this->year = app(Ledger::class)->openYear('سال آزمون', '1405/01/01', '1405/12/29');
        $this->vendor = app(SaveSupplier::class)->handle('پخش لوازم')->id;
        $wh = Warehouse::create(['name' => 'مرکزی']);
        $wh->forceFill(['purpose' => 'central'])->save();
        $this->wh = $wh->id;
        $this->product = Product::create(['sku' => '10100000101', 'name' => 'گارد', 'price_toman' => 200000, 'unit' => 'عدد', 'is_active' => true]);
    }

    private function report(): array
    {
        return app(StockValuation::class)->report($this->year);
    }

    private function receive(array $lines): int
    {
        return app(SaveWarehouseDocument::class)->handle((string) Str::uuid(), [
            'kind' => 'purchase', 'warehouse_id' => $this->wh, 'supplier_id' => $this->vendor,
            'reason' => 'خرید', 'reference' => (string) Str::uuid(), 'lines' => $lines,
        ], finalize: true)->id;
    }

    private function postInvoice(array $links, array $lines, int $freight = 0, int $discount = 0, int $tax = 0): void
    {
        $invoice = ['id' => null, 'version' => 0, 'vendor' => $this->vendor, 'ref' => (string) Str::uuid(), 'date' => '1405/09/29', 'due' => '1405/10/29', 'note' => 'اختلاف قیمت تأیید شد'] + compact('links', 'lines', 'freight', 'discount', 'tax');
        $data = ['invoice' => $invoice, 'year' => $this->year, 'token' => (string) Str::uuid(), 'payments' => []];
        $book = app(PurchaseBook::class);
        $digest = $book->execute(['action' => 'preview'] + $data)['digest'];
        $book->execute(['action' => 'post', 'digest' => $digest] + $data);
    }

    public function test_posted_invoice_net_of_tax_is_allocated_once_across_skus_and_receipts(): void
    {
        $p = $this->product;
        $second = Product::create(['sku' => '10100000102', 'name' => 'رنگ دوم']);
        $first = $this->receive([['product_id' => $p->id, 'quantity' => 2, 'unit_cost_toman' => 1000], ['product_id' => $second->id, 'quantity' => 5, 'unit_cost_toman' => 900]]);
        $rest = $this->receive([['product_id' => $p->id, 'quantity' => 3, 'unit_cost_toman' => 1000]]);
        $before = $this->report();
        $this->assertCount(3, $before['missing']);
        $this->assertFalse($before['missing'][0]['editable']);
        $this->assertNull($before['stock'][0]['value']);
        $this->postInvoice([$first, $rest], [['sku' => $p->sku, 'qty' => 5, 'price' => 1000], ['sku' => $second->sku, 'qty' => 5, 'price' => 1000]], 201, 100, 500);
        $report = $this->report();
        $this->assertSame(10101, $report['book']);
        $this->assertSame(0, $report['gap']);
        $this->assertSame([2020, 5050, 3031], array_column($report['rows'], 'cost'));
        $this->assertSame([1000, 1000, 1000], array_column($report['rows'], 'invoiceUnit'));
        $this->assertSame([20, 50, 31], array_column($report['rows'], 'netAdjustment'));
        $this->assertSame(900, $report['rows'][1]['price']);
        $this->assertSame(10101, array_sum(array_column($report['rows'], 'knownDelta')));
        $this->assertSame([], $report['missing']);
        $this->assertDatabaseCount('stock_movements', 3);
        $this->assertDatabaseCount('accounting_journals', 1);
    }

    public function test_weighted_average_transfers_and_return_use_line_cost_without_assuming_revenue(): void
    {
        $p = $this->product;
        foreach ([100000, 140000] as $price) {
            $link = $this->receive([['product_id' => $p->id, 'quantity' => 100, 'unit_cost_toman' => $price]]);
            $this->postInvoice([$link], [['sku' => $p->sku, 'qty' => 100, 'price' => $price]]);
        }
        $sale = app(RecordSale::class)->handle((string) Str::uuid(), $this->wh, null, [['product_id' => $p->id, 'quantity' => 50]], 'direct');
        $r = $this->report();
        $this->assertSame([150, 18000000, 120000], [$r['stock'][0]['qty'], $r['value'], $r['stock'][0]['avg']]);
        $this->assertSame(6000000, $r['unknown'][0]['carryingCost']);
        $this->assertNull($r['unknown'][0]['profit']);
        $this->assertSame([], $r['pending']);
        $dest = Warehouse::create(['name' => 'شعبه'])->id;
        app(RecordStockDocument::class)->handle((string) Str::uuid(), 'transfer', $this->wh, $p->id, 5, 'انتقال', $dest);
        $r = $this->report();
        $this->assertSame(18000000, $r['value']);
        $this->assertSame(600000, $r['stock'][1]['value']);
        app(RecordReturn::class)->handle((string) Str::uuid(), $sale->items()->sole()->id, 4, 'برگشت', 'cash', true);
        $r = $this->report();
        $this->assertSame(18480000, $r['value']);
        $this->assertSame('return', $r['exceptions'][0]['kind']);
        $this->assertSame(0, $r['confirmed']);
    }

    public function test_unknown_basis_propagates_until_depleted_and_never_uses_selling_price(): void
    {
        $p = $this->product;
        app(StockLedger::class)->adjust($this->wh, $p->id, 2, 'موجودی اول دوره');
        app(RecordSale::class)->handle((string) Str::uuid(), $this->wh, null, [['product_id' => $p->id, 'quantity' => 1]], 'direct');
        $r = $this->report();
        $this->assertTrue($r['missing'][0]['editable']);
        $this->assertNull($r['stock'][0]['value']);
        $this->assertNull($r['unknown'][0]['carryingCost']);
        app(StockLedger::class)->adjust($this->wh, $p->id, -1, 'اصلاح');
        app(RecordStockDocument::class)->handle((string) Str::uuid(), 'purchase', $this->wh, $p->id, 3, 'خرید', null, $this->vendor, 6000);
        $this->assertSame(18000, $this->report()['value']);
    }

    public function test_prior_stock_is_carried_without_replaying_previous_year_sales_or_purchases(): void
    {
        app(RecordStockDocument::class)->handle((string) Str::uuid(), 'purchase', $this->wh, $this->product->id, 3, 'خرید', null, $this->vendor, 6000);
        $year = app(Ledger::class)->openYear('بعدی', '1406/01/01', '1406/12/29');
        $this->travelTo(now()->setDate(2027, 5, 1));
        $r = app(StockValuation::class)->report($year);
        $this->assertSame(18000, $r['openingValue']);
        $this->assertSame(3, $r['stock'][0]['openingQty']);
        $this->assertSame([], $r['rows']);
        $this->assertSame(0, $r['book']);
    }

    public function test_large_products_and_rounding_remainders_use_integer_arithmetic(): void
    {
        $this->assertSame(4500000000000000, ValuationMath::share(9000000000000000, 1000000000, 500000000));
        $this->assertSame(3, ValuationMath::share(10, 3, 1));
        $this->assertSame(7, ValuationMath::share(7, 2, 2));
        $this->assertSame(1, ValuationMath::share(1, 2, 1));
        $this->expectException(ValidationException::class);
        ValuationMath::amount(1000000000, 1000000000000);
    }

    public function test_pricing_recognized_revenue_reconciles_real_purchases_and_preserves_prior_cost(): void
    {
        $p = $this->product;
        $line = ['product_id' => $p->id, 'quantity' => 100];
        foreach ([100000, 140000] as $price) {
            $receipt = $this->receive([$line + ['unit_cost_toman' => $price]]);
            $this->postInvoice([$receipt], [['sku' => $p->sku, 'qty' => 100, 'price' => $price]]);
        }
        $sale = app(RecordSale::class)->handle((string) Str::uuid(), $this->wh, null, [['product_id' => $p->id, 'quantity' => 50]], 'direct');
        Livewire::test(FulfillmentDesk::class, ['desk' => 'finance'])->call('selectOrder', $sale->fulfillmentOrder->id)
            ->set('review', 'تأیید')->call('previewPosting')->call('save', 'approve')->assertHasNoErrors();
        $before = $this->report();
        $this->assertSame([6000000, 0, 4000000], [$before['gap'], $before['confirmed'], $before['estimated']]);
        $ids = array_column($before['pending'], 'id');
        $post = app(ValuationPosting::class);
        $quote = $post->preview($this->year, $ids, '1405/09/29');
        $journal = $post->post($this->year, $ids, '1405/09/29', $quote['digest']);
        $after = $this->report();
        $this->assertSame([6000000, 4000000, 0], [$after['cogs'], $after['confirmed'], $after['gap']]);
        $this->assertSame($before['stock'], $after['stock']);
        $this->assertSame($journal->id, $after['sales'][0]['journal']);
        $this->assertSame([], $after['pending']);
        $receipt = $this->receive([$line + ['unit_cost_toman' => 200000]]);
        $this->postInvoice([$receipt], [['sku' => $p->sku, 'qty' => 100, 'price' => 200000]]);
        $latest = $this->report();
        $this->assertSame([6000000, 38000000, 0], [$latest['cogs'], $latest['value'], $latest['gap']]);
    }

    public function test_recognized_but_unshipped_proforma_does_not_consume_stock_or_contribute_to_profit(): void
    {
        $p = $this->product;
        app(RecordStockDocument::class)->handle((string) Str::uuid(), 'purchase', $this->wh, $p->id, 6, 'خرید', null, $this->vendor, 5000);
        $proforma = app(ManageProforma::class)->save((string) Str::uuid(), null, 0, $this->wh, null, [['product_id' => $p->id, 'quantity' => 3]], 'cash', submit: true);
        Livewire::test(ProformaDesk::class, ['finance' => true])->call('selectDocument', $proforma->id)
            ->set('note', 'تأیید')->set('received', true)->call('previewPosting')->call('review', 'approve')->assertHasNoErrors();
        $report = $this->report();
        $this->assertSame([], $report['sales']);
        $this->assertSame(600000, $report['waiting'][0]['revenue']);
        $this->assertSame(30000, $report['value']);
        $this->assertSame(0, $report['estimated']);
    }

    public function test_viewer_grant_and_enabled_modules_are_rechecked_on_every_report(): void
    {
        $owner = auth()->user();
        $this->actingAs(User::factory()->create()->givePermissionTo(['panel.access', 'accounting.view', 'inventory.view', 'sales.view']));
        try {
            $this->report();
            $this->fail('A general sales permission cannot read valuation.');
        } catch (HttpException $error) {
            $this->assertSame(403, $error->getStatusCode());
        }
        $this->actingAs($owner);
        config(['vira.modules.Inventory.enabled' => false]);
        $this->expectException(HttpException::class);
        $this->report();
    }
}

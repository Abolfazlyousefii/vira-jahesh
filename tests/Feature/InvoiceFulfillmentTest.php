<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Catalog\Models\Product;
use Modules\Inventory\Actions\StockLedger;
use Modules\Inventory\Models\StockBalance;
use Modules\Inventory\Models\StockMovement;
use Modules\Inventory\Models\Warehouse;
use Modules\Sales\Actions\FulfillInvoice;
use Modules\Sales\Actions\RecordReturn;
use Modules\Sales\Actions\RecordSale;
use Modules\Sales\Livewire\FulfillmentDesk;
use Modules\Sales\Models\FulfillmentOrder;
use Tests\TestCase;

class InvoiceFulfillmentTest extends TestCase
{
    use RefreshDatabase;

    private function issue(string $channel = 'direct'): array
    {
        $warehouse = Warehouse::firstOrCreate(['name' => 'انبار مرکزی']);
        $product = Product::firstOrCreate(['sku' => '10100000101'], ['name' => 'چراغ آوا', 'barcode' => '0201234567890',
            'price_toman' => 100000, 'is_active' => true, 'unit' => 'عدد']);
        app(StockLedger::class)->adjust($warehouse->id, $product->id, 5, 'موجودی تست');
        $token = (string) Str::uuid();
        $args = [$token, $warehouse->id, null, [['product_id' => $product->id, 'quantity' => 2]], $channel];
        $sale = app(RecordSale::class)->handle(...$args);
        $this->assertSame($sale->id, app(RecordSale::class)->handle(...$args)->id);

        return [$sale, $product];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::factory()->create()->assignRole('owner'));
    }

    public function test_order_requires_finance_and_goes_through_all_four_desks_without_another_stock_movement(): void
    {
        [$sale, $product] = $this->issue();
        $order = FulfillmentOrder::where('sale_id', $sale->id)->sole();
        $action = app(FulfillInvoice::class);
        $this->assertSame('finance', $order->status);
        $this->reject(fn () => $action->change($order->id, 1, 'start'));
        $action->change($order->id, 1, 'approve', ['review' => 'شرایط فروش بررسی شد', 'reference' => 'EXT-24']);
        $action->change($order->id, 2, 'start');
        $this->reject(fn () => $action->change($order->id, 3, 'finish'));
        $this->reject(fn () => $action->change($order->id, 3, 'scan', ['barcode' => '9999']));
        $action->change($order->id, 3, 'scan', ['barcode' => '۰۲۰۱۲۳۴۵۶۷۸۹۰']);
        $this->reject(fn () => $action->change($order->id, 3, 'scan', ['barcode' => '0201234567890']));
        $line = $order->lines()->sole();
        $this->assertSame(1, $line->picked);
        $action->change($order->id, 4, 'quantity', ['line' => $line->id, 'quantity' => 2]);
        $this->reject(fn () => $action->change($order->id, 5, 'scan', ['barcode' => '0201234567890']));
        $action->change($order->id, 5, 'finish');
        $action->change($order->id, 6, 'pack', ['packages' => 1]);
        $this->reject(fn () => $action->change($order->id, 7, 'ship', ['method' => 'carrier']));
        $action->change($order->id, 7, 'ship', ['method' => 'carrier', 'tracking' => 'TRACK-22']);
        $this->reject(fn () => $action->change($order->id, 7, 'ship', ['method' => 'carrier', 'tracking' => 'TRACK-22']));

        $this->assertSame('shipped', $order->fresh()->status);
        $this->assertSame([[null, 'finance'], ['finance', 'ready'], ['ready', 'collecting'], ['collecting', 'packing'], ['packing', 'shipping'], ['shipping', 'shipped']], collect($order->fresh()->history)->map(fn ($event) => [$event['from'], $event['to']])->all());
        $this->assertSame(3, StockBalance::where('product_id', $product->id)->sole()->quantity);
        $this->assertSame(1, StockMovement::where('reference', 'sale:'.$sale->id)->count());
    }

    public function test_desk_permissions_print_and_disabled_availability(): void
    {
        [$sale] = $this->issue();
        $order = FulfillmentOrder::where('sale_id', $sale->id)->sole();
        $printUrl = route('panel.fulfillment.print', $order->id);
        $this->get($printUrl)->assertNotFound();
        app(FulfillInvoice::class)->change($order->id, 1, 'approve', ['review' => 'بررسی شد']);
        $picker = User::factory()->create()->givePermissionTo(['panel.access', 'fulfillment-picking.view', 'fulfillment-picking.manage']);
        $this->actingAs($picker)->get(route('panel.fulfillment.finance'))->assertForbidden();
        $this->get(route('panel.fulfillment.picking'))->assertOk()->assertSee('جمع‌آوری فاکتور');
        $this->get($printUrl)->assertOk()->assertSee($sale->invoice_number)->assertDontSee('100,000');
        Livewire::test(FulfillmentDesk::class, ['desk' => 'picking'])->call('selectOrder', $order->id)->call('save', 'ship')->assertForbidden();
        $desk = Livewire::test(FulfillmentDesk::class, ['desk' => 'picking'])->call('selectOrder', $order->id);
        config(['vira.fulfillment.enabled' => false]);
        $desk->call('save', 'start')->assertNotFound();
        $this->get($printUrl)->assertNotFound();
    }

    public function test_pos_and_disabled_sales_do_not_enter_queue_and_early_return_stops_open_fulfillment(): void
    {
        [$sale] = $this->issue();
        [$pos] = $this->issue('pos');
        $this->assertDatabaseMissing('fulfillment_orders', ['sale_id' => $pos->id]);
        config(['vira.fulfillment.enabled' => false]);
        [$disabled] = $this->issue();
        $this->assertDatabaseMissing('fulfillment_orders', ['sale_id' => $disabled->id]);
        app(RecordReturn::class)->handle((string) Str::uuid(), $sale->items()->sole()->id, 1, 'مرجوعی آزمایشی', 'cash', true);
        $this->assertDatabaseHas('fulfillment_orders', ['sale_id' => $sale->id, 'status' => 'stopped']);
    }

    public function test_warehouse_queues_remove_completed_invoices_and_archive_sent_orders(): void
    {
        [$sale] = $this->issue();
        $order = FulfillmentOrder::where('sale_id', $sale->id)->sole();
        $action = app(FulfillInvoice::class);
        $action->change($order->id, $order->version, 'approve', ['review' => 'بررسی شد']);
        $picking = Livewire::test(FulfillmentDesk::class, ['desk' => 'picking'])
            ->call('selectOrder', $order->id)->call('save', 'start')
            ->call('togglePicked', $order->lines()->sole()->id, true)->call('save', 'finish')
            ->assertSet('orderId', null)->assertViewHas('orders', fn ($orders) => $orders->total() === 0);

        $picking->call('showArchive', true)->assertSee($sale->invoice_number);
        $packing = Livewire::test(FulfillmentDesk::class, ['desk' => 'dispatch'])
            ->assertSee('ارسال و بسته‌بندی فاکتور')->call('selectOrder', $order->id)
            ->set('packages', '۲')->call('save', 'pack')->assertHasNoErrors()
            ->assertSet('orderId', null)->assertSet('archived', false)
            ->assertViewHas('orders', fn ($orders) => $orders->total() === 0);
        $this->assertSame('shipping', $order->fresh()->status);

        $shipping = Livewire::withQueryParams(['stage' => 'shipping'])->test(FulfillmentDesk::class, ['desk' => 'dispatch'])
            ->assertSet('desk', 'shipping')->assertSee($sale->invoice_number)
            ->call('selectOrder', $order->id)->set('method', 'pickup')->call('save', 'ship')
            ->assertHasNoErrors()->assertSet('archived', false)->assertSet('orderId', null)
            ->assertViewHas('orders', fn ($orders) => $orders->total() === 0);
        $shipping->call('showArchive', true)->assertSee($sale->invoice_number);
        $this->assertSame('shipped', $order->fresh()->status);
    }

    public function test_combined_dispatch_keeps_stage_permissions_and_old_routes(): void
    {
        $dispatch = route('panel.fulfillment.dispatch');
        $packing = route('panel.fulfillment.dispatch', ['stage' => 'packing']);
        $shipping = route('panel.fulfillment.dispatch', ['stage' => 'shipping']);
        $packer = User::factory()->create()->givePermissionTo(['panel.access', 'fulfillment-packing.view', 'fulfillment-packing.manage']);
        $this->actingAs($packer)->get($dispatch)->assertOk()->assertSee('صف بسته‌بندی')->assertDontSee('href="'.$shipping.'"', false);
        $this->get($shipping)->assertForbidden();
        $this->get(route('panel.fulfillment.packing'))->assertRedirect($packing);

        $shipper = User::factory()->create()->givePermissionTo(['panel.access', 'fulfillment-shipping.view']);
        $this->actingAs($shipper)->get($dispatch)->assertOk()->assertSee('صف ارسال')->assertDontSee('href="'.$packing.'"', false);
        $this->get($packing)->assertForbidden();
        $this->get(route('panel.fulfillment.shipping'))->assertRedirect($shipping);
        Livewire::test(FulfillmentDesk::class, ['desk' => 'dispatch'])->call('save', 'ship')->assertForbidden();
        config(['vira.fulfillment.enabled' => false]);
        $this->get($dispatch)->assertNotFound();
    }

    private function reject(callable $change): void
    {
        try {
            $change();
            $this->fail('The fulfillment action should have been rejected.');
        } catch (ValidationException $exception) {
            $this->assertNotEmpty($exception->errors());
        }
    }
}

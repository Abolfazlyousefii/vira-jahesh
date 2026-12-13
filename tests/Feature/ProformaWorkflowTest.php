<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Catalog\Models\Product;
use Modules\Core\Models\Employee;
use Modules\Inventory\Actions\StockLedger;
use Modules\Inventory\Models\StockBalance;
use Modules\Inventory\Models\Warehouse;
use Modules\Inventory\Models\WarehouseDocument;
use Modules\Sales\Actions\FulfillInvoice;
use Modules\Sales\Actions\ManageProforma;
use Modules\Sales\Actions\RecordSale;
use Modules\Sales\Livewire\InvoiceWorkspace;
use Modules\Sales\Livewire\ProformaDesk;
use Modules\Sales\Models\Proforma;
use Modules\Sales\Models\Sale;
use Tests\TestCase;

class ProformaWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::factory()->create()->assignRole('owner'));
    }

    public function test_finance_creates_one_final_invoice_and_shipping_posts_one_linked_issue(): void
    {
        [$warehouse, $product] = $this->stock();
        $action = app(ManageProforma::class);
        $token = (string) Str::uuid();
        $args = [$token, null, 0, $warehouse->id, null, [['product_id' => $product->id, 'quantity' => 2]], 'cash'];
        $draft = $action->save(...$args, submit: false);
        $this->assertSame(3, $this->free($warehouse, $product));
        $pending = $action->save($token, $draft->id, $draft->version, ...array_slice($args, 3), submit: true);
        $this->assertSame(1, $this->free($warehouse, $product));
        $this->assertSame(3, StockBalance::where('product_id', $product->id)->sole()->quantity);
        $this->assertSame(0, Sale::count());
        $this->get(route('panel.sales.proformas.print', $pending->id))->assertOk()->assertSee($pending->number);

        $finance = User::factory()->create()->givePermissionTo(['panel.access', 'fulfillment-finance.view', 'fulfillment-finance.manage']);
        $this->actingAs($finance)->get(route('panel.fulfillment.finance'))->assertOk()->assertSee($pending->number);
        $this->get(route('panel.fulfillment.finance.print', $pending->id))->assertOk()->assertSee($pending->number);
        $this->get(route('panel.sales.proformas.print', $pending->id))->assertForbidden();
        $approved = $action->review($pending->id, $pending->version, 'approve', 'دریافت بررسی شد', 'R-9', true);
        $this->assertSame($approved->sale_id, $action->review($pending->id, $pending->version, 'approve', 'دریافت بررسی شد', 'R-9', true)->sale_id);
        $sale = Sale::sole();
        $this->assertSame($draft->user_id, $sale->user_id);
        $this->assertSame(200_000, $sale->received_toman);
        $order = $sale->fulfillmentOrder;
        $this->assertSame('ready', $order->status);
        $owner = User::findOrFail($draft->user_id);
        $this->actingAs($owner);
        $this->travel(25)->hours();
        $this->assertSame(1, $this->free($warehouse, $product));
        $fulfill = app(FulfillInvoice::class);
        $order = $fulfill->change($order->id, $order->version, 'start');
        $order = $fulfill->change($order->id, $order->version, 'quantity', ['line' => $order->lines()->sole()->id, 'quantity' => 2]);
        $order = $fulfill->change($order->id, $order->version, 'finish');
        $order = $fulfill->change($order->id, $order->version, 'pack', ['packages' => 1]);
        $order = $fulfill->change($order->id, $order->version, 'ship', ['method' => 'pickup']);
        $this->assertSame('shipped', $order->status);
        $this->assertDatabaseHas('warehouse_documents', ['id' => $order->dispatch_document_id, 'kind' => 'issue', 'status' => 'final']);
        $this->assertArrayNotHasKey('unit_price_toman', WarehouseDocument::findOrFail($order->dispatch_document_id)->lines[0]);
        $this->assertSame(1, StockBalance::where('product_id', $product->id)->sole()->quantity);
        $this->assertSame(1, $this->free($warehouse, $product));
    }

    public function test_reservation_blocks_other_moves_and_expires_without_issuing(): void
    {
        [$warehouse, $product] = $this->stock();
        $action = app(ManageProforma::class);
        $pending = $action->save((string) Str::uuid(), null, 0, $warehouse->id, null, [['product_id' => $product->id, 'quantity' => 3]], 'card', submit: true);
        try {
            app(StockLedger::class)->adjust($warehouse->id, $product->id, -1, 'خروج');
            $this->fail('The reserved stock was withdrawn.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('quantity', $error->errors());
        }
        $this->travel(24)->hours();
        $this->assertSame(3, $this->free($warehouse, $product));
        try {
            $action->review($pending->id, $pending->version, 'approve', 'بررسی پس از انقضا', received: true);
            $this->fail('Finance approved an expired allocation.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('proforma', $error->errors());
        }
        $this->artisan('vira:proformas:expire')->assertSuccessful();
        $this->assertSame('expired', $pending->fresh()->status);
        $this->assertSame(0, Sale::count());
    }

    public function test_failed_multiline_submit_and_pos_cannot_overdraw_reservations_then_finance_return_allows_resubmission(): void
    {
        [$warehouse, $product] = $this->stock();
        $other = Product::create(['sku' => '10100000202', 'name' => 'قلم دوم', 'price_toman' => 1, 'is_active' => true]);
        $items = [['product_id' => $product->id, 'quantity' => 2], ['product_id' => $other->id, 'quantity' => 1]];
        $action = app(ManageProforma::class);
        try {
            $action->save((string) Str::uuid(), null, 0, $warehouse->id, null, $items, 'cash', submit: true);
            $this->fail('A document with an unavailable product was reserved.');
        } catch (ValidationException $error) {
            $this->assertStringContainsString($other->sku, $error->errors()['items'][0]);
        }
        $this->assertDatabaseCount('inventory_reservations', 0);
        $pending = $action->save((string) Str::uuid(), null, 0, $warehouse->id, null, [$items[0]], 'cash', submit: true);
        try {
            app(RecordSale::class)->handle((string) Str::uuid(), $warehouse->id, null, [$items[0]], 'pos');
            $this->fail('The POS withdrew the reserved units.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('items', $error->errors());
        }
        Livewire::test(ProformaDesk::class, ['finance' => true])->call('selectDocument', $pending->id)
            ->set('note', 'نیاز به اصلاح تعداد')->call('review', 'approve')->assertHasErrors('proforma')
            ->call('review', 'returned')->assertHasNoErrors();
        $this->assertSame('returned', $pending->fresh()->status);
        $this->assertSame(3, $this->free($warehouse, $product));
        Livewire::withQueryParams(['proforma' => $pending->id])->test(InvoiceWorkspace::class)->assertSet('items.0.quantity', 2)
            ->set('items.0.quantity', 1)->call('completeSale')->assertRedirect(route('panel.sales.proformas', ['document' => $pending->id]));
        $this->assertSame(2, $this->free($warehouse, $product));
        $this->assertDatabaseCount('sales', 0);
        $desk = Livewire::test(ProformaDesk::class)->call('selectDocument', $pending->id);
        $desk->call('cancel')->assertHasNoErrors();
        $this->assertSame('canceled', $pending->fresh()->status);
        $this->assertSame(3, $this->free($warehouse, $product));
    }

    public function test_seller_scope_finance_permissions_and_disabled_feature_are_enforced(): void
    {
        [$warehouse, $product] = $this->stock();
        $seller = User::factory()->create()->givePermissionTo(['panel.access', 'sales.view', 'sales.manage']);
        $other = User::factory()->create()->givePermissionTo(['panel.access', 'sales.view', 'sales.manage']);
        foreach ([$seller, $other] as $user) {
            Employee::create(['user_id' => $user->id, 'name' => $user->name, 'position_title' => 'فروشنده', 'is_active' => true]);
        }
        $this->actingAs($seller);
        Livewire::test(InvoiceWorkspace::class)->call('addItem', $product->id)->call('saveProformaDraft')->assertHasNoErrors();
        $draft = Proforma::sole();
        $this->assertSame(3, $this->free($warehouse, $product));
        $this->actingAs($other)->get(route('panel.sales.proformas.print', $draft->id))->assertNotFound();
        $this->get(route('panel.sales.create', ['proforma' => $draft->id]))->assertNotFound();
        $this->get(route('panel.fulfillment.finance'))->assertForbidden();
        $this->actingAs($seller);
        $page = Livewire::test(InvoiceWorkspace::class);
        config(['vira.proformas.enabled' => false]);
        $page->call('addItem', $product->id)->assertNotFound();
        $this->assertDatabaseCount('sales_proformas', 1);
        $this->assertDatabaseCount('sales', 0);
        config(['vira.modules.Inventory.enabled' => false]);
        $this->get(route('panel.sales.proformas'))->assertNotFound();
    }

    public function test_first_item_and_subsequent_changes_are_saved_without_submitting_or_reserving(): void
    {
        [$warehouse, $product] = $this->stock();
        $page = Livewire::test(InvoiceWorkspace::class)->call('addItem', $product->id)->assertHasNoErrors();
        $draft = Proforma::sole();
        $this->assertSame('PF-00001', $draft->number);
        $this->assertSame('draft', $draft->status);
        $this->assertSame(1, $draft->lines[0]['quantity']);
        $page->assertSet('proformaId', $draft->id)->set('items.0.quantity', '۲')->set('invoiceNote', 'تماس قبل از ارسال');
        $this->assertSame(2, $draft->refresh()->lines[0]['quantity']);
        $this->assertSame('تماس قبل از ارسال', $draft->details['note']);
        $this->assertCount(1, $draft->history);
        $version = $draft->version;
        $page->set('search', 'چراغ')->set('invoiceNote', 'تماس قبل از ارسال');
        $this->assertSame($version, $draft->refresh()->version);
        $this->get(route('panel.sales.proformas', ['drafts' => 1]))->assertOk()->assertSee($draft->number);
        Livewire::withQueryParams(['proforma' => $draft->id])->test(InvoiceWorkspace::class)
            ->assertSet('items.0.quantity', 2)->assertSet('invoiceNote', 'تماس قبل از ارسال');
        $this->assertSame(3, $this->free($warehouse, $product));
        $this->assertDatabaseCount('inventory_reservations', 0);
        $this->assertDatabaseCount('sales', 0);
    }

    public function test_a_stale_tab_cannot_overwrite_a_newer_autosave(): void
    {
        [, $product] = $this->stock();
        Livewire::test(InvoiceWorkspace::class)->call('addItem', $product->id);
        $draft = Proforma::sole();
        $first = Livewire::withQueryParams(['proforma' => $draft->id])->test(InvoiceWorkspace::class);
        $second = Livewire::withQueryParams(['proforma' => $draft->id])->test(InvoiceWorkspace::class);

        $first->set('invoiceNote', 'نسخهٔ جدید')->assertHasNoErrors();
        $second->set('invoiceNote', 'نسخهٔ قدیمی')->assertHasErrors('autosave');

        $this->assertSame('نسخهٔ جدید', $draft->refresh()->details['note']);
        $this->assertDatabaseCount('sales_proformas', 1);
    }

    private function stock(): array
    {
        $warehouse = Warehouse::firstOrCreate(['name' => 'انبار مرکزی']);
        $product = Product::create(['sku' => '10100000201', 'name' => 'کالای قابل رزرو', 'price_toman' => 100_000, 'is_active' => true, 'unit' => 'عدد']);
        app(StockLedger::class)->adjust($warehouse->id, $product->id, 3, 'موجودی تست');

        return [$warehouse, $product];
    }

    private function free(Warehouse $warehouse, Product $product): int
    {
        return app(StockLedger::class)->quantities($warehouse->id, [$product->id])[$product->id];
    }
}

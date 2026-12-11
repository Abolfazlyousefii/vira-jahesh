<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Modules\Catalog\Models\Product;
use Modules\Core\Models\BusinessSetting;
use Modules\Inventory\Models\Warehouse;
use Modules\Sales\Models\Sale;
use Tests\TestCase;

class PrintPresentationTest extends TestCase
{
    use RefreshDatabase;

    public function test_invoice_print_preserves_snapshot_and_exact_terms_balance_in_shared_document(): void
    {
        $this->seed();
        $owner = User::factory()->create();
        $owner->assignRole('owner');
        BusinessSetting::updateOrCreate(['id' => 1], ['name' => 'شرکت آزمون چاپ', 'phone' => '02112345678', 'address' => 'نشانی آزمایشی مجموعه']);
        $product = Product::create(['name' => 'نام فعلی کالا', 'sku' => 'PRINT-NEW', 'price_toman' => 9]);
        $sale = Sale::create(['request_token' => (string) Str::uuid(), 'request_hash' => str_repeat('c', 64), 'user_id' => $owner->id,
            'warehouse_id' => Warehouse::firstOrCreate(['name' => 'انبار آزمون'])->id, 'customer_name' => '<مشتری آزمون>',
            'channel' => 'direct', 'payment_method' => 'terms', 'payment_terms_note' => 'تسویه طبق توافق', 'received_toman' => 0, 'total_toman' => 125001]);
        $sale->items()->create(['product_id' => $product->id, 'name' => 'نام تاریخی کالا', 'sku' => 'HISTORY-01', 'quantity' => 1, 'unit_price_toman' => 125001]);

        $this->actingAs($owner)->get(route('panel.sales.print', $sale->id))->assertOk()
            ->assertSee('data-print-document', false)->assertSee('شرکت آزمون چاپ')->assertSee('نشانی آزمایشی مجموعه')
            ->assertSee('نام تاریخی کالا')->assertSee('HISTORY-01')->assertDontSee('نام فعلی کالا')
            ->assertSee('&lt;مشتری آزمون&gt;', false)->assertSee('125,001')->assertSee('تسویه طبق توافق')
            ->assertSee('امضای فروشنده')->assertSee('امضای مشتری')->assertSee('vp-totals', false)
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame(0, $sale->fresh()->received_toman);
        $this->assertSame(125001, $sale->fresh()->balance_toman);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_existing_report_and_catalog_prints_share_header_and_keep_label_dimensions(): void
    {
        $this->seed();
        $owner = User::factory()->create();
        $owner->assignRole('owner');
        BusinessSetting::updateOrCreate(['id' => 1], ['name' => 'مجموعه چاپ آزمایشی']);
        $product = Product::create(['name' => 'کالای چاپ', 'sku' => 'PRINT-001', 'barcode' => '2000000000015', 'price_toman' => null]);
        $this->actingAs($owner);
        foreach (['/panel/sales/print-list', '/panel/reports/dashboard/print?from=1405/01/01&to=1405/12/29',
            route('panel.catalog.output', ['output' => 'list', 'selected' => [$product->id]])] as $url) {
            $this->get($url)->assertOk()->assertSee('data-print-document', false)->assertSee('مجموعه چاپ آزمایشی')
                ->assertSee('vp-letterhead', false)->assertSee('ابزار چاپ');
        }
        $this->get(route('panel.catalog.output', ['output' => 'labels', 'selected' => [$product->id], 'format' => '50x30', 'copies' => 2]))
            ->assertOk()->assertSee('50mm', false)->assertSee('30mm', false)->assertSee('EAN-13 2000000000015')
            ->assertSee('vp-label-sheet', false)->assertDontSee('vp-letterhead', false);
        $viewer = User::factory()->create();
        $viewer->givePermissionTo(['panel.access', 'catalog.view']);
        $this->actingAs($viewer)->get(route('panel.catalog.output'))->assertForbidden();
        $this->actingAs($owner);
        config(['vira.modules.Catalog.enabled' => false]);
        $this->get(route('panel.catalog.output'))->assertNotFound();
    }
}

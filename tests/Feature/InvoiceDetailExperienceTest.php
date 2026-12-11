<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Modules\Catalog\Models\Product;
use Modules\Customers\Models\Customer;
use Modules\Inventory\Models\Warehouse;
use Modules\Sales\Livewire\InvoiceDetail;
use Modules\Sales\Models\Sale;
use Tests\TestCase;

class InvoiceDetailExperienceTest extends TestCase
{
    use RefreshDatabase;

    private function invoice(): Sale
    {
        $this->seed();
        $owner = User::factory()->create();
        $owner->assignRole('owner');
        $this->actingAs($owner);
        $customer = Customer::create(['name' => 'مشتری آزمون', 'mobile' => '09121112233']);
        $sale = Sale::create(['request_token' => Str::uuid(), 'request_hash' => str_repeat('d', 64), 'user_id' => $owner->id,
            'warehouse_id' => Warehouse::create(['name' => 'انبار آزمون'])->id, 'customer_id' => $customer->id,
            'customer_name' => 'نام تاریخی مشتری', 'channel' => 'direct', 'payment_method' => 'cash', 'total_toman' => 125000,
            'invoice_note' => '<script>alert(1)</script>', 'visit_location' => ['name' => 'مغازه', 'address' => 'نشانی ثبت‌شده']]);
        $product = Product::create(['name' => 'کالای فعلی', 'sku' => 'UI-TEST', 'price_toman' => 62500, 'is_active' => true]);
        $sale->items()->create(['product_id' => $product->id, 'name' => 'کالای تاریخی', 'sku' => 'OLD-1', 'quantity' => 2, 'unit_price_toman' => 62500]);

        return $sale;
    }

    public function test_detail_has_one_item_table_exact_summary_and_permission_scoped_customer_link(): void
    {
        $sale = $this->invoice();
        Livewire::test(InvoiceDetail::class, ['saleId' => $sale->id])->assertSee('اقلام فاکتور')
            ->assertSee('دریافت‌شدهٔ اولیه')->assertSee('125,000')->assertSee('نام تاریخی مشتری')->assertSee('OLD-1')
            ->assertSee('نشانی ثبت‌شده')->assertSeeHtml('href="'.route('panel.customers.show', $sale->customer_id).'"')
            ->assertDontSeeHtml('<script>alert(1)</script>')->assertDontSee('سوابق مرجوعی');
        $viewer = User::factory()->create();
        $viewer->givePermissionTo(['panel.access', 'sales.view']);
        $this->actingAs($viewer);
        Livewire::test(InvoiceDetail::class, ['saleId' => $sale->id])->assertSee('اقلام فاکتور')
            ->assertDontSee('مرجوع کردن')->assertDontSeeHtml('href="'.route('panel.customers.show', $sale->customer_id).'"')
            ->call('beginReturn', $sale->items()->first()->id)->assertForbidden();
    }

    public function test_return_dialog_cancel_does_not_change_stock_payments_or_history(): void
    {
        $sale = $this->invoice();
        $line = $sale->items()->first();
        Livewire::test(InvoiceDetail::class, ['saleId' => $sale->id])->call('beginReturn', $line->id)
            ->assertDispatched('invoice-return-open')->set('returnQuantity', '۱')->assertViewHas('returnPreviewToman', 62500)
            ->set('returnQuantity', '3')->assertViewHas('returnPreviewToman', null)
            ->call('cancelReturn')->assertSet('returnItemId', null)->assertSet('refundConfirmed', false);
        $this->assertDatabaseCount('sale_returns', 0);
        $this->assertSame(0, $line->fresh()->returned_quantity);
        $this->assertSame(125000, $sale->fresh()->total_toman);
        $page = Livewire::test(InvoiceDetail::class, ['saleId' => $sale->id])->call('beginReturn', $line->id);
        config(['vira.modules.Inventory.enabled' => false]);
        $page->call('cancelReturn')->assertNotFound();
    }
}

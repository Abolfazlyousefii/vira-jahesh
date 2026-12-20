<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Modules\Catalog\Models\Product;
use Modules\Core\Models\Employee;
use Modules\Customers\Models\Customer;
use Modules\Inventory\Models\Warehouse;
use Modules\Sales\Actions\SalesDashboardReport;
use Modules\Sales\Actions\SalesDashboardTable;
use Modules\Sales\Livewire\SalesDashboardPage;
use Modules\Sales\Models\Sale;
use Modules\Sales\Models\SaleReturn;
use Tests\TestCase;

class SalesDashboardTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $this->seed();
        Carbon::setTestNow('2026-12-11 08:00:00');
        $owner = User::factory()->create();
        $owner->assignRole('owner');
        $this->actingAs($owner);
        $w = Warehouse::create(['name' => 'انبار']);
        $p = Product::create(['name' => 'آزمون', 'sku' => '00042', 'price_toman' => 100, 'unit' => 'عدد']);
        $sale = Sale::create(['request_token' => (string) Str::uuid(), 'request_hash' => 'x', 'warehouse_id' => $w->id, 'user_id' => $owner->id, 'customer_name' => 'مشتری گذری', 'channel' => 'direct', 'payment_method' => 'cash', 'total_toman' => 300, 'received_toman' => 300]);
        $sale->items()->create(['product_id' => $p->id, 'name' => 'آزمون', 'sku' => '00042', 'quantity' => 3, 'unit_price_toman' => 100]);

        return [$sale, $owner, $w, $p];
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_totals_do_not_duplicate_lines_and_terms_are_not_receipts(): void
    {
        [$sale,$owner,$w,$p] = $this->fixture();
        $sale->items()->create(['product_id' => $p->id, 'name' => 'آزمون', 'sku' => '00042', 'quantity' => 1, 'unit_price_toman' => 0]);
        $terms = $sale->replicate();
        $terms->request_token = (string) Str::uuid();
        $terms->payment_method = 'terms';
        $terms->received_toman = 0;
        $terms->save();
        $r = app(SalesDashboardReport::class)->handle(['from' => '1405/09/20', 'to' => '1405/09/20']);
        $this->assertSame(600, $r['totals']['sales']);
        $this->assertSame(2, $r['totals']['invoiceCount']);
        $this->assertSame(0, $r['totals']['customerCount']);
        $this->assertSame(300, $r['totals']['received']);
        $this->assertSame(300, $r['totals']['outstanding']);
        $this->assertFalse($r['capabilities']['cheques']);
    }

    public function test_manager_scope_includes_nested_reports_not_other_teams_or_tampered_details(): void
    {
        [$sale] = $this->fixture();
        $managerUser = User::factory()->create();
        $managerUser->givePermissionTo(['panel.access', 'sales.view']);
        $m = Employee::create(['name' => 'مدیر محدود', 'user_id' => $managerUser->id, 'position_title' => 'مدیر فروش', 'is_active' => true]);
        $child = Employee::create(['name' => 'زیرمجموعه', 'manager_id' => $m->id, 'is_active' => true]);
        $grand = Employee::create(['name' => 'فروشنده مجاز', 'manager_id' => $child->id, 'is_active' => true]);
        $sale->forceFill(['assigned_employee_id' => $grand->id])->save();
        $other = Employee::create(['name' => 'محرمانه', 'is_active' => true]);
        $hidden = $sale->replicate();
        $hidden->request_token = (string) Str::uuid();
        $hidden->assigned_employee_id = $other->id;
        $hidden->save();
        $this->actingAs($managerUser);
        $r = app(SalesDashboardReport::class)->handle(['from' => '1405/09/20', 'to' => '1405/09/20']);
        $this->assertSame(300, $r['totals']['sales']);
        $this->assertStringNotContainsString('محرمانه', json_encode($r, JSON_UNESCAPED_UNICODE));
        $this->get('/panel/reports/dashboard/export?from=1405%2F09%2F20&to=1405%2F09%2F20')->assertOk();
        $this->get('/panel/reports/dashboard/print?from=1405%2F09%2F20&to=1405%2F09%2F20&seller='.$other->id)->assertForbidden();
        $this->expectException(ModelNotFoundException::class);
        app(SalesDashboardReport::class)->invoice($hidden->id, ['from' => '1405/09/20', 'to' => '1405/09/20']);
    }

    public function test_returns_of_old_sales_use_event_date_and_no_receipt_today_is_fabricated(): void
    {
        [$sale] = $this->fixture();
        $sale->forceFill(['created_at' => '2026-12-01 08:00:00'])->save();
        SaleReturn::create(['request_token' => (string) Str::uuid(), 'request_hash' => 'x', 'sale_item_id' => $sale->items()->first()->id, 'user_id' => auth()->id(), 'quantity' => 1, 'refund_toman' => 100, 'refund_method' => 'cash', 'reason' => 'آزمون']);
        $r = app(SalesDashboardReport::class)->handle(['from' => '1405/09/20', 'to' => '1405/09/20']);
        $this->assertSame(-100, $r['totals']['sales']);
        $this->assertSame(0, $r['totals']['received']);
        $this->assertSame(100, $r['totals']['refunds']);
        $this->assertSame(-1, $r['totals']['units']['عدد']);
    }

    public function test_dashboard_route_and_disabled_module_are_guarded(): void
    {
        $this->fixture();
        $this->get('/panel/reports')->assertOk()->assertSee('داشبورد فروش');
        config(['vira.modules.Sales.enabled' => false]);
        $this->get('/panel/reports')->assertNotFound();
        $this->get('/panel/reports/dashboard/export')->assertNotFound();
    }

    public function test_all_tabs_drill_invoice_and_back_work_on_real_data(): void
    {
        [$sale] = $this->fixture();
        $page = Livewire::test(SalesDashboardPage::class);
        foreach (['teams', 'products', 'payments', 'overview'] as $tab) {
            $page->set('view', $tab)->assertHasNoErrors();
        }
        $page->set('view', 'products')->call('drill', 'category', 'بدون گروه')->assertSet('category', 'بدون گروه')->call('drill', 'product', 'p'.$sale->items()->first()->product_id)->assertHasNoErrors();
        $page->call('drill', 'variant', (string) $sale->items()->first()->product_id)->call('showInvoice', $sale->id)->assertSee('فاکتور '.$sale->invoice_number)->call('backToDetails')->assertSet('invoiceId', null);
        $page->set('view', 'payments')->set('paymentTab', 'cheques')
            ->assertSee('ماندهٔ اولیهٔ فاکتورها')->assertSee('چک‌ها در گزارش صدور نیستند.')
            ->assertDontSee('منبع چک هنوز فعال نیست.')->assertDontSee('در نسخه فعلی ثبت نمی‌شوند');
    }

    public function test_csv_uses_all_rows_and_preserves_codes_and_formula_safety(): void
    {
        [$sale] = $this->fixture();
        $sale->customer_name = '=danger';
        $sale->save();
        for ($i = 0; $i < 24; $i++) {
            $copy = $sale->replicate();
            $copy->request_token = (string) Str::uuid();
            $copy->save();
        }
        $csv = $this->get('/panel/reports/dashboard/export?from=1405/09/20&to=1405/09/20')->assertOk()->streamedContent();
        $this->assertSame(25, substr_count($csv, "'=danger"));
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $productCsv = $this->get('/panel/reports/dashboard/export?from=1405/09/20&to=1405/09/20&view=products&category='.urlencode('بدون گروه').'&product=p'.$sale->items()->first()->product_id)->assertOk()->streamedContent();
        $this->assertStringContainsString('00042', $productCsv);
    }

    public function test_large_integer_money_and_mixed_units_remain_exact(): void
    {
        [$sale,$owner,$w,$p] = $this->fixture();
        $large = 9007199254740993;
        $sale->forceFill(['total_toman' => $large, 'received_toman' => $large])->save();
        $sale->items()->first()->update(['quantity' => 1, 'unit_price_toman' => $large]);
        $other = Product::create(['name' => 'پارچه', 'sku' => '00043', 'unit' => 'متر', 'price_toman' => 1]);
        $sale->items()->create(['product_id' => $other->id, 'name' => $other->name, 'sku' => $other->sku, 'quantity' => 2, 'unit_price_toman' => 0]);
        $r = app(SalesDashboardReport::class)->handle(['from' => '1405/09/20', 'to' => '1405/09/20']);
        $this->assertSame($large, $r['totals']['sales']);
        $this->assertSame(['عدد' => 1, 'متر' => 2], $r['totals']['units']);
        $csv = $this->get('/panel/reports/dashboard/export?from=1405/09/20&to=1405/09/20')->streamedContent();
        $this->assertStringContainsString((string) $large, $csv);
    }

    public function test_tehran_day_boundaries_and_partial_comparison(): void
    {
        [$sale] = $this->fixture();
        $sale->forceFill(['created_at' => '2026-12-10 20:29:59'])->save();
        $r = app(SalesDashboardReport::class)->handle(['from' => '1405/09/20', 'to' => '1405/09/20']);
        $this->assertSame(0, $r['totals']['invoiceCount']);
        $sale->forceFill(['created_at' => '2026-12-10 20:30:00'])->save();
        $r = app(SalesDashboardReport::class)->handle(['from' => '1405/09/20', 'to' => '1405/09/20']);
        $this->assertSame(1, $r['totals']['invoiceCount']);
        $late = $sale->replicate();
        $late->request_token = (string) Str::uuid();
        $late->created_at = '2026-12-10 18:00:00';
        $late->save();
        Livewire::test(SalesDashboardPage::class)->assertViewHas('previous', fn ($p) => $p['totals']['invoiceCount'] === 0);
    }

    public function test_invalid_range_keeps_applied_report_and_zero_comparison_is_not_infinite(): void
    {
        $this->fixture();
        $page = Livewire::test(SalesDashboardPage::class);
        $page->assertSee('بدون مبنا')->set('from', '1405/09/21')->call('applyFilters')->assertHasErrors('to')->assertSet('applied.from', '1405/09/20');
        $page->set('from', '1405/13/01')->call('applyFilters')->assertHasErrors('from');
    }

    public function test_long_ranges_use_complete_daily_buckets_not_hourly_labels(): void
    {
        $this->fixture();
        $report = app(SalesDashboardReport::class)->handle(['from' => '1405/09/01', 'to' => '1405/09/20']);
        $this->assertCount(20, $report['timeline']);
        $this->assertSame('2026-11-22', $report['timeline'][0]['id']);
        $this->assertSame(300, array_sum(array_column($report['timeline'], 'value')));
    }

    public function test_manager_options_warehouse_and_livewire_details_cannot_escape_scope(): void
    {
        [$sale] = $this->fixture();
        $user = User::factory()->create();
        $user->givePermissionTo(['panel.access', 'sales.view']);
        $manager = Employee::create(['name' => 'مدیر محدود', 'user_id' => $user->id, 'position_title' => 'مدیر فروش', 'is_active' => true]);
        $sale->forceFill(['assigned_employee_id' => $manager->id])->save();
        $hiddenEmployee = Employee::create(['name' => 'فروشنده محرمانه', 'is_active' => true]);
        $hiddenWarehouse = Warehouse::create(['name' => 'انبار محرمانه']);
        $hidden = $sale->replicate();
        $hidden->request_token = (string) Str::uuid();
        $hidden->warehouse_id = $hiddenWarehouse->id;
        $hidden->assigned_employee_id = $hiddenEmployee->id;
        $hidden->customer_name = 'مشتری محرمانه';
        $hidden->total_toman = 990007;
        $hidden->save();
        $this->actingAs($user);
        $this->get('/panel/reports')->assertOk()->assertDontSee('محرمانه');
        $csv = $this->get('/panel/reports/dashboard/export?from=1405/09/20&to=1405/09/20')->assertOk()->streamedContent();
        $this->assertStringNotContainsString('محرمانه', $csv);
        $this->assertStringNotContainsString('990007', $csv);
        $this->get('/panel/reports/dashboard/export?from=1405/09/20&to=1405/09/20&warehouse='.$hiddenWarehouse->id)->assertForbidden();
        Livewire::test(SalesDashboardPage::class)->call('showInvoice', $hidden->id)->assertNotFound();
        $page = Livewire::test(SalesDashboardPage::class);
        config(['vira.modules.Sales.enabled' => false]);
        $page->call('quickPeriod', 'week')->assertNotFound();
    }

    public function test_shared_customer_is_unique_across_sellers_and_product_export_matches_selected_path(): void
    {
        [$sale,$owner,$warehouse,$p] = $this->fixture();
        $customer = Customer::create(['name' => 'مشتری مشترک', 'mobile' => '09120000000']);
        $first = Employee::create(['name' => 'فروشنده اول', 'is_active' => true]);
        $second = Employee::create(['name' => 'فروشنده دوم', 'is_active' => true]);
        $sale->forceFill(['customer_id' => $customer->id, 'assigned_employee_id' => $first->id])->save();
        $other = $sale->replicate();
        $other->request_token = (string) Str::uuid();
        $other->assigned_employee_id = $second->id;
        $other->save();
        $other->items()->create(['product_id' => $p->id, 'name' => $p->name, 'sku' => $p->sku, 'quantity' => 3, 'unit_price_toman' => 100]);
        $r = app(SalesDashboardReport::class)->handle(['from' => '1405/09/20', 'to' => '1405/09/20']);
        $this->assertSame(1, $r['totals']['customerCount']);
        $this->assertSame(2, array_sum(array_column($r['sellers'], 'customerCount')));
        $rows = app(SalesDashboardTable::class)->export($r, ['view' => 'products', 'category' => 'بدون گروه', 'product' => 'p'.$p->id]);
        $this->assertSame(600, $rows['rows'][0][6]);
        $this->assertSame('00042', $rows['rows'][0][1]);
    }

    public function test_report_reuses_jalali_calendar_without_applying_an_incomplete_range(): void
    {
        $this->fixture();
        $page = Livewire::test(SalesDashboardPage::class);
        $page->call('openInvoiceCalendar', 'from')->call('changeInvoiceCalendar', 1405, 1)->call('chooseInvoiceDate', 1)->assertSet('from', '1405/01/01')->assertSet('applied.from', '1405/09/20')->assertSet('invoiceCalendarField', '');
        $page->call('applyFilters')->assertSet('applied.from', '1405/01/01')->assertHasNoErrors();
        $page->call('openInvoiceCalendar', 'to')->call('chooseInvoiceToday')->assertSet('to', '1405/09/20');
    }

    public function test_output_links_accept_the_actual_empty_filter_parameters(): void
    {
        $this->fixture();
        $query = 'from=1405/09/20&to=1405/09/20&channel=all&warehouse=&seller=&team=&view=overview&query=&sort=sales&direction=desc&category=&product=&paymentTab=receipts&method=all&unit=';
        $this->get('/panel/reports/dashboard/export?'.$query)->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->get('/panel/reports/dashboard/print?'.$query)->assertOk()->assertSee('داشبورد فروش')
            ->assertSee('هنگام صدور فاکتور')->assertDontSee('منبع فعال ندارند');
    }
}

<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Accounting\Actions\FiscalClosing;
use Modules\Accounting\Actions\Ledger;
use Modules\Accounting\Actions\PosPosting;
use Modules\Accounting\Actions\StockValuation;
use Modules\Accounting\Actions\Treasury;
use Modules\Accounting\Actions\ValuationPosting;
use Modules\Catalog\Models\Product;
use Modules\Core\Models\Employee;
use Modules\Core\Models\Party;
use Modules\Customers\Models\Customer;
use Modules\Inventory\Actions\StockLedger;
use Modules\Inventory\Models\Warehouse;
use Modules\Sales\Actions\RecordReturn;
use Modules\Sales\Actions\RecordSale;
use Modules\Sales\Models\Sale;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class PosPostingTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private int $warehouse;

    private array $items;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs($this->owner = User::factory()->create()->assignRole('owner'));
        $this->travelTo(now('UTC')->setDate(2026, 12, 19)->setTime(20, 45));
        $this->warehouse = Warehouse::firstOrCreate(['name' => 'انبار مرکزی'])->id;
        $product = Product::create(['sku' => '12300604', 'name' => 'نمونه صندوق', 'price_toman' => 130000, 'unit' => 'عدد', 'is_active' => true]);
        app(StockLedger::class)->adjust($this->warehouse, $product->id, 30, 'آزمون');
        $this->items = [['product_id' => $product->id, 'quantity' => 2]];
    }

    private function open(): int
    {
        return app(Ledger::class)->openYear('سال آزمون', '1405/01/01', '1405/12/29');
    }

    private function sale(string $method = 'cash', ?int $customer = null, ?string $token = null): Sale
    {
        return app(RecordSale::class)->handle($token ?? (string) Str::uuid(), $this->warehouse, $customer, $this->items, 'pos', $method);
    }

    public function test_cashier_queues_once_without_finance_permissions_and_posting_is_atomic_and_valued(): void
    {
        $year = $this->open();
        $posting = app(PosPosting::class);
        $this->actingAs(User::factory()->create()->givePermissionTo(['panel.access', 'pos.view', 'pos.manage']));
        $sale = $this->sale();
        $this->assertSame($sale->id, $this->sale(token: $sale->request_token)->id);
        $this->assertFalse(PosPosting::visible());
        $this->assertDatabaseCount('accounting_journals', 0);
        $this->assertDatabaseCount('accounting_pos_queue', 1);
        $this->assertDatabaseCount('stock_movements', 2);
        $this->actingAs($this->owner);
        $this->travel(2)->days();
        $this->assertSame($sale->invoice_number, $posting->pending($year)[0]['invoice']);
        $this->assertSame([], $posting->pending($year + 1));
        $preview = $posting->preview($sale->id, null, null);
        $this->assertSame(260000, $preview['amount']);
        $this->assertSame(['1101', '4001'], array_column($preview['lines'], 'code'));
        $this->assertSame(0, $preview['due']);
        $this->assertDatabaseCount('accounting_journals', 0);
        $journal = $posting->post($sale->id, null, null, $preview['digest']);
        $this->assertSame($journal, $posting->post($sale->id, null, null, $preview['digest']));
        $this->assertDatabaseHas('accounting_journals', ['id' => $journal, 'sale_id' => $sale->id, 'status' => 'posted', 'treasury_kind' => 'sale', 'document_date' => '2026-12-20']);
        $this->assertDatabaseCount('accounting_journals', 1);
        $this->assertDatabaseCount('accounting_lines', 2);
        $this->assertDatabaseCount('stock_movements', 2);
        $this->assertSame([], $posting->pending());
        $this->assertSame(260000, (int) app(Treasury::class)->balances($year)->firstWhere('code', '1101')->balance);
        $this->assertArrayNotHasKey('pos', app(FiscalClosing::class)->inspect($year)->blocks);
        $pricing = app(ValuationPosting::class);
        $pricing->basis($year, DB::table('stock_movements')->min('id'), 100000, 'بهای مبنا');
        $issue = app(StockValuation::class)->report($year)['pending'][0];
        $this->assertSame(200000, $issue['cost']);
        $date = Ledger::jalali('2026-12-20');
        $quote = $pricing->preview($year, [$issue['id']], $date);
        $pricing->post($year, [$issue['id']], $date, $quote['digest']);
        $this->assertSame(60000, app(StockValuation::class)->report($year)['confirmed']);
        $this->assertDatabaseCount('stock_movements', 2);
        $this->assertDatabaseCount('accounting_journals', 2);
    }

    public function test_card_requires_terminal_and_unique_trace_and_customer_statement_balances(): void
    {
        $this->open();
        $customer = Customer::create(['name' => 'مشتری صندوق', 'mobile' => '09120000212']);
        $customer->forceFill(['party_id' => Party::create(['name' => 'مشتری صندوق', 'kind' => 'legal'])->id])->save();
        $terminal = DB::table('accounting_dimensions')->insertGetId(['book_id' => 1, 'code' => '901', 'name' => 'پایانه نمونه', 'type' => 'detail', 'detail_groups' => '["terminal"]']);
        $posting = app(PosPosting::class);
        $this->assertContains($terminal, array_column($posting->terminals(), 'id'));
        $sale = $this->sale('card', $customer->id);
        foreach ([[null, $terminal], ['1234', null]] as [$trace, $id]) {
            $this->invalid(fn () => $posting->preview($sale->id, $trace, $id));
        }
        $preview = $posting->preview($sale->id, '۱۲۳۴', $terminal);
        $this->invalid(fn () => $posting->post($sale->id, '1235', $terminal, $preview['digest']));
        $this->assertDatabaseCount('accounting_journals', 0);
        $id = $posting->post($sale->id, '1234', $terminal, $preview['digest']);
        $this->invalid(fn () => $posting->post($sale->id, '1235', $terminal, $preview['digest']));
        $this->assertDatabaseHas('accounting_journals', ['id' => $id, 'sale_terminal_id' => $terminal, 'sale_tracking' => '1234']);
        $lines = DB::table('accounting_lines')->where('party_id', $customer->party_id);
        $this->assertSame(260000, $lines->sum('credit'));
        $this->assertSame(260000, $lines->sum('debit'));
        $other = $this->sale('card');
        $this->invalid(fn () => $posting->preview($other->id, '1234', $terminal));
        $this->assertCount(1, $posting->pending());
        $this->assertDatabaseCount('accounting_journals', 1);
    }

    public function test_a_return_invalidates_the_preview_and_is_reported_separately_from_original_gross_sale(): void
    {
        $this->open();
        $sale = $this->sale();
        $posting = app(PosPosting::class);
        $first = $posting->preview($sale->id, null, null);
        app(RecordReturn::class)->handle((string) Str::uuid(), $sale->items()->sole()->id, 1, 'مرجوعی آزمایشی', 'cash', true);
        $this->invalid(fn () => $posting->post($sale->id, null, null, $first['digest']));
        $this->assertSame(130000, $posting->pending()[0]['returned']);
        $current = $posting->preview($sale->id, null, null);
        $this->assertSame(130000, $current['returned']);
        $this->assertSame(260000, $current['amount']);
        $posting->post($sale->id, null, null, $current['digest']);
        $this->assertDatabaseCount('stock_movements', 3);
        $this->assertDatabaseCount('accounting_journals', 1);
    }

    public function test_queue_is_scoped_and_approval_rechecks_write_permissions_and_enabled_modules(): void
    {
        $this->open();
        $sale = $this->sale();
        $posting = app(PosPosting::class);
        $reader = User::factory()->create()->givePermissionTo(['panel.access', 'sales.view', 'accounting.view', 'accounting-collections.view']);
        $this->actingAs($reader);
        $this->assertCount(1, $posting->pending());
        $this->assertFalse(PosPosting::canPost());
        $this->denied(fn () => $posting->preview($sale->id, null, null), 403);
        $reader->givePermissionTo(['accounting.manage', 'accounting-posting.manage', 'accounting-collections.manage']);
        $this->denied(fn () => $posting->terminals(), 403);
        $reader->givePermissionTo(['accounting-treasury.view', 'accounting-treasury.manage']);
        $digest = $posting->preview($sale->id, null, null)['digest'];
        Employee::create(['name' => 'فروشنده', 'user_id' => $reader->id, 'position_title' => 'فروشنده', 'is_active' => true]);
        $this->assertSame([], $posting->pending());
        $this->denied(fn () => $posting->post($sale->id, null, null, $digest), 404);
        $this->actingAs($this->owner);
        foreach (['Accounting', 'Sales', 'Pos'] as $module) {
            config(["vira.modules.$module.enabled" => false]);
            $this->assertFalse(PosPosting::visible());
            $this->denied(fn () => $posting->pending(), 404);
            config(["vira.modules.$module.enabled" => true]);
        }
        $this->assertDatabaseCount('accounting_journals', 0);
    }

    public function test_unconfigured_and_disabled_books_never_backfill_and_direct_sales_do_not_queue(): void
    {
        $before = $this->sale();
        $this->open();
        config(['vira.modules.Accounting.enabled' => false]);
        $off = $this->sale();
        config(['vira.modules.Accounting.enabled' => true]);
        $this->sale(token: $off->request_token);
        app(RecordSale::class)->handle((string) Str::uuid(), $this->warehouse, null, $this->items, 'direct');
        $this->assertDatabaseCount('accounting_pos_queue', 0);
        $this->denied(fn () => app(PosPosting::class)->preview($before->id, null, null), 404);
    }

    public function test_pending_sales_block_both_closing_paths_and_closed_period_refuses_new_sale(): void
    {
        $year = $this->open();
        $this->sale();
        $this->assertArrayHasKey('pos', app(FiscalClosing::class)->inspect($year)->blocks);
        $this->invalid(fn () => app(Ledger::class)->closeYear($year, 'تلاش بستن سال'));
        DB::table('accounting_years')->where('id', $year)->update(['closed_at' => now()]);
        $this->invalid(fn () => $this->sale());
        $this->assertDatabaseCount('sales', 1);
        $this->assertDatabaseCount('stock_movements', 2);
    }

    public function test_gap_after_book_setup_cannot_consume_stock_and_retry_recovers_after_opening_year(): void
    {
        app(Ledger::class)->openYear('سال بعد', '1406/01/01', '1406/12/29');
        $token = (string) Str::uuid();
        $this->invalid(fn () => $this->sale(token: $token));
        $this->assertDatabaseCount('stock_movements', 1);
        $this->assertDatabaseCount('sales', 0);
        $year = $this->open();
        $sale = $this->sale(token: $token);
        $this->assertDatabaseHas('accounting_pos_queue', ['sale_id' => $sale->id, 'year_id' => $year]);
        $this->assertDatabaseCount('stock_movements', 2);
    }

    private function invalid(callable $fn): void
    {
        try {
            $fn();
            $this->fail('Invalid operation succeeded.');
        } catch (ValidationException $e) {
            $this->assertNotEmpty($e->errors());
        }
    }

    private function denied(callable $fn, int $status): void
    {
        try {
            $fn();
            $this->fail('Access was not rejected.');
        } catch (HttpException $e) {
            $this->assertSame($status, $e->getStatusCode());
        }
    }
}

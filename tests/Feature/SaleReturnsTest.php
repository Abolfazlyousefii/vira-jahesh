<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Accounting\Actions\CollectionDirectory;
use Modules\Accounting\Actions\CollectionSettlement;
use Modules\Accounting\Actions\FiscalClosing;
use Modules\Accounting\Actions\JournalArchive;
use Modules\Accounting\Actions\Ledger;
use Modules\Accounting\Actions\PosPosting;
use Modules\Accounting\Actions\SaleReturns;
use Modules\Catalog\Models\Product;
use Modules\Core\Models\Party;
use Modules\Customers\Models\Customer;
use Modules\Inventory\Actions\StockLedger;
use Modules\Inventory\Models\Warehouse;
use Modules\Sales\Actions\CustomerSalesHistory;
use Modules\Sales\Actions\FulfillInvoice;
use Modules\Sales\Actions\InvoiceAccounting;
use Modules\Sales\Actions\ManageProforma;
use Modules\Sales\Actions\RecordReturn;
use Modules\Sales\Actions\RecordSale;
use Modules\Sales\Actions\SalesDashboardReport;
use Modules\Sales\Actions\SalesDashboardTable;
use Modules\Sales\Actions\SalesReport;
use Modules\Sales\Models\Sale;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class SaleReturnsTest extends TestCase
{
    use RefreshDatabase;

    private int $year;

    private int $warehouse;

    private array $items;

    private string $date;

    private SaleReturns $returns;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now('Asia/Tehran')->setDate(2026, 12, 20)->setTime(12, 30));
        $this->seed();
        $this->actingAs(User::factory()->create()->assignRole('owner'));
        $this->year = app(Ledger::class)->openYear('سال آزمون', '1405/01/01', '1405/12/29');
        $this->date = Ledger::jalali(now('Asia/Tehran')->toDateString());
        $this->warehouse = Warehouse::firstOrCreate(['name' => 'انبار مرکزی'])->id;
        $product = Product::create(['sku' => '11100000501', 'name' => 'پایه', 'price_toman' => 100000, 'unit' => 'عدد', 'is_active' => true]);
        app(StockLedger::class)->adjust($this->warehouse, $product->id, 30, 'آزمون');
        $this->items = [['product_id' => $product->id, 'quantity' => 2]];
        $this->returns = app(SaleReturns::class);
    }

    private function invalid(callable $fn): void
    {
        try {
            $fn();
            $this->fail('Invalid return accepted');
        } catch (ValidationException $e) {
            $this->assertNotEmpty($e->errors());
        }
    }

    private function terms(): Sale
    {
        $customer = Customer::create(['name' => 'آزمایش', 'mobile' => '09120000222']);
        $customer->party_id = Party::create(['name' => 'آزمایش', 'kind' => 'legal'])->id;
        $customer->save();
        $orders = app(ManageProforma::class);
        $p = $orders->save((string) Str::uuid(), null, 0, $this->warehouse, $customer->id, $this->items, 'terms', details: ['terms_note' => 'تسویه در پایان ماه'], submit: true);

        return Sale::findOrFail($orders->review($p->id, $p->version, 'approve', 'تأیید مالی', received: true, postingDigest: InvoiceAccounting::preview($p, null, null)['digest'])->sale_id);
    }

    public function test_paid_event_waits_for_pos_approval_and_posts_only_once_without_restock(): void
    {
        $sale = app(RecordSale::class)->handle((string) Str::uuid(), $this->warehouse, null, $this->items, 'pos', 'cash');
        $record = app(RecordReturn::class)->handle((string) Str::uuid(), $sale->items()->sole()->id, 1, 'مرجوعی', 'cash', true);
        $input = ['return_id' => $record->id, 'date' => $this->date];
        $this->invalid(fn () => $this->returns->preview($input));
        $pos = app(PosPosting::class);
        $pos->post($sale->id, null, null, $pos->preview($sale->id, null, null)['digest']);
        $this->assertTrue(SaleReturns::hasPending($this->year));
        $this->assertSame('pending', $this->returns->directory($this->year)['rows'][0]['status']);
        $this->assertArrayHasKey('returns', app(FiscalClosing::class)->inspect($this->year)->blocks);
        config(['vira.modules.Sales.enabled' => false]);
        $this->assertTrue(SaleReturns::hasPending($this->year));
        config(['vira.modules.Sales.enabled' => true]);
        $plan = $this->returns->preview($input);
        $this->assertSame(['4001', '1101'], array_column($plan['lines'], 'code'));
        $token = (string) Str::uuid();
        $this->invalid(fn () => $this->returns->post($input, $token, 'stale'));
        $result = $this->returns->post($input, $token, $plan['digest']);
        $this->assertSame($result, $this->returns->post($input, $token, $plan['digest']));
        $this->invalid(fn () => $this->returns->post($input, (string) Str::uuid(), $plan['digest']));
        $this->assertFalse(SaleReturns::hasPending($this->year));
        $this->assertDatabaseCount('stock_movements', 3);
        $this->assertDatabaseHas('accounting_journals', ['id' => $result['journal'], 'status' => 'posted', 'treasury_kind' => 'sale_return']);
        $this->assertSame($this->year, $result['year']);
        $posted = app(JournalArchive::class)->query($this->year, ['source' => 'returns'])->sole();
        $this->assertSame($result['journal'], $posted->id);
        $this->assertSame('برگشت از فروش', FiscalClosing::label($posted));
        $this->invalid(fn () => app(Ledger::class)->reverse($posted->id, $this->date, 'درخواست معکوس کردن سند متصل'));
        $this->assertArrayNotHasKey('returns', app(FiscalClosing::class)->inspect($this->year)->blocks);
        $this->assertSame('paid', app(CollectionDirectory::class)->summaries([$sale->id])[$sale->id]['status']);
        $this->actingAs(User::factory()->create()->givePermissionTo(['panel.access', 'sales.view']));
        $this->expectException(HttpException::class);
        $this->returns->post($input, $token, $plan['digest']);
    }

    public function test_terms_requires_dispatch_rechecks_open_amount_and_restocks_atomically(): void
    {
        $sale = $this->terms();
        $input = ['item_id' => $sale->items()->sole()->id, 'quantity' => 2, 'reason' => 'عودت سالم', 'date' => $this->date];
        $this->invalid(fn () => $this->returns->preview($input));
        $order = $sale->fulfillmentOrder;
        $flow = app(FulfillInvoice::class);
        foreach (['start' => [], 'quantity' => ['line' => $order->lines()->sole()->id, 'quantity' => 2], 'finish' => [], 'pack' => ['packages' => 1], 'ship' => ['method' => 'pickup']] as $step => $data) {
            $order = $flow->change($order->id, $order->version, $step, $data);
        }
        $this->assertSame('debt', $this->returns->directory($this->year)['rows'][0]['status']);
        $plan = $this->returns->preview($input);
        $this->invalid(fn () => app(RecordReturn::class)->handle((string) Str::uuid(), $input['item_id'], 1, 'عودت سالم', 'cash', true));
        $owner = auth()->user();
        $this->actingAs(User::factory()->create()->givePermissionTo(['sales.view', 'panel.access', 'accounting.view', 'accounting.manage', 'accounting-collections.view', 'accounting-collections.manage', 'accounting-posting.manage']));
        try {
            $this->returns->post($input, (string) Str::uuid(), $plan['digest']);
            $this->fail('Missing sales.manage grant was ignored.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        } finally {
            $this->actingAs($owner);
        }
        $collections = app(CollectionSettlement::class);
        $pay = ['date' => $this->date, 'allocations' => [['sale_id' => $sale->id, 'amount' => 100000]], 'payments' => [['method' => 'cash', 'amount' => 100000]]];
        $collections->post($pay, (string) Str::uuid(), $collections->preview($pay)['digest']);
        $token = (string) Str::uuid();
        $this->invalid(fn () => $this->returns->post($input, $token, $plan['digest']));
        $this->assertDatabaseCount('sale_returns', 0);
        $input['quantity'] = 1;
        $plan = $this->returns->preview($input);
        $this->assertSame(['4001', '1201'], array_column($plan['lines'], 'code'));
        // A failure in the physical receipt must roll back even the already numbered journal.
        DB::table('stock_balances')->where('warehouse_id', $this->warehouse)->update(['quantity' => 1000000000]);
        $this->invalid(fn () => $this->returns->post($input, $token, $plan['digest']));
        $this->assertDatabaseCount('sale_returns', 0);
        $this->assertDatabaseCount('accounting_journals', 2);
        $this->assertSame(0, $sale->items()->sole()->returned_quantity);
        DB::table('stock_balances')->where('warehouse_id', $this->warehouse)->update(['quantity' => 28]);
        $result = $this->returns->post($input, $token, $plan['digest']);
        $this->assertSame($result, $this->returns->post($input, $token, $plan['digest']));
        $this->assertDatabaseHas('sale_returns', ['refund_method' => 'debt', 'refund_toman' => 100000]);
        $this->assertDatabaseCount('stock_movements', 3);
        $row = app(CollectionDirectory::class)->summaries([$sale->id])[$sale->id];
        $this->assertSame([200000, 100000, 100000, 0, 'paid'], [$row['gross'], $row['total'], $row['received'], $row['open'], $row['status']]);
        $this->invalid(fn () => $collections->preview($pay));
        $filters = ['from' => $this->date, 'to' => $this->date];
        $dashboard = app(SalesDashboardReport::class)->handle($filters);
        $this->assertSame(0, $dashboard['totals']['refunds']);
        $this->assertSame(100000, $dashboard['totals']['returnAmount']);
        $this->assertSame([], app(SalesDashboardTable::class)->rows($dashboard, ['view' => 'payments', 'paymentTab' => 'refunds']));
        $this->assertSame('debt', collect($dashboard['events'])->firstWhere('type', 'return')['method']);
        $summary = app(SalesReport::class)->handle($filters + ['channel' => 'all', 'warehouse' => ''])['totals'];
        $this->assertSame([0, 100000, 100000], [$summary['refunds'], $summary['debt_reductions'], $summary['net']]);
        $profile = app(CustomerSalesHistory::class)->summary($sale->customer_id);
        $this->assertSame([0, 100000, 100000], [$profile['refunds'], $profile['debt_reductions'], $profile['net']]);
    }

    public function test_card_refund_checks_date_bank_trace_and_source_even_with_same_day_other_events(): void
    {
        $sale = app(RecordSale::class)->handle((string) Str::uuid(), $this->warehouse, null, $this->items, 'pos', 'cash');
        $pos = app(PosPosting::class);
        $pos->post($sale->id, null, null, $pos->preview($sale->id, null, null)['digest']);
        $bank = DB::table('accounting_dimensions')->insertGetId(['book_id' => 1, 'code' => '902', 'name' => 'جاری آزمون', 'type' => 'detail', 'detail_groups' => '["bank"]']);
        $record = fn () => app(RecordReturn::class)->handle((string) Str::uuid(), $sale->items()->sole()->id, 1, 'مرجوعی', 'card', true);
        $input = ['date' => $this->date, 'return_id' => $record()->id, 'bank' => $bank, 'reference' => 'کد۴۲A'];
        $this->invalid(fn () => $this->returns->preview(['date' => '1405/01/01'] + $input));
        $this->invalid(fn () => $this->returns->preview(['bank' => null] + $input));
        $this->invalid(fn () => $this->returns->preview(['reference' => ''] + $input));
        $plan = $this->returns->preview($input);
        $this->assertSame(['4001', '1102'], array_column($plan['lines'], 'code'));
        $this->returns->post($input, (string) Str::uuid(), $plan['digest']);
        $this->invalid(fn () => $this->returns->preview(['return_id' => $record()->id, 'reference' => 'کد42a'] + $input));
        $this->assertDatabaseCount('accounting_sale_returns', 1);
        $this->assertDatabaseCount('stock_movements', 4);
    }

    public function test_legacy_record_stays_out_of_queue_and_cannot_be_submitted_directly(): void
    {
        $sale = app(RecordSale::class)->handle((string) Str::uuid(), $this->warehouse, null, $this->items, 'pos', 'cash');
        $pos = app(PosPosting::class);
        $pos->post($sale->id, null, null, $pos->preview($sale->id, null, null)['digest']);
        $event = app(RecordReturn::class)->handle((string) Str::uuid(), $sale->items()->sole()->id, 1, 'مرجوعی قدیمی', 'cash', true);
        DB::table('accounting_sale_return_baselines')->update(['last_legacy_id' => $event->id]);
        $this->assertFalse(SaleReturns::hasPending($this->year));
        $this->assertSame([], $this->returns->directory()['rows']);
        $this->invalid(fn () => $this->returns->preview(['date' => $this->date, 'return_id' => $event->id]));
        $this->assertSame('review', app(CollectionDirectory::class)->summaries([$sale->id])[$sale->id]['status']);
    }

    public function test_disabled_sales_cannot_list_or_post_returns(): void
    {
        config(['vira.modules.Sales.enabled' => false]);
        $this->expectException(HttpException::class);
        $this->returns->directory($this->year);
    }
}

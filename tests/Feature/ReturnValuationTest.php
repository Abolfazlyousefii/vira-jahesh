<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Accounting\Actions\Ledger;
use Modules\Accounting\Actions\ReturnValuation;
use Modules\Accounting\Actions\SaleReturns;
use Modules\Accounting\Actions\StockValuation;
use Modules\Accounting\Actions\ValuationPosting;
use Modules\Accounting\Actions\ValuationReplay;
use Modules\Catalog\Models\Product;
use Modules\Inventory\Actions\StockLedger;
use Modules\Inventory\Models\Warehouse;
use Modules\Sales\Actions\RecordReturn;
use Modules\Sales\Actions\RecordSale;
use Modules\Sales\Livewire\FulfillmentDesk;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class ReturnValuationTest extends TestCase
{
    use RefreshDatabase;

    private int $year;

    private int $warehouse;

    private int $product;

    private const DATE = '1405/09/29';

    private const ISO = '2026-12-20';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now('Asia/Tehran')->setDate(2026, 12, 20)->setTime(12, 0));
        $this->seed();
        $this->actingAs(User::factory()->create()->assignRole('owner'));
        $this->year = app(Ledger::class)->openYear('سال آزمون', '1405/01/01', '1405/12/29');
        $this->product = Product::create(['sku' => '11100000501', 'name' => 'قاب', 'price_toman' => 200, 'unit' => 'عدد', 'is_active' => true])->id;
        $this->warehouse = Warehouse::firstOrCreate(['name' => 'انبار آزمون'])->id;
        foreach ([100, 101] as $basis) {
            app(StockLedger::class)->adjust($this->warehouse, $this->product, 2, 'موجودی آغازین');
            app(ValuationPosting::class)->basis($this->year, DB::table('stock_movements')->max('id'), $basis, 'صورت شمارش');
        }
    }

    private function sale(): int
    {
        $sale = app(RecordSale::class)->handle((string) Str::uuid(), $this->warehouse, null, [['product_id' => $this->product, 'quantity' => 3]], 'direct', 'cash');
        Livewire::test(FulfillmentDesk::class, ['desk' => 'finance'])->call('selectOrder', $sale->fulfillmentOrder->id)->set('review', 'تأیید')->call('previewPosting')->assertHasNoErrors()->call('save', 'approve')->assertHasNoErrors();

        return $sale->items()->sole()->id;
    }

    private function refund(int $item): int
    {
        return app(RecordReturn::class)->handle((string) Str::uuid(), $item, 1, 'برگشت', 'cash', true)->id;
    }

    public function test_purchase_return_prices_the_pool_before_rounding_and_rejects_an_unpriced_pool(): void
    {
        $service = app(ReturnValuation::class);
        $return = fn () => $service->purchase($this->year, $this->warehouse, [$this->product => 3], true);
        $this->assertSame([$this->product => 302], DB::transaction($return));
        app(StockLedger::class)->adjust($this->warehouse, $this->product, 1, 'شمارش');
        $this->expectException(ValidationException::class);
        DB::transaction($return);
    }

    public function test_partial_refunds_recover_exact_historical_cost_even_when_finance_posts_out_of_order(): void
    {
        $item = $this->sale();
        $service = app(ValuationPosting::class);
        $ids = [DB::table('stock_movements')->max('id')];
        $preview = $service->preview($this->year, $ids, self::DATE);
        $service->post($this->year, $ids, self::DATE, $preview['digest']);
        $returns = [$this->refund($item), $this->refund($item), $this->refund($item)];
        $costs = [];
        foreach (array_reverse($returns) as $id) {
            $result = app(ReturnValuation::class)->sale($item, 1, $id, self::ISO);
            $costs[] = $result['cost'];
            $this->assertSame([$result['cost'], 0], array_column($result['rows'], 'debit'));
            $this->assertSame([0, $result['cost']], array_column($result['rows'], 'credit'));
            $this->assertSame(['1301', '5001'], array_map(fn ($r) => DB::table('accounting_accounts')->find($r['account_id'])->code, $result['rows']));
        }
        $this->assertSame([100, 101, 101], $costs);
        $this->assertSame(402, app(StockValuation::class)->report($this->year)['value']);
        $this->expectException(ValidationException::class);
        app(ReturnValuation::class)->sale($item, 1, $returns[0], '2026-12-19');
    }

    public function test_purchase_return_requires_the_posted_cost_to_match_the_actual_issue(): void
    {
        $period = (object) ['id' => 1, 'starts_on' => '2026-03-21'];
        $base = ['day' => self::ISO, 'item' => 1, 'wh' => 1];
        $moves = [
            $base + ['id' => 1, 'delta' => 4, 'kind' => 'buy', 'receipt' => null, 'price' => 101],
            $base + ['id' => 2, 'delta' => -3, 'kind' => 'purchase_return', 'purchaseReturn' => 33],
        ];
        $returns = [33 => [1 => ['wh' => 1, 'qty' => 3, 'cost' => 303, 'journal' => 2, 'number' => 55]]];
        $report = fn ($linked) => (new ValuationReplay($period, true, [1 => []], [1 => 'انبار'], [], [], [], [], [], $linked))->run($moves, []);
        $result = $report($returns);
        $this->assertSame(101, $result['value']);
        $this->assertSame([], $result['exceptions']);
        $this->assertSame(2, $result['rows'][1]['journal']);
        try {
            (new ValuationReplay($period, true, [1 => []], [1 => 'انبار'], [], [], [], [], [], $returns))->run([], []);
            $this->fail('A posted purchase return without its warehouse movement was accepted.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('valuation', $e->errors());
        }
        $returns[33][1]['cost']--;
        $this->expectException(ValidationException::class);
        $report($returns);
    }

    public function test_cost_posted_after_financial_refund_offsets_it_once_and_rejects_stale_preview(): void
    {
        $item = $this->sale();
        $service = app(ValuationPosting::class);
        $ids = [DB::table('stock_movements')->max('id')];
        $old = $service->preview($this->year, $ids, self::DATE);
        $refund = app(SaleReturns::class);
        $post = function () use ($item, $refund) {
            $input = ['return_id' => $this->refund($item), 'date' => self::DATE];
            $refund->post($input, (string) Str::uuid(), $refund->preview($input)['digest']);
        };
        $post();
        try {
            $service->post($this->year, $ids, self::DATE, $old['digest']);
            $this->fail('Stale cost preview accepted.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('valuation', $e->errors());
        }
        $before = app(StockValuation::class)->report($this->year);
        $period = DB::table('accounting_years')->find($this->year);
        config(['vira.modules.Inventory.enabled' => false]);
        $this->assertNotNull(ValuationPosting::closingCheck($period, false)['block']);
        config(['vira.modules.Inventory.enabled' => true]);
        $this->assertSame(101, $before['pending'][0]['returnCost']);
        $this->assertSame(199, $before['estimated']);
        $this->assertSame(0, $before['confirmed']);
        $preview = $service->preview($this->year, $ids, self::DATE);
        $this->assertSame(201, $preview['net']);
        $this->assertSame([302, 0, 101, 0], array_column($preview['lines'], 'debit'));
        $journal = $service->post($this->year, $ids, self::DATE, $preview['digest']);
        $this->assertSame($journal->id, $service->post($this->year, $ids, self::DATE, $preview['digest'])->id);
        $after = app(StockValuation::class)->report($this->year);
        $this->assertNull(ValuationPosting::closingCheck($period, false)['block']);
        $this->assertSame($journal->id, $after['corrections'][0]['journal']);
        $this->assertSame([201, 199, 201], [$after['cogs'], $after['confirmed'], $after['value']]);
        $post();
        $post();
        $all = app(StockValuation::class)->report($this->year);
        $this->assertSame([0, 0, 402, 0], [$all['cogs'], $all['confirmed'], $all['value'], $all['book']]);
        $this->assertSame([], $all['exceptions']);
    }

    public function test_prior_year_returns_require_historical_cost_and_use_the_financial_year_of_the_refund(): void
    {
        $item = $this->sale();
        $ids = [DB::table('stock_movements')->max('id')];
        $next = app(Ledger::class)->openYear('دوره بعد', '1406/01/01', '1406/12/29');
        $id = $this->refund($item);
        $this->travelTo(now('Asia/Tehran')->setDate(2027, 3, 25)->setTime(12, 0));
        $input = ['return_id' => $id, 'date' => Ledger::jalali('2027-03-25')];
        $refund = app(SaleReturns::class);
        try {
            $refund->preview($input);
            $this->fail('Missing prior-year cost was carried forward.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('valuation', $e->errors());
        }
        $cost = app(ValuationPosting::class);
        $cost->post($this->year, $ids, self::DATE, $cost->preview($this->year, $ids, self::DATE)['digest']);
        $refund->post($input, (string) Str::uuid(), $refund->preview($input)['digest']);
        $this->getJson('/panel/accounting/valuation?year='.$next)
            ->assertOk()->assertJsonPath('confirmed', -99)->assertJsonPath('cogs', -101)
            ->assertJsonPath('corrections.0.date', $input['date'])->assertJsonPath('corrections.0.revenue', -200)
            ->assertJsonPath('corrections.0.qty', -1)->assertJsonPath('rows', []);
        $this->getJson('/panel/accounting/valuation?year='.$this->year)
            ->assertOk()->assertJsonPath('confirmed', 298)->assertJsonPath('cogs', 302)
            ->assertJsonPath('corrections', [])->assertJsonPath('value', 201);
        $this->assertDatabaseCount('stock_movements', 4);
    }

    public function test_return_costs_are_private_when_a_module_or_write_grant_is_missing(): void
    {
        $price = app(ReturnValuation::class);
        $calls = [
            fn () => $price->purchase($this->year, $this->warehouse, [$this->product => 1]),
            fn () => $price->sale(1, 1, 1, self::ISO),
        ];
        $staff = User::factory()->create();
        $staff->givePermissionTo(['panel.access', 'inventory.view', 'sales.view', 'accounting.view', 'accounting-collections.view', 'accounting-purchases.view']);
        foreach ([true, false] as $available) {
            $this->actingAs($available ? $staff : User::factory()->create()->assignRole('owner'));
            config(['vira.modules.Accounting.enabled' => $available]);
            foreach ($calls as $call) {
                try {
                    $call();
                    $this->fail('Unauthorized return costs exposed.');
                } catch (HttpException $e) {
                    $this->assertSame($available ? 403 : 404, $e->getStatusCode());
                }
            }
        }
    }
}

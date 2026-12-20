<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Accounting\Actions\FiscalClosing;
use Modules\Accounting\Actions\JournalArchive;
use Modules\Accounting\Actions\Ledger;
use Modules\Accounting\Actions\PostingRules;
use Modules\Accounting\Actions\ValuationPosting;
use Modules\Accounting\Livewire\AccountingPage;
use Modules\Accounting\Livewire\PostingRulesPage;
use Modules\Catalog\Models\Product;
use Modules\Inventory\Actions\StockLedger;
use Modules\Inventory\Models\Warehouse;
use Modules\Sales\Actions\RecordSale;
use Modules\Sales\Livewire\FulfillmentDesk;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class ValuationPostingTest extends TestCase
{
    use RefreshDatabase;

    private int $year;

    private Product $product;

    private int $warehouse;

    private int $opening;

    private const DATE = '1405/09/29';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now('Asia/Tehran')->setDate(2026, 12, 20)->setTime(12, 0));
        $this->seed();
        $this->actingAs(User::factory()->create()->assignRole('owner'));
        $this->year = app(Ledger::class)->openYear('سال آزمون', '1405/01/01', '1405/12/29');
        $this->product = Product::create(['sku' => '11100000501', 'name' => 'قاب', 'price_toman' => 200000, 'unit' => 'عدد', 'is_active' => true]);
        $this->warehouse = Warehouse::firstOrCreate(['name' => 'انبار آزمون'])->id;
        app(StockLedger::class)->adjust($this->warehouse, $this->product->id, 100, 'موجودی آغازین');
        $this->opening = DB::table('stock_movements')->sole()->id;
    }

    private function sale(int $quantity = 10, bool $post = true): int
    {
        $sale = app(RecordSale::class)->handle((string) Str::uuid(), $this->warehouse, null, [['product_id' => $this->product->id, 'quantity' => $quantity]], 'direct', 'cash');
        if ($post) {
            Livewire::test(FulfillmentDesk::class, ['desk' => 'finance'])->call('selectOrder', $sale->fulfillmentOrder->id)->set('review', 'تأیید')->call('previewPosting')->assertHasNoErrors()->call('save', 'approve')->assertHasNoErrors();
        }

        return DB::table('stock_movements')->where('reference', 'sale:'.$sale->id)->sole()->id;
    }

    private function reject(callable $attempt): void
    {
        try {
            $attempt();
            $this->fail('Invalid valuation input accepted.');
        } catch (ValidationException $e) {
            $this->assertNotEmpty($e->errors());
        }
    }

    public function test_preview_and_atomic_post_keep_stock_unchanged_and_survive_retry(): void
    {
        $service = app(ValuationPosting::class);
        $service->basis($this->year, $this->opening, 120000, 'مانده تأییدشده');
        $this->assertDatabaseCount('accounting_journals', 0);
        $ids = [$this->sale(20), $this->sale(30)];
        $this->assertArrayHasKey('valuation', app(FiscalClosing::class)->inspect($this->year)->blocks);
        $quote = $service->preview($this->year, $ids, self::DATE);
        $this->assertSame(6000000, $quote['amount']);
        $this->assertSame(['5001', '1301'], array_column($quote['lines'], 'code'));
        $this->assertDatabaseCount('accounting_journals', 2);
        $this->reject(fn () => $service->post($this->year, [$ids[0]], self::DATE, $quote['digest']));
        $this->assertDatabaseCount('accounting_valuation_issues', 0);
        $journal = $service->post($this->year, $ids, self::DATE, $quote['digest']);
        $this->assertSame('posted', $journal->status);
        $this->assertSame($journal->id, $service->post($this->year, array_reverse($ids), self::DATE, $quote['digest'])->id);
        $this->assertSame(1, app(JournalArchive::class)->query($this->year, ['source' => 'valuation'])->count());
        $this->assertSame(0, app(JournalArchive::class)->query($this->year, ['source' => 'manual'])->count());
        $this->assertSame('بهای تمام‌شده فروش', FiscalClosing::label($journal));
        $this->assertArrayNotHasKey('valuation', app(FiscalClosing::class)->inspect($this->year)->blocks);
        $this->assertDatabaseCount('stock_movements', 3);
        $this->assertDatabaseHas('stock_balances', ['warehouse_id' => $this->warehouse, 'quantity' => 50]);
        $this->assertDatabaseCount('accounting_valuation_issues', 2);
        $this->assertDatabaseCount('accounting_journals', 3);
        $this->assertDatabaseHas('accounting_lines', ['journal_id' => $journal->id, 'debit' => 6000000]);
        $this->assertDatabaseHas('accounting_lines', ['journal_id' => $journal->id, 'credit' => 6000000]);
        $this->reject(fn () => $service->preview($this->year, $ids, self::DATE));
        $this->reject(fn () => app(Ledger::class)->reverse($journal->id, self::DATE, 'معکوس مستقیم'));
    }

    public function test_basis_is_positive_single_use_and_issues_must_be_recognized_in_the_open_period(): void
    {
        $service = app(ValuationPosting::class);
        $id = $this->sale();
        $this->reject(fn () => $service->preview($this->year, [$id], self::DATE));
        $this->reject(fn () => $service->basis($this->year, $this->opening, 0, 'مبنا'));
        $this->reject(fn () => $service->basis($this->year, $this->opening, 10, ' '));
        $this->reject(fn () => $service->basis($this->year, $id, 10, 'مبنا'));
        $service->basis($this->year, $this->opening, 120000, 'صورت شمارش');
        $this->reject(fn () => $service->basis($this->year, $this->opening, 130000, 'تغییر'));
        $this->reject(fn () => $service->preview($this->year, [$id], '1405/09/28'));
        $this->reject(fn () => $service->preview($this->year, [$id], '1405/09/30'));
        $this->reject(fn () => $service->preview($this->year, [$id, $id], self::DATE));
        $this->reject(fn () => $service->preview($this->year, [$id, $this->sale(2, false)], self::DATE));
        $quote = $service->preview($this->year, [$id], self::DATE);
        DB::table('accounting_years')->where('id', $this->year)->update(['closed_at' => now()]);
        $this->reject(fn () => $service->post($this->year, [$id], self::DATE, $quote['digest']));
        $this->assertDatabaseCount('accounting_valuation_issues', 0);
    }

    public function test_revenue_and_dispatch_in_different_years_require_recorded_review_without_bypassing_same_year_issues(): void
    {
        $ledger = app(Ledger::class);
        $ledger->openYear('سال بعد', '1406/01/01', '1406/12/29');
        app(ValuationPosting::class)->basis($this->year, $this->opening, 50000, 'گزارش مبنا');
        $issue = $this->sale();
        $closer = User::factory()->create()->givePermissionTo(['panel.access', 'accounting.view', 'accounting-settings.manage', 'accounting-posting.manage']);
        $this->actingAs($closer);
        $closing = app(FiscalClosing::class);
        $current = $closing->inspect($this->year);
        $this->assertArrayHasKey('valuation', $current->blocks);
        $this->reject(fn () => $ledger->rollover($this->year, $current->equityId, $current->digest, 'بررسی', true));

        // A linked sale was recognized in this fiscal year but goods leave after its cutoff.
        DB::table('stock_movements')->where('id', $issue)->update(['created_at' => '2027-03-26 12:00:00']);
        $review = $closing->inspect($this->year);
        $this->assertSame([], $review->blocks);
        $this->assertNotNull($review->valuationWarning);
        $this->reject(fn () => $ledger->rollover($this->year, $review->equityId, $review->digest, 'بدون تأیید'));
        $this->assertDatabaseCount('accounting_rollovers', 0);
        Livewire::withQueryParams(['tab' => 'years', 'year' => $this->year])->test(AccountingPage::class)
            ->assertSee('مغایرت بهای فروش')->call('reviewRollover')
            ->set('closingReason', 'تطبیق خروج پس از تاریخ قطع')->set('accepted', true)
            ->call('confirmRollover')->assertHasErrors('rollover')
            ->set('valuationAccepted', true)->call('confirmRollover')->assertHasNoErrors();
        $this->assertNotNull(DB::table('accounting_rollovers')->value('valuation_review'));
        $this->assertDatabaseCount('accounting_valuation_issues', 0);
    }

    public function test_absent_inventory_keeps_the_ledger_available_and_warns_on_unmatched_cost(): void
    {
        app(ValuationPosting::class)->basis($this->year, $this->opening, 50000, 'گزارش مبنا');
        $this->sale();
        config(['vira.modules.Inventory.enabled' => false]);
        $plan = app(FiscalClosing::class)->inspect($this->year);
        $this->assertArrayNotHasKey('valuation', $plan->blocks);
        $this->assertNotNull($plan->valuationWarning);
        $this->assertDatabaseCount('accounting_rollovers', 0);
    }

    public function test_simulation_rule_is_not_live_and_newly_approved_cost_mapping_invalidates_old_preview(): void
    {
        $service = app(ValuationPosting::class);
        $service->basis($this->year, $this->opening, 50000, 'مبنای افتتاحیه');
        $id = $this->sale();
        DB::table('accounting_rule_versions')->insert(['book_id' => 1, 'operation' => 'cost', 'revision' => 1, 'enabled' => true, 'accounts' => '{"cost":"5001","stock":"1301"}', 'prefix' => 'قدیمی', 'user_id' => auth()->id(), 'created_at' => now()]);
        $this->assertNull(app(PostingRules::class)->resolve('cost')->id);
        $quote = $service->preview($this->year, [$id], self::DATE);
        Livewire::test(PostingRulesPage::class)->call('choose', 'cost')->set('prefix', 'تأیید جدید')->call('preview')->call('publish')->assertHasNoErrors();
        $this->reject(fn () => $service->post($this->year, [$id], self::DATE, $quote['digest']));
        $new = $service->preview($this->year, [$id], self::DATE);
        $journal = $service->post($this->year, [$id], self::DATE, $new['digest']);
        $this->assertStringContainsString('تأیید جدید', $journal->description);
        $this->assertSame(DB::table('accounting_rule_versions')->max('id'), $journal->rule_version_id);
    }

    public function test_future_first_period_rejects_an_early_opening_basis(): void
    {
        DB::table('accounting_years')->where('id', $this->year)->update(['starts_on' => '2027-01-01']);
        $this->reject(fn () => app(ValuationPosting::class)->basis($this->year, $this->opening, 100, 'مبنای تأییدشده'));
        $this->assertDatabaseCount('accounting_valuation_bases', 0);
    }

    public function test_revoked_access_and_disabled_modules_reject_every_write_without_side_effects(): void
    {
        $service = app(ValuationPosting::class);
        $owner = auth()->user();
        $this->actingAs(User::factory()->create()->givePermissionTo(['panel.access', 'sales.view', 'inventory.view', 'accounting.view', 'accounting.manage', 'accounting-posting.manage', 'accounting-valuation.view']));
        foreach (['permissions', 'Inventory', 'Sales', 'Accounting'] as $boundary) {
            if ($boundary !== 'permissions') {
                $this->actingAs($owner);
                config(['vira.modules.'.$boundary.'.enabled' => false]);
            }
            foreach ([fn () => $service->basis($this->year, $this->opening, 100, 'مانده'), fn () => $service->preview($this->year, [1], self::DATE), fn () => $service->post($this->year, [1], self::DATE, 'invalid')] as $attempt) {
                try {
                    $attempt();
                    $this->fail('Missing authorization.');
                } catch (HttpException $e) {
                    $this->assertContains($e->getStatusCode(), [403, 404]);
                }
            }
            if ($boundary !== 'permissions') {
                config(['vira.modules.'.$boundary.'.enabled' => true]);
            }
        }
        $this->assertDatabaseCount('accounting_valuation_bases', 0);
        $this->assertDatabaseCount('accounting_journals', 0);
    }
}

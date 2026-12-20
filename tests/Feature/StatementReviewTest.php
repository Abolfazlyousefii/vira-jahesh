<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Accounting\Actions\CashFlowStatement;
use Modules\Accounting\Actions\FinancialPosition;
use Modules\Accounting\Actions\FiscalClosing;
use Modules\Accounting\Actions\Ledger;
use Modules\Accounting\Actions\PartyLedgerReport;
use Modules\Accounting\Actions\StatementDesk;
use Modules\Accounting\Actions\StatementReview;
use Modules\Accounting\Actions\ValuationPosting;
use Modules\Catalog\Models\Product;
use Modules\Inventory\Actions\StockLedger;
use Modules\Inventory\Models\Warehouse;
use Modules\Sales\Actions\RecordSale;
use Modules\Sales\Livewire\FulfillmentDesk;
use stdClass;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class StatementReviewTest extends TestCase
{
    use RefreshDatabase;

    private int $year;

    private array $ids;

    private stdClass $period;

    private const TABLE = 'accounting_statement_reviews';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-10-25 21:15:00', 'UTC'));
        $this->seed();
        $this->actingAs(User::factory()->create(['name' => 'حسابدار نمونه'])->assignRole('owner'));
        $this->year = app(Ledger::class)->openYear('دورهٔ مالی', '1405/01/01', '1405/12/29');
        $this->period = app(PartyLedgerReport::class)->period($this->year);
        $this->ids = DB::table('accounting_accounts')->where('book_id', 1)->pluck('id', 'code')->all();
    }

    private function entry(int $debit = 1101, int $credit = 3001, bool $post = true): stdClass
    {
        $ledger = app(Ledger::class);
        $draft = $ledger->save(null, (string) Str::uuid(), 0, '1405/01/12', 'سند نمونه', [
            ['account_id' => $this->ids[$debit], 'debit' => 13500],
            ['account_id' => $this->ids[$credit], 'credit' => 13500],
        ]);

        return $post ? $ledger->post($draft->id, $draft->version) : $draft;
    }

    private function inspect(): array
    {
        return app(StatementReview::class)->inspect($this->period,
            app(FinancialPosition::class)->report($this->period), app(CashFlowStatement::class)->report($this->period));
    }

    private function rejected(callable $run, ?int $status = null): void
    {
        try {
            $run();
            $this->fail('Expected statement review to be refused.');
        } catch (ValidationException $e) {
            $this->assertNull($status);
            $this->assertNotEmpty($e->errors());
        } catch (HttpException $e) {
            $this->assertSame($status, $e->getStatusCode());
        }
    }

    public function test_review_of_open_year_is_idempotent_and_does_not_close_or_change_the_ledger(): void
    {
        $this->entry();
        $action = app(StatementReview::class);
        $review = $this->inspect();
        $this->assertSame([], $review['blocks']);
        $this->assertTrue($review['canReview']);
        $this->assertNull($review['current']);
        $this->assertNull($review['previous']);
        $this->assertNotEmpty($review['warnings']);
        foreach ([' ', str_repeat('ر', 256)] as $note) {
            $this->rejected(fn () => $action->confirm($this->year, $review['digest'], $note));
        }
        $this->rejected(fn () => $action->confirm($this->year, 'stale', 'بازبینی'));
        $this->assertDatabaseCount(self::TABLE, 0);
        $action->confirm($this->year, $review['digest'], ' بازبینی اولیه ');
        $action->confirm($this->year, $review['digest'], 'بازبینی اولیه');
        $this->rejected(fn () => $action->confirm($this->year, $review['digest'], 'توضیح جایگزین'));
        $this->assertDatabaseCount(self::TABLE, 1);
        $current = $this->inspect()['current'];
        $this->assertSame('بازبینی اولیه', $current['note']);
        $this->assertSame('حسابدار نمونه', $current['actor']);
        $this->assertSame(Ledger::jalali('2026-10-26'), $current['date']);
        $this->assertDatabaseCount('accounting_journals', 1);
        $this->assertDatabaseCount('accounting_lines', 2);
        $this->assertDatabaseHas('accounting_years', ['id' => $this->year, 'closed_at' => null, 'next_number' => 2]);
    }

    public function test_open_items_draft_and_scope_cannot_be_bypassed_by_submitting_a_prior_digest(): void
    {
        $action = app(StatementReview::class);
        $empty = $this->inspect();
        $this->assertNotEmpty($empty['blocks']);
        $this->rejected(fn () => $action->confirm($this->year, $empty['digest'], 'دورهٔ خالی'));
        $this->entry();
        $ready = $this->inspect();
        $this->entry(1102, 4001, false);
        $this->assertNotEmpty($this->inspect()['blocks']);
        $this->rejected(fn () => $action->confirm($this->year, $ready['digest'], 'بازبینی'));
        $this->rejected(fn () => $action->confirm(0, $ready['digest'], 'بازبینی'), 404);
        $this->period = app(PartyLedgerReport::class)->period($this->year, '1405/02/01');
        $this->rejected(fn () => $this->inspect(), 404);
        $this->assertDatabaseCount(self::TABLE, 0);
    }

    public function test_non_cash_posting_and_manual_cash_classification_invalidate_prior_review_without_overwriting_it(): void
    {
        $journal = $this->entry();
        $action = app(StatementReview::class);
        $original = $this->inspect();
        $action->confirm($this->year, $original['digest'], 'بررسی یک');
        $this->entry(1301, 3001);
        $new = $this->inspect();
        $this->assertNotSame($original['digest'], $new['digest']);
        $this->assertNull($new['current']);
        $this->assertSame('بررسی یک', $new['previous']['note']);
        $this->rejected(fn () => $action->confirm($this->year, $original['digest'], 'بررسی یک'));
        $action->confirm($this->year, $new['digest'], 'بررسی دو');
        DB::table('accounting_cash_classifications')->insert([
            'journal_id' => $journal->id, 'category' => 'investing', 'reason' => 'اصلاح طبقه‌بندی',
            'user_id' => auth()->id(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $last = $this->inspect();
        $this->assertNull($last['current']);
        $this->assertSame('بررسی دو', $last['previous']['note']);
        $this->rejected(fn () => $action->confirm($this->year, $new['digest'], 'بررسی دو'));
        $action->confirm($this->year, $last['digest'], 'بررسی سه');
        $this->assertSame('بررسی سه', $this->inspect()['current']['note']);
        $this->assertDatabaseCount(self::TABLE, 3);
    }

    public function test_unclassified_movements_and_independent_statement_checks_prevent_signoff_even_when_net_is_zero(): void
    {
        $this->entry(1101, 3002);
        $this->entry(3002, 1101);
        $action = app(StatementReview::class);
        $blocked = $this->inspect();
        $this->assertNotEmpty($blocked['blocks']);
        $this->rejected(fn () => $action->confirm($this->year, $blocked['digest'], 'مبلغ خالص صفر است'));
        $cash = app(CashFlowStatement::class)->report($this->period);
        $position = app(FinancialPosition::class)->report($this->period);
        $this->assertSame(0, $cash['groups']['unclassified']['net']);
        $cash['groups']['unclassified']['rows'] = [];
        $cash['closing']++;
        $this->assertNotEmpty($action->inspect($this->period, $position, $cash)['blocks']);
        $cash['closing']--;
        $position['profit']++;
        $this->assertNotEmpty($action->inspect($this->period, $position, $cash)['blocks']);
        $this->assertDatabaseCount(self::TABLE, 0);
    }

    public function test_two_opposite_journal_errors_do_not_pass_even_when_the_book_as_a_whole_balances(): void
    {
        $first = $this->entry();
        $second = $this->entry();
        // Simulate two legacy entries whose errors cancel each other at account level.
        foreach ([$first->id => 13000, $second->id => 14000] as $journal => $amount) {
            DB::table('accounting_lines')->where('journal_id', $journal)->where('debit', '>', 0)->update(['debit' => $amount]);
        }
        $this->assertSame(0, app(FinancialPosition::class)->report($this->period)['difference']);
        $snapshot = $this->inspect();
        $this->assertNotEmpty($snapshot['blocks']);
        $this->rejected(fn () => app(StatementReview::class)->confirm($this->year, $snapshot['digest'], 'بررسی'));
    }

    public function test_a_posting_outside_its_own_fiscal_year_blocks_review_even_if_it_is_absent_from_the_report(): void
    {
        $this->entry();
        $bad = $this->entry();
        DB::table('accounting_journals')->where('id', $bad->id)->update(['document_date' => '2028-01-02']);
        $snapshot = $this->inspect();
        $this->assertNotEmpty($snapshot['blocks']);
        $this->rejected(fn () => app(StatementReview::class)->confirm($this->year, $snapshot['digest'], 'بررسی'));
    }

    public function test_return_to_automatic_classification_and_fiscal_rollover_each_require_a_fresh_review(): void
    {
        $journal = $this->entry();
        $action = app(StatementReview::class);
        $original = $this->inspect();
        $action->confirm($this->year, $original['digest'], 'اولیه');
        $input = ['year' => $this->year, 'journal' => $journal->id, 'reason' => 'بررسی منشأ'];
        $desk = app(StatementDesk::class);
        $desk->classify($input + ['group' => 'operating']);
        $revision = CashFlowStatement::revision(DB::table('accounting_cash_classifications')->sole());
        $desk->classify($input + ['group' => 'auto', 'revision' => $revision]);
        $updated = $this->inspect();
        $this->assertNull($updated['current']);
        $this->assertNotSame($updated['digest'], $original['digest']);
        $action->confirm($this->year, $updated['digest'], 'اصلاح');
        $ledger = app(Ledger::class);
        $ledger->openYear('سال دوم', '1406/01/01', '1406/12/29');
        $plan = app(FiscalClosing::class)->inspect($this->year);
        $run = $ledger->rollover($this->year, $plan->equityId, $plan->digest, 'انتقال');
        $this->period = app(PartyLedgerReport::class)->period($this->year);
        $closed = $this->inspect();
        $this->assertNull($closed['current']);
        $this->assertSame('اصلاح', $closed['previous']['note']);
        $this->assertSame([], $closed['blocks']);
        $action->confirm($this->year, $closed['digest'], 'پس از بستن سال');
        $this->assertSame('پس از بستن سال', $this->inspect()['current']['note']);
        $this->assertDatabaseCount(self::TABLE, 3);
        $this->assertDatabaseHas('accounting_rollovers', ['id' => $run->id, 'source_id' => $this->year]);
    }

    public function test_a_poster_without_the_required_stock_check_cannot_sign_off_unpriced_sales(): void
    {
        $product = Product::create(['sku' => '11200000501', 'name' => 'قاب', 'price_toman' => 200000, 'unit' => 'عدد', 'is_active' => true]);
        $warehouse = Warehouse::firstOrCreate(['name' => 'انبار آزمون'])->id;
        app(StockLedger::class)->adjust($warehouse, $product->id, 100, 'موجودی آغازین');
        app(ValuationPosting::class)->basis($this->year, DB::table('stock_movements')->sole()->id, 120000, 'مانده تأییدشده');
        $sale = app(RecordSale::class)->handle((string) Str::uuid(), $warehouse, null, [
            ['product_id' => $product->id, 'quantity' => 10],
        ], 'direct', 'cash');
        Livewire::test(FulfillmentDesk::class, ['desk' => 'finance'])->call('selectOrder', $sale->fulfillmentOrder->id)
            ->set('review', 'تأیید')->call('previewPosting')->assertHasNoErrors()->call('save', 'approve')->assertHasNoErrors();
        $owner = $this->inspect();
        $this->assertNotEmpty($owner['blocks']);
        $this->assertStringContainsString('بهای خروج', implode(' ', $owner['blocks']));
        $this->actingAs(User::factory()->create()->givePermissionTo([
            'panel.access', 'accounting.view', 'accounting-treasury.view', 'accounting-posting.manage',
        ]));
        $restricted = $this->inspect();
        $this->assertFalse($restricted['canReview']);
        $this->rejected(fn () => app(StatementReview::class)->confirm($this->year, $restricted['digest'], 'تطبیق'), 403);
        $this->assertDatabaseCount(self::TABLE, 0);
    }

    public function test_review_authority_and_disabled_module_are_checked_without_requiring_treasury_write_or_year_closing(): void
    {
        $this->entry();
        $service = app(StatementReview::class);
        $digest = $this->inspect()['digest'];
        $position = app(FinancialPosition::class)->report($this->period);
        $cash = app(CashFlowStatement::class)->report($this->period);
        $read = ['panel.access', 'accounting.view', 'accounting-treasury.view'];
        $this->actingAs(User::factory()->create()->givePermissionTo($read));
        $this->assertFalse($this->inspect()['canReview']);
        $this->rejected(fn () => $service->confirm($this->year, $digest, 'بررسی'), 403);
        $this->actingAs(User::factory()->create()->givePermissionTo(['panel.access', 'accounting.view', 'accounting-posting.manage']));
        $this->rejected(fn () => $service->inspect($this->period, $position, $cash), 403);
        $this->rejected(fn () => $service->confirm($this->year, $digest, 'بررسی'), 403);
        $this->actingAs(User::factory()->create()->givePermissionTo([...$read, 'accounting-posting.manage']));
        $this->assertTrue($this->inspect()['canReview']);
        $service->confirm($this->year, $digest, 'بررسی');
        config(['vira.modules.Accounting.enabled' => false]);
        $this->rejected(fn () => $service->inspect($this->period, $position, $cash), 404);
        $this->rejected(fn () => $service->confirm($this->year, $digest, 'بررسی'), 404);
        $this->assertDatabaseCount(self::TABLE, 1);
    }
}

<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Accounting\Actions\FinancialPosition;
use Modules\Accounting\Actions\FiscalClosing;
use Modules\Accounting\Actions\Ledger;
use Modules\Accounting\Actions\PartyLedgerReport;
use Modules\Core\Models\Party;
use stdClass;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class FinancialPositionTest extends TestCase
{
    use RefreshDatabase;

    private int $year;

    private array $ids;

    private Ledger $ledger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::factory()->create()->assignRole('owner'));
        $this->ledger = app(Ledger::class);
        $this->year = $this->ledger->openYear('سال مبدأ', '1404/01/01', '1404/12/29');
        $this->ids = DB::table('accounting_accounts')->where('book_id', 1)->pluck('id', 'code')->all();
    }

    private function period(string $from = '', string $to = '', ?int $year = null): stdClass
    {
        return app(PartyLedgerReport::class)->period($year ?? $this->year, $from, $to);
    }

    private function entry(int $debit, int $credit, int $amount, string $date = '1404/02/01', bool $post = true): stdClass
    {
        $draft = $this->ledger->save(null, (string) Str::uuid(), 0, $date, 'ثبت نمونه', [
            ['account_id' => $this->ids[$debit], 'debit' => $amount],
            ['account_id' => $this->ids[$credit], 'credit' => $amount,
                'party_id' => $credit === 2101 ? Party::create(['name' => 'تأمین‌کننده نمونه', 'kind' => 'legal'])->id : null],
        ]);

        return $post ? $this->ledger->post($draft->id, $draft->version) : $draft;
    }

    private function denied(callable $run, int $expected): void
    {
        try {
            $run();
            $this->fail('Expected restricted statement access');
        } catch (HttpException $e) {
            $this->assertSame($expected, $e->getStatusCode());
        }
    }

    public function test_period_loss_and_cumulative_earnings_have_distinct_scopes_and_every_amount_traces_to_the_same_postings(): void
    {
        $this->entry(1101, 3001, 10000, '1404/01/01');
        $prior = $this->entry(1101, 4001, 4000, '1404/01/02');
        $this->entry(1301, 2101, 5000, '1404/01/03');
        $sale = $this->entry(1101, 4001, 2000);
        $this->entry(4002, 1101, 300);
        $this->entry(5001, 1301, 1200);
        $this->entry(6001, 1101, 700, '1404/02/31');
        $this->entry(1101, 4001, 40000, '1404/03/01');
        $this->entry(1101, 4001, 90000, post: false);

        $period = $this->period('1404/02/01', '1404/02/31');
        $service = app(FinancialPosition::class);
        $data = $service->report($period);
        $this->assertSame(7, $data['documents']);
        $this->assertSame(4, $data['periodDocuments']);
        $this->assertSame([1700, 1200, 700, 500, -200], [$data['revenue'], $data['cost'], $data['expense'], $data['gross'], $data['profit']]);
        $this->assertSame([18800, 5000, 10000, 3800, 0], [$data['asset'], $data['liability'], $data['equity'], $data['earnings'], $data['difference']]);
        $this->assertSame([2000, -300], array_column($data['groups']['revenue'], 'amount'));
        $this->assertSame([$sale->id], array_column($service->trace($period, 'revenue', $this->ids[4001]), 'journal'));
        $this->assertSame([$prior->id, $sale->id], array_column($service->trace($period, 'earnings', $this->ids[4001]), 'journal'));
        foreach ($data['groups'] as $group => $accounts) {
            $this->assertSame($data[$group], array_sum(array_column($accounts, 'amount')));
            foreach ($accounts as $account) {
                $this->assertNotEmpty($account['parent']);
                $rows = $service->trace($period, $group, $account['id']);
                foreach (['debit', 'credit', 'amount'] as $field) {
                    $this->assertSame($account[$field], array_sum(array_column($rows, $field)));
                }
            }
        }
        $this->assertDatabaseCount('accounting_journals', 9);
    }

    public function test_rollover_preserves_source_figures_and_does_not_count_the_result_twice_in_either_year(): void
    {
        $next = $this->ledger->openYear('سال بعد', '1405/01/01', '1405/12/29');
        $this->entry(1101, 4001, 12500);
        $this->entry(6002, 1101, 750);
        $service = app(FinancialPosition::class);
        $original = $service->report($this->period());
        $this->assertTrue($service->report($this->period(year: $next))['missingOpening']);
        $plan = app(FiscalClosing::class)->inspect($this->year, $this->ids[3002]);
        $run = $this->ledger->rollover($this->year, $this->ids[3002], $plan->digest, 'آزمون انتقال سال');
        $this->assertSame($original, $service->report($this->period()));
        $this->assertSame($plan->result, $original['earnings']);
        $this->assertCount(1, $service->trace($this->period(), 'revenue', $this->ids[4001]));
        $p = $this->period('1405/02/01', '1405/02/20', $next);
        $data = $service->report($p);
        $this->assertFalse($data['missingOpening']);
        $this->assertSame([1, 0, 11750, 11750, 0, 0, 0], [$data['documents'], $data['periodDocuments'], $data['asset'], $data['equity'], $data['earnings'], $data['profit'], $data['difference']]);
        $this->assertSame([$run->opening_id], array_column($service->trace($p, 'equity', $this->ids[3002]), 'journal'));
        $this->assertSame(0, $service->report($this->period(year: $next))['periodDocuments']);
        $this->assertSame([], $data['groups']['earnings']);
    }

    public function test_custom_and_inactive_accounts_reversals_and_net_zero_activity_are_retained(): void
    {
        $this->ids[6097] = DB::table('accounting_accounts')->insertGetId([
            'book_id' => 1, 'code' => '6097', 'name' => 'آموزش', 'kind' => 'expense', 'parent_id' => $this->ids[60], 'level' => 3,
        ]);
        $charge = $this->entry(6097, 1101, Ledger::MAX_AMOUNT);
        $this->ledger->reverse($charge->id, '1404/03/01', 'برگشت هزینه');
        DB::table('accounting_accounts')->where('id', $this->ids[6097])->update(['active' => false]);
        $service = app(FinancialPosition::class);
        $data = $service->report($this->period('1404/03/01'));
        $this->assertSame(Ledger::MAX_AMOUNT, $data['profit']);
        $this->assertSame(-Ledger::MAX_AMOUNT, $data['expense']);
        $this->assertSame('آموزش', $data['groups']['expense'][0]['name']);
        $this->assertSame(0, $data['earnings']);
        $this->assertSame(0, $data['groups']['earnings'][0]['amount']);
        $this->assertSame([-Ledger::MAX_AMOUNT, Ledger::MAX_AMOUNT], array_column($service->trace($this->period(), 'earnings', $this->ids[6097]), 'amount'));
        $this->assertSame(0, $service->report($this->period(to: '1404/01/31'))['documents']);
    }

    public function test_multiple_lines_for_one_account_have_one_contribution_per_journal_and_no_double_counting(): void
    {
        $draft = $this->ledger->save(null, (string) Str::uuid(), 0, '1404/01/01', 'فروش ترکیبی', [
            ['account_id' => $this->ids[1101], 'debit' => 60],
            ['account_id' => $this->ids[1101], 'debit' => 40],
            ['account_id' => $this->ids[4001], 'credit' => 100],
        ]);
        $posted = $this->ledger->post($draft->id, $draft->version);
        $service = app(FinancialPosition::class);
        $rows = $service->trace($this->period(), 'asset', $this->ids[1101]);
        $this->assertCount(1, $rows);
        $this->assertSame($posted->id, $rows[0]['journal']);
        $this->assertSame($posted->number, $rows[0]['number']);
        $this->assertSame($posted->document_date, $rows[0]['date']);
        $this->assertSame(100, $rows[0]['amount']);
        $this->assertSame(1, $service->report($this->period())['documents']);
    }

    public function test_legacy_ledger_discrepancy_is_exposed_without_a_balancing_plug_or_silent_repair(): void
    {
        $journal = $this->entry(1101, 4001, 100);
        // Simulate an incomplete legacy import in the test database.
        DB::table('accounting_lines')->where('journal_id', $journal->id)->where('debit', 100)->update(['debit' => 80]);
        $data = app(FinancialPosition::class)->report($this->period());
        $this->assertSame(80, $data['asset']);
        $this->assertSame(100, $data['profit']);
        $this->assertSame(-20, $data['difference']);
        $this->assertDatabaseCount('accounting_lines', 2);
    }

    public function test_unsupported_account_kind_stops_the_report_instead_of_omitting_a_posting(): void
    {
        $this->entry(1101, 4001, 100);
        DB::table('accounting_accounts')->where('id', $this->ids[4001])->update(['kind' => 'unknown']);
        $this->expectException(ValidationException::class);
        app(FinancialPosition::class)->report($this->period());
    }

    public function test_scope_permission_and_module_are_rechecked_for_both_report_and_trace(): void
    {
        $this->entry(1101, 4001, 100);
        $period = $this->period();
        $service = app(FinancialPosition::class);
        foreach (['earnings', 'liability', 'invalid'] as $wrong) {
            $this->denied(fn () => $service->trace($period, $wrong, $this->ids[1101]), 404);
        }
        $this->denied(fn () => $service->trace($this->period(to: '1404/01/01'), 'asset', $this->ids[1101]), 404);
        $this->actingAs(User::factory()->create()->givePermissionTo('panel.access'));
        $this->denied(fn () => $service->report($period), 403);
        $this->denied(fn () => $service->trace($period, 'asset', $this->ids[1101]), 403);
        $this->actingAs(User::factory()->create()->givePermissionTo(['panel.access', 'accounting.view']));
        $this->assertSame(100, $service->report($period)['asset']);
        config(['vira.modules.Accounting.enabled' => false]);
        $this->denied(fn () => $service->report($period), 404);
        $this->denied(fn () => $service->trace($period, 'asset', $this->ids[1101]), 404);
    }
}

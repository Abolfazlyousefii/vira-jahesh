<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Accounting\Actions\CashFlowStatement;
use Modules\Accounting\Actions\ChartWorkspace;
use Modules\Accounting\Actions\FiscalClosing;
use Modules\Accounting\Actions\Ledger;
use Modules\Accounting\Actions\PartyLedgerReport;
use Modules\Accounting\Actions\Treasury;
use Modules\Core\Models\Party;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

final class CashFlowStatementTest extends TestCase
{
    use RefreshDatabase;

    private int $year;

    private Ledger $ledger;

    private array $accounts;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::factory()->create()->assignRole('owner'));
        $this->ledger = app(Ledger::class);
        $this->year = $this->ledger->openYear('دورهٔ مالی', '1404/01/01', '1404/12/29');
        $this->accounts = DB::table('accounting_accounts')->where('book_id', 1)->pluck('id', 'code')->all();
    }

    private function journal(array $amounts, string $date = '1404/03/01', bool $post = true): object
    {
        $lines = [];
        foreach ($amounts as $code => $amount) {
            $lines[] = ['account_id' => $this->accounts[$code], 'debit' => max(0, $amount), 'credit' => max(0, -$amount)];
        }
        $draft = $this->ledger->save(null, (string) Str::uuid(), 0, $date, 'سند نمونه', $lines);

        return $post ? $this->ledger->post($draft->id, $draft->version) : $draft;
    }

    private function report(string $from = '', string $to = '', ?int $year = null): array
    {
        $period = app(PartyLedgerReport::class)->period($year ?? $this->year, $from, $to);

        return app(CashFlowStatement::class)->report($period);
    }

    public function test_period_only_includes_cash_and_bank_from_posted_entries_and_traces_both_sides_of_reversals(): void
    {
        $opening = $this->journal([1101 => 1000, 3001 => -1000], '1404/02/29');
        $in = $this->journal([1101 => 100, 1102 => 50, 1103 => 70, 4001 => -220]);
        $this->journal([1103 => 400, 4001 => -400]);
        $this->journal([1101 => 400, 4001 => -400], post: false);
        $this->journal([1102 => 800, 4001 => -800], '1404/04/01');
        $fee = $this->journal([6004 => 10, 1102 => -10]);
        $reversal = $this->ledger->reverse($fee->id, '1404/03/31', 'اصلاح');
        $transfer = $this->journal([1101 => -650, 1102 => 650]);
        $capital = $this->journal([1102 => 1000, 3001 => -1000]);
        $report = $this->report('1404/03/01', '1404/03/31');
        $this->assertSame([1000, 2150, 0], [$report['opening'], $report['closing'], $report['difference']]);
        $this->assertSame([$opening->id], array_column($report['openingRows'], 'journal'));
        $operating = $report['groups']['operating'];
        $this->assertSame([160, 10, 150], [$operating['in'], $operating['out'], $operating['net']]);
        $this->assertSame([$in->id, $fee->id, $reversal->id], array_column($operating['rows'], 'journal'));
        $this->assertSame([150, -10, 10], array_column($operating['rows'], 'amount'));
        $this->assertSame($in->document_date, $operating['rows'][0]['date']);
        $this->assertSame($in->number, $operating['rows'][0]['number']);
        $this->assertSame($capital->id, $report['groups']['financing']['rows'][0]['journal']);
        $internal = $report['groups']['transfer'];
        $this->assertSame([0, 0, 0], [$internal['in'], $internal['out'], $internal['net']]);
        $this->assertSame($transfer->id, $internal['rows'][0]['journal']);
        $this->assertSame([650, 650], [$internal['rows'][0]['incoming'], $internal['rows'][0]['outgoing']]);
        $this->assertSame([], $report['groups']['unclassified']['rows']);
    }

    public function test_closed_year_retains_the_original_cash_position_and_opening_is_never_an_inflow(): void
    {
        $next = $this->ledger->openYear('سال بعد', '1405/01/01', '1405/12/29');
        $this->journal([1101 => 2200, 4001 => -2200]);
        $this->journal([6001 => 400, 1102 => -400]);
        $plan = app(FiscalClosing::class)->inspect($this->year, $this->accounts[3002]);
        $rollover = $this->ledger->rollover($this->year, $this->accounts[3002], $plan->digest, 'آزمون پایان دوره');
        $closed = $this->report();
        $this->assertSame([0, 1800, 0], [$closed['opening'], $closed['closing'], $closed['difference']]);
        $this->assertCount(2, $closed['groups']['operating']['rows']);
        $this->journal([6002 => 100, 1101 => -100], '1405/01/01');
        $current = $this->report(year: $next);
        $this->assertSame([1800, 1700, 0], [$current['opening'], $current['closing'], $current['difference']]);
        $this->assertSame([$rollover->opening_id], array_column($current['openingRows'], 'journal'));
        $this->assertSame(0, $current['groups']['operating']['in']);
        $this->assertSame(100, $current['groups']['operating']['out']);
    }

    public function test_ambiguous_mixed_flows_remain_visible_and_an_explicit_category_is_inherited_by_reversal(): void
    {
        $unknown = $this->journal([1101 => -770, 3002 => 770]);
        $reversal = $this->ledger->reverse($unknown->id, '1404/03/02', 'اصلاح');
        $mixed = $this->journal([1101 => 150, 3001 => -100, 4001 => -50]);
        $netZero = $this->journal([1101 => -400, 1102 => 400, 6002 => 400, 4001 => -400]);
        $report = $this->report();
        $this->assertSame([$unknown->id, $mixed->id, $netZero->id, $reversal->id], array_column($report['groups']['unclassified']['rows'], 'journal'));
        $this->assertStringContainsString('هر دو گردش', $report['groups']['unclassified']['rows'][2]['basis']);
        $this->assertSame([], $report['groups']['transfer']['rows']);
        $this->assertSame(150, $report['closing']);
        $this->assertSame(0, $report['difference']);
        $this->assertNull($report['groups']['unclassified']['rows'][0]['revision']);
        DB::table('accounting_cash_classifications')->insert([
            'journal_id' => $unknown->id, 'category' => 'investing', 'reason' => 'بررسی مدرک نمونه',
            'user_id' => auth()->id(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $changed = $this->report();
        $group = $changed['groups']['investing'];
        $this->assertSame([770, 770, 0], [$group['in'], $group['out'], $group['net']]);
        $this->assertSame([$unknown->id, $reversal->id], array_column($group['rows'], 'journal'));
        $this->assertTrue($group['rows'][0]['manual']);
        $this->assertSame('بررسی مدرک نمونه', $group['rows'][0]['reason']);
        $this->assertSame(CashFlowStatement::revision(DB::table('accounting_cash_classifications')->first()), $group['rows'][0]['revision']);
        $this->assertNull($group['rows'][1]['revision']);
        $this->assertSame([$mixed->id, $netZero->id], array_column($changed['groups']['unclassified']['rows'], 'journal'));
        $this->assertSame(0, $changed['difference']);
        $this->assertDatabaseCount('accounting_journals', 4);
    }

    public function test_mixed_zero_net_classification_and_its_reversal_retain_gross_flows_without_reclassifying_transfers(): void
    {
        $mixed = $this->journal([1101 => -400, 1102 => 400, 6002 => 400, 4001 => -400]);
        $transfer = $this->journal([1101 => -700, 1102 => 700]);
        $reversal = $this->ledger->reverse($mixed->id, '1404/03/02', 'اصلاح');
        $before = $this->report();
        $this->assertSame([$mixed->id, $reversal->id], array_column($before['groups']['unclassified']['rows'], 'journal'));
        // Even a stale or externally supplied marker must never turn an internal transfer into cash flow.
        foreach ([$mixed, $transfer] as $entry) {
            DB::table('accounting_cash_classifications')->insert([
                'journal_id' => $entry->id, 'category' => 'operating', 'reason' => 'تأیید ماهیت هر دو گردش',
                'user_id' => auth()->id(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $report = $this->report();
        $this->assertSame([], $report['groups']['unclassified']['rows']);
        $operating = $report['groups']['operating'];
        $this->assertSame([800, 800, 0], [$operating['in'], $operating['out'], $operating['net']]);
        $this->assertSame([$mixed->id, $reversal->id], array_column($operating['rows'], 'journal'));
        $this->assertSame([true, false], array_column($operating['rows'], 'manual'));
        $this->assertNotNull($operating['rows'][0]['revision']);
        $this->assertSame('تأیید ماهیت هر دو گردش', $operating['rows'][0]['reason']);
        $this->assertStringContainsString('سند اصلی', $operating['rows'][1]['basis']);
        $internal = $report['groups']['transfer'];
        $this->assertSame([0, 0, 0], [$internal['in'], $internal['out'], $internal['net']]);
        $this->assertSame([$transfer->id], array_column($internal['rows'], 'journal'));
        $this->assertFalse($internal['rows'][0]['manual']);
        $this->assertNull($internal['rows'][0]['revision']);
        $this->assertSame(0, $report['difference']);
    }

    public function test_a_fractional_or_oversized_ledger_value_cannot_be_rounded_into_a_reconciled_report(): void
    {
        $doc = $this->journal([1101 => 5, 4001 => -5]);
        foreach ([2.5, 9_007_199_254_740_992] as $invalid) {
            DB::table('accounting_lines')->where('journal_id', $doc->id)->where('debit', '>', 0)->update(['debit' => $invalid]);
            try {
                $this->report();
                $this->fail('Invalid amounts must not be reported as exact amounts.');
            } catch (ValidationException $error) {
                $this->assertArrayHasKey('amount', $error->errors());
            }
        }
    }

    public function test_historical_bank_mapping_still_counts_after_a_change_and_both_module_and_treasury_access_are_enforced(): void
    {
        $chart = app(ChartWorkspace::class);
        $state = $chart->read();
        $defaults = array_column($state['defaults'], 'code', 'key');
        $state = $chart->change('leaf', $state['revision'], ['code' => '1109', 'parent' => '11', 'name' => 'بانک شعبه',
            'nature' => 'debit', 'detail' => 'required', 'groups' => ['bank']]);
        $state = $chart->change('defaults', $state['revision'], ['bank' => '1109'] + $defaults);
        $detail = DB::table('accounting_dimensions')->insertGetId(['book_id' => 1, 'code' => '8600', 'name' => 'بانک نمونه',
            'type' => 'detail', 'detail_groups' => json_encode(['bank'])]);
        $party = Party::create(['name' => 'شخص نمونه', 'kind' => 'legal']);
        $data = ['kind' => 'receipt', 'date' => '1404/04/01', 'party' => $party->id, 'description' => 'رسید نمونه',
            'lines' => [['method' => 'bank', 'detail' => $detail, 'amount' => 8300, 'tracking' => '123']]];
        $desk = app(Treasury::class);
        $desk->save($this->year, $data, (string) Str::uuid(), 0, $desk->plan($this->year, $data)->digest);
        $chart->change('defaults', $state['revision'], $defaults);
        $period = app(PartyLedgerReport::class)->period($this->year);
        $action = app(CashFlowStatement::class);
        $this->actingAs(User::factory()->create()->givePermissionTo(['panel.access', 'accounting.view', 'accounting-treasury.view']));
        $report = $action->report($period);
        $this->assertSame([8300, 8300], [$report['closing'], $report['groups']['operating']['net']]);
        $this->actingAs(User::factory()->create()->givePermissionTo(['panel.access', 'accounting.view']));
        foreach ([403, 404] as $status) {
            if ($status === 404) {
                config(['vira.modules.Accounting.enabled' => false]);
            }
            try {
                $action->report($period);
                $this->fail('The statement must be protected.');
            } catch (HttpExceptionInterface $error) {
                $this->assertSame($status, $error->getStatusCode());
            }
        }
    }
}

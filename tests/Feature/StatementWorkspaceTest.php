<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Accounting\Actions\Ledger;
use Tests\TestCase;

final class StatementWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/panel/accounting/statements';

    private int $year;

    private int $sale;

    private int $account;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->travelTo(now()->setDate(2026, 12, 1));
    }

    private function prepareBook(): void
    {
        $this->actingAs(User::factory()->create()->assignRole('owner'));
        $ledger = app(Ledger::class);
        $previous = $ledger->openYear('دوره پیشین', '1404/01/01', '1404/12/29');
        $this->year = $ledger->openYear('دوره کنونی', '1405/01/01', '1405/12/29');
        $ids = DB::table('accounting_accounts')->pluck('id', 'code');
        $this->account = $ids['4001'];
        foreach ([['1404/03/06', 54000], ['1405/02/02', 80000]] as [$date,$amount]) {
            $draft = $ledger->save(null, (string) Str::uuid(), 0, $date, 'فروش آزمایشی نقدی', [
                ['account_id' => $ids['1101'], 'debit' => $amount], ['account_id' => $this->account, 'credit' => $amount],
            ]);
            $this->sale = $ledger->post($draft->id, $draft->version)->id;
        }
    }

    public function test_report_and_trace_are_scoped_by_grant_period_and_module(): void
    {
        $viewer = User::factory()->create();
        $viewer->givePermissionTo('panel.access');
        $this->actingAs($viewer)->getJson(self::URL)->assertForbidden();
        $viewer->givePermissionTo('accounting.view');
        $this->get(self::URL)->assertOk()->assertSee('هنوز سال مالی');
        $this->prepareBook();
        $this->actingAs($viewer);
        $this->get('/panel/accounting')->assertSee(self::URL);
        $this->get(self::URL)->assertOk()->assertSee('صورت سود و زیان')->assertDontSee('طبقه‌بندی جریان')->assertDontSee('report=cash');
        $this->getJson(self::URL.'?report=balance')->assertOk()->assertJsonPath('position.asset', 80000)->assertJsonMissingPath('cash');
        $this->getJson(self::URL.'?report=income&from=1405/03/01')->assertJsonPath('position.profit', 0)->assertJsonPath('position.earnings', 80000);
        $trace = self::URL.'/trace?group=revenue&account='.$this->account;
        $this->getJson($trace)->assertOk()->assertJsonCount(1, 'rows')->assertJsonPath('rows.0.journal', $this->sale);
        $this->getJson($trace.'&from=1405/04/01')->assertNotFound();
        $this->getJson($trace.'&year=999')->assertNotFound();
        $this->getJson(self::URL.'?from=1405/07/01&to=1405/04/01')->assertUnprocessable();
        $this->getJson(self::URL.'?report=cash')->assertForbidden();
        $this->getJson(self::URL.'?report=review')->assertForbidden();
        $this->getJson(self::URL.'/xlsx?report=cash')->assertForbidden();
        $this->postJson(self::URL.'/classify', [])->assertForbidden();
        $viewer->givePermissionTo('accounting-treasury.view');
        $this->getJson(self::URL.'?report=cash')->assertOk();
        $this->postJson(self::URL.'/classify', [])->assertForbidden();
        $this->postJson(self::URL.'/review', [])->assertForbidden();
        config(['vira.modules.Accounting.enabled' => false]);
        foreach (['', '/print', '/xlsx', '/trace'] as $path) {
            $this->getJson(self::URL.$path)->assertNotFound();
        }
        foreach (['/classify', '/review'] as $path) {
            $this->postJson(self::URL.$path)->assertNotFound();
        }
    }

    public function test_comparison_and_output_keep_their_own_scope_and_amounts(): void
    {
        $this->prepareBook();
        $this->getJson(self::URL.'?compare=1')->assertOk()->assertJsonPath('prior.profit', 54000);
        $this->getJson(self::URL.'?compare=1&from=1405/02/01')->assertUnprocessable();
        $this->getJson(self::URL.'?year=1&compare=1')->assertUnprocessable();
        foreach (['income', 'balance', 'cash'] as $report) {
            $query = '?report='.$report.'&compare=1';
            $this->get(self::URL.$query)->assertOk()->assertSee('دوره پیشین');
            $this->get(self::URL.'/print'.$query)->assertOk()->assertSee('80,000')->assertSee('54,000');
            $this->get(self::URL.'/xlsx'.$query)->assertDownload($report.'.xlsx');
        }
        $this->get(self::URL.'/print?report=income&compare=1')
            ->assertSee('بهای تمام‌شده در دورهٔ گزارش گردش ندارد')
            ->assertSee('بهای تمام‌شده در سال پیشین گردش ندارد');
        $this->get(self::URL.'?report=income&compare=1')->assertSee('بهای تمام‌شده در دورهٔ گزارش و سال پیشین گردش ندارد');
        $this->getJson(self::URL.'/print?report=review')->assertNotFound();
    }

    public function test_only_mixed_cash_movements_can_be_classified_when_net_is_zero(): void
    {
        $this->prepareBook();
        $ledger = app(Ledger::class);
        $ids = DB::table('accounting_accounts')->pluck('id', 'code');
        $transfer = [['account_id' => $ids['1101'], 'credit' => 400], ['account_id' => $ids['1102'], 'debit' => 400]];
        $trade = [['account_id' => $ids['6002'], 'debit' => 400], ['account_id' => $ids['4001'], 'credit' => 400]];
        foreach ([$transfer, [...$transfer, ...$trade]] as $index => $lines) {
            $draft = $ledger->save(null, (string) Str::uuid(), 0, '1405/02/03', 'کنترل گردش نقدی هم‌مبلغ', $lines);
            $posted = $ledger->post($draft->id, $draft->version);
            $this->postJson(self::URL.'/classify', [
                'year' => $this->year, 'journal' => $posted->id, 'group' => 'operating', 'reason' => 'هر دو گردش عملیاتی هستند',
            ])->assertStatus($index === 0 ? 422 : 200);
        }
        $this->getJson(self::URL.'?report=cash')->assertJsonPath('cash.groups.operating.in', 80400)
            ->assertJsonPath('cash.groups.operating.out', 400)->assertJsonPath('cash.closing', 80000)
            ->assertJsonCount(1, 'cash.groups.transfer.rows')->assertJsonCount(0, 'cash.groups.unclassified.rows');
        $this->assertDatabaseCount('accounting_cash_classification_log', 1);
    }

    public function test_classification_is_audited_retry_safe_and_never_changes_ledger(): void
    {
        $this->prepareBook();
        $before = DB::table('accounting_lines')->get()->toArray();
        $input = ['year' => $this->year, 'journal' => $this->sale, 'group' => 'financing', 'reason' => 'مستند به بررسی حسابدار'];
        $url = self::URL.'/classify';
        $this->postJson($url, ['year' => 1] + $input)->assertUnprocessable();
        $this->postJson($url, ['reason' => ' '] + $input)->assertUnprocessable();
        $this->postJson($url, ['group' => 'transfer'] + $input)->assertUnprocessable();
        $this->postJson($url, $input)->assertOk();
        $this->postJson($url, $input)->assertOk();
        $this->assertDatabaseCount('accounting_cash_classification_log', 1);
        $row = $this->getJson(self::URL.'?report=cash')->assertJsonPath('cash.groups.financing.net', 80000)
            ->json('cash.groups.financing.rows.0');
        $this->assertTrue($row['manual']);
        $this->postJson($url, ['group' => 'investing'] + $input)->assertUnprocessable();
        $this->postJson($url, ['group' => 'auto', 'revision' => $row['revision']] + $input)->assertOk();
        $this->assertDatabaseCount('accounting_cash_classifications', 0);
        $this->assertDatabaseCount('accounting_cash_classification_log', 2);
        $this->assertEquals($before, DB::table('accounting_lines')->get()->toArray());
    }
}

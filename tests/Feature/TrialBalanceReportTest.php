<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Modules\Accounting\Actions\AccountLedgerReport;
use Modules\Accounting\Actions\Ledger;
use Modules\Accounting\Actions\TrialBalanceReport;
use Modules\Accounting\Livewire\AccountingPage;
use Modules\Core\Models\Party;
use Tests\TestCase;
use ZipArchive;

final class TrialBalanceReportTest extends TestCase
{
    use RefreshDatabase;

    private int $year;

    private array $ids;

    private Party $first;

    private Party $second;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::factory()->create()->assignRole('owner'));
        $this->year = app(Ledger::class)->openYear('سال آزمایشی', '1405/01/01', '1405/12/29');
        $this->ids = DB::table('accounting_accounts')->pluck('id', 'code')->all();
        $this->first = Party::create(['name' => 'شخص اول', 'kind' => 'legal']);
        $this->second = Party::create(['name' => 'شخص دوم', 'kind' => 'legal']);
    }

    private function entry(Party $party, string $date, int $amount, bool $post = true, array $bank = []): object
    {
        $ledger = app(Ledger::class);
        $draft = $ledger->save(null, (string) Str::uuid(), 0, $date, $party->name, [
            ['account_id' => $this->ids['1201'], 'party_id' => $party->id, 'debit' => max($amount, 0), 'credit' => max(-$amount, 0)],
            ['account_id' => $this->ids['1102'], 'credit' => max($amount, 0), 'debit' => max(-$amount, 0)] + $bank,
        ]);

        return $post ? $ledger->post($draft->id, $draft->version) : $draft;
    }

    private function report(array $params = []): object
    {
        return app(TrialBalanceReport::class)->report($params + ['year' => $this->year]);
    }

    public function test_period_is_scoped_to_postings_and_rollup_does_not_duplicate_lines(): void
    {
        $this->entry($this->first, '1405/01/02', 1000);
        $this->entry($this->second, '1405/02/01', -700);
        $this->entry($this->first, '1405/02/02', 900, false);
        $this->entry($this->second, '1405/03/01', 440);
        $period = ['from' => '1405/02/01', 'to' => '1405/02/31'];
        foreach (['group', 'general', 'account', 'detail', 'center'] as $level) {
            $r = $this->report(['level' => $level] + $period);
            $this->assertSame(700, (int) $r->totals->debit);
            $this->assertSame(700, (int) $r->totals->credit);
            $this->assertEquals($r->totals->closing_debit, $r->totals->closing_credit);
        }
        $this->assertSame(1, $this->report(['level' => 'group'] + $period)->rows->count());
        $item = $this->report(['level' => 'general', 'branch' => $this->ids['1']] + $period)->rows->get()->firstWhere('code', '12');
        $this->assertSame([1000, 0, 0, 700, 300, 0], TrialBalanceReport::amounts($item, 6));
        $this->assertSame([0, 700, 300, 0], TrialBalanceReport::amounts($item, 4));
        $this->assertSame([300, 0], TrialBalanceReport::amounts($item, 2));
        $this->assertSame(2, $this->report(['level' => 'detail', 'branch' => $this->ids['1201']] + $period)->rows->count());
        $this->assertSame(1000, (int) $this->report(['level' => 'detail'] + $period)->totals->closing_debit);
        $this->assertSame(1, $this->report(['q' => '۱۲۰۱'] + $period)->rows->count());
        $this->assertGreaterThan(2, $this->report(['includeUnusedAccounts' => true] + $period)->rows->count());
    }

    public function test_detail_drilldown_is_by_id_and_preserves_its_own_opening_and_reversals(): void
    {
        $this->entry($this->first, '1405/01/05', 1000);
        $next = $this->entry($this->first, '1405/02/03', 250);
        $this->entry($this->second, '1405/02/04', 1300);
        app(Ledger::class)->reverse($next->id, '1405/02/05', 'اصلاح ثبت');
        $args = ['year' => $this->year, 'from' => '1405/02/01', 'account' => $this->ids['1201'], 'segment' => 'party-'.$this->first->id];
        $s = app(AccountLedgerReport::class)->statement($args);
        $this->assertSame([1000, 250, 250, 1000], [$s->opening, $s->debit, $s->credit, $s->closing]);
        $this->assertSame([1250, 1000], $s->movements->pluck('running')->all());
        $this->get(route('panel.accounting', ['tab' => 'ledger'] + $args))->assertOk()->assertSee('شخص اول')->assertDontSee('شخص دوم');
        $this->get(route('panel.accounting.ledger.output', ['format' => 'print'] + $args))->assertOk()->assertSee('شخص اول')->assertDontSee('شخص دوم');
        $this->get(route('panel.accounting', ['tab' => 'ledger', 'segment' => 'party-99999'] + $args))->assertNotFound();
    }

    public function test_a_renamed_party_stays_one_row_and_is_identified_on_an_opening_only_print(): void
    {
        $this->entry($this->first, '1405/01/02', 1000);
        $this->first->update(['name' => 'آوا']);
        $this->entry($this->first, '1405/01/03', -400);
        $filters = ['level' => 'detail', 'branch' => $this->ids['1201']];
        $this->assertSame('شخص اول', $this->report($filters + ['to' => '1405/01/02'])->rows->sole()->caption);
        $this->assertSame('آوا', $this->report($filters)->rows->sole()->caption);
        $args = ['year' => $this->year, 'account' => $this->ids['1201'], 'segment' => 'party-'.$this->first->id];
        $this->get(route('panel.accounting.ledger.output', ['format' => 'print', 'from' => '1405/02/01'] + $args))
            ->assertOk()->assertSee('تفصیلی · آوا')->assertSee('600')->assertDontSee('شخص اول');
        $this->get(route('panel.accounting.ledger.output', ['format' => 'print', 'to' => '1405/01/02'] + $args))
            ->assertOk()->assertSee('تفصیلی · شخص اول')->assertDontSee('آوا');
    }

    public function test_floating_details_and_centers_preserve_unallocated_lines(): void
    {
        $detail = DB::table('accounting_dimensions')->insertGetId(['type' => 'detail', 'code' => '891', 'name' => 'شعبه الف', 'book_id' => 1, 'detail_groups' => '["bank"]']);
        $center = DB::table('accounting_dimensions')->insertGetId(['type' => 'center', 'code' => '892', 'name' => 'مرکز الف', 'book_id' => 1, 'kind' => 'project']);
        DB::table('accounting_accounts')->where('id', $this->ids['1102'])->update(['center_rule' => 'optional']);
        $this->entry($this->first, '1405/01/01', 2100, true, ['detail_id' => $detail, 'center_id' => $center]);
        $this->entry($this->second, '1405/01/02', 1900);
        foreach (['center' => $center, 'detail' => $detail] as $level => $id) {
            $args = ['level' => $level, 'branch' => $this->ids['1102']];
            $report = $this->report($args);
            $this->assertSame(2, $report->rows->count());
            $this->assertSame(4000, (int) $report->totals->credit);
            foreach ([$id => 2100, 0 => 1900] as $key => $amount) {
                $s = app(AccountLedgerReport::class)->statement(['year' => $this->year, 'account' => $args['branch'], 'segment' => $level.'-'.$key]);
                $this->assertSame($amount, $s->credit);
            }
        }
        $this->get(route('panel.accounting', ['tab' => 'trial', 'year' => $this->year, 'level' => 'center']))->assertOk()->assertSee('مرکز الف')->assertSee('بدون مرکز');
    }

    public function test_screen_print_and_excel_share_the_selected_scope_and_validation(): void
    {
        $this->entry($this->first, '1405/01/12', 12450);
        $this->entry($this->second, '1405/01/12', 67850);
        $args = ['year' => $this->year, 'level' => 'detail', 'columns' => 6, 'q' => 'شخص اول'];
        $this->get(route('panel.accounting', ['tab' => 'trial'] + $args))->assertOk()->assertSee('ماندهٔ اول دوره')->assertSee('شخص اول')->assertDontSee('شخص دوم')->assertSee('segment=party-'.$this->first->id);
        $this->get(route('panel.accounting.trial.output', ['format' => 'print'] + $args))->assertOk()->assertSee('12,450')->assertSee('شخص اول')->assertDontSee('شخص دوم');
        $download = $this->get(route('panel.accounting.trial.output', ['format' => 'xlsx'] + $args))->assertDownload('vira-trial-balance.xlsx');
        $path = tempnam(sys_get_temp_dir(), 'trial-report-');
        try {
            file_put_contents($path, $download->streamedContent());
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($path));
            $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
            $workbook = $zip->getFromName('xl/workbook.xml');
            $zip->close();
            $this->assertStringContainsString('تراز آزمایشی', $workbook);
            $this->assertStringContainsString('شخص اول', $sheet);
            $this->assertStringNotContainsString('شخص دوم', $sheet);
            $this->assertStringContainsString('<v>12450</v>', $sheet);
            $this->assertStringContainsString('جمع نتایج', $sheet);
        } finally {
            unlink($path);
        }
        Livewire::withQueryParams(['tab' => 'trial'])->test(AccountingPage::class)->set('fromInput', '1404/12/29')->call('applyJournalRange')
            ->assertHasErrors('fromInput')->call('clearPeriod')->assertHasNoErrors()
            ->set('search', '۱۱۰۲')->set('balance', 'credit')->assertSee('بانک')->call('clearTrialFilters')->assertSet('search', '')->assertSet('balance', 'all');
        $this->get(route('panel.accounting', ['tab' => 'trial', 'branch' => 99999]))->assertNotFound();
    }

    public function test_permissions_and_module_gate_also_protect_output_and_live_updates(): void
    {
        $url = route('panel.accounting.trial.output', ['year' => $this->year, 'format' => 'print']);
        $page = Livewire::withQueryParams(['tab' => 'trial'])->test(AccountingPage::class);
        $this->actingAs(User::factory()->create()->givePermissionTo('panel.access'));
        $this->get($url)->assertForbidden();
        $page->call('clearTrialFilters')->assertForbidden();
        $this->actingAs(User::factory()->create()->givePermissionTo(['panel.access', 'accounting.view']));
        $this->get($url)->assertOk();
        config(['vira.modules.Accounting.enabled' => false]);
        $this->get($url)->assertNotFound();
        $this->get('/panel/accounting?tab=trial')->assertNotFound();
    }
}

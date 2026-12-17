<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Modules\Accounting\Actions\AccountLedgerReport;
use Modules\Accounting\Actions\Ledger;
use Modules\Accounting\Livewire\AccountingPage;
use Modules\Accounting\Livewire\JournalEditor;
use Modules\Core\Models\Party;
use Tests\TestCase;

class AccountingWorkflowsTest extends TestCase
{
    use RefreshDatabase;

    private int $year;

    private Party $party;

    private array $ids;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::factory()->create()->assignRole('owner'));
        $this->year = app(Ledger::class)->openYear('سال آزمایشی ۱۴۰۵', '1405/01/01', '1405/12/29');
        $this->party = Party::create(['name' => 'موج آزمایشی', 'kind' => 'legal']);
        $this->ids = DB::table('accounting_accounts')->pluck('id', 'code')->all();
    }

    private function entry(string $date, int $amount, string $reference, bool $post = true): object
    {
        $ledger = app(Ledger::class);
        $draft = $ledger->save(null, (string) Str::uuid(), 0, $date, 'دریافت از مشتری', [
            ['account_id' => $this->ids['1102'], 'debit' => $amount, 'note' => 'واریزی شعبه'],
            ['account_id' => $this->ids['1201'], 'party_id' => $this->party->id, 'credit' => $amount],
        ], $reference);

        return $post ? $ledger->post($draft->id, $draft->version) : $draft;
    }

    public function test_totals_and_running_balances_are_independent_of_search_and_paging(): void
    {
        $this->entry('1405/01/10', 100000, 'opening');
        $this->entry('1405/02/01', 30000, 'RF-11');
        $this->entry('1405/02/01', 5000, 'RF-12');
        $this->entry('1405/02/03', 80000, 'DRAFT', false);
        $this->entry('1405/03/01', 70000, 'LATER');
        $args = ['year' => $this->year, 'account' => $this->ids['11'], 'from' => '1405/02/01', 'to' => '1405/02/31'];
        $report = app(AccountLedgerReport::class)->statement($args);
        $this->assertSame(100000, $report->opening);
        $this->assertSame(35000, $report->debit);
        $this->assertSame(135000, $report->closing);
        $this->assertEquals(135000, $report->movements->paginate(1, ['*'], 'page', 2)->first()->running);
        $args['q'] = 'RF-۱۲';
        $this->get(route('panel.accounting', ['tab' => 'ledger'] + $args))->assertOk()->assertSee('135,000')->assertSee('RF-12')->assertDontSee('RF-11')->assertDontSee('DRAFT')->assertDontSee('LATER');
        $this->get(route('panel.accounting.ledger.output', ['format' => 'print'] + $args))->assertOk()->assertSee('RF-12')->assertSee('135,000')->assertDontSee('RF-11');
        $this->get(route('panel.accounting.ledger.output', ['format' => 'xlsx'] + $args))->assertOk()->assertDownload('vira-account-ledger.xlsx');
        $args['account'] = $this->ids['1'];
        $this->assertSame(0, app(AccountLedgerReport::class)->statement($args)->closing);
        $this->get(route('panel.accounting.parties.show', ['partyId' => $this->party->id, 'side' => 'customer', 'year' => $this->year]))->assertOk()->assertSee('RF-12');
        $this->get(route('panel.accounting.journals', ['year' => $this->year, 'q' => 'واریزی شعبه']))->assertOk()->assertSee('RF-12');
    }

    public function test_balance_action_only_fills_a_blank_row_and_keeps_draft_within_selected_year(): void
    {
        app(Ledger::class)->openYear('سال آزمایشی ۱۴۰۶', '1406/01/01', '1406/12/29');
        Livewire::withQueryParams(['year' => $this->year])->test(JournalEditor::class)
            ->set('rows.0.account_id', $this->ids['1102'])->set('rows.1.account_id', $this->ids['1101'])
            ->set('rows.0.debit', '۱۲۰٬۰۰۰')->call('balanceRow', 1)->assertSet('rows.1.credit', '120000')
            ->set('rows.0.debit', '۱۲۵۰۰۰')->call('balanceRow', 1)->assertHasErrors('rows.1.credit')->assertSet('rows.1.credit', '120000')
            ->set('rows.1.credit', '')->set('rows.0.debit', '-35')->call('balanceRow', 1)->assertHasErrors('rows.0.debit')->assertSet('rows.1.credit', '')
            ->set('rows.0.debit', '')->set('rows.0.credit', '۱۲۵۰۰۰')->call('balanceRow', 1)->assertSet('rows.1.debit', '125000')
            ->set('journalDescription', 'انتقال وجه')->set('journalDate', '1406/01/01')->call('save')->assertHasErrors('journalDate');
        $this->assertDatabaseCount('accounting_journals', 0);
    }

    public function test_review_is_read_only_and_posting_is_the_only_step_that_updates_the_reports(): void
    {
        $draft = $this->entry('1405/02/03', 80000, 'DEPOSIT-01', false);
        $editor = Livewire::test(JournalEditor::class, ['journalId' => $draft->id])
            ->set('rows.0.debit', '81000')->call('review')->assertHasErrors('journal')->assertNotDispatched('journal-reviewed')
            ->set('rows.1.credit', '۸۱٬۰۰۰')->call('review')->assertHasNoErrors()->assertDispatched('journal-reviewed')
            ->assertViewHas('reviewLines', fn ($lines) => $lines[1]['credit'] === 81000 && $lines[1]['party_name'] === $this->party->name);
        $this->assertDatabaseHas('accounting_lines', ['journal_id' => $draft->id, 'debit' => 80000]);
        $args = ['year' => $this->year, 'account' => $this->ids['1102']];
        $this->assertSame(0, app(AccountLedgerReport::class)->statement($args)->closing);
        $editor->call('post')->assertHasNoErrors();
        $this->assertSame(81000, app(AccountLedgerReport::class)->statement($args)->closing);
        Livewire::test(JournalEditor::class, ['journalId' => $draft->id])->call('balanceRow', 1)->assertForbidden();
        $this->entry('1405/02/04', 5000, 'DEPOSIT-02');
        $party = ['partyId' => $this->party->id, 'side' => 'customer', 'year' => $this->year, 'text' => 'DEPOSIT-۰۲'];
        $this->get(route('panel.accounting.parties.show.output', $party + ['format' => 'print']))
            ->assertOk()->assertSee('86,000')->assertSee('DEPOSIT-02')->assertDontSee('DEPOSIT-01');
        $xlsx = $this->get(route('panel.accounting.ledger.output', $args + ['format' => 'xlsx', 'q' => 'DEPOSIT-۰۲']));
        $path = tempnam(sys_get_temp_dir(), 'ledger-test-');
        try {
            file_put_contents($path, $xlsx->streamedContent());
            $zip = new \ZipArchive;
            $this->assertTrue($zip->open($path));
            $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
            $zip->close();
            $this->assertStringContainsString('DEPOSIT-02', $sheet);
            $this->assertStringContainsString('>86000<', $sheet);
            $this->assertStringNotContainsString('DEPOSIT-01', $sheet);
        } finally {
            unlink($path);
        }
    }

    public function test_reversal_filter_keeps_prior_amounts_and_selected_fiscal_year(): void
    {
        $original = $this->entry('1405/02/03', 80000, 'X-1');
        app(Ledger::class)->reverse($original->id, '1405/02/04', 'اصلاح ثبت تکراری');
        $args = ['year' => $this->year, 'account' => $this->ids['1102'], 'source' => 'reversal', 'from' => '1405/02/04'];
        $report = app(AccountLedgerReport::class)->statement($args);
        $this->assertSame(80000, $report->opening);
        $this->assertSame(0, $report->closing);
        $line = $report->movements->sole();
        $this->assertEquals($original->number, $line->reference_number);
        $this->assertEquals(0, $line->running);
        $this->get(route('panel.accounting', ['tab' => 'ledger', 'account' => 999999, 'year' => $this->year]))->assertNotFound();
        $this->get(route('panel.accounting', ['tab' => 'ledger', 'to' => '1405/12/31'] + $args))->assertOk()->assertSee('تاریخ شمسی معتبر')->assertDontSee('ماندهٔ پایان بازه');
    }

    public function test_report_and_balance_operations_are_guarded(): void
    {
        $args = ['year' => $this->year, 'account' => $this->ids['1102'], 'tab' => 'ledger'];
        $url = route('panel.accounting.ledger.output', ['format' => 'print'] + $args);
        Livewire::withQueryParams($args)->test(AccountingPage::class)->set('fromInput', '1404/12/20')->call('applyJournalRange')->assertHasErrors('fromInput')->assertSet('from', '');
        $editor = Livewire::withQueryParams(['year' => $this->year])->test(JournalEditor::class);
        $staff = User::factory()->create()->givePermissionTo('panel.access');
        $this->actingAs($staff);
        $this->get($url)->assertForbidden();
        $staff->givePermissionTo('accounting.view');
        $this->get($url)->assertOk();
        $editor->call('balanceRow', 1)->assertForbidden();
        config(['vira.modules.Accounting.enabled' => false]);
        $this->get($url)->assertNotFound();
        $this->get(route('panel.accounting', $args))->assertNotFound();
    }
}

<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Accounting\Actions\FiscalClosing;
use Modules\Accounting\Actions\JournalArchive;
use Modules\Accounting\Actions\Ledger;
use Modules\Accounting\Actions\PartyLedgerReport;
use Modules\Accounting\Actions\Treasury;
use Modules\Accounting\Livewire\TreasuryPage;
use Modules\Core\Models\Party;
use Tests\TestCase;

final class TreasuryTest extends TestCase
{
    use RefreshDatabase;

    private int $year;

    private int $party;

    private int $bank;

    private Treasury $desk;

    private Ledger $ledger;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs($this->owner = User::factory()->create()->assignRole('owner'));
        $this->ledger = app(Ledger::class);
        $this->year = $this->ledger->openYear('سال آزمون', '1405/01/01', '1405/12/29');
        $this->party = Party::create(['name' => 'شخص آزمون', 'kind' => 'legal'])->id;
        $this->bank = DB::table('accounting_dimensions')->insertGetId(['book_id' => 1, 'code' => '901', 'name' => 'بانک نمونه', 'type' => 'detail', 'detail_groups' => '["bank"]']);
        $this->desk = app(Treasury::class);
    }

    private function form(string $kind = 'receipt'): array
    {
        return ['kind' => $kind, 'date' => '۱۴۰۵/۰۵/۰۵', 'party' => $this->party, 'description' => 'تسویه مانده', 'reference' => 'A-13',
            'lines' => [['method' => 'cash', 'detail' => null, 'amount' => '۱٬۲۰۰', 'tracking' => ''], ['method' => 'bank', 'detail' => $this->bank, 'amount' => '2300', 'tracking' => '۰۰۵۷']]];
    }

    private function postVoucher(array $data, ?string $token = null): object
    {
        $preview = $this->desk->plan($this->year, $data);

        return $this->desk->save($this->year, $data, $token ?? (string) Str::uuid(), 0, $preview->digest);
    }

    private function invalid(callable $fn): void
    {
        try {
            $fn();
            $this->fail('Expected validation failure');
        } catch (ValidationException $e) {
            $this->assertNotEmpty($e->errors());
        }
    }

    public function test_combined_receipt_and_report_have_one_immutable_source_and_exact_amounts(): void
    {
        $token = (string) Str::uuid();
        $v = $this->postVoucher($this->form(), $token);
        $this->assertSame($v->id, $this->postVoucher($this->form(), $token)->id);
        $this->assertDatabaseCount('accounting_journals', 1);
        $lines = $this->ledger->lines($v->journal_id)->keyBy('code');
        $this->assertSame(1200, $lines['1101']->debit);
        $this->assertSame(2300, $lines['1102']->debit);
        $this->assertSame($this->bank, $lines['1102']->detail_id);
        $this->assertSame(3500, $lines['1201']->credit);
        $this->assertSame($this->party, $lines['1201']->party_id);
        $this->assertEquals(1, app(JournalArchive::class)->query($this->year, ['source' => 'treasury'])->count());
        $this->assertEquals(0, app(JournalArchive::class)->query($this->year, ['source' => 'manual'])->count());
        $report = app(PartyLedgerReport::class);
        $this->assertEquals(-3500, $report->movements($this->party, 'customer', $report->period($this->year), 'treasury')->sole()->running);
        $this->get('/panel/accounting/treasury/'.$v->id.'/print')->assertOk()->assertSee('بانک نمونه')->assertSee('0057');
        $this->get('/panel/accounting/treasury/output/print?year='.$this->year.'&q=0057')->assertOk()->assertSee('شخص آزمون');
        $this->get('/panel/accounting/treasury/output/xlsx?year='.$this->year)->assertOk();
        $this->get('/panel/accounting/journals/'.$v->journal_id)->assertOk()->assertSee('رسید دریافت');
        $this->invalid(fn () => $this->postVoucher(array_replace($this->form(), ['description' => 'تغییر']), $token));
        $this->invalid(fn () => $this->postVoucher($this->form()));
    }

    public function test_party_shortcut_respects_archival_and_voucher_number_search_respects_the_prefix(): void
    {
        $v = $this->postVoucher($this->form());
        $link = route('panel.accounting.treasury', ['year' => $this->year, 'person' => $this->party, 'action' => 'receipt']);
        $statement = '/panel/accounting/parties/'.$this->party.'/customer?year='.$this->year;
        $this->get($statement)->assertOk()->assertSee($link);
        $this->get($link)->assertOk()->assertSee('شخص آزمون')->assertSee('دریافت از مشتری');
        $this->assertSame($v->id, $this->desk->query($this->year, ['q' => Treasury::number($v)])->sole()->id);
        $this->assertSame(0, $this->desk->query($this->year, ['q' => str_replace('RC-', 'PY-', Treasury::number($v))])->count());
        DB::table('party_profiles')->updateOrInsert(['party_id' => $this->party], ['archived_at' => now()]);
        $this->get($statement)->assertOk()->assertDontSee($link);
        $this->get($link)->assertNotFound();
        $this->assertSame('posted', $this->desk->find($v->id)->state);
        $this->assertDatabaseCount('accounting_journals', 1);
    }

    public function test_payment_draft_has_no_effect_and_blocks_closing_until_posted_or_cancelled(): void
    {
        $token = (string) Str::uuid();
        $form = $this->form('payment');
        $v = $this->desk->save($this->year, $form, $token, 0);
        $this->assertNull($v->journal_id);
        $this->assertDatabaseCount('accounting_journals', 0);
        $this->assertArrayHasKey('treasury', app(FiscalClosing::class)->inspect($this->year)->blocks);
        $this->invalid(fn () => $this->ledger->closeYear($this->year, 'آزمون'));
        $form['lines'][0]['amount'] = '۲۰۰';
        $updated = $this->desk->save($this->year, $form, $token, $v->version);
        $this->invalid(fn () => $this->desk->save($this->year, $this->form('payment'), $token, $v->version));
        $p = $this->desk->plan($this->year, $form);
        $posted = $this->desk->save($this->year, $form, $token, $updated->version, $p->digest);
        $lines = $this->ledger->lines($posted->journal_id)->keyBy('code');
        $this->assertSame(2500, $lines['2101']->debit);
        $this->assertSame(2300, $lines['1102']->credit);
        $this->assertSame(200, $lines['1101']->credit);
        $this->assertArrayNotHasKey('treasury', app(FiscalClosing::class)->inspect($this->year)->blocks);
        $this->invalid(fn () => $this->desk->cancel($posted->id, $posted->version, 'لغو'));
        $this->ledger->reverse($posted->journal_id, '1405/05/06', 'اشتباه');
        $this->assertSame('reversed', $this->desk->find($posted->id)->state);
        $this->assertSame(0, $this->desk->query($this->year, ['state' => 'posted'])->count());
        $this->assertDatabaseCount('accounting_journals', 2);
    }

    public function test_bad_inputs_or_changed_mapping_cannot_post_voucher(): void
    {
        foreach ([['amount' => '-12'], ['amount' => '۱.۵'], ['amount' => '0'], ['amount' => '12,3'], ['amount' => '1000000000001'], ['method' => 'terminal'], ['method' => 'bank', 'tracking' => 'X'], ['detail' => $this->bank], ['method' => 'other']] as $bad) {
            $data = $this->form('payment');
            $data['lines'][0] = array_replace($data['lines'][0], $bad);
            $this->invalid(fn () => $this->postVoucher($data));
        }
        foreach ([['date' => '1404/02/03'], ['kind' => 'oops'], ['party' => 999], ['lines' => []]] as $change) {
            $this->invalid(fn () => $this->postVoucher(array_replace($this->form(), $change)));
        }
        $form = $this->form();
        $plan = $this->desk->plan($this->year, $form);
        DB::table('accounting_dimensions')->where('id', $this->bank)->update(['name' => 'نام تازه']);
        $this->invalid(fn () => $this->desk->save($this->year, $form, (string) Str::uuid(), 0, $plan->digest));
        $this->assertDatabaseCount('accounting_journals', 0);
        $this->assertDatabaseCount('accounting_vouchers', 0);
    }

    public function test_page_preview_draft_resume_confirmation_and_cancellation(): void
    {
        $this->get('/panel/accounting/treasury')->assertOk()->assertSee('دریافت جدید');
        $page = Livewire::test(TreasuryPage::class)->call('start', 'receipt')->call('confirm')->assertHasErrors('voucher')
            ->set('form', $this->form())->call('review')->assertHasNoErrors()->assertSee('بانک نمونه')->call('edit')->call('draft')->assertHasNoErrors();
        $this->assertDatabaseCount('accounting_journals', 0);
        $id = DB::table('accounting_vouchers')->value('id');
        $page->call('show', $id)->call('review')->call('confirm')->assertHasNoErrors()->assertSee('سند حسابداری');
        $this->assertDatabaseCount('accounting_journals', 1);
        $form = $this->form('payment');
        array_pop($form['lines']);
        $v = $this->desk->save($this->year, $form, (string) Str::uuid(), 0);
        Livewire::test(TreasuryPage::class)->call('show', $v->id)->set('reason', 'تکرار')->call('cancelDraft')->assertHasNoErrors();
        $this->assertSame('cancelled', $this->desk->find($v->id)->state);
        $this->assertDatabaseCount('accounting_journals', 1);
    }

    public function test_party_projection_is_checked_on_post_and_failed_post_rolls_back_the_whole_transaction(): void
    {
        $form = $this->form();
        $old = $this->desk->plan($this->year, $form);
        $this->assertSame(0, $old->before);
        $this->assertSame(-3500, $old->after);
        $cash = $form;
        array_pop($cash['lines']);
        $this->postVoucher($cash);
        $this->invalid(fn () => $this->desk->save($this->year, $form, (string) Str::uuid(), 0, $old->digest));
        $this->assertSame(-1200, $this->desk->plan($this->year, $form)->before);
        DB::unprepared("CREATE TRIGGER reject_voucher BEFORE UPDATE OF journal_id ON accounting_vouchers BEGIN SELECT RAISE(ABORT,'rollback test'); END");
        try {
            $this->postVoucher($form);
            $this->fail('Expected database failure');
        } catch (QueryException $ex) {
            $this->assertStringContainsString('rollback test', $ex->getMessage());
        }
        $this->assertDatabaseCount('accounting_journals', 1);
        $this->assertDatabaseCount('accounting_vouchers', 1);
        $this->assertDatabaseCount('accounting_voucher_lines', 1);
        $this->assertDatabaseCount('accounting_lines', 2);
        $this->assertSame(2, DB::table('accounting_years')->find($this->year)->next_number);
    }

    public function test_terminal_definition_is_reused_and_only_the_clearing_account_is_debited(): void
    {
        $component = Livewire::test(TreasuryPage::class)->call('start', 'receipt')
            ->set('form.lines.0.method', 'terminal')->call('openSetup', 0)
            ->set('fund.code', '۸۱۲')->set('fund.name', 'پایانه نمونه')->call('saveFund')->assertHasNoErrors();
        $id = DB::table('accounting_dimensions')->where('code', '812')->value('id');
        $this->assertNotNull($id);
        $component->assertSet('form.lines.0.detail', $id)
            ->call('chooseParty', $this->party)->set('form.description', 'دریافت')
            ->set('form.date', '1405/02/01')->set('form.lines.0.tracking', '001')
            ->set('form.lines.0.amount', '800')->call('review')->assertHasNoErrors()->call('confirm')->assertHasNoErrors();
        $this->assertSame('1103', $this->desk->balances($this->year)->sole()->code);
        $this->assertSame(800, $this->desk->balances($this->year)->sole()->balance);
        $this->assertSame(1, $this->desk->query($this->year, ['method' => 'terminal'])->count());
        $this->assertSame(0, $this->desk->query($this->year, ['method' => 'bank'])->count());
        $this->get('/panel/accounting/treasury?year='.$this->year.'&journal='.DB::table('accounting_journals')->value('id'))->assertOk()->assertSee('پایانه نمونه');
    }

    public function test_cashier_cannot_post_and_another_editor_cannot_replace_their_draft(): void
    {
        $rights = ['panel.access', 'accounting.view', 'accounting.manage', 'accounting-treasury.view', 'accounting-treasury.manage'];
        $this->actingAs(User::factory()->create()->givePermissionTo($rights));
        $page = Livewire::test(TreasuryPage::class)->call('start', 'receipt')->set('form', $this->form())->call('review');
        $page->assertDontSee('تأیید و ثبت قطعی')->call('confirm')->assertForbidden();
        $draft = $this->desk->save($this->year, $this->form(), (string) Str::uuid(), 0);
        $this->actingAs(User::factory()->create()->givePermissionTo([...$rights, 'accounting-posting.manage']));
        Livewire::test(TreasuryPage::class)->call('show', $draft->id)->set('form.description', 'ویرایش غیرمجاز')->call('draft')->assertForbidden();
        Livewire::test(TreasuryPage::class)->call('show', $draft->id)->call('review')->call('confirm')->assertHasNoErrors();
        $this->assertDatabaseCount('accounting_journals', 1);
        $this->assertSame('تسویه مانده', $this->desk->find($draft->id)->description);
    }

    public function test_access_must_survive_every_request(): void
    {
        $posted = $this->postVoucher($this->form());
        $page = Livewire::test(TreasuryPage::class)->call('start', 'receipt');
        $this->actingAs(User::factory()->create()->givePermissionTo(['panel.access', 'accounting.view', 'accounting.manage', 'accounting-posting.manage']));
        $this->get('/panel/accounting/treasury')->assertForbidden();
        $this->get('/panel/accounting/treasury/'.$posted->id.'/print')->assertForbidden();
        $this->get('/panel/accounting/treasury/output/xlsx')->assertForbidden();
        $page->call('draft')->assertForbidden();
        $this->actingAs(User::factory()->create()->givePermissionTo(['panel.access', 'accounting.view', 'accounting-treasury.view']));
        $this->get('/panel/accounting/treasury')->assertOk()->assertDontSee('دریافت جدید');
        Livewire::test(TreasuryPage::class)->call('start', 'payment')->assertForbidden();
        $this->actingAs($this->owner);
        config(['vira.modules.Accounting.enabled' => false]);
        $this->get('/panel/accounting/treasury')->assertNotFound();
    }
}

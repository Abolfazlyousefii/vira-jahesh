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
use Modules\Accounting\Actions\TrialBalanceReport;
use Modules\Accounting\Livewire\AccountingPage;
use Modules\Core\Models\Party;
use Tests\TestCase;

final class FiscalRolloverTest extends TestCase
{
    use RefreshDatabase;

    private Ledger $ledger;

    private int $year;

    private int $next;

    private array $ids;

    private Party $party;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::factory()->create()->assignRole('owner'));
        $this->ledger = app(Ledger::class);
        $this->year = $this->ledger->openYear('مبدأ', '1404/01/01', '1404/12/29');
        $this->next = $this->ledger->openYear('مقصد', '1405/01/01', '1405/12/29');
        $this->ids = DB::table('accounting_accounts')->pluck('id', 'code')->all();
        $this->party = Party::create(['name' => 'نمونه', 'kind' => 'legal']);
    }

    private function record(int $debit = 1201, int $credit = 4001, int $amount = 2500, string $date = '1404/03/01', bool $post = true, array $extras = []): object
    {
        $draft = $this->ledger->save(null, (string) Str::uuid(), 0, $date, 'ثبت آزمون', [
            ['account_id' => $this->ids[$debit], 'debit' => $amount, 'party_id' => $debit === 1201 ? $this->party->id : null] + $extras,
            ['account_id' => $this->ids[$credit], 'credit' => $amount],
        ]);

        return $post ? $this->ledger->post($draft->id, $draft->version) : $draft;
    }

    private function plan(): object
    {
        return app(FiscalClosing::class)->inspect($this->year, $this->ids[3002]);
    }

    private function finish(object $plan): object
    {
        return $this->ledger->rollover($this->year, $this->ids[3002], $plan->digest, 'تطبیق دفتر');
    }

    private function refused(callable $run): void
    {
        try {
            $run();
            $this->fail('Expected closing validation to reject this operation.');
        } catch (ValidationException $e) {
            $this->assertNotEmpty($e->errors());
        }
    }

    public function test_preview_posts_nothing_then_closes_temporary_and_permanent_accounts_and_opens_next_year_once(): void
    {
        $this->record();
        $this->record(6001, 1101, 500);
        $plan = $this->plan();
        $this->assertSame(2000, $plan->result);
        $this->assertSame([], $plan->blocks);
        $this->assertDatabaseCount('accounting_journals', 2);
        $this->refused(fn () => $this->ledger->closeYear($this->year, 'میان‌بر'));
        $run = $this->finish($plan);
        $this->assertSame($run->id, $this->finish($plan)->id);
        $this->assertDatabaseCount('accounting_journals', 5);
        $this->assertSame([3, 4], $this->ledger->journals($this->year)->whereNotNull('fiscal_kind')->orderBy('number')->pluck('number')->all());
        $this->assertTrue($this->ledger->trial($this->year)->every(fn ($r) => $r->balance === 0));
        $opening = $this->ledger->journal($run->opening_id);
        $this->assertSame(1, $opening->number);
        $this->assertSame('1405/01/01', Ledger::jalali($opening->document_date));
        $this->assertSame('1404/12/29', Ledger::jalali($this->ledger->journal($run->closing_id)->document_date));
        $rows = $this->ledger->lines($run->opening_id)->keyBy('code');
        $this->assertSame(2000, $rows[3002]->credit);
        $this->assertSame(500, $rows[1101]->credit);
        $this->assertSame($this->party->id, $rows[1201]->party_id);
        $this->assertSame(2500, $rows[1201]->debit);
        $this->assertCount(3, $rows);
        $this->assertSame(2, app(JournalArchive::class)->query($this->year, ['source' => 'fiscal'])->count());
        $this->assertSame(2, app(JournalArchive::class)->query($this->year, ['source' => 'manual'])->count());
        $this->refused(fn () => $this->record());
        foreach ([$run->opening_id, $run->closing_id, $run->result_id] as $id) {
            $this->refused(fn () => $this->ledger->reverse($id, '1405/01/02', 'ابطال'));
        }
        $this->get(route('panel.accounting.journal', $run->opening_id))->assertOk()->assertSee('سند افتتاحیه')->assertDontSee('ثبت سند معکوس');
        $this->get('/panel/accounting?tab=years&year='.$this->year)->assertOk()->assertSee('تطبیق دفتر')->assertSee('سند اختتامیه');
        $this->get('/panel/accounting?tab=years&year='.$this->next)->assertOk()->assertSee('سند افتتاحیه');
    }

    public function test_unresolved_drafts_stale_preview_and_used_destination_never_change_either_year(): void
    {
        $this->record();
        $initial = $this->plan();
        $draft = $this->record(post: false);
        $this->refused(fn () => $this->finish($this->plan()));
        $this->ledger->post($draft->id, $draft->version);
        $this->refused(fn () => $this->finish($initial));
        $this->record(date: '1405/01/02');
        $this->refused(fn () => $this->finish($this->plan()));
        $this->assertDatabaseCount('accounting_journals', 3);
        $this->assertDatabaseCount('accounting_rollovers', 0);
        $this->assertDatabaseHas('accounting_years', ['id' => $this->year, 'closed_at' => null]);
    }

    public function test_loss_and_separate_floating_details_and_centers_are_carried_exactly(): void
    {
        $detail = DB::table('accounting_dimensions')->insertGetId(['type' => 'detail', 'book_id' => 1, 'code' => '800', 'name' => 'شعبه', 'detail_groups' => '["bank"]']);
        $center = DB::table('accounting_dimensions')->insertGetId(['type' => 'center', 'book_id' => 1, 'kind' => 'project', 'code' => '801', 'name' => 'پروژه']);
        DB::table('accounting_accounts')->where('id', $this->ids[1102])->update(['center_rule' => 'optional']);
        $this->record(1102, 3001, 700, extras: ['detail_id' => $detail, 'center_id' => $center]);
        $this->record(6001, 1102, 200);
        $this->record(4002, 1101, 50);
        $run = $this->finish($this->plan());
        $rows = $this->ledger->lines($run->opening_id);
        $this->assertSame(250, $rows->firstWhere('code', '3002')->debit);
        $this->assertSame(2, $rows->where('code', '1102')->count());
        $this->assertSame($center, $rows->firstWhere('detail_id', $detail)->center_id);
        $report = app(TrialBalanceReport::class)->report(['year' => $this->next, 'level' => 'center']);
        $this->assertTrue($report->balanced);
        $this->assertSame(700, $report->rows->get()->firstWhere('axis_id', $center)->debit);
    }

    public function test_no_artificial_amounts_or_zero_documents_and_no_duplicate_on_retry(): void
    {
        $sale = $this->record();
        $this->ledger->reverse($sale->id, '1404/03/02', 'اصلاح');
        $run = $this->finish($this->plan());
        $this->assertNull($run->opening_id);
        $this->assertNull($run->result_id);
        $this->assertNull($run->closing_id);
        $this->assertDatabaseCount('accounting_journals', 2);
    }

    public function test_review_can_be_cancelled_and_success_is_visible_in_both_years(): void
    {
        $this->record(1102, 3002, 100);
        $this->record(6001, 1102, 150);
        $page = Livewire::withQueryParams(['tab' => 'years', 'year' => $this->year])->test(AccountingPage::class);
        $page->call('showProposal', 'closing')->call('reviewRollover')->assertSee('علت بستن سال')
            ->call('cancelRollover')->assertSet('reviewDigest', null)->assertDontSee('علت بستن سال');
        $this->assertDatabaseCount('accounting_journals', 2);
        $page->call('reviewRollover')->set('accepted', true)->set('closingReason', 'تأیید نهایی')
            ->call('confirmRollover')->assertHasNoErrors()->assertSee('سوابق بستن سال')->assertSee('تأیید نهایی')
            ->set('yearId', $this->next)->assertSee('مشاهدهٔ سند افتتاحیه');
        $opening = $this->ledger->journals($this->next)->sole();
        $this->assertSame(50, $this->ledger->lines($opening->id)->firstWhere('code', '3002')->debit);
        $this->get(route('panel.accounting.create', ['year' => $this->next, 'copy' => $opening->id]))->assertNotFound();
        $this->get(route('panel.accounting.journal.print', $opening->id))->assertOk()->assertSee('سند افتتاحیه');
    }

    public function test_opening_failure_rolls_back_both_source_journals_and_their_numbers(): void
    {
        $this->record();
        DB::unprepared("CREATE TRIGGER reject_test_opening BEFORE INSERT ON accounting_journals WHEN NEW.fiscal_kind = 'opening' BEGIN SELECT RAISE(ABORT, 'simulate failure'); END");
        try {
            $this->finish($this->plan());
            $this->fail('Opening must have failed');
        } catch (QueryException $error) {
            $this->assertStringContainsString('simulate failure', $error->getMessage());
        }
        $this->assertDatabaseCount('accounting_journals', 1);
        $this->assertDatabaseCount('accounting_rollovers', 0);
        $this->assertDatabaseHas('accounting_years', ['id' => $this->year, 'closed_at' => null, 'next_number' => 2]);
        $this->assertDatabaseHas('accounting_years', ['id' => $this->next, 'closed_at' => null, 'next_number' => 1]);
    }

    public function test_missing_contiguous_year_or_invalid_profit_account_blocks_commit(): void
    {
        $this->record();
        $this->refused(fn () => $this->ledger->rollover($this->year, $this->ids[1101], $this->plan()->digest, 'آزمون'));
        DB::table('accounting_years')->where('id', $this->next)->update(['starts_on' => Ledger::parseDate('1405/01/02', 'date')]);
        $this->assertArrayHasKey('next', $this->plan()->blocks);
        $this->refused(fn () => $this->finish($this->plan()));
        $this->assertDatabaseCount('accounting_journals', 1);
    }

    public function test_confirmation_and_both_permissions_are_required_and_checked_again(): void
    {
        $this->record();
        $page = Livewire::withQueryParams(['tab' => 'years', 'year' => $this->year])->test(AccountingPage::class);
        $page->call('confirmRollover')->assertHasErrors('rollover')->call('reviewRollover')->set('closingReason', 'تأیید مدیر')->call('confirmRollover')->assertHasErrors('accepted');
        $page->set('accepted', true);
        $owner = auth()->user();
        foreach (['accounting-settings.manage', 'accounting-posting.manage'] as $permission) {
            $this->actingAs(User::factory()->create()->givePermissionTo(['panel.access', 'accounting.view', $permission]));
            $this->assertFalse(auth()->user()->can('accounting-settings.manage') && auth()->user()->can('accounting-posting.manage'));
            Livewire::withQueryParams(['tab' => 'years', 'year' => $this->year])->test(AccountingPage::class)->call('reviewRollover')->assertForbidden();
        }
        $page->call('confirmRollover')->assertForbidden();
        $this->actingAs($owner);
        config(['vira.modules.Accounting.enabled' => false]);
        $this->get('/panel/accounting?tab=years')->assertNotFound();
        $this->assertDatabaseCount('accounting_rollovers', 0);
    }
}

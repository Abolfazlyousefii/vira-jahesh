<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Modules\Accounting\Actions\AccountLedgerReport;
use Modules\Accounting\Actions\JournalArchive;
use Modules\Accounting\Actions\Ledger;
use Modules\Accounting\Actions\PartyLedgerReport;
use Modules\Accounting\Livewire\AccountingPage;
use Modules\Accounting\Livewire\PartyLedgerPage;
use Modules\Core\Models\Party;
use Tests\TestCase;

final class AccountingRegisterTest extends TestCase
{
    use RefreshDatabase;

    private int $year;

    private array $ids;

    private Party $party;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::factory()->create()->assignRole('owner'));
        $this->year = app(Ledger::class)->openYear('سال آزمایشی', '1405/01/01', '1405/12/29');
        $this->party = Party::create(['name' => 'شرکت فردا', 'kind' => 'legal']);
        $this->ids = DB::table('accounting_accounts')->pluck('id', 'code')->all();
    }

    private function entry(string $ref, int $amount, bool $post = true, int $difference = 0): object
    {
        $ledger = app(Ledger::class);
        $draft = $ledger->save(null, (string) Str::uuid(), 0, '1405/01/10', 'گردش نمونه', [
            ['account_id' => $this->ids['1102'], 'debit' => $amount, 'note' => 'واریزی'],
            ['account_id' => $this->ids['1201'], 'party_id' => $this->party->id, 'credit' => $amount - $difference],
        ], $ref);

        return $post ? $ledger->post($draft->id, $draft->version) : $draft;
    }

    public function test_archive_checks_sort_and_outputs_share_the_same_scope(): void
    {
        $a = $this->entry('REF-FIRST', 140000);
        $this->entry('REF-SMALL', 30000, false);
        $draft = $this->entry('REF-OPEN', 55000, false, 1500);
        $archive = app(JournalArchive::class);
        $this->assertSame([$draft->id], $archive->query($this->year, ['control' => 'unequal'])->pluck('id')->all());
        $this->assertSame($a->id, $archive->query($this->year, ['order' => 'debit'])->first()->id);
        $this->assertSame($a->id, $archive->query($this->year, ['order' => 'oldest'])->first()->id);
        $filters = ['year' => $this->year, 'control' => 'unequal', 'order' => 'oldest'];
        $this->get(route('panel.accounting.journals', $filters))->assertOk()->assertSee('REF-OPEN')->assertDontSee('REF-SMALL')->assertSee('archive%5Bcontrol%5D=unequal');
        $this->get(route('panel.accounting.journals.output', ['format' => 'print'] + $filters))->assertOk()->assertSee('REF-OPEN')->assertDontSee('REF-FIRST');
        $this->get(route('panel.accounting.journal', ['journalId' => $draft->id, 'archive' => $filters]))->assertSee('control=unequal')->assertSee('order=oldest');
        app(Ledger::class)->reverse($a->id, '1405/01/12', 'اصلاح دریافت');
        $this->assertSame([$a->id], $archive->query($this->year, ['control' => 'reversed'])->pluck('id')->all());
        $this->assertSame(0, $archive->query($this->year, ['control' => 'attached'])->count());
    }

    public function test_preview_is_read_only_scoped_and_can_step_across_matching_documents(): void
    {
        $first = $this->entry('FIRST-REF', 5000);
        $second = $this->entry('SECOND-REF', 3200);
        $draft = $this->entry('DRAFT-REF', 500, false);
        $this->actingAs(User::factory()->create()->givePermissionTo(['panel.access', 'accounting.view']));
        $page = Livewire::withQueryParams(['tab' => 'journals', 'status' => 'posted'])->test(AccountingPage::class);
        $page->call('previewJournal', $second->id)->assertDispatched('register-preview')->assertSee('واریزی')
            ->assertSee('گردش معین بانک')->assertSee('سند بعدی')->assertDontSee('ادامهٔ ثبت')
            ->assertDontSee('previewJournal()', false)
            ->call('previewJournal', $first->id)->assertSet('previewId', $first->id)
            ->call('dismissPreview')->assertSet('previewId', null)->assertDontSee('واریزی');
        $page->call('previewJournal', $draft->id)->assertNotFound();
        $this->assertDatabaseCount('accounting_journals', 3);
        $this->assertDatabaseCount('accounting_lines', 6);
    }

    public function test_direction_filters_do_not_recalculate_balances_in_either_register(): void
    {
        $a = $this->entry('SHOW-A', 9000);
        $rev = app(Ledger::class)->reverse($a->id, '1405/01/12', 'اصلاح پرداخت');
        $this->entry('SHOW-B', 4000);
        $args = ['year' => $this->year, 'account' => $this->ids['1102'], 'flow' => 'credit'];
        $report = app(AccountLedgerReport::class)->statement($args);
        $this->assertSame(13000, $report->debit);
        $this->assertSame(4000, $report->closing);
        $this->assertSame(4000, (int) $report->movements->sole()->running);
        $this->get(route('panel.accounting.ledger.output', ['format' => 'print'] + $args))->assertOk()->assertDontSee('SHOW-B')->assertSee('4,000');
        $page = Livewire::withQueryParams(['tab' => 'ledger'] + $args)->test(AccountingPage::class);
        $page->call('previewJournal', $rev->id)->assertSee('سند مبنا')->call('dismissPreview')
            ->call('previewJournal', $a->id)->assertNotFound();
        $party = app(PartyLedgerReport::class);
        $period = $party->period($this->year);
        $this->assertSame(-4000, (int) $party->movements($this->party->id, 'customer', $period, 'all', '', 'debit')->sole()->running);
        Livewire::test(PartyLedgerPage::class, ['partyId' => $this->party->id, 'side' => 'customer'])->set('flow', 'debit')
            ->assertDontSee('SHOW-B')->assertSee('پاک کردن فیلترها')
            ->set('movementSearch', 'SHOW-B')->assertSee('گردشی در این نما وجود ندارد')
            ->call('clearMovementFilters')->assertSet('flow', 'all')->assertSet('movementSearch', '')->assertSee('SHOW-B')
            ->set('flow', 'debit')->call('openJournal', $a->id)->assertNotFound();
        $this->get(route('panel.accounting.parties.show.output', ['partyId' => $this->party->id, 'side' => 'customer', 'year' => $this->year, 'format' => 'print', 'flow' => 'debit']))->assertOk()->assertDontSee('SHOW-B')->assertSee('4,000');
    }

    public function test_preview_reauthorizes_each_request_and_honors_deactivation(): void
    {
        $a = $this->entry('NOT-PUBLIC', 5000);
        $page = Livewire::withQueryParams(['tab' => 'journals'])->test(AccountingPage::class);
        $this->actingAs(User::factory()->create()->givePermissionTo('panel.access'));
        $page->call('previewJournal', $a->id)->assertForbidden();
        $this->actingAs(User::factory()->create()->assignRole('owner'));
        $page = Livewire::withQueryParams(['tab' => 'journals'])->test(AccountingPage::class);
        config(['vira.modules.Accounting.enabled' => false]);
        $page->call('previewJournal', $a->id)->assertNotFound();
    }
}

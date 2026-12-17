<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Modules\Accounting\Actions\Ledger;
use Modules\Accounting\Actions\PartyLedgerReport;
use Modules\Accounting\Livewire\JournalEditor;
use Modules\Core\Models\Party;
use Tests\TestCase;

final class JournalDeskTest extends TestCase
{
    use RefreshDatabase;

    private array $ids;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::factory()->create()->assignRole('owner'));
        app(Ledger::class)->openYear('سال آزمون', '1405/01/01', '1405/12/29');
        $this->ids = DB::table('accounting_accounts')->pluck('id', 'code')->all();
    }

    public function test_keyboard_selection_uses_current_input_and_never_chooses_an_ambiguous_match(): void
    {
        $party = Party::create(['name' => 'شرکت فردا', 'kind' => 'legal']);
        Livewire::test(JournalEditor::class)->assertSee('میانبرها')
            ->call('openPicker', 0, 'account', '۱۱')->assertSet('pickerSearch', '۱۱')
            ->call('acceptSearch', '۱۱')->assertSet('pickerRow', 0)->assertSet('rows.0.account_id', '')
            ->call('acceptSearch', '۹۹۹۹۹')->assertSee('نتیجه‌ای پیدا نشد.')->assertSet('pickerRow', 0)
            ->call('acceptSearch', '۱۲۰۱')->assertSet('rows.0.account_id', $this->ids['1201'])->assertSet('pickerRow', null)
            ->call('openPicker', 0, 'party')->call('acceptSearch', $party->code)->assertSet('rows.0.party_id', $party->id)
            ->call('openPicker', 1, 'account')->set('pickerGroup', $this->ids['2'])
            ->call('acceptSearch', '۱۱۰۲')->assertSet('rows.1.account_id', '')
            ->set('pickerGroup', 0)->call('acceptSearch', '١١٠٢')->assertSet('rows.1.account_id', $this->ids['1102']);
        $this->assertDatabaseCount('accounting_journals', 0);
    }

    public function test_insert_reorder_remove_and_restore_preserve_line_identity_and_money(): void
    {
        $editor = Livewire::test(JournalEditor::class)->set('rows.0.debit', '۱۲۳٬۰۰۰')->set('rows.1.credit', '123000');
        $keys = $editor->get('rowKeys');
        $editor->call('insertAfter', 0)->assertCount('rows', 3)->assertSet('rows.1.debit', '')->assertSet('rowKeys.2', $keys[1])
            ->assertSeeHtml('wire:key="accounting-row-'.$keys[1].'-at-2"')
            ->call('moveRow', 2, -1)->assertSet('rowKeys.1', $keys[1])->assertSet('rows.1.credit', '123000')
            ->assertSeeHtml('wire:key="accounting-row-'.$keys[1].'-at-1"')
            ->call('removeRow', 0)->assertSet('rows.0.credit', '123000')->call('restoreRow')
            ->assertSet('rowKeys.0', $keys[0])->assertSet('rows.0.debit', '۱۲۳٬۰۰۰')->assertSet('rows.1.credit', '123000')
            ->call('restoreRow')->assertCount('rows', 3);
        $this->assertDatabaseCount('accounting_journals', 0);
    }

    public function test_restored_row_reaches_the_party_statement_only_after_posting(): void
    {
        $party = Party::create(['name' => 'شرکت فردا', 'kind' => 'legal']);
        $report = app(PartyLedgerReport::class);
        $period = $report->period(null);
        $editor = Livewire::test(JournalEditor::class)->set('journalDescription', 'دریافت از مشتری')
            ->call('openPicker', 0, 'account')->call('acceptSearch', '۱۱۰۲')
            ->set('rows.0.debit', '۱۲۳,۴۵۶,۷۸۹')
            ->call('openPicker', 1, 'account')->call('acceptSearch', '۱۲۰۱')
            ->call('openPicker', 1, 'party')->call('acceptSearch', $party->code)
            ->set('rows.1.note', 'تسویه')->call('balanceRow', 1)->assertDispatched('journal-amount-filled', index: 1)
            ->call('moveRow', 1, -1)->call('removeRow', 0)->call('restoreRow')
            ->call('review')->assertHasNoErrors()->assertDispatched('journal-reviewed');
        $this->assertDatabaseCount('accounting_journals', 0);
        $editor->call('save')->assertHasNoErrors();
        $id = DB::table('accounting_journals')->where('status', 'draft')->sole()->id;
        $this->assertSame(0, $report->accounts($period)->count());
        $this->assertDatabaseHas('accounting_lines', ['journal_id' => $id, 'party_id' => $party->id, 'note' => 'تسویه', 'credit' => 123456789]);

        Livewire::test(JournalEditor::class, ['journalId' => $id])->assertSet('rows.0.party_id', $party->id)
            ->assertSet('rows.1.debit', '123456789')->call('post')->assertHasNoErrors();
        $this->assertSame(-123456789, (int) $report->statement($party->id, 'customer', $period)['summary']->closing);
    }

    public function test_desk_commands_respect_permissions_and_disabled_module(): void
    {
        $editor = Livewire::test(JournalEditor::class);
        $this->actingAs(User::factory()->create()->givePermissionTo(['panel.access', 'accounting.view']));
        $editor->call('insertAfter', 0)->assertForbidden();
        config(['vira.modules.Accounting.enabled' => false]);
        $this->get(route('panel.accounting.create'))->assertNotFound();
    }

    public function test_posted_journal_cannot_be_edited_by_replaying_a_row_command(): void
    {
        $ledger = app(Ledger::class);
        $draft = $ledger->save(null, (string) Str::uuid(), 0, '1405/02/01', 'سند مبنا', [
            ['account_id' => $this->ids['1101'], 'debit' => 1000],
            ['account_id' => $this->ids['1102'], 'credit' => 1000],
        ]);
        $editor = Livewire::test(JournalEditor::class, ['journalId' => $draft->id]);
        $ledger->post($draft->id, $draft->version);
        $editor->call('moveRow', 0, 1)->assertForbidden();
        $this->assertDatabaseCount('accounting_lines', 2);
    }
}

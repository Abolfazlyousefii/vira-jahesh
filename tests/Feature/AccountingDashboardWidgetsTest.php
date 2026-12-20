<?php

namespace Tests\Feature;

use App\Livewire\FoundationDashboard;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Modules\Accounting\Actions\ChequeBook;
use Modules\Accounting\Actions\Ledger;
use Modules\Core\Models\Party;
use Tests\TestCase;

final class AccountingDashboardWidgetsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now('Asia/Tehran')->setDate(2026, 12, 20)->setTime(0, 5));
        $this->seed();
        $this->actingAs(User::factory()->create()->assignRole('owner'));
    }

    public function test_widgets_retain_opt_in_state_across_reordering_disabling_and_reactivation(): void
    {
        Livewire::test(FoundationDashboard::class)
            ->call('resizeWidget', 'accounting.drafts', 'wide')
            ->call('moveWidget', 'accounting.due', 'up')
            ->assertDontSee('اسناد در انتظار ثبت')->assertDontSee('چک‌های سررسیدشده')
            ->call('toggleWidget', 'accounting.drafts')->assertSee('سال مالی جاری تعریف نشده است.')
            ->call('toggleWidget', 'accounting.due');
        config(['vira.modules.Accounting.enabled' => false]);
        Livewire::test(FoundationDashboard::class)->set('editing', true)
            ->assertDontSee('اسناد در انتظار ثبت')->assertDontSee('چک‌های سررسیدشده')
            ->call('toggleWidget', 'accounting.due')->assertNotFound();
        config(['vira.modules.Accounting.enabled' => true]);
        Livewire::test(FoundationDashboard::class)->assertSee('اسناد در انتظار ثبت')->assertSee('چک‌های سررسیدشده');

        $reader = User::factory()->create();
        $reader->givePermissionTo(['panel.access', 'accounting-cheques.view']);
        Livewire::actingAs($reader)->test(FoundationDashboard::class)->set('editing', true)
            ->assertDontSee('چک‌های سررسیدشده')->call('resizeWidget', 'accounting.due', 'wide')->assertForbidden();
    }

    public function test_links_match_current_fiscal_drafts_and_only_open_cheques_due_through_today_in_tehran(): void
    {
        $ledger = app(Ledger::class);
        $year = $ledger->openYear('سال جاری', '1405/01/01', '1405/12/29');
        $ledger->openYear('سال آینده', '1406/01/01', '1406/12/29');
        $ids = DB::table('accounting_accounts')->pluck('id', 'code');
        foreach (['1405/02/01', '1406/02/01', '1405/02/02'] as $date) {
            $draft = $ledger->save(null, (string) Str::uuid(), 0, $date, 'نمونه '.$date, [
                ['account_id' => $ids['1101'], 'debit' => 700],
                ['account_id' => $ids['3001'], 'credit' => 700],
            ]);
        }
        $ledger->post($draft->id, $draft->version);
        $party = Party::create(['name' => 'شخص نمونه', 'kind' => 'legal']);
        foreach ([['held', -1], ['issued', 0], ['pending', 0], ['cleared', -2], ['held', 1]] as $i => [$state, $offset]) {
            $cheque = app(ChequeBook::class)->register([
                'kind' => 'in', 'purpose' => 'trade', 'party' => $party->id, 'amount' => '100', 'serial' => (string) (20000 + $i),
                'series' => '112', 'bank' => 'بانک', 'branch' => 'شعبه', 'issuer' => 'صادرکننده', 'format' => 'classic',
                'date' => '1405/02/01', 'issued' => '1405/02/01', 'due' => Ledger::jalali(now('Asia/Tehran')->addDays($offset)->toDateString()),
                'location' => 'صندوق',
            ], (string) Str::uuid());
            DB::table('accounting_cheques')->where('id', $cheque->id)->update(['state' => $state]);
        }
        $drafts = route('panel.accounting.journals', ['year' => $year, 'status' => 'draft']);
        $due = route('panel.accounting.cheques', ['due' => 'today']);
        Livewire::test(FoundationDashboard::class)
            ->call('toggleWidget', 'accounting.drafts')->call('toggleWidget', 'accounting.due')
            ->assertViewHas('widgets', function ($widgets) {
                $data = collect($widgets)->pluck('data', 'key');

                return $data['accounting.drafts']['value'] === 1 && $data['accounting.due']['value'] === 2;
            })
            ->assertSee($drafts)->assertSee($due);
        $this->get($drafts)->assertSee('نمونه 1405/02/01')->assertDontSee('نمونه 1405/02/02')->assertDontSee('نمونه 1406/02/01');
        $this->get($due)->assertSee('20000')->assertSee('20001')->assertDontSee('20002')->assertDontSee('20003')->assertDontSee('20004');
    }
}

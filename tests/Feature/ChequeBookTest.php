<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Accounting\Actions\ChartWorkspace;
use Modules\Accounting\Actions\ChequeBook;
use Modules\Accounting\Actions\Ledger;
use Modules\Accounting\Livewire\ChequesPage;
use Modules\Accounting\Livewire\PostingRulesPage;
use Modules\Core\Models\Party;
use Tests\TestCase;

final class ChequeBookTest extends TestCase
{
    use RefreshDatabase;

    private ChequeBook $book;

    private Ledger $ledger;

    private int $bank;

    private int $person;

    private int $other;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now('Asia/Tehran')->setDate(2026, 12, 16)->setTime(12, 0));
        $this->seed();
        $this->actingAs($this->owner = User::factory()->create()->assignRole('owner'));
        $this->ledger = app(Ledger::class);
        $this->ledger->openYear('سال آزمون', '1405/01/01', '1405/12/29');
        $this->person = Party::create(['name' => 'شخص نمونه', 'kind' => 'legal'])->id;
        $this->other = Party::create(['name' => 'فروشگاه آزمایشی', 'kind' => 'legal'])->id;
        $this->bank = DB::table('accounting_dimensions')->insertGetId(['book_id' => 1, 'code' => '902', 'name' => 'جاری آزمون', 'type' => 'detail', 'detail_groups' => '["bank"]']);
        $this->book = app(ChequeBook::class);
    }

    private function form(string $kind = 'in'): array
    {
        return ['kind' => $kind, 'purpose' => 'trade', 'party' => $this->person, 'amount' => '۱٬۲۳۴٬۵۶۷', 'serial' => '۰۰۰۷۵۴', 'series' => '۱۱۲',
            'bank' => 'بانک نمونه', 'branch' => 'شعبه یک', 'issuer' => 'صادرکننده نمونه', 'sayad' => '۰۰۱۲۳۴۵۶۷۸۹۰۱۲۳۴', 'format' => 'sayad',
            'date' => '1405/02/01', 'issued' => '1405/02/01', 'due' => '1405/03/01', 'location' => 'صندوق', 'account' => $kind === 'out' ? $this->bank : null, 'note' => 'بابت خرید'];
    }

    private function create(array $changes = []): object
    {
        return $this->book->register($changes + $this->form(), (string) Str::uuid());
    }

    private function data(array $changes = []): array
    {
        return $changes + ['date' => '1405/03/01', 'reference' => 'پیگیری ۱۲', 'note' => 'بررسی نمونه', 'account' => null, 'recipient' => null, 'verified' => true];
    }

    private function act(object $ch, string $op, array $changes = []): object
    {
        $data = $this->data($changes);
        $plan = $this->book->plan($ch->id, $ch->version, $op, $data);

        return $this->book->commit($ch->id, $ch->version, $op, $data, (string) Str::uuid(), $plan->digest);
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

    private function amounts(string $debit, string $credit): object
    {
        $j = DB::table('accounting_journals')->latest('id')->first();
        $this->assertSame('posted', $j->status);
        $lines = $this->ledger->lines($j->id)->keyBy('code');
        $this->assertSame(1234567, $lines[$debit]->debit);
        $this->assertSame(1234567, $lines[$credit]->credit);

        return $j;
    }

    public function test_only_clearance_consumes_its_selected_bank_rule(): void
    {
        app(ChartWorkspace::class)->change('leaf', DB::table('accounting_books')->value('chart_version'), ['code' => '1108', 'parent' => '11', 'name' => 'بانک شعبه', 'nature' => 'debit', 'detail' => 'required', 'groups' => ['bank']]);
        $held = $this->act($this->create(), 'approve');
        $bank = $this->act($held, 'deposit', ['account' => $this->bank]);
        $input = $this->data();
        $plan = $this->book->plan($bank->id, $bank->version, 'clear', $input);
        Livewire::test(PostingRulesPage::class)->call('choose', 'clear_in')->set('accounts.bank', '1108')->set('method', 'collection')->call('preview')->assertHasNoErrors()->assertSet('sample.credit.code', '1204')->call('publish')->assertHasNoErrors();
        $this->invalid(fn () => $this->book->commit($bank->id, $bank->version, 'clear', $input, (string) Str::uuid(), $plan->digest));
        $this->act($bank, 'clear');
        $j = $this->amounts('1108', '1204');
        $this->assertNotNull($j->rule_version_id);
        $this->assertSame(1, DB::table('accounting_journals')->whereNotNull('rule_version_id')->count());
    }

    public function test_deposit_is_not_clearing_and_duplicate_confirmation_cannot_double_post(): void
    {
        $ch = $this->create();
        $this->assertSame('pending', $ch->state);
        $this->assertDatabaseCount('accounting_journals', 0);
        $this->invalid(fn () => $this->act($ch, 'approve', ['verified' => false]));
        $held = $this->act($ch, 'approve');
        $this->amounts('1202', '1201');
        $this->invalid(fn () => $this->act($ch, 'approve'));
        $this->invalid(fn () => $this->act($held, 'deposit'));
        $bank = $this->act($held, 'deposit', ['account' => $this->bank]);
        $this->assertSame('collecting', $bank->state);
        $this->amounts('1204', '1202');
        $this->assertDatabaseCount('accounting_journals', 2);
        $input = $this->data();
        $plan = $this->book->plan($bank->id, $bank->version, 'clear', $input);
        $key = (string) Str::uuid();
        for ($i = 0; $i < 2; $i++) {
            $c = $this->book->commit($bank->id, $bank->version, 'clear', $input, $key, $plan->digest);
            $this->assertSame('cleared', $c->state);
        }
        $this->assertDatabaseCount('accounting_journals', 3);
        $this->assertDatabaseCount('accounting_cheque_events', 4);
        $j = $this->amounts('1102', '1204');
        $this->assertSame($this->bank, $this->ledger->lines($j->id)->firstWhere('code', '1102')->detail_id);
        $this->invalid(fn () => $this->act($c, 'bounce'));
        $this->invalid(fn () => $this->ledger->reverse(DB::table('accounting_journals')->min('id'), '1405/03/02', 'اصلاح'));
        $this->invalid(fn () => $this->ledger->reverse($j->id, '1405/10/01', 'اصلاح در آینده'));
        $this->assertSame('cleared', $this->book->find($ch->id)->state);
        $this->assertDatabaseCount('accounting_journals', 3);
        $this->ledger->reverse($j->id, '1405/03/02', 'اصلاح');
        $this->assertSame('collecting', $this->book->find($ch->id)->state);
        $this->assertDatabaseCount('accounting_cheque_events', 5);
    }

    public function test_outgoing_bounce_and_retry_never_credit_the_bank_until_paid(): void
    {
        $ch = $this->create($this->form('out'));
        $issued = $this->act($ch, 'approve', ['date' => '1405/02/01']);
        $this->assertSame('issued', $issued->state);
        $this->amounts('2101', '2102');
        $this->invalid(fn () => $this->act($issued, 'clear', ['date' => '1405/02/28']));
        $this->invalid(fn () => $this->act($issued, 'deposit', ['account' => $this->bank]));
        $bounced = $this->act($issued, 'bounce');
        $this->amounts('2102', '2101');
        $retry = $this->act($bounced, 'retry');
        $this->amounts('2101', '2102');
        $this->act($retry, 'clear');
        $this->amounts('2102', '1102');
    }

    public function test_endorsement_tracks_both_parties_and_bounce_reopens_their_trade_accounts(): void
    {
        $held = $this->act($this->create(), 'approve');
        $this->invalid(fn () => $this->act($held, 'endorse', ['recipient' => $this->person]));
        $spent = $this->act($held, 'endorse', ['recipient' => $this->other]);
        $this->assertSame('endorsed', $spent->state);
        $this->amounts('2101', '1202');
        $bounced = $this->act($spent, 'bounce');
        $j = $this->amounts('1201', '2101');
        $this->assertSame($this->other, $this->ledger->lines($j->id)->firstWhere('code', '2101')->party_id);
        $retry = $this->act($bounced, 'retry', ['account' => $this->bank]);
        $this->amounts('1204', '1201');
        $this->act($retry, 'withdraw');
        $this->amounts('1202', '1204');
    }

    public function test_guarantee_has_no_cash_effect_and_return_is_final(): void
    {
        $ch = $this->act($this->create(['purpose' => 'guarantee']), 'approve');
        $this->invalid(fn () => $this->act($ch, 'endorse', ['recipient' => $this->other]));
        $this->invalid(fn () => $this->act($ch, 'clear', ['account' => $this->bank]));
        $done = $this->act($ch, 'return');
        $this->assertSame('returned', $done->state);
        $this->assertSame([], ChequeBook::allowed($done));
        $this->assertDatabaseCount('accounting_journals', 0);
    }

    public function test_validation_masks_unique_identity_and_prevents_replaying_different_requests(): void
    {
        foreach ([['amount' => '-1'], ['amount' => '12,45'], ['sayad' => '0123'], ['due' => '1405/01/01'], ['party' => 999], ['kind' => 'out'], ['issued' => '1405/02/31', 'date' => '1405/02/01']] as $bad) {
            $this->invalid(fn () => $this->create($bad));
        }
        $key = (string) Str::uuid();
        $first = $this->book->register($this->form(), $key);
        $this->assertSame($first->id, $this->book->register($this->form(), $key)->id);
        $this->invalid(fn () => $this->book->register(['serial' => '777'] + $this->form(), $key));
        $this->invalid(fn () => $this->create(['serial' => '33333']));
        $this->assertDatabaseCount('accounting_cheques', 1);
        $this->assertStringNotContainsString('0012345678901234', json_encode(DB::table('accounting_cheques')->first()));
        $this->get('/panel/accounting/cheques')->assertOk()->assertSee('شخص نمونه')->assertDontSee('0012345678901234');
        $this->get('/panel/accounting/cheques?cheque='.$first->id)->assertOk()->assertSee('صندوق')->assertDontSee('0012345678901234');
    }

    public function test_calendar_filters_only_open_items_and_keeps_guarantees_separate_from_trade(): void
    {
        $due = Ledger::jalali(now('Asia/Tehran')->toDateString());
        $check = $this->act($this->create(['due' => $due]), 'approve');
        $this->create(['serial' => '777666', 'due' => $due, 'sayad' => '0000000000000012', 'purpose' => 'guarantee']);
        Livewire::test(ChequesPage::class)->call('toggleCalendar')->assertSee('تقویم سررسید')
            ->call('moveMonth', -1)->call('moveMonth', 1)->call('day', $due)->assertSee('000754')->assertDontSee('777666')
            ->call('clearFilters')->set('kind', 'guarantee')->assertSee('777666')->assertDontSee('000754')
            ->call('clearFilters')->set('when', 'today')->assertSee('000754')->assertDontSee('777666')
            ->set('q', 'بدون نتیجه')->assertSee('چکی با این مشخصات پیدا نشد');
        $this->assertSame('0012345678901234', $this->book->reveal($check->id));
        $this->assertDatabaseCount('accounting_cheque_access', 1);
        $this->get('/panel/accounting/cheques?journal='.DB::table('accounting_journals')->value('id'))->assertOk()->assertSee('سابقهٔ رسیدگی');
    }

    public function test_approval_is_rechecked_after_preview_and_cancellation_preserves_history(): void
    {
        $c = $this->create();
        $data = $this->data();
        $plan = $this->book->plan($c->id, $c->version, 'approve', $data);
        $this->invalid(fn () => $this->book->commit($c->id, $c->version, 'approve', ['note' => 'تغییر'] + $data, (string) Str::uuid(), $plan->digest));
        $this->assertDatabaseCount('accounting_journals', 0);
        $this->assertSame('cancelled', $this->act($c, 'cancel')->state);
        $new = $this->create();
        $this->assertNotSame($c->id, $new->id);
        $this->assertCount(2, $this->book->history($c->id));
        $this->actingAs(User::factory()->create()->givePermissionTo(['panel.access', 'accounting.view', 'accounting.manage', 'accounting-cheques.view', 'accounting-cheques.manage']));
        Livewire::test(ChequesPage::class)->call('show', $new->id)->call('begin', 'approve')->assertForbidden();
    }

    public function test_page_role_checks_and_module_deactivation(): void
    {
        $page = Livewire::test(ChequesPage::class)->call('start')->set('form', $this->form())->call('register')->assertHasNoErrors();
        $ch = DB::table('accounting_cheques')->sole();
        $page->call('begin', 'approve')->set('action', $this->data())->call('review')->assertHasNoErrors()->call('confirm')->assertHasNoErrors();
        $this->assertSame('held', $this->book->find($ch->id)->state);
        $this->actingAs(User::factory()->create()->givePermissionTo(['panel.access', 'accounting.view', 'accounting-cheques.view']));
        $this->get('/panel/accounting/cheques')->assertOk()->assertDontSee('ثبت چک جدید');
        $page->call('start')->assertForbidden();
        $this->actingAs(User::factory()->create()->givePermissionTo(['panel.access', 'accounting.view', 'accounting-posting.manage', 'accounting.manage']));
        $this->get('/panel/accounting/cheques')->assertForbidden();
        $this->actingAs($this->owner);
        config(['vira.modules.Accounting.enabled' => false]);
        $this->get('/panel/accounting/cheques')->assertNotFound();
    }
}

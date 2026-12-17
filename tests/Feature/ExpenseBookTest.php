<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Accounting\Actions\ChartWorkspace;
use Modules\Accounting\Actions\ChequeBook;
use Modules\Accounting\Actions\ExpenseBook;
use Modules\Accounting\Actions\ExpenseSettlement;
use Modules\Accounting\Actions\ExpenseSetup;
use Modules\Accounting\Actions\FiscalClosing;
use Modules\Accounting\Actions\JournalArchive;
use Modules\Accounting\Actions\Ledger;
use Modules\Accounting\Actions\Treasury;
use Modules\Accounting\Livewire\ExpensesPage;
use Modules\Accounting\Livewire\PostingRulesPage;
use Modules\Core\Models\Party;
use Tests\TestCase;

final class ExpenseBookTest extends TestCase
{
    use RefreshDatabase;

    private ExpenseBook $book;

    private ExpenseSetup $setup;

    private Ledger $ledger;

    private int $year;

    private int $party;

    private int $category;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now('Asia/Tehran')->setDate(2026, 12, 16)->setTime(12, 0));
        $this->seed();
        $this->actingAs($this->owner = User::factory()->create()->assignRole('owner'));
        $this->ledger = app(Ledger::class);
        $this->year = $this->ledger->openYear('سال آزمون', '1405/01/01', '1405/12/29');
        $this->party = Party::create(['name' => 'شخص نمونه', 'kind' => 'legal'])->id;
        $this->book = app(ExpenseBook::class);
        $this->setup = app(ExpenseSetup::class);
        $this->category = $this->setup->categories()->firstWhere('code', '6002')->id;
    }

    private function form(array $values = []): array
    {
        return $values + ['kind' => 'expense', 'title' => 'ارسال سفارش', 'date' => '1405/09/20', 'category' => $this->category, 'method' => 'cash', 'amount' => '۱۲۰٬۰۰۰'];
    }

    private function postExpense(array $values = []): object
    {
        $data = $this->form($values);
        $plan = $this->book->plan($data);

        return $this->book->save($data, (string) Str::uuid(), 0, 'posted', $plan->digest);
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

    private function fund(): int
    {
        return $this->setup->fund(['name' => 'تنخواه شعبه', 'person' => $this->party, 'limit' => '500000', 'code' => '765']);
    }

    public function test_expense_rule_respects_the_category_and_overrides_only_the_fund_side(): void
    {
        app(ChartWorkspace::class)->change('leaf', DB::table('accounting_books')->value('chart_version'), ['code' => '1109', 'parent' => '11', 'name' => 'صندوق شعبه', 'nature' => 'debit', 'detail' => 'optional', 'groups' => ['cash']]);
        Livewire::test(PostingRulesPage::class)->call('choose', 'expense')->set('accounts.cash', '1109')->set('category', '6002')->call('preview')->assertSet('sample.debit.code', '6002')->call('publish')->assertHasNoErrors();
        $expense = $this->postExpense();
        $lines = $this->ledger->lines($expense->journal_id)->keyBy('code');
        $this->assertSame(120000, $lines['6002']->debit);
        $this->assertSame(120000, $lines['1109']->credit);
        $this->assertNotNull($this->ledger->journal($expense->journal_id)->rule_version_id);
    }

    public function test_post_is_balanced_and_idempotent_and_can_be_reversed_once(): void
    {
        $form = $this->form(['reference' => 'ABC']);
        $token = (string) Str::uuid();
        $digest = $this->book->plan($form)->digest;
        $d = $this->book->save($form, $token, 0, 'posted', $digest);
        $this->assertEquals($d->id, $this->book->save($form, $token, 0, 'posted', $digest)->id);
        $this->assertDatabaseCount('accounting_journals', 1);
        $lines = $this->ledger->lines($d->journal_id)->keyBy('code');
        $this->assertSame(120000, $lines['6002']->debit);
        $this->assertSame(120000, $lines['1101']->credit);
        $this->invalid(fn () => $this->postExpense(['reference' => 'ABC']));
        $this->ledger->reverse($d->journal_id, '1405/09/22', 'اصلاح');
        $this->assertSame('reversed', $this->book->find($d->id)->status);
        $this->get('/panel/accounting/expenses?journal='.$d->journal_id)->assertOk()->assertSee('ارسال سفارش');
    }

    public function test_petty_cash_transfers_are_not_costs_and_pending_reserves_funds(): void
    {
        $f = $this->fund();
        $load = ['kind' => 'load', 'fund' => $f, 'amount' => '400000', 'category' => null];
        $top = $this->postExpense($load);
        $this->assertSame(['1101', '1104'], $this->ledger->lines($top->journal_id)->pluck('code')->sort()->values()->all());
        $this->invalid(fn () => $this->postExpense($load));
        $form = $this->form(['fund' => $f, 'method' => 'fund']);
        $t = (string) Str::uuid();
        $draft = $this->book->save($form, $t, 0, 'draft');
        $this->assertSame(400000, $this->setup->funds()->get($f)->available);
        $pending = $this->book->save($form, $t, 1, 'pending');
        $this->assertSame(280000, $this->setup->funds()->get($f)->available);
        $this->invalid(fn () => $this->postExpense(['kind' => 'refund', 'category' => null, 'fund' => $f, 'amount' => '300000']));
        $this->invalid(fn () => $this->ledger->reverse($top->journal_id, '1405/09/21', 'اصلاح'));
        $this->assertDatabaseCount('accounting_journals', 1);
        $this->invalid(fn () => $this->book->save(['amount' => '1000'] + $form, $t, 2, 'posted', $this->book->plan($form, $pending->id)->digest));
        $posted = $this->book->save($form, $t, 2, 'posted', $this->book->plan($form, $pending->id)->digest);
        $this->assertSame(280000, $this->setup->funds()->get($f)->balance);
        $this->assertSame(0, $this->setup->funds()->get($f)->pending);
        $this->invalid(fn () => $this->setup->close($f));
        $this->postExpense(['kind' => 'refund', 'category' => null, 'fund' => $f, 'amount' => '280000']);
        $this->setup->close($f);
        $this->invalid(fn () => $this->ledger->reverse($posted->journal_id, '1405/09/21', 'اصلاح'));
        $this->invalid(fn () => $this->postExpense($load));
    }

    public function test_delayed_approval_respects_daily_funds_and_open_expenses_block_year_close(): void
    {
        $fund = $this->fund();
        $this->postExpense(['kind' => 'load', 'fund' => $fund, 'amount' => '400000', 'category' => null]);
        $data = $this->form(['fund' => $fund, 'method' => 'fund']);
        $token = (string) Str::uuid();
        $pending = $this->book->save($data, $token, 0, 'pending');
        $this->postExpense(['date' => '1405/09/21'] + $data);
        $this->invalid(fn () => $this->postExpense(['date' => '1405/09/19'] + $data));
        $this->book->save($data, $token, 1, 'posted', $this->book->plan($data, $pending->id)->digest);
        $this->assertSame(160000, $this->setup->funds()->get($fund)->balance);
        $this->book->save($data, (string) Str::uuid(), 0, 'draft');
        $this->assertArrayHasKey('expenses', app(FiscalClosing::class)->inspect($this->year)->blocks);
    }

    public function test_approval_returns_preserve_history_and_recheck_category_and_date(): void
    {
        $f = $this->fund();
        $this->postExpense(['kind' => 'load', 'category' => null, 'fund' => $f, 'amount' => '400000']);
        $form = $this->form(['fund' => $f, 'method' => 'fund']);
        $t = (string) Str::uuid();
        $p = $this->book->save($form, $t, 0, 'pending');
        $this->book->decide($p->id, 1, 'returned', 'مدرک ناقص');
        $this->assertSame(400000, $this->setup->funds()->get($f)->available);
        $this->invalid(fn () => $this->book->save($form, $t, 1, 'pending'));
        $d = $this->book->save($form, $t, 2, 'pending');
        $this->assertCount(3, $this->book->history($d->id));
        $this->setup->toggle($this->category);
        $this->invalid(fn () => $this->book->plan($form, $d->id));
        $this->invalid(fn () => $this->postExpense(['kind' => 'load', 'category' => null, 'fund' => $f, 'date' => '1405/10/22']));
        $this->book->decide($d->id, 3, 'returned', 'دسته غیرفعال');
        $this->book->decide($d->id, 4, 'cancelled', 'لغو');
        $this->assertSame(400000, $this->setup->funds()->get($f)->available);
    }

    public function test_unpaid_expense_uses_party_and_allocating_real_voucher_does_not_duplicate_cost(): void
    {
        $e = $this->postExpense(['method' => 'due', 'party' => $this->party]);
        $this->assertSame($this->party, $this->ledger->lines($e->journal_id)->firstWhere('code', '2101')->party_id);
        $tr = app(Treasury::class);
        $data = ['kind' => 'payment', 'date' => '1405/09/21', 'description' => 'پرداخت', 'party' => $this->party, 'lines' => [['method' => 'cash', 'amount' => '120000']]];
        $voucher = $tr->save($this->year, $data, (string) Str::uuid(), 0, $tr->plan($this->year, $data)->digest);
        $links = app(ExpenseSettlement::class);
        $links->attach($e->id, 'voucher', $voucher->id);
        $this->assertSame(0, $this->book->find($e->id)->remaining);
        $this->assertDatabaseCount('accounting_journals', 2);
        $this->invalid(fn () => $this->ledger->reverse($e->journal_id, '1405/09/22', 'اصلاح'));
        $this->ledger->reverse($voucher->journal_id, '1405/09/22', 'اصلاح');
        $this->assertSame(120000, $this->book->find($e->id)->remaining);
    }

    public function test_outgoing_cheque_partially_allocates_and_bounce_restores_debt(): void
    {
        $e = $this->postExpense(['method' => 'due', 'party' => $this->party, 'amount' => '150000']);
        $bank = DB::table('accounting_dimensions')->insertGetId(['book_id' => 1, 'code' => '902', 'name' => 'جاری آزمون', 'type' => 'detail', 'detail_groups' => '["bank"]']);
        $cheques = app(ChequeBook::class);
        $ch = $cheques->register(['kind' => 'out', 'purpose' => 'trade', 'party' => $this->party, 'amount' => '۱۲۰۰۰۰', 'serial' => '۰۰۰۷۵۴', 'series' => '۱۱۲',
            'bank' => 'بانک نمونه', 'branch' => 'شعبه یک', 'issuer' => 'صادرکننده نمونه', 'sayad' => '۰۰۱۲۳۴۵۶۷۸۹۰۱۲۳۴', 'format' => 'sayad',
            'date' => '1405/09/20', 'issued' => '1405/09/20', 'due' => '1405/09/21', 'location' => 'صندوق', 'account' => $bank, 'note' => 'بابت هزینه'], (string) Str::uuid());
        $data = ['date' => '1405/09/21', 'reference' => 'پیگیری ۱۲', 'note' => 'بررسی نمونه', 'account' => null, 'recipient' => null, 'verified' => true];
        foreach (['approve', 'bounce'] as $op) {
            $plan = $cheques->plan($ch->id, $ch->version, $op, $data);
            $ch = $cheques->commit($ch->id, $ch->version, $op, $data, (string) Str::uuid(), $plan->digest);
            if ($op === 'approve') {
                app(ExpenseSettlement::class)->attach($e->id, 'cheque', $ch->id);
                $this->assertSame(30000, $this->book->find($e->id)->remaining);
                $this->invalid(fn () => app(ExpenseSettlement::class)->attach($e->id, 'cheque', $ch->id));
            }
        }
        $this->assertSame(150000, $this->book->find($e->id)->remaining);
        $this->assertDatabaseCount('accounting_journals', 3);
    }

    public function test_bank_tracking_and_cost_center_splits_and_review(): void
    {
        $id = fn ($code, $type) => DB::table('accounting_dimensions')->insertGetId(['book_id' => 1, 'code' => $code, 'name' => 'آزمون '.$code, 'type' => $type, 'detail_groups' => $type === 'detail' ? '["bank"]' : '[]']);
        $bank = $id('903', 'detail');
        $one = $id('102', 'center');
        $two = $id('103', 'center');
        $data = ['method' => 'bank', 'detail' => $bank, 'tracking' => 'A001', 'split' => [['center' => $one, 'amount' => '45000'], ['center' => $two, 'amount' => '75000']]];
        $this->invalid(fn () => $this->postExpense(['amount' => '220000'] + $data));
        $this->invalid(fn () => $this->postExpense(['tracking' => ''] + $data));
        $form = $this->form($data);
        Livewire::test(ExpensesPage::class)->call('start')->set('form', $form)->call('save', 'pending')->assertHasNoErrors()
            ->call('resume')->assertSet('mode', 'review')->call('save', 'posted')->assertHasNoErrors()->assertSee('سند حسابداری');
        $this->assertDatabaseCount('accounting_lines', 3);
        $this->assertDatabaseHas('accounting_lines', ['center_id' => $one, 'debit' => 45000]);
        $this->invalid(fn () => $this->postExpense(['tracking' => 'a001'] + $data));
        $tr = app(Treasury::class);
        $input = ['kind' => 'payment', 'date' => '1405/09/20', 'description' => 'پرداخت', 'party' => $this->party, 'lines' => [['method' => 'bank', 'detail' => $bank, 'tracking' => 'a001', 'amount' => '120000']]];
        $this->invalid(fn () => $tr->save($this->year, $input, (string) Str::uuid(), 0, $tr->plan($this->year, $input)->digest));
        $this->assertDatabaseCount('accounting_journals', 1);
    }

    public function test_drafts_prevent_simple_close_and_archive_sources_stay_separate(): void
    {
        $draft = $this->book->save($this->form(), (string) Str::uuid(), 0, 'draft');
        $this->invalid(fn () => $this->ledger->closeYear($this->year, 'تعیین تکلیف سال مالی'));
        $this->book->decide($draft->id, $draft->version, 'cancelled', 'انصراف');
        $fund = $this->fund();
        $this->postExpense(['kind' => 'load', 'fund' => $fund, 'amount' => '350000', 'category' => null]);
        $this->postExpense(['method' => 'fund', 'fund' => $fund]);
        $this->postExpense(['method' => 'due', 'party' => $this->party]);
        $archive = app(JournalArchive::class);
        $this->assertSame(3, $archive->query($this->year, ['source' => 'expenses'])->count());
        $this->assertSame(0, $archive->query($this->year, ['source' => 'treasury'])->count());
        $this->assertSame(0, $archive->query($this->year, ['source' => 'cheques'])->count());
        $this->assertSame(0, $archive->query($this->year, ['source' => 'manual'])->count());
    }

    public function test_panel_and_evidence_permissions_and_unavailable_module(): void
    {
        Storage::fake(Ledger::EVIDENCE_DISK);
        $page = Livewire::test(ExpensesPage::class)->call('start', 'expense')->set('form', $this->form())
            ->set('proof', UploadedFile::fake()->createWithContent('bill.pdf', "%PDF-1.4\n%%EOF"))
            ->call('save', 'pending')->assertHasNoErrors();
        $e = DB::table('accounting_expenses')->sole();
        $this->get('/panel/accounting/expenses/'.$e->id.'/proof')->assertOk();
        $this->actingAs(User::factory()->create()->givePermissionTo(['panel.access', 'accounting.view', 'accounting-expenses.view']));
        $this->get('/panel/accounting/expenses')->assertOk()->assertDontSee('ثبت هزینه جدید');
        $page->call('start', 'expense')->assertForbidden();
        $this->actingAs(User::factory()->create()->givePermissionTo(['panel.access', 'accounting.view']));
        $this->get('/panel/accounting/expenses')->assertForbidden();
        $this->get('/panel/accounting/expenses/'.$e->id.'/proof')->assertForbidden();
        $this->actingAs($this->owner);
        config(['vira.modules.Accounting.enabled' => false]);
        $this->get('/panel/accounting/expenses')->assertNotFound();
    }
}

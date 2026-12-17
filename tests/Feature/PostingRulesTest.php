<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Accounting\Actions\ChartWorkspace;
use Modules\Accounting\Actions\ExpenseSetup;
use Modules\Accounting\Actions\Ledger;
use Modules\Accounting\Actions\PostingRules;
use Modules\Accounting\Actions\Treasury;
use Modules\Accounting\Livewire\PostingRulesPage;
use Modules\Core\Models\Party;
use Tests\TestCase;

final class PostingRulesTest extends TestCase
{
    use RefreshDatabase;

    private int $year;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs($this->owner = User::factory()->create()->assignRole('owner'));
        $this->year = app(Ledger::class)->openYear('سال آزمون', '1405/01/01', '1405/12/29');
    }

    private function addCash(): void
    {
        app(ChartWorkspace::class)->change('leaf', DB::table('accounting_books')->value('chart_version'), ['code' => '1109', 'parent' => '11', 'name' => 'صندوق شعبه', 'nature' => 'debit', 'detail' => 'optional', 'groups' => ['cash']]);
    }

    public function test_preview_does_not_post_and_requires_a_fresh_decision(): void
    {
        $this->get('/panel/accounting/rules')->assertOk()->assertSee('قواعد صدور سند');
        $page = Livewire::test(PostingRulesPage::class)->call('choose', 'sale')->set('amount', '۱۲٬۳۴۵')->call('preview')->assertHasNoErrors()
            ->assertSet('sample.amount', 12345)->assertSet('sample.debit.code', '1201')->assertSet('sample.credit.code', '4001');
        $page->set('prefix', 'فروش شعبه')->call('publish')->assertHasErrors('rule');
        $page->call('preview')->call('publish')->assertHasNoErrors()->assertSee('فروش شعبه');
        $this->assertDatabaseCount('accounting_journals', 0);
        $this->assertDatabaseCount('accounting_rule_versions', 1);
        Livewire::withQueryParams(['operation' => 'sale', 'history' => 1])->test(PostingRulesPage::class)
            ->assertSet('operation', 'sale')->assertSet('historyVersion', 1)
            ->assertNotDispatched('rule-loaded')
            ->call('choose', 'receipt')->assertSet('historyVersion', null)->assertDispatched('rule-loaded');
        $page->call('choose', 'purchase')->call('preview')->assertSet('sample.debit.code', '1301')->assertSet('sample.credit.code', '2101');
        $page->set('amount', '۱,۰۰')->call('preview')->assertHasErrors('amount');
        $page->set('amount', '0')->call('preview')->assertHasErrors('amount');
    }

    public function test_receipt_uses_approved_mapping_only_on_new_documents_and_keeps_history(): void
    {
        $this->addCash();
        $desk = app(Treasury::class);
        $form = ['kind' => 'receipt', 'party' => Party::create(['name' => 'شخص آزمون', 'kind' => 'legal'])->id, 'date' => '1405/02/01', 'description' => 'دریافت', 'lines' => [['method' => 'cash', 'amount' => 9000]]];
        $old = $desk->plan($this->year, $form);
        $page = Livewire::test(PostingRulesPage::class)->call('choose', 'receipt')->set('accounts.cash', '1109')->set('prefix', 'شعبه')->call('preview')->assertSet('sample.debit.code', '1109')->call('publish')->assertHasNoErrors();
        try {
            $desk->save($this->year, $form, (string) Str::uuid(), 0, $old->digest);
            $this->fail('Stale preview accepted');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('voucher', $e->errors());
        }
        $plan = $desk->plan($this->year, $form);
        $this->assertSame('1109', $plan->preview[0]['code']);
        $this->assertStringContainsString('شعبه', $plan->caption);
        $token = (string) Str::uuid();
        $v = $desk->save($this->year, $form, $token, 0, $plan->digest);
        $this->assertSame($v->id, $desk->save($this->year, $form, $token, 0, $plan->digest)->id);
        $this->assertDatabaseHas('accounting_journals', ['id' => $v->journal_id, 'rule_version_id' => DB::table('accounting_rule_versions')->value('id')]);
        $this->assertSame('1101', $desk->plan($this->year, ['kind' => 'payment'] + $form)->preview[0]['code']);
        $this->get('/panel/accounting/journals/'.$v->journal_id)->assertOk()->assertSee('قاعدهٔ صدور');
        try {
            app(ChartWorkspace::class)->change('archive', DB::table('accounting_books')->value('chart_version'), ['code' => '1109']);
            $this->fail('Active override could be archived');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('chart', $e->errors());
        }
        $page->call('restore')->call('preview')->call('publish')->assertHasNoErrors();
        $this->assertSame('1101', $desk->plan($this->year, $form)->preview[0]['code']);
        $this->assertSame(9000, $desk->balances($this->year)->firstWhere('code', '1109')->balance);
        $this->assertDatabaseCount('accounting_journals', 1);
        $this->assertDatabaseCount('accounting_rule_versions', 2);
        $this->assertDatabaseHas('accounting_lines', ['journal_id' => $v->journal_id, 'account_id' => DB::table('accounting_accounts')->where('code', '1109')->value('id'), 'debit' => 9000]);
    }

    public function test_mapping_rejects_tampered_control_accounts_and_stale_changes(): void
    {
        $page = Livewire::test(PostingRulesPage::class)->call('choose', 'receipt');
        foreach (['1102', '11', '2101', '1104', '0000'] as $bad) {
            $page->set('accounts.cash', $bad)->call('preview')->assertHasErrors('accounts.cash');
        }
        $page->set('accounts.cash', '1101')->set('accounts.customer', '1202')->call('preview')->assertHasErrors();
        $page = Livewire::test(PostingRulesPage::class)->set('prefix', 'اول')->call('preview');
        Livewire::test(PostingRulesPage::class)->set('prefix', 'دوم')->call('preview')->call('publish')->assertHasNoErrors();
        $page->call('publish')->assertHasErrors('rule');
        $page = Livewire::test(PostingRulesPage::class)->set('prefix', 'سوم')->call('preview');
        $this->addCash();
        $page->call('publish')->assertHasErrors('rule');
        $this->assertDatabaseCount('accounting_rule_versions', 1);
    }

    public function test_all_methods_have_a_balanced_preview_and_never_create_a_journal(): void
    {
        $party = Party::create(['name' => 'شخص آزمون', 'kind' => 'legal']);
        app(ExpenseSetup::class)->fund(['name' => 'تنخواه شعبه', 'person' => $party->id, 'limit' => '500000', 'code' => '765']);
        $page = Livewire::test(PostingRulesPage::class);
        foreach (PostingRules::OPERATIONS as $key => [$title,$group,$methods]) {
            $page->call('choose', $key);
            foreach ($methods as $method => $pair) {
                $page->set('method', $method)->set('amount', '۱٬۰۰۰٬۰۰۰٬۰۰۰٬۰۰۰')->call('preview')->assertHasNoErrors()->assertSet('sample.amount', Ledger::MAX_AMOUNT);
                $this->assertNotSame($page->get('sample.debit.code'), $page->get('sample.credit.code'));
            }
        }
        $this->assertDatabaseCount('accounting_journals', 0);
        $this->assertDatabaseCount('accounting_rule_versions', 0);
    }

    public function test_rules_are_protected_by_the_settings_permission_and_module(): void
    {
        $page = Livewire::test(PostingRulesPage::class)->set('prefix', 'شعبه')->call('preview');
        $this->actingAs(User::factory()->create()->givePermissionTo(['panel.access', 'accounting.view', 'accounting.manage']));
        $this->get('/panel/accounting')->assertDontSee('قواعد صدور سند');
        $this->get('/panel/accounting/rules')->assertForbidden();
        $page->call('publish')->assertForbidden();
        $this->actingAs($this->owner);
        config(['vira.modules.Accounting.enabled' => false]);
        $this->get('/panel/accounting/rules')->assertNotFound();
        $this->assertDatabaseCount('accounting_rule_versions', 0);
    }
}

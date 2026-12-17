<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Accounting\Actions\ChartWorkspace;
use Modules\Accounting\Actions\Ledger;
use Modules\Accounting\Livewire\AccountingPage;
use Modules\Accounting\Livewire\JournalEditor;
use Modules\Accounting\Support\ChartRules;
use Modules\Core\Models\Party;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class AccountingChartTest extends TestCase
{
    use RefreshDatabase;

    private Ledger $ledger;

    private ChartWorkspace $chart;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs($this->owner = User::factory()->create()->assignRole('owner'));
        $this->ledger = app(Ledger::class);
        $this->ledger->openYear('سال آزمون', '1405/01/01', '1405/12/29');
        $this->chart = app(ChartWorkspace::class);
    }

    private function save(string $kind, array $data, string $original = ''): array
    {
        return $this->chart->change($kind, $this->chart->read()['revision'], $data, $original);
    }

    private function invalid(callable $action): void
    {
        try {
            $action();
            self::fail('Expected validation failure');
        } catch (ValidationException $e) {
            $this->assertNotEmpty($e->errors());
        }
    }

    public function test_chart_is_the_real_book_and_mutations_recheck_access_and_revision(): void
    {
        $this->get('/panel/accounting?tab=chart')->assertOk()->assertSee('تفصیلی‌های شناور')->assertDontSee('دموی تعاملی');
        $this->get('/panel/accounting/chart/preview')->assertRedirect(route('panel.accounting', ['tab' => 'chart']));
        $v = $this->chart->read()['revision'];
        $group = ['code' => '۷', 'name' => 'گروه اختصاصی', 'nature' => 'debit', 'kind' => 'asset'];
        Livewire::withQueryParams(['tab' => 'chart'])->test(AccountingPage::class)->call('saveChart', 'group', $v, $group, '')->assertHasNoErrors();
        $this->assertDatabaseHas('accounting_accounts', ['code' => '7', 'name' => 'گروه اختصاصی', 'level' => 1]);
        $this->invalid(fn () => $this->chart->change('group', $v, ['code' => '8'] + $group, ''));
        $this->assertDatabaseMissing('accounting_accounts', ['code' => '8']);
        $private = Party::create(['name' => 'شخص فاقد گردش', 'kind' => 'legal']);
        $this->actingAs(User::factory()->create()->givePermissionTo(['panel.access', 'accounting.view']));
        $this->assertNotContains($private->code, array_column($this->chart->read()['details'], 'code'));
        $this->get('/panel/accounting?tab=chart')->assertOk()->assertDontSee('افزودن حساب معین');
        Livewire::test(AccountingPage::class)->call('saveChart', 'group', 1, ['code' => '8'] + $group, '')->assertForbidden();
        $this->actingAs($this->owner);
        config(['vira.modules.Accounting.enabled' => false]);
        $this->get('/panel/accounting?tab=chart')->assertNotFound();
        $this->expectException(HttpException::class);
        $this->save('group', $group);
    }

    public function test_existing_accounts_have_specific_families_without_breaking_old_optional_parties(): void
    {
        $accounts = collect($this->chart->read()['accounts'])->keyBy('code');
        $this->assertSame(['bank'], $accounts['1102']['groups']);
        $this->assertSame(['cash'], $accounts['1101']['groups']);
        $this->assertSame(['party'], $accounts['1201']['groups']);
        $this->assertSame([], $accounts['4001']['groups']);
        $this->assertTrue($accounts['1102']['legacyParty']);
        $this->save('leaf', $accounts['1102'], '1102');
        $bank = collect($this->chart->read()['accounts'])->keyBy('code')['1102'];
        $this->assertTrue($bank['legacyParty']);
        $this->assertNull(ChartRules::validate($bank, ['party_id' => 1], collect(), 0)['detail_id']);
    }

    public function test_hierarchy_and_real_party_identity_cannot_be_forged(): void
    {
        $party = Party::create(['name' => 'شخص واقعی دفتر', 'kind' => 'legal']);
        $this->assertContains($party->code, array_column($this->chart->read()['details'], 'code'));
        $this->invalid(fn () => $this->save('detail', ['name' => 'جایگزین', 'code' => '111', 'groups' => ['party']]));
        $this->save('parent', ['code' => '۶۲', 'parent' => '6', 'name' => 'هزینه پروژه', 'nature' => 'debit']);
        $leaf = ['code' => '6201', 'parent' => '62', 'name' => 'تجهیز', 'nature' => 'debit', 'center' => 'off', 'detail' => 'off', 'groups' => []];
        $this->invalid(fn () => $this->save('leaf', ['code' => '6102'] + $leaf));
        $this->save('leaf', $leaf);
        $this->invalid(fn () => $this->save('leaf', ['code' => '6202'] + $leaf, '6201'));
        $this->invalid(fn () => $this->save('leaf', ['code' => '6203', 'name' => 'هزینه جانبی', 'groups' => ['fake'], 'detail' => 'required'] + $leaf));
        $this->assertDatabaseHas('accounting_accounts', ['code' => '6201', 'kind' => 'expense', 'level' => 3]);
    }

    public function test_dimensions_are_validated_snapshotted_and_preserved_on_reversal_and_copy(): void
    {
        $this->save('family', ['code' => '99', 'name' => 'ماشین‌آلات']);
        $this->save('detail', ['code' => '901', 'name' => 'خودروی توزیع', 'groups' => ['99', 'bank']]);
        $this->save('detail', ['code' => '902', 'name' => 'بانک دیگر', 'groups' => ['bank']]);
        $this->save('center', ['code' => '101', 'name' => 'پروژه شرق', 'kind' => 'project']);
        $leaf = ['code' => '6010', 'name' => 'تعمیر خودرو', 'parent' => '60', 'nature' => 'debit', 'center' => 'required', 'detail' => 'required', 'groups' => ['99']];
        $this->save('leaf', $leaf);
        $accounts = DB::table('accounting_accounts')->pluck('id', 'code');
        $ids = DB::table('accounting_dimensions')->pluck('id', 'code');
        $lines = [['account_id' => $accounts['6010'], 'debit' => 4520], ['account_id' => $accounts['1101'], 'credit' => 4520]];
        $this->invalid(fn () => $this->ledger->review('1405/02/10', 'تعمیر', $lines, null));
        $lines[0] += ['detail_id' => $ids['902'], 'center_id' => $ids['101']];
        $this->invalid(fn () => $this->ledger->review('1405/02/10', 'تعمیر', $lines, null));
        $lines[0]['detail_id'] = $ids['901'];
        $draft = $this->ledger->save(null, (string) Str::uuid(), 0, '1405/02/10', 'تعمیر', $lines);
        Livewire::test(JournalEditor::class, ['journalId' => $draft->id])->assertSet('rows.0.detail_id', $ids['901'])->assertSet('rows.0.center_id', $ids['101'])->assertSee('پروژه شرق')->assertSee('خودروی توزیع');
        $this->invalid(fn () => $this->save('leaf', ['center' => 'off'] + $leaf, '6010'));
        $this->ledger->post($draft->id, $draft->version);
        $this->save('center', ['code' => '101', 'name' => 'پروژه جدید', 'kind' => 'project'], '101');
        $rev = $this->ledger->reverse($draft->id, '1405/03/01', 'اصلاح');
        foreach ([$draft->id, $rev->id] as $id) {
            $this->assertDatabaseHas('accounting_lines', ['journal_id' => $id, 'detail_id' => $ids['901'], 'detail_name' => 'خودروی توزیع', 'center_name' => 'پروژه شرق']);
        }
        $this->invalid(fn () => $this->save('leaf', ['name' => 'حساب جایگزین'] + $leaf, '6010'));
    }

    public function test_chart_and_journal_forms_round_trip_without_duplicate_writes(): void
    {
        $panel = Livewire::withQueryParams(['tab' => 'chart'])->test(AccountingPage::class);
        $detail = ['code' => '0001', 'name' => 'بانک آزمون', 'groups' => ['bank'], 'extra' => ''];
        $panel->call('saveChart', 'detail', 0, $detail, '')
            ->assertReturned(fn ($result) => $result['state']['revision'] === 1 && $result['state']['details'][0]['code'] === '0001');
        $panel->call('saveChart', 'detail', 0, $detail, '')
            ->assertReturned(fn ($result) => str_contains($result['error'], 'بازخوانی'));
        $panel->call('saveChart', 'center', 1, ['code' => '001', 'name' => 'پروژه آزمون', 'kind' => 'project'], '')
            ->assertReturned(fn ($result) => $result['state']['revision'] === 2);
        $bank = collect($this->chart->read()['accounts'])->firstWhere('code', '1102');
        $panel->call('saveChart', 'leaf', 2, ['center' => 'required', 'detail' => 'required'] + $bank, '1102')
            ->assertReturned(fn ($result) => $result['state']['revision'] === 3);
        $this->assertDatabaseCount('accounting_chart_changes', 3);
        $this->assertDatabaseCount('accounting_journals', 0);
        $cash = DB::table('accounting_accounts')->where('code', '1101')->value('id');
        $ids = DB::table('accounting_dimensions')->pluck('id', 'code');
        Livewire::test(JournalEditor::class)->set('journalDate', '1405/02/10')->set('journalDescription', 'انتقال وجه')
            ->call('openPicker', 0, 'account')->call('pick', $bank['id'])
            ->assertSee('بانک آزمون')->assertSee('پروژه آزمون')
            ->set('rows.0.debit', '۱۲۳۴۵')->call('openPicker', 1, 'account')->call('pick', $cash)
            ->set('rows.1.credit', '۱۲۳۴۵')->call('review')->assertHasErrors(['rows.0.detail_id', 'rows.0.center_id'])
            ->set('rows.0.detail_id', (string) $ids['0001'])->set('rows.0.center_id', (string) $ids['001'])
            ->call('review')->assertHasNoErrors()->call('save')->assertHasNoErrors();
        $id = DB::table('accounting_journals')->sole()->id;
        $this->assertDatabaseHas('accounting_lines', ['journal_id' => $id, 'detail_name' => 'بانک آزمون', 'center_name' => 'پروژه آزمون', 'debit' => 12345]);
        Livewire::withQueryParams(['copy' => $id])->test(JournalEditor::class)
            ->assertSet('rows.0.detail_id', $ids['0001'])->assertSet('rows.0.center_id', $ids['001'])
            ->call('openPicker', 0, 'account')->call('pick', $cash)
            ->assertSet('rows.0.detail_id', null)->assertSet('rows.0.center_id', null);
    }

    public function test_mapping_block_and_non_destructive_templates(): void
    {
        $this->save('template', ['key' => 'distribution']);
        $n = DB::table('accounting_accounts')->count();
        $this->save('template', ['key' => 'distribution']);
        $this->assertDatabaseCount('accounting_accounts', $n);
        $this->assertDatabaseHas('accounting_accounts', ['code' => '6006']);
        $this->assertDatabaseCount('accounting_journals', 0);
        $map = array_column($this->chart->read()['defaults'], 'code', 'key');
        $map['bank'] = '6006';
        $this->invalid(fn () => $this->save('defaults', $map));
        $this->save('leaf', ['code' => '1109', 'name' => 'حساب بانکی جدید', 'parent' => '11', 'nature' => 'debit', 'center' => 'off', 'detail' => 'required', 'groups' => ['bank']]);
        $this->save('defaults', ['bank' => '1109'] + $map);
        $this->assertSame('1109', array_column($this->chart->read()['defaults'], 'code', 'key')['bank']);
        $this->invalid(fn () => $this->save('archive', ['code' => '1109']));
        $this->save('archive', ['code' => '6006']);
        $this->assertDatabaseHas('accounting_accounts', ['code' => '6006', 'active' => false]);
        $this->save('restore', ['code' => '6006']);
        $this->assertDatabaseHas('accounting_accounts', ['code' => '6006', 'active' => true]);
    }
}

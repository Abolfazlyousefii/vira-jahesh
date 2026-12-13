<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Modules\Accounting\Actions\Ledger;
use Modules\Accounting\Livewire\PartyLedgerPage;
use Modules\Core\Models\Party;
use stdClass;
use Tests\TestCase;
use ZipArchive;

class PartyLedgerReportTest extends TestCase
{
    use RefreshDatabase;

    private int $year;

    private Party $party;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::factory()->create()->assignRole('owner'));
        $this->year = app(Ledger::class)->openYear('سال آزمایشی ۱۴۰۵', '1405/01/01', '1405/12/29');
        $this->party = Party::create(['name' => '=طرف حساب دو نقش', 'kind' => 'legal']);
    }

    public function test_posted_balances_keep_both_roles_separate_and_match_print_and_excel(): void
    {
        $this->document('1405/01/02', 'مطالبه ابتدای بازه', '1201', 100_000_000, 0);
        $this->document('1405/02/03', 'دریافت اول', '1201', 0, 30_000_000);
        $this->document('1405/02/03', 'دریافت دوم همان روز', '1201', 0, 5_000_000);
        $this->document('1405/02/06', 'بدهی خرید', '2101', 0, 71_000_000);
        $this->document('1405/02/07', 'پیش‌نویس نباید دیده شود', '1201', 9_000_000, 0, false);
        $this->document('1405/03/01', 'سند پس از بازه', '1201', 20_000_000, 0);
        $this->document('1405/02/07', 'کد نامرتبط با حساب تجاری', '1202', 17_000_000, 0);
        $args = ['year' => $this->year, 'from' => '1405/02/01', 'to' => '1405/02/31'];

        $this->get(route('panel.accounting.parties', $args + ['role' => 'dual']))->assertOk()
            ->assertSee($this->party->name)->assertSee('65,000,000')->assertSee('71,000,000')
            ->assertDontSee('9,000,000')->assertDontSee('17,000,000');

        $detail = ['partyId' => $this->party->id, 'side' => 'customer', ...$args];
        $this->get(route('panel.accounting.parties.show', $detail))->assertOk()
            ->assertSeeInOrder(['100,000,000', 'دریافت اول', '70,000,000', 'دریافت دوم همان روز', '65,000,000'])
            ->assertDontSee('پیش‌نویس نباید دیده شود')->assertDontSee('سند پس از بازه')->assertDontSee('بدهی خرید');

        $this->get(route('panel.accounting.parties.show.output', $detail + ['format' => 'print']))->assertOk()
            ->assertSee('65,000,000')->assertDontSee('پیش‌نویس نباید دیده شود');
        $response = $this->get(route('panel.accounting.parties.output', $args + ['format' => 'xlsx', 'role' => 'customer']));
        $response->assertOk()->assertDownload('vira-party-ledger.xlsx');
        $path = tempnam(sys_get_temp_dir(), 'ledger-xlsx-test-');
        $zip = new ZipArchive;
        try {
            file_put_contents($path, $response->streamedContent());
            $this->assertTrue($zip->open($path));
            $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
            $this->assertStringContainsString('=طرف حساب دو نقش', $sheet);
            $this->assertStringContainsString('>65000000<', $sheet);
            $this->assertStringNotContainsString('>71000000<', $sheet);
            $this->assertStringNotContainsString('<f>', $sheet);
            $zip->close();
        } finally {
            unlink($path);
        }
    }

    public function test_navigation_outputs_and_preview_require_book_permission_and_document_scope(): void
    {
        $entry = $this->document('1405/02/03', 'سند طرف حساب', '1201', 2_000, 0);
        $unrelated = $this->document('1405/02/04', 'سند نقش دیگر', '2101', 0, 4_000);
        $range = ['year' => $this->year];
        $party = ['partyId' => $this->party->id, 'side' => 'customer'];
        $reports = [route('panel.accounting.parties', $range), route('panel.accounting.parties.show', $party + $range),
            route('panel.accounting.parties.show.output', $party + $range + ['format' => 'xlsx']),
            route('panel.accounting.parties.output', $range + ['format' => 'print'])];
        $staff = User::factory()->create()->givePermissionTo('panel.access');
        $this->actingAs($staff);
        foreach ($reports as $url) {
            $this->get($url)->assertForbidden();
        }
        $staff->givePermissionTo('accounting.view');
        $this->get($reports[0])->assertOk()->assertSee('گردش حساب اشخاص');
        Livewire::withQueryParams($range)->test(PartyLedgerPage::class, $party)
            ->call('openJournal', $entry->id)->assertSet('journalId', $entry->id)
            ->call('openJournal', $unrelated->id)->assertNotFound();

        config(['vira.modules.Accounting.enabled' => false]);
        foreach ($reports as $url) {
            $this->get($url)->assertNotFound();
        }
    }

    public function test_range_rejects_bad_dates_without_replacing_the_effective_filter(): void
    {
        Livewire::withQueryParams(['year' => $this->year])->test(PartyLedgerPage::class)
            ->call('preparePeriod')->set('rangeFrom', '۱۴۰۵/۱۲/۳۱')->call('applyPeriod')
            ->assertHasErrors('rangeFrom')->assertSet('from', '')
            ->set('rangeFrom', '۱۴۰۵/۰۲/۰۳')->set('rangeTo', '۱۴۰۵/۰۲/۰۱')->call('applyPeriod')
            ->assertHasErrors('rangeTo')->assertSet('from', '')
            ->set('rangeTo', '۱۴۰۵/۰۲/۳۱')->call('applyPeriod')->assertHasNoErrors()
            ->assertSet('from', '1405/02/03')->assertSet('to', '1405/02/31');
    }

    private function document(string $date, string $description, string $code, int $debit, int $credit, bool $post = true): stdClass
    {
        $accounts = DB::table('accounting_accounts')->pluck('id', 'code');
        $draft = app(Ledger::class)->save(null, (string) Str::uuid(), 0, $date, $description, [
            ['account_id' => $accounts[$code], 'party_id' => $this->party->id, 'debit' => $debit, 'credit' => $credit],
            ['account_id' => $accounts['1102'], 'debit' => $credit, 'credit' => $debit],
        ]);

        return $post ? app(Ledger::class)->post($draft->id, $draft->version) : $draft;
    }
}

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
use Modules\Accounting\Actions\Ledger;
use Modules\Accounting\Actions\PartyLedgerReport;
use Modules\Accounting\Livewire\AccountingPage;
use Modules\Accounting\Livewire\JournalEditor;
use Modules\Core\Models\Party;
use Tests\TestCase;
use ZipArchive;

class AccountingFoundationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::factory()->create()->assignRole('owner'));
    }

    public function test_a_balanced_document_posts_once_and_appears_in_trial_balance(): void
    {
        $ledger = app(Ledger::class);
        $year = $ledger->openYear('سال اول', '1405/01/01', '1405/12/29');
        $accounts = DB::table('accounting_accounts')->pluck('id', 'code');
        $token = (string) Str::uuid();
        $rows = [
            ['account_id' => $accounts['1101'], 'debit' => '۱۰۰٬۰۰۰', 'credit' => ''],
            ['account_id' => $accounts['3001'], 'debit' => '', 'credit' => '100000'],
        ];
        $draft = $ledger->save(null, $token, 0, '1405/01/15', 'سرمایه اولیه', $rows);
        $this->assertSame($draft->id, $ledger->save(null, $token, 0, '1405/01/15', 'سرمایه اولیه', $rows)->id);
        $this->assertSame(0, $ledger->trial($year)->sum('debit'));
        $posted = $ledger->post($draft->id, $draft->version);
        $this->assertSame(1, (int) $posted->number);
        $this->assertSame($posted->id, $ledger->post($draft->id, $draft->version)->id);
        $this->assertSame(100000, (int) $ledger->trial($year)->sum('debit'));
        $this->assertSame(100000, (int) $ledger->trial($year)->sum('credit'));
        $this->assertSame('9,007,199,254,740,993', Ledger::formatAmount(9_007_199_254_740_993));

        $reversal = $ledger->reverse($posted->id, '1405/01/16', 'اصلاح سند سرمایه');
        $this->assertSame(2, (int) $reversal->number);
        $this->assertSame($reversal->id, $ledger->reverse($posted->id, '1405/01/16', 'اصلاح سند سرمایه')->id);
        $this->assertSame(0, (int) $ledger->trial($year)->firstWhere('code', '1101')->balance);
        $this->assertDatabaseCount('accounting_journals', 2);
    }

    public function test_unbalanced_draft_and_closed_year_cannot_post(): void
    {
        $ledger = app(Ledger::class);
        $year = $ledger->openYear('سال دوم', '1405/01/01', '1405/12/29');
        $accounts = DB::table('accounting_accounts')->pluck('id', 'code');
        $draft = $ledger->save(null, (string) Str::uuid(), 0, '1405/01/10', 'پیش‌نویس', [
            ['account_id' => $accounts['1101'], 'debit' => '123'],
            ['account_id' => $accounts['3001'], 'credit' => '100'],
        ]);
        try {
            $ledger->post($draft->id, $draft->version);
            $this->fail('An unbalanced draft must not post.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('journal', $error->errors());
        }
        $this->assertDatabaseHas('accounting_journals', ['id' => $draft->id, 'status' => 'draft', 'number' => null]);
        $nextYear = $ledger->openYear('سال بعد', '1406/01/01', '1406/12/29');
        $ledger->closeYear($nextYear, 'آزمون بستن دوره');
        $this->expectException(ValidationException::class);
        $ledger->save(null, (string) Str::uuid(), 0, '1406/01/10', 'ورود در دوره بسته', [
            ['account_id' => $accounts['1101'], 'debit' => '100'],
            ['account_id' => $accounts['3001'], 'credit' => '100'],
        ]);
    }

    public function test_finance_routes_respect_permissions_and_module_switch(): void
    {
        $url = route('panel.accounting');
        $this->get($url)->assertOk()->assertSee('راه‌اندازی حسابداری');
        $staff = User::factory()->create()->givePermissionTo('panel.access');
        $this->actingAs($staff)->get($url)->assertForbidden();
        $staff->givePermissionTo('accounting.view');
        $this->get($url)->assertOk()->assertDontSee('ایجاد اولین سال مالی');

        config(['vira.modules.Accounting.enabled' => false]);
        $this->get($url)->assertNotFound();
    }

    public function test_post_uses_the_current_editor_rows_and_keeps_saved_draft_on_failure(): void
    {
        $ledger = app(Ledger::class);
        $ledger->openYear('سال آزمایشی', '1405/01/01', '1405/12/29');
        $accounts = DB::table('accounting_accounts')->pluck('id', 'code');
        $draft = $ledger->save(null, (string) Str::uuid(), 0, '1405/01/10', 'پیش‌نویس قابل ویرایش', [
            ['account_id' => $accounts['1101'], 'debit' => '100'],
            ['account_id' => $accounts['3001'], 'credit' => '100'],
        ]);
        Livewire::test(JournalEditor::class, ['journalId' => $draft->id])
            ->set('rows.1.credit', '۱۲۰')->call('post')->assertHasErrors('journal');
        $this->assertDatabaseHas('accounting_journals', ['id' => $draft->id, 'status' => 'draft', 'version' => $draft->version]);
        $this->assertDatabaseHas('accounting_lines', ['journal_id' => $draft->id, 'credit' => 100]);

        Livewire::test(JournalEditor::class, ['journalId' => $draft->id])
            ->set('rows.0.debit', '۲۰۰')->set('rows.1.credit', '۲۰۰')->call('post')
            ->assertHasNoErrors()->assertSee('سند قطعی شد.');
        $this->assertDatabaseHas('accounting_journals', ['id' => $draft->id, 'status' => 'posted']);
        $this->assertDatabaseHas('accounting_lines', ['journal_id' => $draft->id, 'credit' => 200]);
    }

    public function test_archive_searches_reference_and_shows_actual_total_and_origin(): void
    {
        $ledger = app(Ledger::class);
        $year = $ledger->openYear('سال آزمایشی', '1405/01/01', '1405/12/29');
        $accounts = DB::table('accounting_accounts')->pluck('id', 'code');
        $draft = $ledger->save(null, (string) Str::uuid(), 0, '1405/02/01', 'اجارهٔ نمونه', [
            ['account_id' => $accounts['6001'], 'debit' => '2450000'],
            ['account_id' => $accounts['1102'], 'credit' => '2450000'],
        ], 'پیگیری-۴۲۳');
        $posted = $ledger->post($draft->id, $draft->version);
        $ledger->reverse($posted->id, '1405/02/02', 'اصلاح دریافت');

        $this->get(route('panel.accounting', ['tab' => 'journals', 'year' => $year]))
            ->assertOk()->assertSee('جمع سند')->assertSee('2,450,000')
            ->assertSee('ثبت دستی')->assertSee('سند معکوس');

        Livewire::withQueryParams(['tab' => 'journals', 'year' => $year])->test(AccountingPage::class)
            ->set('search', 'پیگیری-۴۲۳')->assertSee('اجارهٔ نمونه')->assertDontSee('اصلاح دریافت')
            ->set('search', '')->set('source', 'reversal')->assertSee('اصلاح دریافت')->assertDontSee('اجارهٔ نمونه');
    }

    public function test_evidence_is_private_and_cannot_change_after_posting(): void
    {
        Storage::fake('accounting_evidence');
        $ledger = app(Ledger::class);
        $ledger->openYear('سال آزمایشی', '1405/01/01', '1405/12/29');
        $accounts = DB::table('accounting_accounts')->pluck('id', 'code');
        $draft = $ledger->save(null, (string) Str::uuid(), 0, '1405/02/01', 'سند پیوست‌دار', [
            ['account_id' => $accounts['1102'], 'debit' => '25000'],
            ['account_id' => $accounts['3001'], 'credit' => '25000'],
        ]);
        Livewire::test(JournalEditor::class, ['journalId' => $draft->id])
            ->set('journalEvidence', UploadedFile::fake()->image('receipt.png'))->call('uploadEvidence')
            ->assertHasNoErrors()->assertSee('receipt.png');

        $document = $ledger->journal($draft->id);
        Storage::disk('accounting_evidence')->assertExists($document->evidence_path);
        $posted = $ledger->post($document->id, $document->version);
        Livewire::test(JournalEditor::class, ['journalId' => $posted->id])
            ->call('removeEvidence')->assertHasErrors('journalEvidence');
        $url = route('panel.accounting.evidence', $posted->id);
        $this->get($url)->assertDownload('receipt.png');
        $this->actingAs(User::factory()->create()->givePermissionTo('panel.access'))->get($url)->assertForbidden();
        $this->actingAs(User::factory()->create()->givePermissionTo(['panel.access', 'accounting.view']))->get($url)->assertDownload('receipt.png');
        config(['vira.modules.Accounting.enabled' => false]);
        $this->get($url)->assertNotFound();
    }

    public function test_archive_finds_the_party_snapshot_and_code_and_returns_to_the_filtered_view(): void
    {
        $ledger = app(Ledger::class);
        $year = $ledger->openYear('سال آزمایشی', '1405/01/01', '1405/12/29');
        $accounts = DB::table('accounting_accounts')->pluck('id', 'code');
        $party = Party::create(['name' => 'فروشگاه موج', 'kind' => 'legal']);
        $draft = $ledger->save(null, (string) Str::uuid(), 0, '1405/02/01', 'واریز بانکی', [
            ['account_id' => $accounts['1102'], 'debit' => '2200000'],
            ['account_id' => $accounts['1201'], 'party_id' => $party->id, 'credit' => '2200000'],
        ]);
        $posted = $ledger->post($draft->id, $draft->version);
        $party->update(['name' => 'فروشگاه ساحل']);
        $ledger->save(null, (string) Str::uuid(), 0, '1405/02/02', 'هزینه آزمایشی', [
            ['account_id' => $accounts['6001'], 'debit' => '810000'],
            ['account_id' => $accounts['1102'], 'credit' => '810000'],
        ]);

        $archive = ['tab' => 'journals', 'year' => $year, 'status' => 'posted', 'q' => 'فروشگاه موج'];
        $this->get(route('panel.accounting', $archive))->assertOk()
            ->assertSee('واریز بانکی')->assertSee('فروشگاه موج')->assertDontSee('هزینه آزمایشی');
        foreach (['فروشگاه ساحل', PartyLedgerReport::partyCode($party->id)] as $term) {
            $this->get(route('panel.accounting', ['q' => $term] + $archive))
                ->assertOk()->assertSee('واریز بانکی')->assertSee('فروشگاه موج')->assertDontSee('هزینه آزمایشی');
        }
        Livewire::withQueryParams(['tab' => 'journals', 'year' => $year])->test(AccountingPage::class)
            ->set('status', 'draft')->call('chooseJournalParty', $party->id)
            ->assertSet('search', PartyLedgerReport::partyCode($party->id))->assertSet('status', 'all')->assertSee('واریز بانکی');

        $detail = route('panel.accounting.journal', ['journalId' => $posted->id, 'archive' => array_diff_key($archive, ['tab' => true])]);
        $this->get($detail)->assertOk()
            ->assertSee(route('panel.accounting.journals', array_diff_key($archive, ['tab' => true])))
            ->assertSee(route('panel.accounting.parties.show', ['partyId' => $party->id, 'side' => 'customer', 'year' => $year]));
    }

    public function test_journal_archive_filters_and_outputs_share_the_book_and_date_range(): void
    {
        $ledger = app(Ledger::class);
        $year = $ledger->openYear('سال آزمون', '1405/01/01', '1405/12/29');
        $accounts = DB::table('accounting_accounts')->pluck('id', 'code');
        $rows = [['account_id' => $accounts['1101'], 'debit' => '12500'], ['account_id' => $accounts['3001'], 'credit' => '12500']];
        for ($i = 1; $i <= 21; $i++) {
            $draft = $ledger->save(null, (string) Str::uuid(), 0, '1405/02/02', 'سند در بازه '.$i, $rows);
            $ledger->post($draft->id, $draft->version);
        }
        $other = $ledger->save(null, (string) Str::uuid(), 0, '1405/01/02', 'سند بیرون بازه', $rows);
        $ledger->save(null, (string) Str::uuid(), 0, '1405/02/02', 'پیش‌نویس در بازه', $rows);
        $args = ['year' => $year, 'from' => '۱۴۰۵/۰۲/۰۲', 'to' => '1405/02/02', 'status' => 'posted'];
        $archive = route('panel.accounting.journals', $args);
        $print = route('panel.accounting.journals.output', ['format' => 'print'] + $args);
        $excel = route('panel.accounting.journals.output', ['format' => 'xlsx'] + $args);
        $this->get($archive)->assertOk()->assertSee('اسناد حسابداری')->assertSee('سند در بازه 21')->assertDontSee('سند بیرون بازه');
        $this->get($print)->assertOk()->assertSee('سند در بازه 21')->assertSee('سند در بازه 1<', false)
            ->assertDontSee('سند بیرون بازه')->assertDontSee('پیش‌نویس در بازه');
        $this->get(route('panel.accounting.journals.output', ['format' => 'print', 'status' => 'draft'] + $args))
            ->assertOk()->assertSee('پیش‌نویس در بازه')->assertDontSee('سند بیرون بازه');
        $download = $this->get($excel)->assertDownload('vira-journals.xlsx');
        $path = tempnam(sys_get_temp_dir(), 'journal-xlsx-test-');
        $zip = new ZipArchive;
        try {
            file_put_contents($path, $download->streamedContent());
            $this->assertTrue($zip->open($path));
            $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
            $zip->close();
            $this->assertStringContainsString('سند در بازه 21', $sheet);
            $this->assertStringContainsString('سند در بازه 1<', $sheet);
            $this->assertStringNotContainsString('سند بیرون بازه', $sheet);
        } finally {
            unlink($path);
        }
        $this->get(route('panel.accounting.journal.print', $draft->id))->assertOk()->assertSee('سند در بازه 21')->assertSee('12,500');
        $this->get(route('panel.accounting.journal.print', $other->id))->assertNotFound();

        Livewire::withQueryParams(['tab' => 'journals', 'year' => $year])->test(AccountingPage::class)
            ->set('fromInput', '1405/02/03')->set('toInput', '1405/02/01')->call('applyJournalRange')
            ->assertHasErrors('toInput')->assertSet('from', '');

        $this->actingAs(User::factory()->create()->givePermissionTo('panel.access'))->get($excel)->assertForbidden();
        $this->actingAs(User::factory()->create()->givePermissionTo(['panel.access', 'accounting.view']))->get($print)->assertOk();
        $this->get($archive)->assertOk()->assertDontSee(route('panel.accounting.create'), false)->assertSee('چاپ فهرست');
        config(['vira.modules.Accounting.enabled' => false]);
        $this->get($archive)->assertNotFound();
        $this->get($print)->assertNotFound();
    }

    public function test_journal_copy_prefills_a_fresh_draft_and_requires_edit_access(): void
    {
        $ledger = app(Ledger::class);
        $year = $ledger->openYear('سال آزمون', '1405/01/01', '1405/12/29');
        $accounts = DB::table('accounting_accounts')->pluck('id', 'code');
        $draft = $ledger->save(null, (string) Str::uuid(), 0, '1405/01/01', 'سند مبنا', [
            ['account_id' => $accounts['1101'], 'debit' => '12500'],
            ['account_id' => $accounts['3001'], 'credit' => '12500'],
        ], 'مرجع-اصل');
        $original = $ledger->post($draft->id, $draft->version);
        $query = ['year' => $year, 'copy' => $original->id];
        $editor = Livewire::withQueryParams($query)->test(JournalEditor::class)
            ->assertSet('documentId', null)->assertSet('journalDescription', 'سند مبنا')
            ->assertSet('journalReference', '')->assertSet('rows.0.debit', '12500');
        $this->assertDatabaseCount('accounting_journals', 1);
        $editor->call('save')->assertHasNoErrors();
        $this->assertDatabaseCount('accounting_journals', 2);
        $this->assertDatabaseHas('accounting_journals', ['id' => $original->id, 'number' => 1, 'status' => 'posted']);
        $this->assertDatabaseHas('accounting_journals', ['description' => 'سند مبنا', 'status' => 'draft', 'reference' => null, 'number' => null]);
        $this->actingAs(User::factory()->create()->givePermissionTo(['panel.access', 'accounting.view']))
            ->get(route('panel.accounting.create', $query))->assertForbidden();
    }

    public function test_manual_journal_browses_the_chart_and_copies_rows_without_posting(): void
    {
        $year = app(Ledger::class)->openYear('سال آزمون', '1405/01/01', '1405/12/29');
        $accounts = DB::table('accounting_accounts')->pluck('id', 'code');
        $editor = Livewire::withQueryParams(['year' => $year])->test(JournalEditor::class)
            ->call('openPicker', 0, 'account')
            ->set('pickerGroup', $accounts['1'])
            ->set('pickerParent', $accounts['11'])
            ->assertSee('نقد و بانک')->assertSee('وجوه در راه کارت‌خوان')
            ->assertDontSee('حساب‌های پرداختنی')
            ->set('pickerSearch', '۱۱۰۲')->assertSee('1102')->assertDontSee('1103')
            ->call('pick', $accounts['1102'])
            ->set('rows.0.debit', '4200')->set('rows.0.note', 'ردیف پایه');
        $editor->call('duplicateRow', 0)->assertCount('rows', 3)
            ->assertSet('rows.0.account_id', $accounts['1102'])->assertSet('rows.1.account_id', $accounts['1102'])
            ->assertSet('rows.1.debit', '4200')->assertSet('rows.1.note', 'ردیف پایه')
            ->assertSet('rows.2.account_id', '');
        $this->assertDatabaseCount('accounting_journals', 0);

        $this->actingAs(User::factory()->create()->givePermissionTo(['panel.access', 'accounting.view']));
        $editor->call('duplicateRow', 0)->assertForbidden();
    }
}

<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Accounting\Actions\JournalArchive;
use Modules\Accounting\Actions\Ledger;
use Modules\Accounting\Actions\PartyLedgerReport;
use Modules\Accounting\Actions\PostingRules;
use Modules\Accounting\Actions\Treasury;
use Modules\Accounting\Livewire\PostingRulesPage;
use Modules\Catalog\Models\Product;
use Modules\Core\Models\Party;
use Modules\Customers\Models\Customer;
use Modules\Inventory\Actions\StockLedger;
use Modules\Inventory\Models\Warehouse;
use Modules\Sales\Actions\ManageProforma;
use Modules\Sales\Actions\RecordSale;
use Modules\Sales\Livewire\FulfillmentDesk;
use Modules\Sales\Livewire\ProformaDesk;
use Modules\Sales\Models\Proforma;
use Modules\Sales\Models\Sale;
use Tests\TestCase;

final class SalePostingTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    private int $year;

    private int $wh;

    private array $items;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::factory()->create()->assignRole('owner'));
        $this->travelTo(now('Asia/Tehran')->setDate(2026, 12, 17)->setTime(12, 30));
        $this->year = app(Ledger::class)->openYear('سال آزمون', '1405/01/01', '1405/12/29');
        $this->wh = Warehouse::firstOrCreate(['name' => 'انبار مرکزی'])->id;
        $p = Product::create(['sku' => '11100000501', 'name' => 'پایه', 'price_toman' => 100000, 'unit' => 'عدد', 'is_active' => true]);
        app(StockLedger::class)->adjust($this->wh, $p->id, 30, 'آزمون');
        $this->items = [['product_id' => $p->id, 'quantity' => 2]];
        $this->customer = Customer::create(['name' => 'فروشگاه نمونه', 'mobile' => '09120000222']);
        $this->customer->party_id = Party::create(['name' => 'فروشگاه نمونه', 'kind' => 'legal'])->id;
        $this->customer->save();
    }

    private function pending(string $method = 'terms', bool $guest = false): Proforma
    {
        return app(ManageProforma::class)->save((string) Str::uuid(), null, 0, $this->wh, $guest ? null : $this->customer->id, $this->items, $method, details: ['terms_note' => 'تسویه در پایان ماه'], submit: true);
    }

    private function desk(Proforma $p)
    {
        return Livewire::test(ProformaDesk::class, ['finance' => true])->call('selectDocument', $p->id)->set('note', 'تأیید مالی')->set('received', true);
    }

    private function balance(): object
    {
        $report = app(PartyLedgerReport::class);

        return $report->accounts($report->period($this->year), 'customer')->sole();
    }

    public function test_terms_posts_once_and_both_sides_link_to_the_persisted_origin(): void
    {
        $p = $this->pending();
        $d = $this->desk($p)->call('review', 'approve')->assertHasErrors('posting');
        $d->call('previewPosting')->assertHasNoErrors()->assertSee('حساب‌های دریافتنی');
        $this->assertDatabaseCount('accounting_journals', 0);
        $d->call('review', 'approve')->assertHasNoErrors()->assertSee('سند فروش');
        $sale = Sale::sole();
        $j = DB::table('accounting_journals')->sole();
        $this->assertSame('posted', $j->status);
        $this->assertSame('sale', $j->treasury_kind);
        $this->assertSame($sale->id, $j->sale_id);
        $this->assertSame($sale->invoice_number, $j->reference);
        $this->assertSame(200000, (int) $this->balance()->closing);
        $this->assertSame($this->customer->party_id, $this->balance()->party_id);
        $this->assertSame('ready', $sale->fulfillmentOrder->status);
        $this->assertSame($sale->id, app(ManageProforma::class)->review($p->id, $p->version, 'approve', 'تأیید مالی')->sale_id);
        $this->assertDatabaseCount('accounting_journals', 1);
        $this->assertSame(1, app(JournalArchive::class)->query($this->year, ['source' => 'sales'])->count());
        $this->assertSame(0, app(JournalArchive::class)->query($this->year, ['source' => 'manual'])->count());
        $this->get(route('panel.accounting.journal', $j->id))->assertOk()->assertSee('فاکتور فروش')->assertSee(route('panel.sales.show', $sale->id), false);
        $this->get(route('panel.sales.show', $sale->id))->assertOk()->assertSee(route('panel.accounting.journal', $j->id), false);
        $this->expectException(ValidationException::class);
        app(Ledger::class)->reverse($j->id, Ledger::jalali($j->document_date), 'ابطال جداگانه');
    }

    public function test_settled_sale_uses_receipt_rule_and_has_zero_outstanding_and_guest_has_no_party(): void
    {
        Livewire::test(PostingRulesPage::class)->call('choose', 'receipt')->set('prefix', 'صندوق شعبه')->call('preview')->call('publish')->assertHasNoErrors();
        $this->desk($this->pending('cash'))->call('previewPosting')->call('review', 'approve')->assertHasNoErrors();
        $this->assertSame(0, (int) $this->balance()->closing);
        $this->assertSame(200000, (int) $this->balance()->debit);
        $this->assertSame(200000, (int) $this->balance()->credit);
        $this->assertNotNull(DB::table('accounting_journals')->sole()->sale_receipt_rule_id);
        $this->get(route('panel.accounting.journal', DB::table('accounting_journals')->sole()->id))->assertOk()->assertSee('قاعدهٔ دریافت');
        $this->assertDatabaseCount('accounting_lines', 4);
        $this->desk($this->pending('cash', true))->call('previewPosting')->call('review', 'approve')->assertHasNoErrors();
        $this->assertDatabaseCount('accounting_lines', 6);
        $this->assertSame(400000, (int) app(Treasury::class)->balances($this->year)->firstWhere('code', '1101')->balance);
    }

    public function test_terminal_and_reference_are_mandatory_and_double_use_rolls_back_invoice(): void
    {
        $id = DB::table('accounting_dimensions')->insertGetId(['book_id' => 1, 'code' => '901', 'name' => 'پایانه نمونه', 'type' => 'detail', 'detail_groups' => '["terminal"]']);
        $d = $this->desk($this->pending('card'))->call('previewPosting')->assertHasErrors('posting');
        $d->set('terminal', (string) $id)->call('previewPosting')->assertHasErrors('posting')->set('reference', '۱۲۳۴۵')->call('previewPosting')->call('review', 'approve')->assertHasNoErrors();
        $this->assertDatabaseHas('accounting_lines', ['detail_id' => $id, 'debit' => 200000]);
        $p = $this->pending('card');
        $this->desk($p)->set('terminal', (string) $id)->set('reference', '12345')->call('previewPosting')->assertHasErrors('posting');
        $this->assertSame('pending', $p->refresh()->status);
        $this->assertDatabaseCount('sales', 1);
    }

    public function test_rule_change_after_preview_rolls_back_reservation_and_invoice_and_allows_retry(): void
    {
        $p = $this->pending();
        $d = $this->desk($p)->call('previewPosting')->assertHasNoErrors();
        Livewire::test(PostingRulesPage::class)->call('choose', 'sale')->set('prefix', 'فروش شعبه')->call('preview')->call('publish')->assertHasNoErrors();
        $d->call('review', 'approve')->assertHasErrors('posting');
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('accounting_journals', 0);
        $this->assertSame('pending', $p->fresh()->status);
        $d->call('previewPosting')->call('review', 'approve')->assertHasNoErrors();
        $j = DB::table('accounting_journals')->sole();
        $this->assertStringContainsString('فروش شعبه', $j->description);
        $this->assertNotNull($j->rule_version_id);
    }

    public function test_a_saved_simulation_is_not_a_live_sales_rule_and_requires_explicit_publication(): void
    {
        Livewire::test(PostingRulesPage::class)->call('choose', 'sale')->set('prefix', 'فروش قدیمی')->call('preview')->call('publish')->assertHasNoErrors();
        DB::table('accounting_rule_versions')->where('operation', 'sale')->update(['sale_approved' => false]);
        $this->assertNull(app(PostingRules::class)->resolve('sale')->id);
        $d = $this->desk($this->pending())->call('previewPosting')->assertHasNoErrors()->assertDontSee('فروش قدیمی');
        $d->call('review', 'approve')->assertHasNoErrors();
        $this->assertNull(DB::table('accounting_journals')->sole()->rule_version_id);
        Livewire::test(PostingRulesPage::class)->call('choose', 'sale')->assertSee('آزمایشی · غیرفعال')
            ->call('preview')->call('publish')->assertHasNoErrors();
        $this->assertNotNull(app(PostingRules::class)->resolve('sale')->id);
    }

    public function test_sales_and_treasury_cannot_reuse_a_terminal_trace_in_either_direction(): void
    {
        $id = DB::table('accounting_dimensions')->insertGetId(['book_id' => 1, 'code' => '995', 'name' => 'پایانه نمونه', 'type' => 'detail', 'detail_groups' => '["terminal"]']);
        $treasury = app(Treasury::class);
        $receipt = function (string $trace) use ($treasury, $id) {
            $form = ['kind' => 'receipt', 'date' => Ledger::jalali(now('Asia/Tehran')->toDateString()), 'party' => $this->customer->party_id,
                'description' => 'تسویه مانده', 'lines' => [['method' => 'terminal', 'detail' => $id, 'amount' => '200000', 'tracking' => $trace]]];
            $treasury->save($this->year, $form, (string) Str::uuid(), 0, $treasury->plan($this->year, $form)->digest);
        };
        $d = $this->desk($this->pending('card'))->set('terminal', (string) $id)->set('reference', '۰۰۲۳')->call('previewPosting')->assertHasNoErrors();
        $receipt('0023');
        $d->call('review', 'approve')->assertHasErrors('posting');
        $this->assertDatabaseCount('sales', 0);
        $d->set('reference', '۱۲۳۴۵')->call('previewPosting')->call('review', 'approve')->assertHasNoErrors();
        try {
            $receipt('12345');
            $this->fail('Duplicated terminal trace');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('form.lines.0.tracking', $e->errors());
        }
        $this->assertDatabaseCount('accounting_vouchers', 1);
        $this->assertDatabaseCount('accounting_journals', 2);
    }

    public function test_no_open_period_or_missing_party_does_not_create_an_unlinked_sale(): void
    {
        $p = $this->pending();
        $d = $this->desk($p)->call('previewPosting')->assertHasNoErrors();
        DB::table('accounting_years')->update(['closed_at' => now()]);
        $d->call('review', 'approve')->assertHasErrors('posting');
        DB::table('accounting_years')->update(['closed_at' => null]);
        DB::table('customers')->where('id', $this->customer->id)->update(['party_id' => null]);
        $d->call('previewPosting')->assertHasErrors('posting');
        $d->call('review', 'returned')->assertHasNoErrors();
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('accounting_journals', 0);
    }

    public function test_finance_permission_alone_cannot_post_and_disabled_accounting_preserves_operations(): void
    {
        $p = $this->pending();
        $this->actingAs(User::factory()->create()->givePermissionTo(['panel.access', 'fulfillment-finance.view', 'fulfillment-finance.manage']));
        $this->desk($p)->call('previewPosting')->assertForbidden();
        $this->desk($p)->call('review', 'approve')->assertForbidden();
        $this->assertDatabaseCount('sales', 0);
        config(['vira.modules.Accounting.enabled' => false]);
        $this->desk($p)->call('review', 'approve')->assertHasNoErrors();
        $this->assertDatabaseCount('sales', 1);
        $this->assertDatabaseCount('accounting_journals', 0);
    }

    public function test_old_queue_posts_only_on_new_approval(): void
    {
        $s = app(RecordSale::class)->handle((string) Str::uuid(), $this->wh, $this->customer->id, $this->items, 'direct', 'cash');
        $this->assertDatabaseCount('accounting_journals', 0);
        Livewire::test(FulfillmentDesk::class, ['desk' => 'finance'])->call('selectOrder', $s->fulfillmentOrder->id)->set('review', 'تأیید')->call('previewPosting')->assertHasNoErrors()->call('save', 'approve')->assertHasNoErrors();
        $this->assertDatabaseHas('accounting_journals', ['sale_id' => $s->id, 'status' => 'posted']);
    }

    public function test_revoked_access_clears_the_preview_and_link_visibility_is_independent(): void
    {
        $p = $this->pending();
        $owner = auth()->user();
        $d = $this->desk($p)->call('previewPosting')->assertHasNoErrors();
        $this->actingAs(User::factory()->create()->givePermissionTo(['panel.access', 'fulfillment-finance.view', 'fulfillment-finance.manage']));
        $d->call('$refresh')->assertSet('postingPreview', null)->assertDontSee('حساب‌های دریافتنی');
        $this->actingAs($owner);
        $this->desk($p)->call('previewPosting')->call('review', 'approve')->assertHasNoErrors();
        $journal = route('panel.accounting.journal', DB::table('accounting_journals')->sole()->id);
        $invoice = route('panel.sales.show', Sale::sole()->id);
        $this->actingAs(User::factory()->create()->givePermissionTo(['panel.access', 'accounting.view']));
        $this->get($journal)->assertOk()->assertDontSee($invoice, false);
        $this->actingAs(User::factory()->create()->givePermissionTo(['panel.access', 'sales.view']));
        $this->get($invoice)->assertOk()->assertDontSee($journal, false);
    }
}

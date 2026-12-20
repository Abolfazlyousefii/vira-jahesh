<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Accounting\Actions\ChequeBook;
use Modules\Accounting\Actions\CollectionDirectory;
use Modules\Accounting\Actions\CollectionSettlement;
use Modules\Accounting\Actions\Ledger;
use Modules\Accounting\Actions\Treasury;
use Modules\Catalog\Models\Product;
use Modules\Core\Models\Party;
use Modules\Customers\Models\Customer;
use Modules\Inventory\Actions\StockLedger;
use Modules\Inventory\Models\Warehouse;
use Modules\Sales\Actions\InvoiceAccounting;
use Modules\Sales\Actions\ManageProforma;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class CollectionSettlementTest extends TestCase
{
    use RefreshDatabase;

    private CollectionSettlement $book;

    private Customer $customer;

    private int $year;

    private int $wh;

    private int $product;

    private string $date;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now('Asia/Tehran')->setDate(2026, 12, 17)->setTime(12, 30));
        $this->seed();
        $this->actingAs(User::factory()->create()->assignRole('owner'));
        $this->year = app(Ledger::class)->openYear('سال آزمون', '1405/01/01', '1405/12/29');
        $this->date = Ledger::jalali(now('Asia/Tehran')->toDateString());
        $this->wh = Warehouse::firstOrCreate(['name' => 'انبار مرکزی'])->id;
        $this->product = Product::create(['sku' => '11100000501', 'name' => 'پایه', 'price_toman' => 100000, 'unit' => 'عدد', 'is_active' => true])->id;
        app(StockLedger::class)->adjust($this->wh, $this->product, 30, 'آزمون');
        $this->customer = $this->customer('09120000222');
        $this->book = app(CollectionSettlement::class);
    }

    private function customer(string $mobile): Customer
    {
        $customer = Customer::create(['name' => 'فروشگاه آزمایشی', 'mobile' => $mobile]);
        $customer->party_id = Party::create(['name' => 'فروشگاه آزمایشی', 'kind' => 'legal'])->id;
        $customer->save();

        return $customer;
    }

    private function sale(?Customer $customer = null, string $method = 'terms'): int
    {
        $orders = app(ManageProforma::class);
        $p = $orders->save((string) Str::uuid(), null, 0, $this->wh, ($customer ?? $this->customer)->id, [['product_id' => $this->product, 'quantity' => 2]], $method, details: ['terms_note' => 'تسویه در پایان ماه'], submit: true);
        $digest = InvoiceAccounting::preview($p, null, null)['digest'];

        return $orders->review($p->id, $p->version, 'approve', 'تأیید مالی', received: true, postingDigest: $digest)->sale_id;
    }

    private function payload(array $bySale, ?array $payments = null): array
    {
        $allocations = [];
        foreach ($bySale as $sale => $amount) {
            $allocations[] = ['sale_id' => $sale, 'amount' => $amount];
        }
        $payments ??= [['method' => 'cash', 'amount' => array_sum($bySale)]];

        return ['date' => $this->date, 'allocations' => $allocations, 'payments' => $payments];
    }

    private function cheque(int $amount): array
    {
        return ['method' => 'cheque', 'amount' => $amount, 'ref' => '۰۰۱۲۳۴۵۶۷۸۹۰۱۲۳۴', 'due' => $this->date, 'issuer' => 'شخص نمونه', 'bankName' => 'بانک نمونه', 'branch' => 'شعبه یک', 'series' => '۱۱۲', 'serial' => '۰۰۰۷۵۴', 'verified' => true];
    }

    private function settle(array $input): int
    {
        return $this->book->post($input, (string) Str::uuid(), $this->book->preview($input)['digest']);
    }

    private function invalid(callable $fn): void
    {
        try {
            $fn();
            $this->fail('Invalid collection accepted.');
        } catch (ValidationException $e) {
            $this->assertNotEmpty($e->errors());
        }
    }

    private function open(int $sale): int
    {
        return app(CollectionDirectory::class)->eligible([$sale])[$sale]['open'];
    }

    public function test_combined_receipt_and_sayad_allocate_once_across_visible_sales_and_keep_original_snapshots(): void
    {
        $one = $this->sale();
        $two = $this->sale();
        $input = $this->payload([$one => 200000, $two => 110000], [['method' => 'cash', 'amount' => 75000], $this->cheque(235000)]);
        $token = (string) Str::uuid();
        $plan = $this->book->preview($input);
        $this->assertSame(310000, $plan['amount']);
        $this->assertCount(2, $plan['documents']);
        $this->assertDatabaseCount('accounting_journals', 2);
        $this->assertDatabaseCount('accounting_cheques', 0);
        $id = $this->book->post($input, $token, $plan['digest']);
        $this->assertSame($id, $this->book->post($input, $token, $plan['digest']));
        $this->assertDatabaseCount('accounting_journals', 4);
        $this->assertDatabaseCount('accounting_collection_allocations', 3);
        $this->assertDatabaseHas('accounting_cheques', ['kind' => 'in', 'state' => 'held', 'amount' => 235000]);
        $this->assertSame(0, $this->open($one));
        $this->assertSame(90000, $this->open($two));
        $this->assertDatabaseHas('sales', ['id' => $one, 'received_toman' => 0]);
        $this->invalid(fn () => $this->book->post($input + ['note' => 'تغییر'], $token, $plan['digest']));
        $this->invalid(fn () => $this->settle($this->payload([$two => 90001])));
        $voucher = DB::table('accounting_vouchers')->sole();
        app(Ledger::class)->reverse($voucher->journal_id, $this->date, 'اصلاح دریافت');
        $this->assertSame(75000, $this->open($one));
        $this->assertSame(90000, $this->open($two));
        $this->assertSame([], $this->book->available($this->customer->party_id));
    }

    public function test_json_confirmation_remains_retry_safe_and_never_reveals_the_sayad_number(): void
    {
        $url = '/panel/accounting/collections';
        $sale = $this->sale();
        $form = $this->payload([$sale => 90000], [$this->cheque(90000)]);
        $preview = $this->postJson($url, ['action' => 'preview'] + $form)
            ->assertOk()->assertJsonPath('amount', 90000)->assertJsonPath('allocations.0.remaining', 110000);
        $this->assertStringNotContainsString('0012345678901234', json_encode($preview->json(), JSON_UNESCAPED_UNICODE));
        $this->assertStringNotContainsString($form['payments'][0]['ref'], json_encode($preview->json(), JSON_UNESCAPED_UNICODE));
        $request = ['action' => 'post', 'token' => (string) Str::uuid(), 'digest' => $preview->json('digest')] + $form;
        $this->postJson($url, ['note' => 'تغییر پس از تأیید'] + $request)->assertUnprocessable();
        $this->assertDatabaseCount('accounting_collections', 0);
        $id = $this->postJson($url, $request)->assertOk()->json('collection');
        $this->assertNotNull($id);
        $this->postJson($url, $request)->assertOk()->assertJsonPath('collection', $id);
        $this->assertDatabaseCount('accounting_collections', 1);
        $this->assertDatabaseCount('accounting_cheques', 1);
        $this->assertSame(110000, $this->open($sale));
    }

    public function test_denies_non_terms_mixed_customers_invalid_dates_amounts_and_stale_confirmations(): void
    {
        $one = $this->sale();
        $other = $this->sale($this->customer('09120000223'));
        $cash = $this->sale(method: 'cash');
        $input = $this->payload([$one => 100]);
        $this->invalid(fn () => $this->settle($this->payload([$cash => 1])));
        $this->invalid(fn () => $this->settle($this->payload([$one => 1, $other => 1])));
        $this->invalid(fn () => $this->settle(['date' => '1405/01/01'] + $input));
        $this->invalid(fn () => $this->settle($this->payload([$one => 100], [['method' => 'cash', 'amount' => 101]])));
        $this->invalid(fn () => $this->settle($this->payload([$one => 10.5])));
        $this->invalid(fn () => $this->settle($this->payload([$one => 100], [['verified' => false] + $this->cheque(100)])));
        $this->invalid(fn () => $this->settle($this->payload([$one => 200], [$this->cheque(100), $this->cheque(100)])));
        $digest = $this->book->preview($input)['digest'];
        $this->settle($this->payload([$one => 200]));
        $this->invalid(fn () => $this->book->post($input, (string) Str::uuid(), $digest));
        $this->assertSame(199800, $this->open($one));
        $this->assertDatabaseCount('accounting_collections', 1);
    }

    public function test_allocating_an_existing_posted_receipt_cannot_double_book_it_or_cross_party_scope(): void
    {
        $one = $this->sale();
        $other = $this->sale($this->customer('09120000223'));
        $treasury = app(Treasury::class);
        $form = ['kind' => 'receipt', 'party' => $this->customer->party_id, 'date' => $this->date, 'description' => 'دریافت مشتری', 'lines' => [['method' => 'cash', 'amount' => 150000]]];
        $plan = $treasury->plan($this->year, $form);
        $voucher = $treasury->save($this->year, $form, (string) Str::uuid(), 0, $plan->digest);
        $this->travel(1)->days();
        $this->date = Ledger::jalali(now('Asia/Tehran')->toDateString());
        $source = ['method' => 'voucher', 'source_id' => $voucher->id, 'amount' => 100000];
        $this->invalid(fn () => $this->settle($this->payload([$other => 100000], [$source])));
        $this->settle($this->payload([$one => 100000], [$source]));
        $this->assertSame(50000, $this->book->available($this->customer->party_id)[0]['amount']);
        $this->invalid(fn () => $this->settle($this->payload([$one => 100000], [$source])));
        $this->assertDatabaseCount('accounting_journals', 3);
        $this->invalid(fn () => app(Ledger::class)->reverse($voucher->journal_id, $form['date'], 'اصلاح پیش از تخصیص'));
        $this->assertSame(100000, $this->open($one));
        config(['vira.modules.Sales.enabled' => false]);
        app(Ledger::class)->reverse($voucher->journal_id, $this->date, 'اصلاح دریافت');
        config(['vira.modules.Sales.enabled' => true]);
        $this->assertSame(200000, $this->open($one));
        $this->assertSame([], $this->book->available($this->customer->party_id));
    }

    private function action(string $op): void
    {
        $cheques = app(ChequeBook::class);
        $ch = DB::table('accounting_cheques')->sole();
        $info = ['date' => $this->date, 'note' => 'دلیل آزمایشی', 'reference' => 'مرجع آزمون', 'verified' => true, 'account' => DB::table('accounting_dimensions')->where('code', '902')->value('id')];
        $plan = $cheques->plan($ch->id, $ch->version, $op, $info);
        $cheques->commit($ch->id, $ch->version, $op, $info, (string) Str::uuid(), $plan->digest);
    }

    public function test_preexisting_cheque_is_allocated_once_and_approval_corrections_follow_its_actual_state(): void
    {
        $one = $this->sale();
        $two = $this->sale();
        $party = $this->customer->party_id;
        $cheque = app(ChequeBook::class)->register([
            'kind' => 'in', 'purpose' => 'trade', 'party' => $party, 'issuer' => 'نمونه', 'bank' => 'نمونه',
            'branch' => 'آزمایش', 'series' => '۱', 'serial' => '1234', 'format' => 'sayad', 'sayad' => '0012345678901234',
            'date' => $this->date, 'issued' => $this->date, 'due' => $this->date, 'location' => 'صندوق', 'amount' => 250000,
        ], (string) Str::uuid());
        $source = ['method' => 'received', 'source_id' => $cheque->id, 'amount' => 200000];
        $input = $this->payload([$one => 200000], [$source]);
        $this->assertSame([], $this->book->available($party));
        $this->invalid(fn () => $this->settle($input));
        $this->action('approve');
        $this->settle($input);
        $this->assertDatabaseCount('accounting_journals', 3);
        $this->assertSame(50000, $this->book->available($party)[0]['amount']);
        $this->invalid(fn () => $this->settle($this->payload([$two => 200000], [$source])));
        $journal = DB::table('accounting_cheque_events')->where('operation', 'approve')->value('journal_id');
        app(Ledger::class)->reverse($journal, $this->date, 'اصلاح');
        $this->assertSame(200000, $this->open($one));
        $this->assertSame([], $this->book->available($party));
        $this->action('approve');
        $this->assertSame(0, $this->open($one));
        $this->assertSame(50000, $this->book->available($party)[0]['amount']);
        $this->action('return');
        $this->assertSame(200000, $this->open($one));
        $this->assertSame([], $this->book->available($party));
    }

    public function test_later_payment_uses_the_open_receipt_year_and_does_not_change_the_closed_invoice_year(): void
    {
        $sale = $this->sale();
        DB::table('accounting_years')->where('id', $this->year)->update(['closed_at' => now()]);
        $this->invalid(fn () => $this->settle($this->payload([$sale => 100000])));
        $year = app(Ledger::class)->openYear('سال بعد', '1406/01/01', '1406/12/29');
        $this->travelTo(now('Asia/Tehran')->setDate(2027, 4, 10)->setTime(12, 30));
        $this->date = Ledger::jalali(now('Asia/Tehran')->toDateString());
        $this->settle($this->payload([$sale => 100000]));
        $this->assertSame(100000, $this->open($sale));
        $this->assertDatabaseHas('accounting_vouchers', ['year_id' => $year, 'amount' => 100000]);
        $this->assertDatabaseHas('accounting_collections', ['year_id' => $year, 'amount' => 100000]);
        $this->assertDatabaseHas('accounting_journals', ['year_id' => $this->year, 'sale_id' => $sale]);
    }

    public function test_bank_and_terminal_require_distinct_verified_traces_and_share_one_voucher(): void
    {
        $bank = DB::table('accounting_dimensions')->insertGetId(['book_id' => 1, 'code' => '902', 'name' => 'جاری آزمون', 'type' => 'detail', 'detail_groups' => '["bank"]']);
        $terminal = DB::table('accounting_dimensions')->insertGetId(['book_id' => 1, 'code' => '903', 'name' => 'پایانه آزمون', 'type' => 'detail', 'detail_groups' => '["terminal"]']);
        $sale = $this->sale();
        $input = $this->payload([$sale => 75000], [
            ['method' => 'bank', 'bank' => $bank, 'amount' => 50000, 'ref' => '۸۸۱۲'],
            ['method' => 'terminal', 'bank' => $terminal, 'amount' => 25000, 'ref' => '۸۸۱۳'],
        ]);
        $this->settle($input);
        $this->assertSame(125000, $this->open($sale));
        $this->assertDatabaseCount('accounting_vouchers', 1);
        $this->assertDatabaseCount('accounting_voucher_lines', 2);
        $this->assertSame(75000, DB::table('accounting_collection_allocations')->sole()->amount);
        $input['payments'][0]['ref'] = '8814';
        $input['payments'][1]['ref'] = '8813';
        $this->invalid(fn () => $this->settle($input));
        $this->assertDatabaseCount('accounting_journals', 2);
    }

    public function test_bounce_releases_every_share_and_unsafe_retry_rolls_back_the_cheque_journal(): void
    {
        DB::table('accounting_dimensions')->insert(['book_id' => 1, 'code' => '902', 'name' => 'جاری آزمون', 'type' => 'detail', 'detail_groups' => '["bank"]']);
        $one = $this->sale();
        $two = $this->sale();
        $this->settle($this->payload([$one => 200000, $two => 100000], [$this->cheque(300000)]));
        $this->action('deposit');
        $this->action('bounce');
        $this->assertSame(200000, $this->open($one));
        $this->assertSame(200000, $this->open($two));
        $this->action('retry');
        $this->assertSame(0, $this->open($one));
        $this->assertSame(100000, $this->open($two));
        $this->action('bounce');
        $this->settle($this->payload([$two => 200000]));
        $before = DB::table('accounting_journals')->count();
        $this->invalid(fn () => $this->action('retry'));
        $this->assertDatabaseCount('accounting_journals', $before);
        $this->assertDatabaseHas('accounting_cheques', ['state' => 'bounced']);
        $this->assertSame(200000, $this->open($one));
        $this->assertSame(0, $this->open($two));
    }

    public function test_permissions_and_module_state_are_rechecked_before_writing(): void
    {
        $input = $this->payload([$this->sale() => 10000]);
        $digest = $this->book->preview($input)['digest'];
        $owner = auth()->user();
        $this->actingAs(User::factory()->create()->givePermissionTo(['sales.view', 'panel.access', 'accounting.view', 'accounting.manage', 'accounting-collections.view', 'accounting-collections.manage', 'accounting-posting.manage']));
        foreach (['permissions', 'Sales', 'Accounting'] as $module) {
            if ($module !== 'permissions') {
                $this->actingAs($owner);
                config(["vira.modules.$module.enabled" => false]);
            }
            try {
                $this->book->post($input, (string) Str::uuid(), $digest);
                $this->fail('Unexpected write');
            } catch (HttpException $e) {
                $this->assertContains($e->getStatusCode(), [403, 404]);
            } finally {
                if ($module !== 'permissions') {
                    config(["vira.modules.$module.enabled" => true]);
                }
            }
        }
        $this->assertDatabaseCount('accounting_collections', 0);
    }
}

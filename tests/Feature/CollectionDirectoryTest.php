<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Accounting\Actions\ChequeBook;
use Modules\Accounting\Actions\CollectionDirectory;
use Modules\Accounting\Actions\CollectionSettlement;
use Modules\Accounting\Actions\Ledger;
use Modules\Accounting\Support\CollectionAccess;
use Modules\Catalog\Models\Product;
use Modules\Core\Models\Employee;
use Modules\Core\Models\Party;
use Modules\Customers\Models\Customer;
use Modules\Inventory\Actions\StockLedger;
use Modules\Inventory\Models\Warehouse;
use Modules\Sales\Actions\InvoiceAccounting;
use Modules\Sales\Actions\ManageProforma;
use Modules\Sales\Actions\RecordSale;
use Modules\Sales\Models\Sale;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class CollectionDirectoryTest extends TestCase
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
        $item = Product::create(['sku' => '11100000501', 'name' => 'پایه', 'price_toman' => 100000, 'unit' => 'عدد', 'is_active' => true]);
        app(StockLedger::class)->adjust($this->wh, $item->id, 30, 'آزمون');
        $this->items = [['product_id' => $item->id, 'quantity' => 2]];
        $this->customer = Customer::create(['name' => 'فروشگاه نمونه', 'mobile' => '09120000222']);
        $this->customer->party_id = Party::create(['name' => 'فروشگاه نمونه', 'kind' => 'legal'])->id;
        $this->customer->save();
    }

    private function issue(string $method = 'terms'): int
    {
        $service = app(ManageProforma::class);
        $pending = $service->save((string) Str::uuid(), null, 0, $this->wh, $this->customer->id, $this->items, $method, details: ['terms_note' => 'تسویه در پایان ماه'], submit: true);
        $plan = InvoiceAccounting::preview($pending, null, null);

        return $service->review($pending->id, $pending->version, 'approve', 'تأیید پرداخت', null, true, null, $plan['digest'])->sale_id;
    }

    public function test_directory_uses_posted_sales_never_guesses_due_dates_or_recounts_immediate_receipts(): void
    {
        $credit = $this->issue();
        $paid = $this->issue('cash');
        $legacy = app(RecordSale::class)->handle((string) Str::uuid(), $this->wh, $this->customer->id, $this->items, 'direct');
        $this->travel(3)->days();
        $directory = app(CollectionDirectory::class);
        $rows = collect($directory->data($this->year)['invoices'])->keyBy('id');
        $this->assertCount(2, $rows);
        $this->assertSame('open', $rows[$credit]['status']);
        $this->assertSame(3, $rows[$credit]['age']);
        $this->assertSame(200000, $rows[$credit]['open']);
        $this->assertSame(Sale::invoiceNumberFor($credit), $rows[$credit]['invoice']);
        $this->assertSame('paid', $rows[$paid]['status']);
        $this->assertSame(0, $rows[$paid]['open']);
        $this->assertSame(200000, $rows[$paid]['received']);
        $this->assertSame([$credit], array_keys($directory->eligible([$credit, $paid, $legacy->id])));
        $this->assertTrue($directory->hasOpenInvoices($this->customer->party_id));
        $this->assertDatabaseCount('accounting_journals', 2);
    }

    public function test_scope_grants_and_module_boundaries_apply_also_to_direct_summary_and_eligibility_queries(): void
    {
        $self = $this->issue();
        $other = $this->issue();
        $actor = User::factory()->create();
        $actor->givePermissionTo(['panel.access', 'accounting.view', 'sales.view']);
        $staff = Employee::create(['user_id' => $actor->id, 'name' => $actor->name, 'position_title' => 'فروشنده', 'is_active' => true]);
        Sale::whereKey($self)->update(['assigned_employee_id' => $staff->id]);
        $this->actingAs($actor);
        $directory = app(CollectionDirectory::class);
        $this->assertFalse(CollectionAccess::visible());
        $this->assertSame([], $directory->summaries([$self, $other]));
        $actor->givePermissionTo('accounting-collections.view');
        $this->assertFalse(CollectionAccess::canWrite());
        $this->assertSame([$self], array_column($directory->data()['invoices'], 'id'));
        $this->assertSame([$self], array_keys($directory->summaries([$self, $other])));
        try {
            $directory->eligible([$self]);
            $this->fail('write permission was not enforced');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $actor->givePermissionTo(['accounting.manage', 'accounting-posting.manage', 'accounting-collections.manage']);
        $this->assertFalse(CollectionAccess::canAllocateExisting());
        $this->assertSame([$self], array_keys($directory->eligible([$self, $other])));
        foreach (['Accounting', 'Sales'] as $module) {
            config(["vira.modules.$module.enabled" => false]);
            $this->assertFalse(CollectionAccess::visible());
            $this->assertSame([], $directory->summaries([$self]));
            try {
                $directory->data();
                $this->fail('disabled module was not enforced');
            } catch (HttpException $e) {
                $this->assertSame(404, $e->getStatusCode());
            }
            config(["vira.modules.$module.enabled" => true]);
        }
    }

    public function test_mismatched_party_identity_cannot_receive_against_a_historical_journal(): void
    {
        $id = $this->issue();
        $prior = $this->customer->party_id;
        $this->customer->party_id = Party::create(['name' => 'شخص دیگر', 'kind' => 'legal'])->id;
        $this->customer->save();
        $directory = app(CollectionDirectory::class);
        $this->assertSame([], $directory->eligible([$id]));
        $this->assertFalse($directory->hasOpenInvoices($prior));
        $this->assertSame('review', $directory->data()['invoices'][0]['status']);
    }

    public function test_transferred_invoice_history_is_limited_to_its_own_share_and_authorized_source_details(): void
    {
        $self = $this->issue();
        $other = $this->issue();
        $book = app(CollectionSettlement::class);
        $date = Ledger::jalali(now('Asia/Tehran')->toDateString());
        $input = ['date' => $date, 'allocations' => [
            ['sale_id' => $self, 'amount' => 130000],
            ['sale_id' => $other, 'amount' => 170000],
        ], 'payments' => [
            ['method' => 'cash', 'amount' => 30000],
            ['method' => 'cheque', 'amount' => 270000, 'ref' => '0012345678901234', 'due' => $date, 'issuer' => 'صادرکننده', 'bankName' => 'بانک', 'branch' => 'شعبه', 'series' => '123', 'serial' => '000112', 'verified' => true],
        ]];
        $book->post($input, (string) Str::uuid(), $book->preview($input)['digest']);

        $actor = User::factory()->create();
        $actor->givePermissionTo(['panel.access', 'accounting.view', 'sales.view', 'accounting-collections.view']);
        $staff = Employee::create(['user_id' => $actor->id, 'name' => $actor->name, 'position_title' => 'فروشنده', 'is_active' => true]);
        Sale::whereKey($self)->update(['assigned_employee_id' => $staff->id]);
        $this->actingAs($actor);
        $directory = app(CollectionDirectory::class);
        $rows = $directory->data()['invoices'];
        $this->assertSame([$self], array_column($rows, 'id'));
        $this->assertSame(30000, $rows[0]['received']);
        $this->assertSame(100000, $rows[0]['cheques']);
        $this->assertSame(70000, $rows[0]['open']);
        $history = collect($rows[0]['history']);
        $this->assertSame(130000, $history->sum('amount'));
        $this->assertSame('open', $history->firstWhere('method', 'cheque')['state']);
        foreach (['due', 'cheque', 'voucher'] as $field) {
            $this->assertTrue($history->pluck($field)->filter()->isEmpty());
        }

        $actor->givePermissionTo(['accounting-treasury.view', 'accounting-cheques.view']);
        $history = collect($directory->data()['invoices'][0]['history']);
        $this->assertSame($date, $history->firstWhere('method', 'cheque')['due']);
        $this->assertNotNull($history->firstWhere('method', 'cash')['voucher']);
        $this->assertSame(130000, $history->sum('amount'));
        $this->assertArrayNotHasKey($other, $directory->summaries([$other, $self]));
    }

    public function test_corrected_cheque_shows_its_effective_journal_and_counts_as_cash_only_after_clearing(): void
    {
        $id = $this->issue();
        $date = Ledger::jalali(now('Asia/Tehran')->toDateString());
        $input = ['date' => $date, 'allocations' => [['sale_id' => $id, 'amount' => 200000]],
            'payments' => [['method' => 'cheque', 'amount' => 200000, 'ref' => '0012345678901234', 'due' => $date, 'issuer' => 'صادرکننده', 'bankName' => 'بانک', 'branch' => 'شعبه', 'series' => '123', 'serial' => '000112', 'verified' => true]]];
        $book = app(CollectionSettlement::class);
        $book->post($input, (string) Str::uuid(), $book->preview($input)['digest']);
        $row = fn () => app(CollectionDirectory::class)->data()['invoices'][0];
        $original = $row()['history'][0]['journal'];
        $this->assertSame('cheque', $row()['status']);
        $this->assertSame(0, $row()['received']);
        app(Ledger::class)->reverse($original, $date, 'اصلاح');
        $this->assertSame(200000, $row()['open']);
        $cheques = app(ChequeBook::class);
        $bank = DB::table('accounting_dimensions')->insertGetId(['book_id' => 1, 'code' => '902', 'name' => 'جاری آزمون', 'type' => 'detail', 'detail_groups' => '["bank"]']);
        foreach (['approve', 'deposit', 'clear'] as $action) {
            $ch = DB::table('accounting_cheques')->sole();
            $info = ['date' => $date, 'note' => 'علت', 'reference' => 'مرجع', 'verified' => true, 'account' => $bank];
            $plan = $cheques->plan($ch->id, $ch->version, $action, $info);
            $cheques->commit($ch->id, $ch->version, $action, $info, (string) Str::uuid(), $plan->digest);
        }
        $invoice = $row();
        $this->assertSame('paid', $invoice['status']);
        $this->assertSame(200000, $invoice['received']);
        $this->assertSame(200000, $invoice['cleared']);
        $this->assertSame(0, $invoice['cheques']);
        $effective = DB::table('accounting_cheque_events')->where('operation', 'approve')->orderByDesc('id')->value('journal_id');
        $this->assertNotSame($original, $effective);
        $this->assertSame($effective, $invoice['history'][0]['journal']);
    }

    public function test_sales_surfaces_show_scoped_settlement_without_replacing_the_issuance_snapshot(): void
    {
        $id = $this->issue();
        $paid = $this->issue();
        $date = Ledger::jalali(now('Asia/Tehran')->toDateString());
        $book = app(CollectionSettlement::class);
        $input = ['date' => $date, 'allocations' => [['sale_id' => $id, 'amount' => 130000]],
            'payments' => [['method' => 'cash', 'amount' => 30000], ['method' => 'cheque', 'amount' => 100000, 'ref' => '0012345678901234', 'due' => $date, 'issuer' => 'صادرکننده', 'bankName' => 'بانک', 'branch' => 'شعبه', 'series' => '123', 'serial' => '000112', 'verified' => true]]];
        $book->post($input, (string) Str::uuid(), $book->preview($input)['digest']);
        $input = ['date' => $date, 'allocations' => [['sale_id' => $paid, 'amount' => 200000]],
            'payments' => [['method' => 'cash', 'amount' => 200000]]];
        $book->post($input, (string) Str::uuid(), $book->preview($input)['digest']);
        $link = route('panel.accounting.collections', ['year' => $this->year, 'sale' => $id]);
        $this->get('/panel/sales/'.$id)->assertOk()->assertSee($link)->assertSee('تسویهٔ جزئی')
            ->assertSee('ماندهٔ قابل دریافت')->assertSee('70,000')->assertSee('30,000')->assertSee('100,000')->assertSee('چک در جریان')
            ->assertSee('هنگام صدور');
        $this->get('/panel/sales')->assertOk()->assertSee($link)->assertSee('تسویهٔ جزئی')->assertSee('70,000')
            ->assertSee('تسویه‌شده')->assertSee('چک در جریان');
        $this->get('/panel/sales/'.$id.'/print')->assertOk()->assertSee('ماندهٔ زمان صدور')->assertDontSee('70,000');
        $this->assertDatabaseHas('sales', ['id' => $id, 'received_toman' => 0]);

        $reader = User::factory()->create();
        $reader->givePermissionTo(['panel.access', 'sales.view', 'accounting.view']);
        $this->actingAs($reader);
        foreach (['/panel/sales', '/panel/sales/'.$id] as $path) {
            $this->get($path)->assertOk()->assertDontSee($link)->assertDontSee('70,000')->assertDontSee('تسویهٔ جزئی');
        }
        $reader->givePermissionTo('accounting-collections.view');
        config(['vira.modules.Accounting.enabled' => false]);
        $this->get('/panel/sales/'.$id)->assertOk()->assertDontSee($link)->assertDontSee('70,000');
        $this->get('/panel/sales')->assertOk()->assertDontSee($link)->assertDontSee('تسویهٔ جزئی');
    }
}

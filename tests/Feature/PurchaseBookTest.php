<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Accounting\Actions\ChequeBook;
use Modules\Accounting\Actions\Ledger;
use Modules\Accounting\Actions\PartyLedgerReport;
use Modules\Accounting\Actions\PostingRules;
use Modules\Accounting\Actions\PurchaseBook;
use Modules\Catalog\Models\Product;
use Modules\Inventory\Actions\SaveSupplier;
use Modules\Inventory\Actions\SaveWarehouseDocument;
use Modules\Inventory\Models\Warehouse;
use Tests\TestCase;

final class PurchaseBookTest extends TestCase
{
    use RefreshDatabase;

    private array $form;

    private int $party;

    private int $bank;

    private string $url = '/panel/accounting/purchases';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now('Asia/Tehran')->setDate(2026, 12, 20)->setTime(12, 0));
        $this->seed();
        $this->actingAs(User::factory()->create()->assignRole('owner'));
        $year = app(Ledger::class)->openYear('سال آزمون', '1405/01/01', '1405/12/29');
        $this->bank = DB::table('accounting_dimensions')->insertGetId(['book_id' => 1, 'code' => '902', 'name' => 'جاری آزمون', 'type' => 'detail', 'detail_groups' => '["bank"]']);
        $supplier = app(SaveSupplier::class)->handle('پخش آزمون');
        $this->party = $supplier->party_id;
        $wh = Warehouse::create(['name' => 'مرکزی']);
        $wh->forceFill(['purpose' => 'central'])->save();
        $p = Product::create(['name' => 'نمونه', 'sku' => '123456789']);
        $links = [];
        foreach ([2, 3] as $qty) {
            $links[] = app(SaveWarehouseDocument::class)->handle((string) Str::uuid(), ['kind' => 'purchase', 'warehouse_id' => $wh->id, 'supplier_id' => $supplier->id, 'reason' => 'تحویل کالا', 'reference' => 'WH-'.$qty, 'lines' => [['product_id' => $p->id, 'quantity' => $qty, 'unit_cost_toman' => 1000]]], finalize: true)->id;
        }
        $this->form = ['year' => $year, 'invoice' => ['id' => null, 'version' => 0, 'vendor' => $supplier->id, 'ref' => 'ف-۱۲۳', 'date' => '1405/09/29', 'due' => '1405/10/29', 'links' => $links, 'lines' => [['sku' => $p->sku, 'qty' => 5, 'price' => 1000]], 'discount' => 100, 'freight' => 200, 'tax' => 50, 'note' => ''], 'token' => (string) Str::uuid(), 'payments' => [], 'paymentDate' => '1405/09/29'];
    }

    private function send(string $action, array $data)
    {
        return $this->postJson($this->url, ['action' => $action] + $data);
    }

    private function confirm(array $data): array
    {
        $digest = $this->send('preview', $data)->assertOk()->json('digest');

        return ['digest' => $digest] + $data;
    }

    public function test_two_receipts_one_purchase_and_supply_balance_no_inventory_replay(): void
    {
        $this->get($this->url)->assertOk()->assertSee('خرید و تأمین‌کنندگان');
        $form = $this->confirm($this->form);
        $this->assertDatabaseCount('accounting_journals', 0);
        $id = $this->send('post', $form)->assertOk()->json('id');
        $this->send('post', $form)->assertOk()->assertJson(['id' => $id]);
        $this->assertDatabaseCount('stock_movements', 2);
        $this->assertDatabaseCount('accounting_journals', 1);
        $this->assertDatabaseHas('accounting_lines', ['party_id' => $this->party, 'credit' => 5150]);
        $this->assertDatabaseHas('accounting_lines', ['debit' => 5100]);
        $this->assertDatabaseHas('accounting_lines', ['debit' => 50]);
        $this->get($this->url.'/'.$id.'/print')->assertOk()->assertSee('پخش آزمون');
        $this->get($this->url.'/print')->assertOk();
        $this->assertSame(-5150, $this->balance());
        $this->expectException(ValidationException::class);
        app(Ledger::class)->reverse(DB::table('accounting_journals')->value('id'), '1405/09/29', 'اصلاح سند خرید');
    }

    private function balance(): int
    {
        $report = app(PartyLedgerReport::class);

        return (int) $report->accounts($report->period(null), 'supplier')->where('party_id', $this->party)->first()?->closing;
    }

    public function test_draft_holds_whole_receipt_and_requires_exact_match_fresh_preview_and_version(): void
    {
        $form = $this->form;
        array_pop($form['invoice']['links']);
        $id = $this->send('draft', $form)->assertOk()->json('id');
        $this->assertDatabaseCount('accounting_journals', 0);
        $this->send('preview', $form)->assertUnprocessable();
        $this->form['token'] = (string) Str::uuid();
        $this->form['invoice']['ref'] = 'دوم';
        $this->send('preview', $this->form)->assertUnprocessable();
        $this->form['invoice']['id'] = $id;
        $this->form['invoice']['version'] = 1;
        $changed = $this->confirm($this->form);
        $changed['invoice']['tax'] = 10;
        $this->send('post', $changed)->assertUnprocessable();
        $this->form['invoice']['lines'][0]['price'] = 1100;
        $this->send('preview', $this->form)->assertUnprocessable();
        $this->form['invoice']['note'] = 'تغییر قیمت از سوی فروشنده';
        $this->send('post', $this->confirm($this->form))->assertOk();
        $this->form['token'] = (string) Str::uuid();
        $this->send('draft', $this->form)->assertUnprocessable();
    }

    public function test_split_payment_and_subsequent_settlement_respect_reversal_and_limits(): void
    {
        $form = $this->form;
        $form['payments'] = [['method' => 'bank', 'amount' => 1500, 'bank' => $this->bank, 'ref' => '۹۰۱'], ['method' => 'cheque', 'amount' => 2000, 'bank' => $this->bank, 'ref' => '0012345678901234', 'serial' => '00012', 'series' => '11', 'issuer' => 'آزمون', 'branch' => 'شعبه یک', 'bankName' => 'بانک نمونه', 'due' => '1405/10/02', 'verified' => true]];
        $id = $this->send('post', $this->confirm($form))->assertOk()->json('id');
        $this->assertSame(-1650, $this->balance());
        $this->assertDatabaseHas('accounting_cheques', ['state' => 'issued', 'amount' => 2000, 'kind' => 'out']);
        $this->assertDatabaseCount('accounting_journals', 3);
        $this->get($this->url)->assertOk()->assertDontSee('0012345678901234');
        $form['invoice'] = ['id' => $id, 'version' => 1];
        $form['token'] = (string) Str::uuid();
        $form['payments'] = [['method' => 'cash', 'amount' => 1651]];
        $this->send('preview', $form)->assertUnprocessable();
        $form['payments'][0]['amount'] = 1650;
        $payload = $this->confirm($form);
        $this->send('post', $payload)->assertOk();
        $this->send('post', $payload)->assertOk();
        $this->assertSame(0, $this->balance());
        app(Ledger::class)->reverse(DB::table('accounting_vouchers')->where('amount', 1650)->value('journal_id'), '1405/09/29', 'اصلاح پرداخت');
        $this->assertSame(-1650, $this->balance());
        $this->assertDatabaseHas('accounting_purchases', ['id' => $id, 'paid' => 3500]);
    }

    public function test_access_and_optional_module_boundaries(): void
    {
        $this->get($this->url)->assertOk()->assertSee('data-supplier-url=', false)->assertSee('data-receipt-url=', false);
        $user = User::factory()->create();
        $user->givePermissionTo(['panel.access', 'accounting.view', 'inventory.view']);
        $this->actingAs($user)->get($this->url)->assertForbidden();
        $user->givePermissionTo('accounting-purchases.view');
        $this->get($this->url)->assertOk()->assertDontSee('data-supplier-url=', false)->assertDontSee('data-receipt-url=', false);
        $this->send('draft', $this->form)->assertForbidden();
        config(['vira.modules.Inventory.enabled' => false]);
        $this->get($this->url)->assertNotFound();
        config(['vira.modules.Inventory.enabled' => true, 'vira.modules.Accounting.enabled' => false]);
        $this->send('preview', $this->form)->assertNotFound();
        $this->get(route('panel.inventory.purchases'))->assertOk();
    }

    public function test_vendor_reference_normalization_draft_cancellation_and_period_protection(): void
    {
        $form = $this->form;
        $id = $this->send('draft', $form)->assertOk()->json('id');
        $this->send('draft', $form)->assertOk()->assertJson(['id' => $id]);
        $this->assertDatabaseCount('accounting_purchases', 1);
        $form['token'] = (string) Str::uuid();
        $form['invoice']['links'] = [];
        $form['invoice']['ref'] = 'ف 123';
        $this->send('draft', $form)->assertUnprocessable();
        $this->assertTrue(PurchaseBook::hasDrafts($form['year']));
        $form['invoice'] = ['id' => $id, 'version' => 1];
        $this->send('cancel', $form)->assertOk();
        $this->assertDatabaseCount('accounting_purchase_receipts', 0);
        $this->assertFalse(PurchaseBook::hasDrafts($form['year']));
        $this->form['token'] = (string) Str::uuid();
        $this->send('post', $this->confirm($this->form))->assertOk();
    }

    public function test_supplier_mismatch_expired_grants_unauthorized_payment_and_price_overflow(): void
    {
        $form = $this->form;
        $form['invoice']['vendor'] = app(SaveSupplier::class)->handle('شخص دیگر')->id;
        $this->send('draft', $form)->assertUnprocessable();
        $form = $this->form;
        $form['invoice']['lines'][0]['price'] = 1000000000000;
        $this->send('preview', $form)->assertUnprocessable();
        $form = $this->form;
        $form['invoice']['links'][] = $form['invoice']['links'][0];
        $this->send('draft', $form)->assertUnprocessable();
        $clerk = User::factory()->create();
        $clerk->givePermissionTo(['panel.access', 'accounting.view', 'inventory.view', 'accounting.manage', 'accounting-purchases.view', 'accounting-purchases.manage']);
        $this->actingAs($clerk);
        $form = $this->confirm($this->form);
        $this->send('post', $form)->assertForbidden();
        $clerk->givePermissionTo('accounting-posting.manage');
        $form['payments'] = [['method' => 'cash', 'amount' => 100]];
        $this->send('preview', $form)->assertForbidden();
        $this->assertDatabaseCount('accounting_journals', 0);
    }

    public function test_duplicate_bank_tracking_prevents_all_side_effects_and_legacy_rules_remain_inert(): void
    {
        DB::table('accounting_rule_versions')->insert(['book_id' => 1, 'user_id' => auth()->id(), 'operation' => 'purchase', 'accounts' => '{"stock":"1301"}', 'revision' => 1, 'prefix' => 'آزمایشی', 'enabled' => true, 'created_at' => now()]);
        $rules = app(PostingRules::class);
        $this->assertNull($rules->resolve('purchase')->id);
        $this->form['payments'] = [['method' => 'bank', 'amount' => 2000, 'bank' => $this->bank, 'ref' => '۱۲۳۴']];
        $data = $this->confirm($this->form);
        $this->send('post', $data)->assertOk();
        $this->assertDatabaseHas('accounting_journals', ['treasury_kind' => 'purchase', 'rule_version_id' => null]);
        $this->form['invoice'] = ['id' => 1, 'version' => 1];
        $this->form['token'] = (string) Str::uuid();
        $this->form['payments'][0]['ref'] = '1234';
        $this->send('preview', $this->form)->assertUnprocessable();
        $this->assertDatabaseCount('accounting_journals', 2);
        $this->assertDatabaseCount('accounting_vouchers', 1);
    }

    public function test_cheque_bounce_reopens_the_invoice_and_a_retry_cannot_overpay_it(): void
    {
        $form = $this->form;
        $form['payments'] = [['method' => 'cheque', 'amount' => 5150, 'bank' => $this->bank, 'ref' => '0012345678901234', 'serial' => '00012', 'series' => '11', 'issuer' => 'آزمون', 'branch' => 'شعبه یک', 'bankName' => 'بانک نمونه', 'due' => '1405/09/29', 'verified' => false]];
        $this->send('preview', $form)->assertUnprocessable();
        $form['payments'][0]['verified'] = true;
        $id = $this->send('post', $this->confirm($form))->assertOk()->json('id');
        $checks = app(ChequeBook::class);
        $input = ['date' => '1405/09/29', 'note' => 'اعلام بانک', 'reference' => 'بانک'];
        $op = function ($operation) use ($checks, $input) {
            $ch = DB::table('accounting_cheques')->first();
            $plan = $checks->plan($ch->id, $ch->version, $operation, $input);
            $checks->commit($ch->id, $ch->version, $operation, $input, (string) Str::uuid(), $plan->digest);
        };
        $op('bounce');
        $this->assertSame(-5150, $this->balance());
        $this->assertDatabaseHas('accounting_purchases', ['id' => $id, 'paid' => 0, 'version' => 2]);
        $form['token'] = (string) Str::uuid();
        $form['invoice'] = ['id' => $id, 'version' => 2];
        $form['payments'] = [['method' => 'cash', 'amount' => 5150]];
        $this->send('post', $this->confirm($form))->assertOk();
        try {
            $op('retry');
            $this->fail('A replaced cheque must not settle this invoice twice.');
        } catch (ValidationException) {
            $this->assertSame(0, $this->balance());
        }
        $this->assertDatabaseHas('accounting_cheques', ['state' => 'bounced']);
    }

    public function test_private_image_requires_purchase_access_and_is_bound_to_preview(): void
    {
        Storage::fake(Ledger::EVIDENCE_DISK);
        $upload = fn () => UploadedFile::fake()->createWithContent('invoice.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='));
        $post = fn ($action, $extra = []) => $this->post($this->url, ['payload' => json_encode(['action' => $action] + $extra + $this->form), 'proof' => $upload()], ['Accept' => 'application/json']);
        $digest = $post('preview')->assertOk()->json('digest');
        $this->send('post', ['digest' => $digest] + $this->form)->assertUnprocessable();
        $id = $post('post', ['digest' => $digest])->assertOk()->json('id');
        $this->get($this->url.'/'.$id.'/proof')->assertOk()->assertDownload();
        $this->actingAs(User::factory()->create()->assignRole('operator'))->get($this->url.'/'.$id.'/proof')->assertForbidden();
    }

    public function test_later_payment_previews_the_payment_period_without_changing_the_old_ledger(): void
    {
        $invoice = $this->send('post', $this->confirm($this->form))->assertOk()->json('id');
        $this->travelTo(now('Asia/Tehran')->setDate(2027, 4, 20));
        app(Ledger::class)->openYear('سال پرداخت', '1406/01/01', '1406/12/29');
        $data = ['year' => $this->form['year'], 'invoice' => ['id' => $invoice, 'version' => 1], 'payments' => [['method' => 'cash', 'amount' => 1000]], 'paymentDate' => '1406/01/10', 'token' => (string) Str::uuid()];
        $preview = $this->send('preview', $data)->assertOk()->assertJson(['before' => 0, 'after' => -1000, 'period' => 'سال پرداخت', 'open' => 4150]);
        $this->send('post', ['digest' => $preview->json('digest')] + $data)->assertOk();
        $this->assertSame(1000, $this->balance());
        $report = app(PartyLedgerReport::class);
        $this->assertSame(-5150, $report->accounts($report->period($data['year']), 'supplier')->first()->closing);
    }

    public function test_invalid_types_cannot_be_cast_to_money_or_passed_as_evidence(): void
    {
        $data = $this->form;
        $data['invoice']['tax'] = true;
        $this->send('preview', $data)->assertUnprocessable();
        $this->post($this->url, ['payload' => json_encode(['action' => 'draft'] + $this->form), 'proof' => [UploadedFile::fake()->create('file.txt')]], ['Accept' => 'application/json'])->assertUnprocessable();
        $this->assertDatabaseCount('accounting_purchases', 0);
    }

    public function test_receipt_keeps_the_warehouse_label_and_purchase_keeps_the_supplier_snapshot(): void
    {
        $id = $this->send('post', $this->confirm($this->form))->assertOk()->json('id');
        Warehouse::query()->update(['name' => 'انبار تغییرنام‌یافته']);
        DB::table('suppliers')->where('id', $this->form['invoice']['vendor'])->update(['name' => 'نام جدید']);
        $data = $this->get($this->url)->assertOk()->viewData('data');
        $this->assertSame('مرکزی', $data['receipts']->first()['warehouse']);
        $this->assertSame('پخش آزمون', $data['invoices'][0]['supplierName']);
        $this->get($this->url.'/'.$id.'/print')->assertOk()->assertSee('پخش آزمون')->assertDontSee('نام جدید');
    }
}

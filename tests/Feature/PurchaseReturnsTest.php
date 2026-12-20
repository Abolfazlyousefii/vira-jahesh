<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Accounting\Actions\Ledger;
use Modules\Accounting\Actions\PurchaseBook;
use Modules\Accounting\Actions\PurchaseDirectory;
use Modules\Accounting\Actions\PurchaseReturnDirectory;
use Modules\Accounting\Actions\PurchaseReturns;
use Modules\Accounting\Actions\StockValuation;
use Modules\Catalog\Models\Product;
use Modules\Inventory\Actions\SaveSupplier;
use Modules\Inventory\Actions\SaveWarehouseDocument;
use Modules\Inventory\Actions\StockLedger;
use Modules\Inventory\Models\StockMovement;
use Modules\Inventory\Models\Warehouse;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class PurchaseReturnsTest extends TestCase
{
    use RefreshDatabase;

    private array $form;

    private array $input;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now('Asia/Tehran')->setDate(2026, 12, 20)->setTime(12, 0));
        $this->seed();
        $this->actingAs(User::factory()->create()->assignRole('owner'));
        $year = app(Ledger::class)->openYear('سال آزمون', '1405/01/01', '1405/12/29');
        $supplier = app(SaveSupplier::class)->handle('پخش آزمون');
        $wh = Warehouse::create(['name' => 'مرکزی']);
        $wh->forceFill(['purpose' => 'central'])->save();
        $p = Product::create(['name' => 'نمونه', 'sku' => '123456789']);
        foreach ([2, 3] as $qty) {
            $links[] = app(SaveWarehouseDocument::class)->handle((string) Str::uuid(), ['kind' => 'purchase', 'warehouse_id' => $wh->id, 'supplier_id' => $supplier->id, 'reason' => 'تحویل کالا', 'reference' => 'WH-'.$qty, 'lines' => [['product_id' => $p->id, 'quantity' => $qty, 'unit_cost_toman' => 1000]]], finalize: true)->id;
        }
        $this->form = ['year' => $year, 'invoice' => ['id' => null, 'version' => 0, 'vendor' => $supplier->id, 'ref' => 'ف-۱۲۳', 'date' => '1405/09/29', 'due' => '1405/10/29', 'links' => $links, 'lines' => [['sku' => $p->sku, 'qty' => 5, 'price' => 1000]], 'discount' => 101, 'freight' => 200, 'tax' => 53, 'note' => ''], 'token' => (string) Str::uuid(), 'payments' => [], 'paymentDate' => '1405/09/29'];
        $this->input = ['receipt_id' => $links[0], 'lines' => [['product' => $p->id, 'qty' => 2]], 'reason' => 'ایراد کالا'];
    }

    private function buy(): void
    {
        $book = app(PurchaseBook::class);
        $digest = $book->execute(['action' => 'preview'] + $this->form)['digest'];
        $this->input['purchase_id'] = $book->execute(['action' => 'post', 'digest' => $digest] + $this->form)['id'];
    }

    public function test_returns_are_atomic_retry_safe_and_final_line_absorbs_rounding(): void
    {
        $this->buy();
        $action = app(PurchaseReturns::class);
        $token = (string) Str::uuid();
        $quote = $action->preview($this->input);
        $this->assertSame(2061, $quote['amount']);
        $this->assertSame(21, $quote['tax']);
        $this->assertDatabaseCount('stock_movements', 2);
        $result = $action->post($this->input, $token, $quote['digest']);
        $this->assertSame($result, $action->post($this->input, $token, $quote['digest']));
        $this->assertDatabaseCount('stock_movements', 3);
        $this->assertDatabaseHas('stock_movements', ['delta' => -2, 'reference' => 'purchase-return:'.$result['id']]);
        $this->assertDatabaseHas('accounting_lines', ['journal_id' => $result['journal'], 'debit' => 2061, 'party_id' => DB::table('accounting_purchases')->value('party_id')]);
        $this->assertSame(0, $action->directory(null)['invoices'][0]['receipts'][0]['lines'][0]['remaining']);
        $this->rejected(fn () => $action->preview($this->input));
        $this->rejected(fn () => $action->post(['reason' => 'تغییر'] + $this->input, $token, $quote['digest']));
        $this->input['receipt_id'] = $this->form['invoice']['links'][1];
        $this->input['lines'][0]['qty'] = 3;
        $quote = $action->preview($this->input);
        $this->assertSame(3091, $quote['amount']);
        $action->post($this->input, (string) Str::uuid(), $quote['digest']);
        $this->assertDatabaseHas('accounting_purchases', ['returned' => 5152, 'total' => 5152, 'paid' => 0]);
        $this->assertDatabaseHas('stock_balances', ['quantity' => 0]);
        $this->assertSame(5099, (int) DB::table('accounting_purchase_returns')->sum('cost'));
        $this->assertSame(53, (int) DB::table('accounting_purchase_returns')->sum('tax'));
        $this->assertCount(2, $action->directory(null)['history']);
        $this->assertSame(0, app(StockValuation::class)->report($this->form['year'])['gap']);
        $this->rejected(fn () => app(Ledger::class)->reverse($result['journal'], '1405/09/29', 'معکوس سند برگشت'));
    }

    public function test_difference_between_current_cost_and_old_invoice_uses_the_mapped_cost_account(): void
    {
        $this->buy();
        $original = $this->input;
        $this->form['invoice']['links'] = [app(SaveWarehouseDocument::class)->handle((string) Str::uuid(), [
            'kind' => 'purchase', 'warehouse_id' => Warehouse::first()->id, 'supplier_id' => $this->form['invoice']['vendor'],
            'reason' => 'تحویل دوم', 'reference' => 'WH-9', 'lines' => [['product_id' => $original['lines'][0]['product'], 'quantity' => 5, 'unit_cost_toman' => 2000]],
        ], finalize: true)->id];
        $this->form['invoice']['lines'][0]['price'] = 2000;
        $this->form['invoice']['discount'] = $this->form['invoice']['tax'] = $this->form['invoice']['freight'] = 0;
        $this->form['invoice']['ref'] = 'فاکتور دوم';
        $this->form['token'] = (string) Str::uuid();
        $this->buy();
        $action = app(PurchaseReturns::class);
        $quote = $action->preview($original);
        $this->assertSame(3020, $quote['cost']);
        $this->assertSame(980, $quote['variance']);
        $this->assertSame(980, collect($quote['lines'])->firstWhere('code', '5001')['debit']);
        $action->post($original, (string) Str::uuid(), $quote['digest']);
        $this->assertSame(0, app(StockValuation::class)->report($this->form['year'])['gap']);
    }

    public function test_blocked_goods_and_unpriced_inbound_movements_prevent_posting(): void
    {
        $this->buy();
        $action = app(PurchaseReturns::class);
        $quote = $action->preview($this->input);
        $stock = app(StockLedger::class);
        $wh = Warehouse::first()->id;
        $product = $this->input['lines'][0]['product'];
        DB::transaction(fn () => $stock->postBlock($wh, $product, 4, false, 'کنترل کالا', 'block:1'));
        $this->rejected(fn () => $action->post($this->input, (string) Str::uuid(), $quote['digest']));
        DB::transaction(fn () => $stock->postBlock($wh, $product, 4, true, 'رفع مسدودی', 'block:2'));
        $stock->adjust($wh, $product, 1, 'ورودی بدون مبنای قیمت');
        $this->rejected(fn () => $action->preview($this->input));
        $this->assertDatabaseCount('accounting_purchase_returns', 0);
        $this->assertDatabaseCount('accounting_journals', 1);
    }

    public function test_multi_line_failure_rolls_back_the_journal_and_previous_stock_lines(): void
    {
        $extra = Product::create(['name' => 'نمونه دوم', 'sku' => '999888777']);
        $first = $this->input['lines'][0]['product'];
        $this->form['invoice']['links'][] = $this->input['receipt_id'] = app(SaveWarehouseDocument::class)->handle((string) Str::uuid(), [
            'kind' => 'purchase', 'warehouse_id' => Warehouse::first()->id, 'supplier_id' => $this->form['invoice']['vendor'],
            'reason' => 'رسید ترکیبی', 'reference' => 'WH-10', 'lines' => [
                ['product_id' => $first, 'quantity' => 2, 'unit_cost_toman' => 1000],
                ['product_id' => $extra->id, 'quantity' => 1, 'unit_cost_toman' => 3000],
            ],
        ], finalize: true)->id;
        $this->form['invoice']['lines'][0]['qty'] = 7;
        $this->form['invoice']['lines'][] = ['sku' => $extra->sku, 'qty' => 1, 'price' => 3000];
        $this->input['lines'][] = ['product' => $extra->id, 'qty' => 1];
        $this->buy();
        $action = app(PurchaseReturns::class);
        $quote = $action->preview($this->input);
        $token = (string) Str::uuid();
        $attempts = 0;
        StockMovement::created(function () use (&$attempts) {
            if (++$attempts === 2) {
                throw ValidationException::withMessages(['lines' => 'توقف ثبت ردیف دوم']);
            }
        });
        $this->rejected(fn () => $action->post($this->input, $token, $quote['digest']));
        $this->assertSame(2, $attempts);
        $this->assertDatabaseCount('accounting_purchase_returns', 0);
        $this->assertDatabaseCount('accounting_journals', 1);
        $this->assertDatabaseCount('stock_movements', 4);
        $this->assertDatabaseHas('stock_balances', ['quantity' => 7, 'product_id' => $first]);
        $this->assertDatabaseHas('accounting_purchases', ['returned' => 0, 'version' => 1]);
        $action->post($this->input, $token, $quote['digest']);
        $this->assertDatabaseCount('stock_movements', 6);
        $this->assertSame(0, app(StockValuation::class)->report($this->form['year'])['gap']);
    }

    public function test_return_of_a_prior_year_purchase_posts_to_current_open_year(): void
    {
        $this->buy();
        $ledger = app(Ledger::class);
        $this->travelTo(now('Asia/Tehran')->setDate(2027, 3, 22));
        DB::table('accounting_years')->update(['closed_at' => now()]);
        $year = $ledger->openYear('سال دوم', '1406/01/01', '1406/12/29');
        $action = app(PurchaseReturns::class);
        $quote = $action->preview($this->input);
        $result = $action->post($this->input, (string) Str::uuid(), $quote['digest']);
        $this->assertDatabaseHas('accounting_journals', ['id' => $result['journal'], 'year_id' => $year, 'treasury_kind' => 'buy_return']);
        $this->assertSame(2061, $action->directory($this->form['year'])['invoices'][0]['returned']);
        $directory = app(PurchaseReturnDirectory::class);
        $this->assertSame($this->form['year'], $directory->yearForJournal($result['journal']));
        $this->denied(fn () => $directory->yearForJournal(DB::table('accounting_purchases')->value('journal_id')));
    }

    public function test_overpayment_becomes_supplier_credit_without_inventing_a_refund(): void
    {
        $bank = DB::table('accounting_dimensions')->insertGetId(['book_id' => 1, 'code' => '902', 'name' => 'جاری آزمون', 'type' => 'detail', 'detail_groups' => '["bank"]']);
        $this->form['payments'] = [['method' => 'bank', 'amount' => 4000, 'bank' => $bank, 'ref' => '۴۰۰۰']];
        $this->buy();
        $action = app(PurchaseReturns::class);
        $quote = $action->preview($this->input);
        $this->assertSame(909, $quote['credit']);
        $action->post($this->input, (string) Str::uuid(), $quote['digest']);
        $invoice = app(PurchaseDirectory::class)->data(null)['invoices'][0];
        $this->assertSame(909, $invoice['credit']);
        $this->assertSame(0, $invoice['open']);
        $this->assertDatabaseCount('accounting_purchase_payments', 1);
        $this->assertDatabaseCount('accounting_vouchers', 1);
        $this->form['invoice'] = ['id' => $invoice['id'], 'version' => $invoice['version']];
        $this->form['token'] = (string) Str::uuid();
        $this->form['payments'][0]['amount'] = 1;
        $this->rejected(fn () => app(PurchaseBook::class)->execute(['action' => 'preview'] + $this->form));
    }

    public function test_invalid_lines_stale_preview_and_closed_period_do_not_write(): void
    {
        $this->buy();
        $action = app(PurchaseReturns::class);
        $quote = $action->preview($this->input);
        $this->rejected(fn () => $action->preview(['receipt_id' => 999] + $this->input));
        $this->rejected(fn () => $action->preview(['purchase_id' => -1] + $this->input));
        $this->rejected(fn () => $action->preview(['receipt_id' => true] + $this->input));
        $this->rejected(fn () => $action->preview(['lines' => [['product' => 1, 'qty' => -1]]] + $this->input));
        $this->rejected(fn () => $action->preview(['lines' => array_merge($this->input['lines'], $this->input['lines'])] + $this->input));
        $this->rejected(fn () => $action->post(['reason' => 'دلیل تغییریافته'] + $this->input, (string) Str::uuid(), $quote['digest']));
        DB::table('accounting_years')->update(['closed_at' => now()]);
        $this->rejected(fn () => $action->post($this->input, (string) Str::uuid(), $quote['digest']));
        $this->assertDatabaseCount('accounting_purchase_returns', 0);
        $this->assertDatabaseCount('stock_movements', 2);
        $this->assertDatabaseCount('accounting_journals', 1);
    }

    public function test_permissions_and_disabled_modules_guard_preview_post_and_directory(): void
    {
        $this->buy();
        $action = app(PurchaseReturns::class);
        $quote = $action->preview($this->input);
        $operator = User::factory()->create();
        $operator->givePermissionTo(['panel.access', 'accounting.view', 'inventory.view', 'accounting-purchases.view']);
        $this->actingAs($operator);
        $this->denied(fn () => $action->preview($this->input));
        $this->denied(fn () => $action->post($this->input, (string) Str::uuid(), $quote['digest']));
        config(['vira.modules.Inventory.enabled' => false]);
        $this->denied(fn () => $action->directory(null));
        config(['vira.modules.Inventory.enabled' => true, 'vira.modules.Accounting.enabled' => false]);
        $this->denied(fn () => $action->directory(null));
        $this->assertDatabaseCount('accounting_purchase_returns', 0);
    }

    private function denied(callable $fn): void
    {
        try {
            $fn();
            $this->fail('Missing permission guard');
        } catch (HttpException $e) {
            $this->assertContains($e->getStatusCode(), [403, 404]);
        }
    }

    private function rejected(callable $fn): void
    {
        try {
            $fn();
            $this->fail('Expected validation failure');
        } catch (ValidationException $e) {
            $this->assertNotEmpty($e->errors());
        }
    }
}

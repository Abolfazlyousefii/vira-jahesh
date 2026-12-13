<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Catalog\Actions\WarehouseProductDirectory;
use Modules\Catalog\Models\Product;
use Modules\Core\Models\Employee;
use Modules\Inventory\Actions\ProductStockOperation;
use Modules\Inventory\Actions\SaveSupplier;
use Modules\Inventory\Actions\SaveWarehouseDocument;
use Modules\Inventory\Actions\WarehouseDocumentDirectory;
use Modules\Inventory\Livewire\WarehouseDocumentEditor;
use Modules\Inventory\Livewire\WarehouseSettingsPage;
use Modules\Inventory\Livewire\WarehouseWorkspacePage;
use Modules\Inventory\Models\StockBalance;
use Modules\Inventory\Models\StockDocument;
use Modules\Inventory\Models\Warehouse;
use Modules\Inventory\Models\WarehouseDocument;
use Modules\Inventory\Models\WarehouseTransferShortcut;
use Modules\Sales\Actions\RecordReturn;
use Modules\Sales\Actions\RecordSale;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class WarehouseWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $this->seed();
        $user = User::factory()->create();
        $user->assignRole('owner');
        $this->actingAs($user);
        $source = Warehouse::create(['name' => 'مرکزی']);
        $target = Warehouse::create(['name' => 'زاهدان']);
        $a = Product::create(['name' => 'چراغ مشکی', 'sku' => '10100000101', 'unit' => 'عدد']);
        $b = Product::create(['name' => 'کابل سفید', 'sku' => '10100000201', 'unit' => 'متر']);
        foreach ([$a, $b] as $p) {
            StockBalance::create(['warehouse_id' => $source->id, 'product_id' => $p->id, 'quantity' => 10]);
        }
        $payload = ['kind' => 'transfer', 'warehouse_id' => $source->id, 'target_warehouse_id' => $target->id,
            'reason' => 'تکمیل شعبه', 'reference' => 'REQ-1', 'lines' => [['product_id' => $a->id, 'quantity' => 3, 'note' => 'سالم'], ['product_id' => $b->id, 'quantity' => 5]]];

        return compact('user', 'source', 'target', 'a', 'b', 'payload');
    }

    public function test_operational_archive_and_warehouse_settings_have_separate_roles(): void
    {
        $f = $this->fixture();
        $this->get(route('panel.inventory'))->assertOk()->assertSee('حواله‌های انبار')->assertSee('آرشیو حواله‌ها')->assertSee('تنظیمات انبار')->assertDontSee('تعریف انبار');
        $this->get('/panel/inventory/types')->assertRedirect(route('panel.inventory'));
        $this->get('/panel/settings/warehouses')->assertOk()->assertSee('تعریف انبار')->assertSee('تنظیم انبار مرکزی');

        $reader = User::factory()->create();
        $reader->assignRole('operator');
        $reader->givePermissionTo('inventory.view');
        $this->actingAs($reader)->get(route('panel.inventory'))->assertOk()->assertDontSee('ثبت سند جدید')
            ->assertDontSee('href="'.route('panel.sales').'"', false);
        $this->get('/panel/settings/warehouses')->assertForbidden();

        config(['vira.modules.Inventory.enabled' => false]);
        $this->actingAs($f['user'])->get('/panel/inventory/types')->assertNotFound();
    }

    public function test_purchase_receipts_are_reached_and_highlighted_under_warehouse_documents(): void
    {
        $this->fixture();
        $overview = route('panel.inventory');
        $purchaseArchive = route('panel.inventory.purchases');

        $this->get('/panel')->assertOk()->assertDontSee('href="'.$purchaseArchive.'"', false);
        $this->get($overview)->assertOk()->assertSee('href="'.$purchaseArchive.'"', false)
            ->assertSee('href="'.route('panel.inventory.documents.create', ['kind' => 'purchase']), false);
        $this->get($purchaseArchive)->assertOk()->assertSee('<h1>رسیدهای خرید</h1>', false)
            ->assertSee('href="'.$overview.'" data-vira-area="Inventory" class="nav-sub-link active"', false);

        $reader = User::factory()->create();
        $reader->givePermissionTo(['panel.access', 'inventory.view']);
        $this->actingAs($reader)->get($purchaseArchive)->assertOk()->assertDontSee('ثبت خرید');
        $this->get(route('panel.inventory.documents.create', ['kind' => 'purchase']))->assertForbidden();

        config(['vira.modules.Inventory.enabled' => false]);
        $this->get($purchaseArchive)->assertNotFound();
    }

    public function test_archive_distinguishes_warehouse_posting_from_supplier_accounting(): void
    {
        $f = $this->fixture();
        $f['source']->update(['purpose' => 'central']);
        $supplier = app(SaveSupplier::class)->handle('تأمین‌کننده آزمون');
        $save = app(SaveWarehouseDocument::class);
        $draft = $save->handle((string) Str::uuid(), $f['payload']);
        $purchase = $save->handle((string) Str::uuid(), [
            'kind' => 'purchase', 'warehouse_id' => $f['source']->id, 'supplier_id' => $supplier->id,
            'reason' => 'رسید آزمون', 'lines' => [['product_id' => $f['a']->id, 'quantity' => 2, 'unit_cost_toman' => 1200]],
        ], finalize: true);

        $this->get(route('panel.inventory'))->assertOk()->assertSee('قطعی انبار')->assertSee('پیش‌نویس');
        $this->get(route('panel.inventory.purchases'))->assertOk()->assertSee('مبلغ رسید به تومان')->assertSee('2,400')
            ->assertSee('پرداخت تأمین‌کننده و صدور سند حسابداری در ویرا در دسترس نیست.');
        Livewire::test(WarehouseWorkspacePage::class)->call('preview', 'new', $draft->id)
            ->assertSee('پیش‌نویس اثری بر موجودی ندارد.');
        Livewire::test(WarehouseWorkspacePage::class, ['purchases' => true])->call('preview', 'new', $purchase->id)
            ->assertSee('موجودی انبار مقصد افزایش یافته است.')->assertSee('پرداخت تأمین‌کننده و صدور سند حسابداری در ویرا در دسترس نیست.');
    }

    public function test_clearing_advanced_filters_keeps_the_current_archive_and_quick_filters(): void
    {
        $f = $this->fixture();

        Livewire::test(WarehouseWorkspacePage::class, ['documentKind' => 'transfer'])
            ->set('search', 'تکمیل')->set('warehouse', (string) $f['source']->id)->set('status', 'draft')
            ->set('actor', (string) $f['user']->id)->set('dateFrom', '۱۴۰۵/۰۹/۰۱')->call('applyFilters')
            ->assertSee('فیلترهای تکمیلی فعال')->call('clearAdvancedFilters')
            ->assertSet('actor', '')->assertSet('from', '')->assertSet('dateFrom', '')->assertSet('limit', 20)
            ->assertSet('documentKind', 'transfer')->assertSet('search', 'تکمیل')
            ->assertSet('warehouse', (string) $f['source']->id)->assertSet('status', 'draft');
    }

    public function test_type_archives_keep_their_own_scope_through_search_preview_and_export(): void
    {
        $f = $this->fixture();
        $action = app(SaveWarehouseDocument::class);
        $action->handle((string) Str::uuid(), [...$f['payload'], 'reason' => 'یادداشت انتقال آزمایشی']);
        $showroom = $action->handle((string) Str::uuid(), [...$f['payload'], 'kind' => 'showroom', 'reason' => 'یادداشت شوروم آزمایشی']);

        $this->get('/panel/inventory/types/transfer?kind=showroom')->assertOk()->assertSee('آرشیو انتقال بین‌انباری')->assertSee('یادداشت انتقال آزمایشی')->assertDontSee('یادداشت شوروم آزمایشی');
        $this->get('/panel/inventory/types/showroom')->assertOk()->assertSee('یادداشت شوروم آزمایشی')->assertDontSee('یادداشت انتقال آزمایشی');
        $this->get('/panel/inventory/types/transfer/print-list?kind=showroom')->assertOk()->assertSee('یادداشت انتقال آزمایشی')->assertDontSee('یادداشت شوروم آزمایشی');
        $csv = $this->get('/panel/inventory/types/transfer/csv?kind=showroom')->assertOk()->assertDownload('warehouse-documents.csv')->streamedContent();
        $this->assertStringContainsString('یادداشت انتقال آزمایشی', $csv);
        $this->assertStringNotContainsString('یادداشت شوروم آزمایشی', $csv);
        Livewire::test(WarehouseWorkspacePage::class, ['documentKind' => 'transfer'])->call('clearFilters')->assertSee('یادداشت انتقال آزمایشی')
            ->assertDontSee('یادداشت شوروم آزمایشی')->call('preview', 'new', $showroom->id)->assertNotFound();
        $this->get('/panel/inventory/types/waste')->assertNotFound();
    }

    public function test_related_archives_use_existing_scoped_returns_and_stock_counts(): void
    {
        $f = $this->fixture();
        $f['a']->update(['price_toman' => 1000, 'is_active' => true]);
        $sale = app(RecordSale::class)->handle((string) Str::uuid(), $f['source']->id, null, [['product_id' => $f['a']->id, 'quantity' => 2]], 'direct');
        app(RecordReturn::class)->handle((string) Str::uuid(), $sale->items()->sole()->id, 1, 'دلیل ویژه مرجوعی', 'cash', true);
        $version = StockBalance::where('warehouse_id', $f['source']->id)->where('product_id', $f['b']->id)->value('version');
        $count = app(ProductStockOperation::class)->handle((string) Str::uuid(), 'count', $f['source']->id, null, [['product_id' => $f['b']->id, 'quantity' => 8, 'version' => $version]], 'دلیل ویژه اصلاح');

        $this->get('/panel/inventory/types/sale-return')->assertOk()->assertSee('دلیل ویژه مرجوعی')->assertSee(route('panel.sales.show', $sale->id))->assertDontSee('دلیل ویژه اصلاح');
        $this->get('/panel/inventory/types/stock-count')->assertOk()->assertSee('دلیل ویژه اصلاح')->assertDontSee('دلیل ویژه مرجوعی');
        $this->get(route('panel.inventory.documents.show', ['source' => 'stock-count', 'documentId' => $count->id]))->assertOk()->assertSee('دلیل ویژه اصلاح');

        $viewer = User::factory()->create();
        $viewer->givePermissionTo(['panel.access', 'inventory.view', 'catalog.view']);
        $this->actingAs($viewer)->get('/panel/inventory/types/sale-return')->assertForbidden();
        $this->get('/panel/inventory/types/sale-return/csv?kind=transfer')->assertForbidden();
        $viewer->givePermissionTo('sales.view');
        Employee::create(['user_id' => $viewer->id, 'name' => $viewer->name, 'position_title' => 'فروشنده', 'is_active' => true]);
        $this->get('/panel/inventory/types/sale-return')->assertOk()->assertDontSee('دلیل ویژه مرجوعی');
        $this->get('/panel/inventory/types/sale-return/print-list')->assertOk()->assertDontSee('دلیل ویژه مرجوعی');
        $this->assertDatabaseCount('stock_movements', 3);
    }

    public function test_independent_receipt_and_issue_use_a_single_stock_effect_and_keep_audit(): void
    {
        $f = $this->fixture();
        $save = app(SaveWarehouseDocument::class);
        $input = [...$f['payload'], 'target_warehouse_id' => null];
        $receiptId = (string) Str::uuid();
        $receipt = $save->handle($receiptId, [...$input, 'kind' => 'receipt'], finalize: true);
        $this->assertSame($receipt->id, $save->handle($receiptId, [...$input, 'kind' => 'receipt'], finalize: true)->id);
        $this->assertDatabaseCount('stock_movements', 2);
        $this->assertDatabaseHas('stock_movements', ['reference' => 'warehouse-document:'.$receipt->id, 'delta' => 3]);

        $issue = $save->handle((string) Str::uuid(), [...$input, 'kind' => 'issue'], finalize: true);
        $this->assertDatabaseHas('stock_movements', ['reference' => 'warehouse-document:'.$issue->id, 'delta' => -3]);
        $this->assertDatabaseHas('stock_balances', ['product_id' => $f['a']->id, 'warehouse_id' => $f['source']->id, 'quantity' => 10]);
        $this->assertDatabaseCount('stock_documents', 0);
        $this->get(route('panel.inventory.documents.csv', ['kind' => 'issue']))->assertOk()->assertDownload('warehouse-documents.csv');
    }

    public function test_shortcut_prefills_transfer_and_warehouse_rename_keeps_document_snapshot(): void
    {
        $f = $this->fixture();
        $doc = app(SaveWarehouseDocument::class)->handle((string) Str::uuid(), $f['payload'], finalize: true);
        Livewire::test(WarehouseSettingsPage::class, ['editor' => true, 'warehouseId' => $f['source']->id])
            ->set('form.name', 'نام تازه انبار')->call('saveWarehouse')->assertRedirect(route('panel.warehouse-settings'));
        $this->assertSame('مرکزی', $doc->fresh()->warehouse_name);
        $this->assertSame('نام تازه انبار', $f['source']->fresh()->name);
        Livewire::test(WarehouseSettingsPage::class)->set('shortcut.name', 'ارسال به شعبه')
            ->set('shortcut.warehouse_id', (string) $f['source']->id)->set('shortcut.target_warehouse_id', (string) $f['target']->id)
            ->call('saveShortcut')->assertHasNoErrors();
        $shortcut = WarehouseTransferShortcut::sole();
        Livewire::withQueryParams(['shortcut' => $shortcut->id])->test(WarehouseDocumentEditor::class)
            ->assertSet('kind', 'transfer')->assertSet('warehouseId', (string) $f['source']->id)->assertSet('targetWarehouseId', (string) $f['target']->id);
        $this->assertDatabaseCount('stock_movements', 4);
    }

    public function test_warehouse_excel_rows_replace_quantities_and_reject_invalid_batches_atomically(): void
    {
        $f = $this->fixture();
        $product = Product::create(['name' => 'کالا با صفر ابتدایی', 'sku' => '000123', 'unit' => 'عدد']);
        $draft = Livewire::withQueryParams(['kind' => 'receipt'])->test(WarehouseDocumentEditor::class)
            ->set('warehouseId', (string) $f['source']->id)
            ->set('pasteRows', "۰۰۰۱۲۳\t۲")->call('applyPastedRows')->assertHasNoErrors()
            ->assertSet('lines.0.product_id', $product->id)->assertSet('lines.0.quantity', '2');
        $draft->set('pasteRows', "000123\t4")->call('applyPastedRows')->assertSet('lines.0.quantity', '4');
        $draft->set('pasteRows', "000123\t5\n000123\t6")->call('applyPastedRows')->assertHasErrors('pasteRows')->assertSet('lines.0.quantity', '4');
        $draft->set('pasteRows', "000123\t5\nPOOR-SKU\t2")->call('applyPastedRows')->assertHasErrors('pasteRows')->assertSet('lines.0.quantity', '4');
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_persistent_draft_does_not_move_stock_and_finalization_is_atomic_and_retry_safe(): void
    {
        $f = $this->fixture();
        $token = (string) Str::uuid();
        $action = app(SaveWarehouseDocument::class);
        $draft = $action->handle($token, $f['payload']);
        $this->assertSame('draft', $draft->status);
        $this->assertDatabaseCount('stock_movements', 0);
        $final = $action->handle($token, $f['payload'], $draft->id, $draft->version, true);
        $this->assertSame('final', $final->status);
        $this->assertSame(7, StockBalance::where('warehouse_id', $f['source']->id)->where('product_id', $f['a']->id)->value('quantity'));
        $this->assertSame(3, StockBalance::where('warehouse_id', $f['target']->id)->where('product_id', $f['a']->id)->value('quantity'));
        $this->assertSame($final->id, $action->handle($token, $f['payload'], $draft->id, $draft->version, true)->id);
        $this->assertDatabaseCount('stock_movements', 4);
        $this->assertDatabaseCount('stock_documents', 2);
        $this->assertSame('عدد', $final->lines[0]['unit']);
        $this->assertSame('متر', $final->lines[1]['unit']);
        $this->assertSame(1, app(WarehouseDocumentDirectory::class)->query([])->count());
    }

    public function test_insufficient_free_stock_rolls_back_every_line_and_preserves_draft(): void
    {
        $f = $this->fixture();
        $token = (string) Str::uuid();
        $draft = app(SaveWarehouseDocument::class)->handle($token, $f['payload']);
        StockBalance::where('product_id', $f['b']->id)->update(['blocked' => 9]);
        try {
            app(SaveWarehouseDocument::class)->handle($token, $f['payload'], $draft->id, $draft->version, true);
            $this->fail('Must reject a stale free-stock assumption.');
        } catch (ValidationException) {
            $this->assertSame('draft', $draft->fresh()->status);
            $this->assertDatabaseCount('stock_documents', 0);
            $this->assertDatabaseCount('stock_movements', 0);
            $this->assertSame(10, StockBalance::where('product_id', $f['a']->id)->value('quantity'));
        }
    }

    public function test_stale_draft_and_changed_retry_cannot_overwrite_saved_document(): void
    {
        $f = $this->fixture();
        $token = (string) Str::uuid();
        $a = app(SaveWarehouseDocument::class);
        $draft = $a->handle($token, $f['payload']);
        $data = [...$f['payload'], 'reason' => 'اصلاح علت'];
        $saved = $a->handle($token, $data, $draft->id, $draft->version);
        $this->expectException(ValidationException::class);
        $a->handle($token, $f['payload'], $saved->id, $draft->version);
    }

    public function test_purchase_keeps_exact_costs_and_showroom_uses_transfer_ledger(): void
    {
        $f = $this->fixture();
        $f['source']->update(['purpose' => 'central']);
        $supplier = app(SaveSupplier::class)->handle('تأمین‌کننده');
        $data = [...$f['payload'], 'kind' => 'purchase', 'supplier_id' => $supplier->id,
            'lines' => [['product_id' => $f['a']->id, 'quantity' => 2, 'unit_cost_toman' => 100001]]];
        $doc = app(SaveWarehouseDocument::class)->handle((string) Str::uuid(), $data, finalize: true);
        $this->assertSame(200002, StockDocument::where('warehouse_document_id', $doc->id)->value('total_toman'));
        $this->assertSame(12, StockBalance::where('product_id', $f['a']->id)->value('quantity'));
        $showroom = app(SaveWarehouseDocument::class)->handle((string) Str::uuid(), [...$f['payload'], 'kind' => 'showroom'], finalize: true);
        $this->assertSame('showroom', $showroom->kind);
        $this->assertSame('transfer', StockDocument::where('warehouse_document_id', $showroom->id)->first()->kind);
    }

    public function test_server_search_matches_multiple_words_and_persian_sku_before_limit(): void
    {
        $f = $this->fixture();
        $directory = app(WarehouseProductDirectory::class);
        $this->assertSame([$f['a']->id], $directory->query('چراغ مشکی')->pluck('id')->all());
        $this->assertSame([$f['a']->id], $directory->query('۱۰۱۰۰۰۰۰۱۰۱')->pluck('id')->all());
        $legacy = StockDocument::create(['request_token' => (string) Str::uuid(), 'request_hash' => str_repeat('a', 64), 'kind' => 'transfer', 'warehouse_id' => $f['source']->id, 'target_warehouse_id' => $f['target']->id, 'product_id' => $f['a']->id, 'product_name' => 'نام تاریخی', 'sku' => 'OLD', 'quantity' => 1, 'reason' => 'تاریخی', 'user_id' => $f['user']->id]);
        $this->assertSame(1, app(WarehouseDocumentDirectory::class)->query(['search' => 'نام تاریخی'])->count());
        $this->assertSame('نام تاریخی', app(WarehouseDocumentDirectory::class)->find('legacy', $legacy->id)['lines'][0]['name']);
    }

    public function test_read_only_and_disabled_module_block_writes_and_private_prints(): void
    {
        $f = $this->fixture();
        $doc = app(SaveWarehouseDocument::class)->handle((string) Str::uuid(), $f['payload']);
        $this->get(route('panel.inventory.documents.show', ['source' => 'new', 'documentId' => $doc->id]))->assertOk();
        $this->get(route('panel.inventory.documents.print', ['source' => 'new', 'documentId' => $doc->id]))->assertOk()->assertSee('data-print-document', false);
        $reader = User::factory()->create();
        $reader->givePermissionTo(['panel.access', 'inventory.view']);
        $this->actingAs($reader)->get(route('panel.inventory.documents.create'))->assertForbidden();
        Livewire::test(WarehouseDocumentEditor::class)->assertForbidden();
        config(['vira.modules.Inventory.enabled' => false]);
        $this->get(route('panel.inventory'))->assertNotFound();
        $this->get(route('panel.inventory.documents.print', ['source' => 'new', 'documentId' => $doc->id]))->assertNotFound();
    }

    public function test_live_editor_search_quantity_and_saved_draft_reload(): void
    {
        $f = $this->fixture();
        $this->get(route('panel.inventory'))->assertOk();
        $this->get(route('panel.inventory.documents'))->assertOk();
        $this->get(route('panel.inventory.documents.create'))->assertOk();
        $editor = Livewire::test(WarehouseDocumentEditor::class)
            ->set('warehouseId', (string) $f['source']->id)
            ->set('targetWarehouseId', (string) $f['target']->id)
            ->call('openPicker')->set('pickerSearch', 'چراغ مشکی')
            ->assertSee('10100000101')->set('pickQuantities.'.$f['a']->id, '۲')
            ->call('addProduct', $f['a']->id)->assertSet('lines.0.quantity', '2')
            ->set('reason', 'آزمون رابط')->call('review')->assertDispatched('warehouse-review')
            ->call('save', false)->assertHasNoErrors();
        $doc = WarehouseDocument::sole();
        $editor->assertRedirect(route('panel.inventory.documents.show', ['source' => 'new', 'documentId' => $doc->id]));
        Livewire::test(WarehouseDocumentEditor::class, ['documentId' => $doc->id])
            ->assertSet('lines.0.quantity', '2')->assertSet('reason', 'آزمون رابط');
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_archive_print_uses_all_filtered_rows_and_accepts_a_to_only_date(): void
    {
        $f = $this->fixture();
        $a = app(SaveWarehouseDocument::class);
        $a->handle((string) Str::uuid(), $f['payload']);
        $a->handle((string) Str::uuid(), [...$f['payload'], 'reason' => 'سند دیگر', 'kind' => 'showroom']);
        $this->assertSame(2, app(WarehouseDocumentDirectory::class)->query(['to' => now('Asia/Tehran')->format('Y-m-d')])->count());
        $this->get(route('panel.inventory.documents.print-list', ['kind' => 'transfer']))->assertOk()
            ->assertSee('تکمیل شعبه')->assertDontSee('سند دیگر')->assertSee('data-print-document', false);
    }

    public function test_other_operators_cannot_change_another_operators_draft(): void
    {
        $f = $this->fixture();
        $doc = app(SaveWarehouseDocument::class)->handle((string) Str::uuid(), $f['payload']);
        $operator = User::factory()->create();
        $operator->givePermissionTo(['panel.access', 'inventory.view', 'inventory.manage']);
        $this->actingAs($operator)->get(route('panel.inventory.documents.edit', $doc->id))->assertForbidden();
        $this->expectException(HttpException::class);
        app(SaveWarehouseDocument::class)->handle($doc->request_token, $f['payload'], $doc->id, $doc->version, true);
    }
}

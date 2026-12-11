<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Catalog\Actions\WarehouseProductDirectory;
use Modules\Catalog\Models\Product;
use Modules\Inventory\Actions\SaveWarehouseDocument;
use Modules\Inventory\Actions\WarehouseDocumentDirectory;
use Modules\Inventory\Livewire\WarehouseDocumentEditor;
use Modules\Inventory\Models\StockBalance;
use Modules\Inventory\Models\StockDocument;
use Modules\Inventory\Models\Supplier;
use Modules\Inventory\Models\Warehouse;
use Modules\Inventory\Models\WarehouseDocument;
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
        $supplier = Supplier::create(['name' => 'تأمین‌کننده']);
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

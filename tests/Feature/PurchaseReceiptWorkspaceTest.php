<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Catalog\Models\Product;
use Modules\Inventory\Actions\SaveSupplier;
use Modules\Inventory\Actions\SaveWarehouseDocument;
use Modules\Inventory\Livewire\WarehouseDocumentEditor;
use Modules\Inventory\Livewire\WarehouseSettingsPage;
use Modules\Inventory\Models\StockBalance;
use Modules\Inventory\Models\Warehouse;
use Tests\TestCase;

class PurchaseReceiptWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_purchase_posts_once_to_central_and_preserves_receipt_amounts(): void
    {
        $this->seed();
        $owner = User::factory()->create();
        $owner->assignRole('owner');
        $this->actingAs($owner);
        $central = Warehouse::create(['name' => 'انبار مرکزی']);
        $central->forceFill(['purpose' => 'central'])->save();
        $other = Warehouse::create(['name' => 'انبار مرجوعی']);
        $supplier = app(SaveSupplier::class)->handle('تأمین‌کننده آزمون');
        $product = Product::create(['name' => 'کالا', 'sku' => '123456789']);
        $input = ['kind' => 'purchase', 'warehouse_id' => $central->id, 'supplier_id' => $supplier->id,
            'reason' => 'دریافت کالا', 'reference' => 'REF-001',
            'discount_toman' => '100', 'shipping_toman' => '150', 'tax_toman' => '25',
            'lines' => [['product_id' => $product->id, 'quantity' => 3, 'unit_cost_toman' => 1000]]];
        $action = app(SaveWarehouseDocument::class);
        try {
            $action->handle((string) Str::uuid(), [...$input, 'warehouse_id' => $other->id], finalize: true);
            $this->fail('A purchase cannot be received into the returns warehouse.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('warehouseId', $e->errors());
        }
        $this->assertDatabaseCount('stock_movements', 0);
        $token = (string) Str::uuid();
        $draft = $action->handle($token, $input);
        $this->assertDatabaseCount('stock_movements', 0);
        $final = $action->handle($token, $input, $draft->id, $draft->version, true);
        $this->assertSame(3075, $final->total_toman);
        $this->assertSame(3000, $final->subtotal_toman);
        $this->assertSame($final->id, $action->handle($token, $input, $draft->id, $draft->version, true)->id);
        $this->assertDatabaseCount('stock_movements', 1);
        $this->assertSame(3, StockBalance::where('warehouse_id', $central->id)->value('quantity'));
        $this->get(route('panel.inventory.documents.print', ['new', $final->id]))->assertOk()->assertSee('کرایه حمل')->assertSee('3,075');
        $this->get(route('panel.inventory.purchases'))->assertOk()->assertSee('3,075');
        Livewire::withQueryParams(['kind' => 'purchase', 'warehouse' => (string) $other->id])
            ->test(WarehouseDocumentEditor::class)->assertSet('warehouseId', (string) $central->id);
    }

    public function test_purchase_review_rejects_excess_discount_before_moving_stock(): void
    {
        $this->seed();
        $owner = User::factory()->create();
        $owner->assignRole('owner');
        $this->actingAs($owner);
        $central = Warehouse::create(['name' => 'انبار مرکزی']);
        $central->forceFill(['purpose' => 'central'])->save();
        $supplier = app(SaveSupplier::class)->handle('طرف حساب آزمون');
        $product = Product::create(['name' => 'کالا', 'sku' => '12345679']);

        Livewire::withQueryParams(['kind' => 'purchase', 'supplier' => (string) $supplier->id])->test(WarehouseDocumentEditor::class)
            ->set('reason', 'رسید آزمون')->call('addProduct', $product->id)
            ->set('lines.0.unit_cost_toman', '۱۰۰')->set('discountToman', '۱۰۱')
            ->call('review')->assertHasErrors(['discountToman']);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_central_warehouse_configuration_requires_management_and_an_eligible_warehouse(): void
    {
        $this->seed();
        $owner = User::factory()->create();
        $owner->assignRole('owner');
        $returns = Warehouse::create(['name' => 'انبار مرجوعی', 'purpose' => 'returns']);
        $central = Warehouse::create(['name' => 'انبار دریافت']);
        Livewire::actingAs($owner)->test(WarehouseSettingsPage::class)
            ->set('centralWarehouseId', (string) $returns->id)->call('setCentralWarehouse')->assertHasErrors(['centralWarehouseId'])
            ->set('centralWarehouseId', (string) $central->id)->call('setCentralWarehouse')->assertHasNoErrors();
        $this->assertSame($central->id, Warehouse::central()->value('id'));

        $viewer = User::factory()->create();
        $viewer->givePermissionTo(['panel.access', 'inventory.view']);
        Livewire::actingAs($viewer)->test(WarehouseSettingsPage::class)->assertForbidden();
        config(['vira.modules.Inventory.enabled' => false]);
        $this->actingAs($owner)->get(route('panel.inventory.documents.create', ['kind' => 'purchase']))->assertNotFound();
    }
}

<?php

namespace Modules\Inventory\Actions;

use Illuminate\Support\Collection;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Inventory\Models\WarehouseDocument;

/** Read the posted header once. Child stock documents are not additional receipts. */
final class PurchaseReceipts
{
    public function get(?array $ids = null, bool $lock = false, array $exclude = []): Collection
    {
        WorkspaceAccess::check('Inventory', 'inventory.view');

        return WarehouseDocument::query()->where('status', 'final')->where('kind', 'purchase')
            ->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))
            ->when($exclude, fn ($q) => $q->whereNotIn('id', $exclude))
            ->orderBy('id')->when($lock, fn ($q) => $q->lockForUpdate())->get()
            ->map(fn ($doc) => [
                'id' => $doc->id, 'vendor' => $doc->supplier_id, 'name' => $doc->supplier_name, 'warehouse' => $doc->warehouse_name, 'number' => $doc->number,
                'warehouse_id' => $doc->warehouse_id, 'reference' => $doc->reference, 'date' => $doc->posted_at->timezone('Asia/Tehran')->toDateString(),
                'discount' => $doc->discount_toman, 'freight' => $doc->shipping_toman, 'tax' => $doc->tax_toman,
                'lines' => array_map(fn ($l) => ['sku' => (string) $l['sku'], 'name' => trim($l['name'].' '.($l['variant'] ?? '')),
                    'qty' => $l['quantity'], 'price' => $l['unit_cost_toman'], 'unit' => $l['unit'] ?? null, 'product' => $l['product_id']], $doc->lines),
            ])->keyBy('id');
    }
}

<?php

namespace Modules\Inventory\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Modules\Accounting\Actions\FiscalClosing;
use Modules\Catalog\Actions\WarehouseProductDirectory;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Inventory\Models\Warehouse;
use Modules\Sales\Actions\ValuationSales;

/** Read the physical ledger once, in posting sequence, with its source identities intact. */
final class ValuationSources
{
    /**
     * Internal close guard. Only the book supplies sale IDs and previously costed movement IDs.
     * The closing operator needs a blocking signal, never access to individual sales or stock lines.
     */
    public function hasUnpricedIssues(array $saleIds, string $start, string $end, array $pricedMovements = [], bool $lock = false): bool
    {
        WorkspaceAccess::check('Inventory', 'accounting.view');
        WorkspaceAccess::check('Sales', 'accounting.view');
        FiscalClosing::authorize();
        if ($lock) {
            $this->warehouses(true);
        }
        if (! $saleIds) {
            return false;
        }

        $references = DB::table('stock_movements')->where('delta', '<', 0)
            ->where('created_at', '>=', CarbonImmutable::parse($start, 'Asia/Tehran')->startOfDay()->utc())
            ->where('created_at', '<', CarbonImmutable::parse($end, 'Asia/Tehran')->startOfDay()->addDay()->utc())
            ->whereIntegerNotInRaw('id', $pricedMovements)
            ->where(fn ($q) => $q->where('reference', 'like', 'sale:%')->orWhere('reference', 'like', 'warehouse-document:%'))
            ->distinct()->pluck('reference');
        $linked = array_fill_keys($saleIds, true);
        $dispatches = [];
        foreach ($references as $reference) {
            [$kind, $id] = explode(':', $reference, 2);
            if ($kind === 'sale' && isset($linked[$id])) {
                return true;
            }
            if ($kind === 'warehouse-document') {
                $dispatches[] = (int) $id;
            }
        }

        return $dispatches && app(ValuationSales::class)->hasDispatch($saleIds, $dispatches);
    }

    private function warehouses(bool $lock): array
    {
        abort_if($lock && DB::transactionLevel() === 0, 422);

        // StockLedger locks the warehouse before appending any quantity change.
        return Warehouse::query()->orderBy('id')->when($lock, fn ($q) => $q->lockForUpdate())->pluck('name', 'id')->all();
    }

    /** $through is the inclusive local Gregorian day. No opening balance is inferred from today's stock. */
    public function get(string $through, bool $lock = false): array
    {
        WorkspaceAccess::check('Inventory', 'inventory.view');
        WorkspaceAccess::check('Sales', 'sales.view');
        Validator::make(compact('through'), ['through' => 'required|date_format:Y-m-d'], [], ['through' => 'تاریخ پایان'])->validate();
        $until = CarbonImmutable::parse($through, 'Asia/Tehran')->startOfDay()->addDay()->utc();
        $warehouses = $this->warehouses($lock);
        // A posting transaction may have made earlier reads before waiting for a warehouse lock.
        // Read the latest committed movements under that lock, not a stale repeatable-read snapshot.
        $stock = DB::table('stock_movements')->where('created_at', '<', $until)->where('delta', '!=', 0)
            ->when($lock, fn ($q) => $q->sharedLock())
            ->orderBy('id')->get(['id', 'warehouse_id', 'product_id', 'created_at', 'reference', 'delta']);

        $issued = $children = [];
        foreach ($stock as $entry) {
            if (str_starts_with((string) $entry->reference, 'warehouse-document:') && $entry->delta < 0) {
                $issued[(int) explode(':', $entry->reference)[1]] = true;
            }
            if (str_starts_with((string) $entry->reference, 'stock-document:')) {
                $children[(int) explode(':', $entry->reference)[1]] = true;
            }
        }
        $documents = DB::table('stock_documents')->whereIntegerInRaw('id', array_keys($children))
            ->get(['id', 'warehouse_document_id', 'kind', 'warehouse_id', 'target_warehouse_id', 'product_id', 'quantity', 'unit_cost_toman', 'sku', 'product_name'])->keyBy('id');
        $sales = app(ValuationSales::class)->get($until, $issued);
        $waiting = $sales['waiting'];
        $ids = array_unique([...$stock->pluck('product_id')->all(), ...array_column($waiting, 'item')]);
        $products = [];
        foreach (array_chunk($ids, 500) as $batch) {
            foreach (app(WarehouseProductDirectory::class)->records($batch) as $p) {
                $variant = collect($p->options ?: [$p->color, $p->size])->flatten()
                    ->filter(fn ($v) => is_scalar($v) && (string) $v !== '')->implode(' · ');
                $products[$p->id] = [
                    'name' => $p->group?->name ?? $p->name, 'sku' => (string) $p->sku, 'variant' => $variant,
                    'category' => $p->category ?: 'بدون دسته‌بندی', 'brand' => $p->brand ?: 'بدون برند', 'unit' => $p->unit,
                ];
            }
        }

        $movements = [];
        foreach ($stock as $entry) {
            [$type, $id] = array_pad(explode(':', (string) $entry->reference, 2), 2, null);
            $id = (int) $id;
            $delta = (int) $entry->delta;
            $item = (int) $entry->product_id;
            $wh = (int) $entry->warehouse_id;
            $qty = abs($delta);
            $day = CarbonImmutable::parse($entry->created_at, 'UTC')->setTimezone('Asia/Tehran')->toDateString();
            $source = $sales['rows'][$entry->reference][$item] ?? null;
            if ($source) {
                if ($source['qty'] !== $qty || $source['wh'] !== $wh || ($source['kind'] === 'sale') !== ($delta < 0)) {
                    $this->mismatch();
                }
                $source['ref'] = match ($type) {
                    'warehouse-document' => WarehouseDocumentDirectory::number('new', $id),
                    'sale-return' => WarehouseDocumentDirectory::number('sale-return', $id),
                    default => $source['invoice'],
                };
                unset($sales['rows'][$entry->reference][$item]);
            } elseif ($type === 'purchase-return') {
                if ($id < 1 || $delta >= 0) {
                    $this->mismatch();
                }
                $source = ['kind' => 'purchase_return', 'purchaseReturn' => $id];
            } elseif ($type === 'stock-document') {
                $doc = $documents->get($id);
                if (! $doc || $doc->product_id !== $item || $doc->quantity !== $qty) {
                    $this->mismatch();
                }
                $purchase = $doc->kind === 'purchase';
                if (($purchase && $delta < 0) || ($purchase || $delta < 0 ? $doc->warehouse_id : $doc->target_warehouse_id) !== $wh) {
                    $this->mismatch();
                }
                $source = [
                    'kind' => $purchase ? 'buy' : 'transfer',
                    'ref' => $doc->warehouse_document_id ? WarehouseDocumentDirectory::number('new', $doc->warehouse_document_id) : WarehouseDocumentDirectory::number('legacy', $id),
                    'receipt' => $purchase ? $doc->warehouse_document_id : null,
                    'transfer' => $purchase ? null : $doc->id, 'price' => $purchase ? $doc->unit_cost_toman : null,
                    'name' => $doc->product_name, 'sku' => $doc->sku,
                ];
            } elseif ($type === 'warehouse-document') {
                $source = ['kind' => $delta < 0 ? 'issue' : 'receipt', 'ref' => WarehouseDocumentDirectory::number('new', $id)];
            } elseif ($type === 'sale' || $type === 'sale-return') {
                $this->mismatch();
            } else {
                $source = [
                    'kind' => 'adjustment',
                    'ref' => $type === 'product-operation' ? WarehouseDocumentDirectory::number('stock-count', $id) : 'M-'.$entry->id,
                ];
            }
            $movements[] = ['id' => $entry->id] + compact('day', 'item', 'wh', 'qty', 'delta') + $source + [
                'receipt' => null, 'transfer' => null, 'price' => null, 'sale' => null, 'line' => null, 'invoice' => null,
                'revenue' => null, 'customer' => null, 'customer_id' => null, 'seller' => null, 'seller_id' => null,
                'channel' => null, 'return' => null,
            ];
        }

        return compact('movements', 'warehouses', 'products', 'waiting');
    }

    private function mismatch(): never
    {
        throw ValidationException::withMessages(['valuation' => 'گردش انبار با سند مرجع هم‌خوانی ندارد. ابتدا تعداد، کالا و انبار را بررسی کنید.']);
    }
}

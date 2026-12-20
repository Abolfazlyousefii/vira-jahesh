<?php

namespace Modules\Inventory\Actions;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Actions\ProductDirectory;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Inventory\Models\StockBalance;
use Modules\Inventory\Models\StockDocument;
use Modules\Inventory\Models\StockMovement;
use Modules\Inventory\Models\StocktakeSession;
use Modules\Inventory\Models\Warehouse;
use Modules\Inventory\Models\WarehouseDocument;
use Modules\Inventory\Support\StocktakeAccess;
use Modules\Inventory\Support\StocktakeFreeze;
use Modules\Sales\Models\Sale;
use Modules\Sales\Models\SaleReturn;

final class StockLedger
{
    public function warehouses()
    {
        return Warehouse::orderBy('name')->get();
    }

    public function quantities(int $warehouseId, array $productIds): array
    {
        return StockBalance::where('warehouse_id', $warehouseId)->whereIn('product_id', $productIds)->select('product_id')->withFree()
            ->get()->mapWithKeys(fn (StockBalance $balance) => [$balance->product_id => (int) $balance->free_quantity])->all();
    }

    public function availableProductIds(int $warehouseId): Builder
    {
        WorkspaceAccess::check('Sales', 'sales.manage');

        return StockBalance::where('warehouse_id', $warehouseId)->whereFreeAtLeast(1)->select('product_id')->toBase();
    }

    public function adjust(int $warehouseId, int $productId, int $delta, string $reason): void
    {
        WorkspaceAccess::check('Inventory', 'inventory.manage');
        Validator::make(compact('delta', 'reason'), ['delta' => 'required|integer|not_in:0|between:-1000000,1000000', 'reason' => 'required|string|max:255'])->validate();
        $this->move($warehouseId, $productId, $delta, $reason, null, 'quantity');
    }

    public function sell(Sale $sale, int $productId, int $quantity): void
    {
        WorkspaceAccess::check($sale->channel === 'pos' ? 'Pos' : 'Sales', $sale->channel === 'pos' ? 'pos.manage' : 'sales.manage');
        abort_unless(DB::transactionLevel() > 0 && $quantity > 0, 422);
        $this->move($sale->warehouse_id, $productId, -$quantity, 'فروش شمارهٔ '.$sale->id, 'sale:'.$sale->id, 'items');
    }

    public function postDocument(StockDocument $document): void
    {
        WorkspaceAccess::check('Inventory', 'inventory.manage');
        abort_unless(DB::transactionLevel() > 0 && $document->exists && $document->quantity > 0, 422);
        $reference = 'stock-document:'.$document->id;
        if ($document->kind === 'transfer') {
            $this->move($document->warehouse_id, $document->product_id, -$document->quantity, 'انتقال خروج #'.$document->id, $reference, 'quantity');
            $this->move($document->target_warehouse_id, $document->product_id, $document->quantity, 'انتقال ورود #'.$document->id, $reference, 'quantity');
        } else {
            abort_unless($document->kind === 'purchase', 422);
            $this->move($document->warehouse_id, $document->product_id, $document->quantity, 'رسید خرید #'.$document->id, $reference, 'quantity');
        }
    }

    public function restockReturn(SaleReturn $return): void
    {
        WorkspaceAccess::check('Sales', 'sales.manage');
        abort_unless(DB::transactionLevel() > 0 && $return->exists && $return->quantity > 0, 422);
        $line = $return->item;
        $this->move($line->sale->warehouse_id, $line->product_id, $return->quantity, 'مرجوعی #'.$return->id.' فاکتور #'.$line->sale_id, 'sale-return:'.$return->id, 'returnQuantity');
    }

    /** The caller owns the linked return and journal in the same transaction. */
    public function postPurchaseReturn(int $returnId, int $warehouseId, array $quantities): void
    {
        WorkspaceAccess::check('Inventory', 'inventory.manage');
        abort_unless(DB::transactionLevel() > 0 && $returnId > 0 && $quantities, 422);
        $reference = 'purchase-return:'.$returnId;
        Warehouse::lockForUpdate()->findOrFail($warehouseId);
        abort_if(StockMovement::where('reference', $reference)->exists(), 409);
        ksort($quantities);
        foreach ($quantities as $product => $qty) {
            abort_unless(is_int($qty) && $qty > 0, 422);
            $this->move($warehouseId, $product, -$qty, 'برگشت از خرید #'.$returnId, $reference, 'lines');
        }
    }

    public function postIndependentDocument(WarehouseDocument $document, int $productId, int $quantity): void
    {
        WorkspaceAccess::check('Inventory', 'inventory.manage');
        abort_unless(DB::transactionLevel() > 0 && $document->exists && $quantity > 0 && in_array($document->kind, ['receipt', 'issue'], true), 422);
        $this->move($document->warehouse_id, $productId, $document->kind === 'receipt' ? $quantity : -$quantity, $document->reason, 'warehouse-document:'.$document->id, 'lines');
    }

    /** The caller consumes this line's locked allocation immediately before posting, in the same transaction. */
    public function postReservedDispatch(WarehouseDocument $document, string $source, int $productId, int $quantity): void
    {
        WorkspaceAccess::check('Sales', 'fulfillment-shipping.manage');
        abort_unless(DB::transactionLevel() > 0 && $document->exists && $document->kind === 'issue' && $quantity > 0, 422);
        $consumed = DB::table('inventory_reservations')->where('source', $source)->where('warehouse_id', $document->warehouse_id)
            ->where('product_id', $productId)->where('quantity', $quantity)->whereNull('closed_at')->whereNull('expires_at')
            ->update(['closed_at' => now(), 'outcome' => 'consumed']);
        if ($consumed !== 1) {
            throw ValidationException::withMessages(['fulfillment' => 'رزرو قطعی قلم با حوالهٔ ارسال مطابقت ندارد.']);
        }
        $this->move($document->warehouse_id, $productId, -$quantity, $document->reason, 'warehouse-document:'.$document->id, 'fulfillment');
    }

    public function postCount(int $warehouseId, int $productId, int $delta, string $reason, string $reference): void
    {
        WorkspaceAccess::check('Inventory', 'inventory.manage');
        abort_unless(DB::transactionLevel() > 0, 422);
        $this->move($warehouseId, $productId, $delta, $reason, $reference, 'lines');
    }

    public function postStocktake(StocktakeSession $session, int $productId, int $delta, string $reason, int $operationId): void
    {
        StocktakeAccess::check('review', true);
        abort_unless(DB::transactionLevel() > 0 && $session->status === 'review' && StocktakeAccess::mayReview($session) && $delta !== 0, 422);
        $this->move($session->warehouse_id, $productId, $delta, $reason, 'product-operation:'.$operationId, 'stocktake', $session->id);
    }

    public function postBlock(int $warehouseId, int $productId, int $quantity, bool $release, string $reason, string $reference): void
    {
        WorkspaceAccess::check('Inventory', 'inventory.manage');
        abort_unless(DB::transactionLevel() > 0, 422);
        if ($quantity < 1) {
            throw ValidationException::withMessages(['lines' => 'مقدار مسدودی باید مثبت باشد.']);
        }
        app(StocktakeFreeze::class)->check($warehouseId, $productId, 'lines');
        $delta = $release ? -$quantity : $quantity;
        $changed = StockBalance::where('warehouse_id', $warehouseId)->where('product_id', $productId)
            ->when($release, fn ($q) => $q->where('blocked', '>=', $quantity),
                fn ($q) => $q->whereRaw('quantity - blocked >= ?', [$quantity + app(ReserveStock::class)->held($warehouseId, $productId)]))
            ->update(['blocked' => DB::raw('blocked + '.(int) $delta), 'version' => DB::raw('version + 1')]);
        if ($changed !== 1) {
            throw ValidationException::withMessages(['lines' => 'مقدار مسدود یا موجودی آزاد کافی نیست.']);
        }
        StockMovement::create(['warehouse_id' => $warehouseId, 'product_id' => $productId, 'delta' => 0, 'blocked_delta' => $delta, 'reason' => $reason, 'reference' => $reference, 'user_id' => auth()->id()]);
    }

    private function move(int $warehouseId, int $productId, int $delta, string $reason, ?string $reference, string $errorKey, ?int $postingSession = null): void
    {
        DB::transaction(function () use ($warehouseId, $productId, $delta, $reason, $reference, $errorKey, $postingSession): void {
            Warehouse::lockForUpdate()->findOrFail($warehouseId);
            app(StocktakeFreeze::class)->check($warehouseId, $productId, $errorKey, $postingSession);
            abort_unless(app(ProductDirectory::class)->exists($productId), 404);
            $balance = StockBalance::firstOrCreate(['warehouse_id' => $warehouseId, 'product_id' => $productId], ['quantity' => 0]);
            // The predicate and decrement run as one SQL statement, including under concurrent sales.
            $updated = StockBalance::whereKey($balance->id)
                ->when($delta < 0, fn ($q) => $q->whereRaw('quantity - blocked >= ?', [-$delta + app(ReserveStock::class)->held($warehouseId, $productId)]))
                ->when($delta > 0, fn ($q) => $q->where('quantity', '<=', 1000000000 - $delta))
                ->update(['quantity' => DB::raw('quantity + '.(int) $delta), 'version' => DB::raw('version + 1')]);
            if ($updated !== 1) {
                throw ValidationException::withMessages([$errorKey => $delta < 0 ? 'موجودی این کالا در انبار انتخاب‌شده کافی نیست.' : 'موجودی از سقف مجاز بیشتر می‌شود.']);
            }
            StockMovement::create(['warehouse_id' => $warehouseId, 'product_id' => $productId, 'delta' => $delta, 'reason' => $reason, 'reference' => $reference, 'user_id' => auth()->id()]);
        }, 3);
    }
}

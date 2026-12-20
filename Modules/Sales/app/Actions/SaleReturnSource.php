<?php

namespace Modules\Sales\Actions;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Accounting\Support\ReturnAccess;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Inventory\Actions\StockLedger;
use Modules\Sales\Models\Sale;
use Modules\Sales\Models\SaleItem;
use Modules\Sales\Models\SaleReturn;

/** The visible invoice and its immutable lines are always resolved in Sales. */
final class SaleReturnSource
{
    public function invoices(array $ids, int $baseline, bool $includeDebt): Collection
    {
        WorkspaceAccess::check('Sales', 'sales.view');

        return Sale::visible()->whereIntegerInRaw('sales.id', $ids)
            ->where(function ($q) use ($baseline, $includeDebt) {
                $q->whereHas('returns', fn ($r) => $r->where('sale_returns.id', '>', $baseline));
                if ($includeDebt) {
                    $q->orWhere(fn ($q) => $q->where('sales.payment_method', 'terms')
                        ->whereHas('fulfillmentOrder', fn ($order) => $order->where('status', 'shipped'))
                        ->whereHas('items', fn ($line) => $line->whereColumn('returned_quantity', '<', 'quantity')));
                }
            })
            ->with(['items.returns' => fn ($q) => $q->where('sale_returns.id', '>', $baseline), 'fulfillmentOrder:id,sale_id,status,dispatch_document_id', 'proforma:id,sale_id'])
            ->get(['sales.id', 'sales.customer_name', 'sales.payment_method'])->keyBy('id');
    }

    public function resolve(?int $returnId, ?int $itemId, bool $lock): array
    {
        WorkspaceAccess::check('Sales', 'sales.view');
        $event = $returnId ? SaleReturn::findOrFail($returnId) : null;
        $item = SaleItem::findOrFail($event?->sale_item_id ?? $itemId);
        $sale = Sale::visible()->when($lock, fn ($q) => $q->lockForUpdate())->findOrFail($item->sale_id);
        if ($lock) {
            $item = $sale->items()->lockForUpdate()->findOrFail($item->id);
            if ($event) {
                $event = $item->returns()->lockForUpdate()->findOrFail($returnId);
            }
        }

        return [$sale, $item, $event];
    }

    public static function shipped(Sale $sale): bool
    {
        return $sale->fulfillmentOrder?->status === 'shipped'
            && (! $sale->proforma || $sale->fulfillmentOrder->dispatch_document_id);
    }

    /** Internal completion step of the ledger transaction, never a stand-alone return route. */
    public function recordDebt(int $itemId, int $quantity, string $reason, int $journal): int
    {
        ReturnAccess::check('sale', true);
        WorkspaceAccess::check('Sales', 'sales.manage');
        abort_unless(DB::transactionLevel() > 0 && $quantity > 0, 422);
        [$sale,$item] = $this->resolve(null, $itemId, true);
        abort_unless($sale->payment_method === 'terms' && self::shipped($sale), 422);
        if (SaleItem::whereKey($itemId)->whereRaw('returned_quantity <= quantity - ?', [$quantity])->increment('returned_quantity', $quantity) !== 1) {
            throw ValidationException::withMessages(['quantity' => 'تعداد قابل مرجوع تغییر کرده است.']);
        }
        $event = SaleReturn::create(['request_token' => (string) Str::uuid(), 'request_hash' => hash('sha256', json_encode([$journal, $itemId, $quantity, $reason, 'debt'], JSON_THROW_ON_ERROR)),
            'sale_item_id' => $itemId, 'user_id' => auth()->id(), 'quantity' => $quantity, 'refund_toman' => $quantity * $item->unit_price_toman, 'reason' => $reason, 'refund_method' => 'debt']);
        app(StockLedger::class)->restockReturn($event);

        return $event->id;
    }
}

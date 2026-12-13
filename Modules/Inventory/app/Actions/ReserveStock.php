<?php

namespace Modules\Inventory\Actions;

use DateTimeInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Inventory\Models\StockBalance;
use Modules\Inventory\Models\Warehouse;
use Modules\Inventory\Models\WarehouseDocument;
use Modules\Inventory\Support\StocktakeFreeze;

final class ReserveStock
{
    private function active(int $warehouse): Builder
    {
        return DB::table('inventory_reservations')->where('warehouse_id', $warehouse)->whereNull('closed_at')
            ->where(fn (Builder $query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    /** Stock writers serialize on the same warehouse lock before calling this. */
    public function held(int $warehouse, int $product): int
    {
        return (int) $this->active($warehouse)->where('product_id', $product)->lockForUpdate()->get(['quantity'])->sum('quantity');
    }

    public function overlapsStocktake(int $warehouse, ?Builder $productIds): bool
    {
        return $this->active($warehouse)->when($productIds !== null, fn (Builder $query) => $query->whereIn('product_id', $productIds))
            ->lockForUpdate()->first(['id']) !== null;
    }

    /** @param list<array{product_id:int,quantity:int,sku:string,name:string}> $lines */
    public function place(string $source, int $warehouse, array $lines, DateTimeInterface $expires): void
    {
        WorkspaceAccess::check('Sales', 'sales.manage');
        abort_unless(DB::transactionLevel() > 0 && $lines !== [], 422);
        Warehouse::lockForUpdate()->findOrFail($warehouse);
        $rows = [];
        foreach ($lines as $line) {
            $id = $line['product_id'];
            app(StocktakeFreeze::class)->check($warehouse, $id, 'items');
            $balance = StockBalance::where('warehouse_id', $warehouse)->where('product_id', $id)->lockForUpdate()->first();
            $free = $balance ? $balance->quantity - $balance->blocked - $this->held($warehouse, $id) : 0;
            if ($free < $line['quantity']) {
                throw ValidationException::withMessages(['items' => "موجودی آزاد «{$line['name']}» ({$line['sku']}) در انبار انتخاب‌شده کافی نیست."]);
            }
            $rows[] = ['source' => $source, 'warehouse_id' => $warehouse, 'product_id' => $id,
                'quantity' => $line['quantity'], 'expires_at' => $expires];
        }
        DB::table('inventory_reservations')->insert($rows);
    }

    public function commit(string $source, int $warehouse, int $expectedLines): void
    {
        WorkspaceAccess::check('Sales', 'fulfillment-finance.manage');
        abort_unless(DB::transactionLevel() > 0, 422);
        Warehouse::lockForUpdate()->findOrFail($warehouse);
        $confirmed = $this->active($warehouse)->where('source', $source)->whereNotNull('expires_at')->update(['expires_at' => null]);
        if ($confirmed !== $expectedLines) {
            throw ValidationException::withMessages(['proforma' => 'رزرو همهٔ اقلام فعال نیست. پیش‌فاکتور باید دوباره برای مالی ارسال شود.']);
        }
    }

    /** Release preserves the rows for audit. The Sales transaction owns the decision. */
    public function release(string $source, int $warehouse, string $outcome): void
    {
        abort_unless(DB::transactionLevel() > 0 && in_array($outcome, ['returned', 'rejected', 'canceled', 'expired'], true), 422);
        Warehouse::lockForUpdate()->findOrFail($warehouse);
        DB::table('inventory_reservations')->where('source', $source)->where('warehouse_id', $warehouse)
            ->whereNull('closed_at')->whereNotNull('expires_at')->update(['closed_at' => now(), 'outcome' => $outcome]);
    }

    public function dispatch(string $source, int $warehouseId, string $invoiceNumber, array $lines): WarehouseDocument
    {
        WorkspaceAccess::check('Sales', 'fulfillment-shipping.manage');
        abort_unless(DB::transactionLevel() > 0 && $lines !== [], 422);
        $warehouse = Warehouse::lockForUpdate()->findOrFail($warehouseId);
        $stockFields = array_flip(['product_id', 'quantity', 'name', 'sku', 'barcode', 'unit', 'variant']);
        $document = WarehouseDocument::create([
            'request_token' => $source, 'request_hash' => hash('sha256', $source), 'user_id' => auth()->id(),
            'kind' => 'issue', 'status' => 'final', 'warehouse_id' => $warehouse->id, 'warehouse_name' => $warehouse->name,
            'reference' => $invoiceNumber, 'reason' => 'ارسال فاکتور '.$invoiceNumber,
            'lines' => array_map(fn (array $line) => array_intersect_key($line, $stockFields), $lines),
            'posted_at' => now(), 'posted_by' => auth()->id(),
        ]);
        foreach ($lines as $line) {
            app(StockLedger::class)->postReservedDispatch($document, $source, $line['product_id'], $line['quantity']);
        }

        return $document;
    }
}

<?php

namespace Modules\Inventory\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Catalog\Models\Product;

class StockBalance extends Model
{
    private const FREE = 'stock_balances.quantity - stock_balances.blocked - COALESCE((
        SELECT SUM(reservation.quantity) FROM inventory_reservations AS reservation
        WHERE reservation.product_id = stock_balances.product_id
        AND reservation.warehouse_id = stock_balances.warehouse_id
        AND reservation.closed_at IS NULL
        AND (reservation.expires_at IS NULL OR reservation.expires_at > ?)
    ), 0)';

    public $timestamps = false;

    protected $fillable = ['warehouse_id', 'product_id', 'quantity'];

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'blocked' => 'integer', 'version' => 'integer'];
    }

    public function scopeWithFree(Builder $query): Builder
    {
        return $query->selectRaw(self::FREE.' as free_quantity', [now()]);
    }

    public function scopeWhereFreeAtLeast(Builder $query, int $quantity): Builder
    {
        return $query->whereRaw(self::FREE.' >= ?', [now(), $quantity]);
    }

    public function scopeSumFree(Builder $query): Builder
    {
        return $query->selectRaw('COALESCE(SUM('.self::FREE.'), 0)', [now()]);
    }

    public function scopeSumReserved(Builder $query): Builder
    {
        return $query->selectRaw('COALESCE(SUM(stock_balances.quantity - stock_balances.blocked - ('.self::FREE.')), 0)', [now()]);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }
}

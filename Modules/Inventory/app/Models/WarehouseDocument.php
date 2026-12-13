<?php

namespace Modules\Inventory\Models;

use Illuminate\Database\Eloquent\Model;

class WarehouseDocument extends Model
{
    public const TRANSFERS = ['transfer', 'showroom'];

    public const STOCK_OUT = ['transfer', 'showroom', 'issue'];

    public const TYPES = ['receipt' => 'رسید ورود', 'issue' => 'حواله خروج', 'transfer' => 'انتقال بین‌انباری', 'showroom' => 'حواله شوروم', 'purchase' => 'رسید خرید'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'lines' => 'array', 'version' => 'integer', 'posted_at' => 'datetime',
            'discount_toman' => 'integer', 'shipping_toman' => 'integer', 'tax_toman' => 'integer',
            'subtotal_toman' => 'integer', 'total_toman' => 'integer',
        ];
    }

    public function getNumberAttribute(): string
    {
        return 'WH-'.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT);
    }
}

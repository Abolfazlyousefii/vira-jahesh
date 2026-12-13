<?php

namespace Modules\Sales\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FulfillmentLine extends Model
{
    public $timestamps = false;

    protected $fillable = ['sale_item_id', 'barcode', 'unit', 'variant', 'picked'];

    protected function casts(): array
    {
        return ['picked' => 'integer'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(SaleItem::class, 'sale_item_id');
    }
}

<?php

namespace Modules\Sales\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FulfillmentOrder extends Model
{
    protected $fillable = ['sale_id', 'status', 'version', 'history', 'finance_review', 'finance_reference',
        'packages', 'packing_note', 'shipping_method', 'tracking', 'dispatch_document_id'];

    protected function casts(): array
    {
        return ['version' => 'integer', 'history' => 'array', 'packages' => 'integer'];
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(FulfillmentLine::class)->orderBy('id');
    }
}

<?php

namespace Modules\Inventory\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Catalog\Models\Product;

class StocktakeLine extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['expected' => 'integer', 'blocked' => 'integer', 'balance_version' => 'integer', 'first_count' => 'integer',
            'second_count' => 'integer', 'resolved_count' => 'integer', 'version' => 'integer'];
    }

    public function scopeDisputed(Builder $query): Builder
    {
        return $query->whereColumn('first_count', '<>', 'expected');
    }

    public function scopeReadyForBulkReview(Builder $query): Builder
    {
        return $query->disputed()->whereNull('resolved_count')->whereColumn('first_count', 'second_count')
            ->whereColumn('second_count', '>=', 'blocked');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}

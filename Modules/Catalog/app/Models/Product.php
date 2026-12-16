<?php

namespace Modules\Catalog\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Modules\Catalog\Support\ProductImageUrl;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class Product extends Model implements HasMedia
{
    use InteractsWithMedia, LogsActivity;

    public function scopeSellable($query)
    {
        return $query->where('products.is_active', true)->where('products.sale_enabled', true)->where('products.lifecycle', 'active')
            ->where(fn ($q) => $q->whereNull('products.group_id')->orWhereHas('group', fn ($g) => $g->where('sale_enabled', true)->where('lifecycle', 'active')));
    }

    protected $fillable = ['specs', 'aliases', 'name', 'sku', 'barcode', 'category', 'price_toman', 'description', 'is_active', 'is_published', 'group_id', 'color', 'size', 'unit', 'brand', 'options', 'mpn', 'gtin', 'minimum_stock', 'lifecycle', 'sale_enabled', 'version'];

    protected function casts(): array
    {
        return ['specs' => 'array', 'sale_enabled' => 'boolean', 'version' => 'integer', 'minimum_stock' => 'integer', 'price_toman' => 'integer', 'is_active' => 'boolean', 'is_published' => 'boolean', 'options' => 'array'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['name', 'sku', 'price_toman', 'is_active', 'is_published'])->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    public function legacyCodeAlias(): HasOne
    {
        return $this->hasOne(CatalogCodeAlias::class);
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(ProductGroup::class, 'group_id');
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('product-image')->useDisk('public')->singleFile()->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp', 'image/gif']);
    }

    public function imageUrl(): string
    {
        $url = app(ProductImageUrl::class)->for($this);

        return $url !== '' ? $url : ($this->group?->imageUrl() ?? '');
    }
}

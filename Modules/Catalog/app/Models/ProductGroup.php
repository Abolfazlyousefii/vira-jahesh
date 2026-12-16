<?php

namespace Modules\Catalog\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Catalog\Support\ProductImageUrl;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class ProductGroup extends Model implements HasMedia
{
    use InteractsWithMedia;

    protected $fillable = ['specs', 'name', 'category', 'description', 'sku', 'unit', 'brand', 'attributes', 'mpn', 'lifecycle', 'sale_enabled', 'version'];

    protected function casts(): array
    {
        return ['specs' => 'array', 'sale_enabled' => 'boolean', 'version' => 'integer', 'attributes' => 'array'];
    }

    public function variants(): HasMany
    {
        return $this->hasMany(Product::class, 'group_id')->orderBy('id');
    }

    public function imageUrl(): string
    {
        return app(ProductImageUrl::class)->for($this);
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('product-image')->useDisk('public')->singleFile()->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp', 'image/gif']);
    }
}

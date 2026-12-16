<?php

namespace Modules\Catalog\Actions;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Models\Product;
use Modules\Catalog\Models\ProductGroup;
use Modules\Catalog\Support\CatalogFeatures;
use Modules\Core\Support\WorkspaceAccess;

final class ProductDirectory
{
    public function stockReportProducts()
    {
        return Product::query()->where('products.is_active', true);
    }

    public function search(string $search = ''): Builder
    {
        $search = mb_substr(WorkspaceAccess::digits($search), 0, 160);

        return Product::query()->with(['media', 'group.media'])->sellable()->whereNotNull('price_toman')
            ->when($search !== '', fn ($q) => $q->where(function ($q) use ($search): void {
                $q->where('name', 'like', '%'.$search.'%')->orWhere('category', 'like', '%'.$search.'%')
                    ->orWhere('sku', 'like', '%'.$search.'%')->orWhere('barcode', $search)->when(CatalogFeatures::enabled('compatibility'), fn ($q) => $q->orWhere('aliases', 'like', '%'.$search.'%'))
                    ->orWhereHas('legacyCodeAlias', fn ($aliases) => $aliases->where('old_sku', 'like', '%'.$search.'%'));
            }))->orderBy('name');
    }

    public function forSale(int $id): Product
    {
        $groupId = Product::whereKey($id)->value('group_id');
        if ($groupId) {
            ProductGroup::whereKey($groupId)->lockForUpdate()->firstOrFail();
        }
        $product = Product::sellable()->whereNotNull('price_toman')->lockForUpdate()->find($id);
        if (! $product) {
            throw ValidationException::withMessages(['items' => 'یکی از کالاهای فاکتور دیگر قابل فروش نیست؛ آن را حذف کنید.']);
        }

        return $product;
    }

    public function exists(int $id): bool
    {
        return Product::whereKey($id)->exists();
    }

    public function inventoryOptions(string $search, ?int $selectedId = null)
    {
        $search = mb_substr(WorkspaceAccess::digits($search), 0, 160);
        $products = Product::query()->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', '%'.$search.'%')->orWhere('sku', 'like', '%'.$search.'%')->orWhere('barcode', $search)->when(CatalogFeatures::enabled('compatibility'), fn ($q) => $q->orWhere('aliases', 'like', '%'.$search.'%'))->orWhereHas('legacyCodeAlias', fn ($alias) => $alias->where('old_sku', 'like', '%'.$search.'%'))))->orderBy('name')->limit(100)->get();
        if ($selectedId && ! $products->contains('id', $selectedId) && ($selected = Product::find($selectedId))) {
            $products->prepend($selected);
        }

        return $products;
    }
}

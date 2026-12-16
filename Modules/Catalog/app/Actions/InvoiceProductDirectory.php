<?php

namespace Modules\Catalog\Actions;

use Illuminate\Database\Eloquent\Builder;
use Modules\Catalog\Models\CatalogDefinition;
use Modules\Catalog\Models\Product;
use Modules\Catalog\Support\CatalogFeatures;
use Modules\Core\Support\WorkspaceAccess;

final class InvoiceProductDirectory
{
    public function query(string $search, string $category, string $sort, ?\Illuminate\Database\Query\Builder $availableIds = null): Builder
    {
        WorkspaceAccess::check('Sales', 'sales.manage');
        $term = str_replace(['%', '_'], '', WorkspaceAccess::digits(mb_substr($search, 0, 160)));
        $matches = app(ProductDirectory::class)->search()->reorder()
            ->when($term !== '', fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', '%'.$term.'%')->orWhere('sku', 'like', '%'.$term.'%')
                ->orWhere('barcode', $term)->when(CatalogFeatures::enabled('compatibility'), fn ($q) => $q->orWhere('aliases', 'like', '%'.$term.'%'))->orWhere('gtin', $term)->orWhere('category', 'like', '%'.$term.'%')
                ->orWhereHas('group', fn ($group) => $group->where('name', 'like', '%'.$term.'%')->orWhere('sku', 'like', '%'.$term.'%'))
                ->orWhereHas('legacyCodeAlias', fn ($alias) => $alias->where('old_sku', 'like', '%'.$term.'%'))))
            ->when($category !== '', fn ($q) => $q->whereIn('category', CatalogDefinition::categoryScope($category)))
            ->when($availableIds !== null, fn ($q) => $q->whereIn('id', $availableIds));
        $representatives = (clone $matches)->selectRaw('MIN(products.id)')->groupBy('group_id')
            ->groupByRaw('CASE WHEN group_id IS NULL THEN products.id ELSE NULL END');
        $query = Product::query()->from('products as invoice_representative')->select('invoice_representative.*')
            ->whereIn('invoice_representative.id', $representatives)
            ->with(['media', 'group.media', 'group.variants' => fn ($q) => $q->sellable()->whereNotNull('price_toman')->with('media')])
            ->selectSub(Product::query()->selectRaw('MIN(price_toman)')->sellable()->whereNotNull('price_toman')
                ->whereRaw('(products.group_id = invoice_representative.group_id OR products.id = invoice_representative.id)'), 'lowest_price');

        return $query->when($sort === 'low', fn ($q) => $q->orderBy('lowest_price'))
            ->when($sort === 'high', fn ($q) => $q->orderByDesc('lowest_price'))->orderBy('name')->orderBy('id');
    }

    public function variants(int $productId)
    {
        WorkspaceAccess::check('Sales', 'sales.manage');
        $product = app(ProductDirectory::class)->search()->findOrFail($productId);

        return app(ProductDirectory::class)->search()->when($product->group_id, fn ($q) => $q->where('group_id', $product->group_id), fn ($q) => $q->whereKey($productId))->get();
    }

    public function exactScan(string $code): ?Product
    {
        WorkspaceAccess::check('Sales', 'sales.manage');
        $products = app(ProductDirectory::class)->search();

        return (clone $products)->where('barcode', $code)->first()
            ?? (clone $products)->where('gtin', $code)->first()
            ?? $products->where('sku', $code)->first();
    }

    public function familyForCode(string $code): ?Product
    {
        WorkspaceAccess::check('Sales', 'sales.manage');

        return app(ProductDirectory::class)->search()
            ->whereHas('group', fn ($group) => $group->where('sku', $code))
            ->orderBy('id')->first();
    }

    public function memberIds(int $productId): array
    {
        WorkspaceAccess::check('Sales', 'sales.manage');
        $product = app(ProductDirectory::class)->search()->findOrFail($productId);

        return Product::query()->when($product->group_id, fn ($q) => $q->where('group_id', $product->group_id), fn ($q) => $q->whereKey($productId))->pluck('id')->all();
    }

    public function categories()
    {
        WorkspaceAccess::check('Sales', 'sales.manage');

        $categories = Product::sellable()->whereNotNull('price_toman')->whereNotNull('category')->where('category', '!=', '')->distinct()->orderBy('category')->pluck('category');
        if (! CatalogFeatures::enabled('library')) {
            return $categories;
        }
        $rows = CatalogDefinition::where('kind', 'category')->get(['id', 'parent_id', 'name'])->keyBy('id');
        $parents = [];
        foreach ($rows->whereIn('name', $categories) as $row) {
            while ($row->parent_id && ($row = $rows->get($row->parent_id))) {
                $parents[$row->id] = $row->name;
            }
        }

        return $categories->merge($parents)->unique()->sort()->values();
    }
}

<?php

namespace Modules\Inventory\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Modules\Catalog\Models\CatalogDefinition;
use Modules\Catalog\Models\Product;
use Modules\Catalog\Models\ProductGroup;
use Modules\Catalog\Support\CatalogFeatures;
use Modules\Core\Support\WorkspaceAccess;

final class StocktakeScope
{
    public static function products(int $warehouse, string $scope, ?string $selector): Builder
    {
        $products = Product::query()->leftJoin('stock_balances as balance', function ($join) use ($warehouse): void {
            $join->on('balance.product_id', '=', 'products.id')->where('balance.warehouse_id', $warehouse);
        });

        return match ($scope) {
            'warehouse' => $products->whereNotNull('balance.id'),
            'category' => $products->where(function (Builder $query) use ($selector): void {
                $categories = CatalogDefinition::categoryScope((string) $selector);
                $query->whereIn('products.category', $categories)->orWhere(fn (Builder $query) => $query
                    ->where(fn (Builder $query) => $query->whereNull('products.category')->orWhere('products.category', ''))
                    ->whereHas('group', fn (Builder $query) => $query->whereIn('category', $categories)));
            }),
            'group' => $products->whereIn('products.group_id', ProductGroup::where('sku', WorkspaceAccess::digits($selector ?? ''))->select('id')),
            'sku' => $products->where('products.sku', WorkspaceAccess::digits($selector ?? '')),
        };
    }

    public static function categories(): Collection
    {
        StocktakeAccess::check('session', true);
        $familyCategories = ProductGroup::whereHas('variants', fn (Builder $query) => $query->whereNull('category')->orWhere('category', ''))
            ->whereNotNull('category')->where('category', '<>', '')->select('category');

        return Product::whereNotNull('category')->where('category', '<>', '')->select('category')
            ->union($familyCategories->toBase())->orderBy('category')->pluck('category')
            ->merge(CatalogFeatures::enabled('library') ? CatalogDefinition::where('kind', 'category')->where('is_active', true)->pluck('name') : [])
            ->unique()->sort()->values();
    }

    public static function findProducts(string $search): Collection
    {
        StocktakeAccess::check('session', true);
        $term = self::term($search);
        if (mb_strlen($term) < 2) {
            return collect();
        }

        $families = ProductGroup::select(['id', 'name', 'sku', 'category'])->whereHas('variants')->withCount('variants')
            ->where(fn (Builder $query) => $query->whereLike('name', '%'.$term.'%')->orWhereLike('sku', $term.'%'))
            ->orderByRaw('CASE WHEN sku = ? THEN 0 ELSE 1 END', [$term])->orderBy('name')->orderBy('id')
            ->limit(6)->get();
        // A family-name search shows the family once. Exact variant identifiers remain searchable.
        $products = Product::query()->where(function (Builder $query) use ($term): void {
            $query->where('sku', $term)->orWhere('barcode', $term)
                ->orWhere(fn (Builder $query) => $query->whereNull('group_id')
                    ->where(fn (Builder $query) => $query->whereLike('name', '%'.$term.'%')->orWhereLike('sku', $term.'%')));
        })->orderByRaw('CASE WHEN sku = ? OR barcode = ? THEN 0 ELSE 1 END', [$term, $term])
            ->orderBy('name')->orderBy('id')->limit(6)->get(['id', 'name', 'sku', 'category', 'barcode', 'group_id', 'options', 'color', 'size']);

        return $products->filter(fn (Product $product) => $product->sku === $term || $product->barcode === $term)->values()
            ->concat($families)->concat($products->reject(fn (Product $product) => $product->sku === $term || $product->barcode === $term));
    }

    public static function filterPreview(Builder $products, string $search): Builder
    {
        $term = self::term($search);
        if ($term === '') {
            return $products;
        }

        return $products->where(fn (Builder $query) => $query->whereLike('products.name', '%'.$term.'%')
            ->orWhereLike('products.sku', '%'.$term.'%')->orWhere('products.barcode', $term)
            ->orWhereLike('products.color', '%'.$term.'%')->orWhereLike('products.size', '%'.$term.'%')
            ->orWhereLike('products.options', '%'.$term.'%'));
    }

    public static function variant(Product $product): string
    {
        return collect($product->options ?: [$product->color, $product->size])->flatten()
            ->filter(fn ($value) => is_scalar($value) && (string) $value !== '')->implode(' · ');
    }

    private static function term(string $search): string
    {
        return str_replace(['ي', 'ك', '%', '_', '\\'], ['ی', 'ک', '', '', ''], WorkspaceAccess::digits(mb_substr($search, 0, 100)));
    }
}

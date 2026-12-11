<?php

namespace Modules\Catalog\Actions;

use Illuminate\Database\Eloquent\Builder;
use Modules\Catalog\Models\Product;
use Modules\Core\Support\WorkspaceAccess;

final class InvoiceProductDirectory
{
    public function query(string $search, string $category, string $sort, ?\Illuminate\Database\Query\Builder $availableIds = null): Builder
    {
        WorkspaceAccess::check('Sales', 'sales.manage');
        $matches = app(ProductDirectory::class)->search($search)->reorder()
            ->when($category !== '', fn ($q) => $q->where('category', $category))
            ->when($availableIds !== null, fn ($q) => $q->whereIn('id', $availableIds));
        $representatives = (clone $matches)->selectRaw('MIN(products.id)')->groupBy('group_id')
            ->groupByRaw('CASE WHEN group_id IS NULL THEN products.id ELSE NULL END');
        $query = Product::query()->from('products as invoice_representative')->select('invoice_representative.*')
            ->whereIn('invoice_representative.id', $representatives)
            ->with(['media', 'group.media', 'group.variants' => fn ($q) => $q->where('is_active', true)->with('media')])
            ->selectSub(Product::query()->selectRaw('MIN(price_toman)')->where('is_active', true)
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

    public function categories()
    {
        WorkspaceAccess::check('Sales', 'sales.manage');

        return Product::where('is_active', true)->whereNotNull('category')->where('category', '!=', '')->distinct()->orderBy('category')->pluck('category');
    }
}

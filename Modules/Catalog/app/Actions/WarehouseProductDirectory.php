<?php

namespace Modules\Catalog\Actions;

use Illuminate\Database\Eloquent\Builder;
use Modules\Catalog\Models\Product;
use Modules\Catalog\Support\CatalogFeatures;
use Modules\Core\Support\WorkspaceAccess;

/** Catalog metadata contract for Inventory; stock effects remain in Inventory. */
final class WarehouseProductDirectory
{
    public function query(string $search = ''): Builder
    {
        WorkspaceAccess::check('Inventory', 'inventory.manage');
        $term = str_replace(['ي', 'ك', '%', '_'], ['ی', 'ک', '', ''], WorkspaceAccess::digits(mb_substr($search, 0, 160)));
        $query = Product::query()->with(['media', 'group.media']);
        $aliases = CatalogFeatures::enabled('compatibility');
        foreach (preg_split('/\s+/u', trim($term), -1, PREG_SPLIT_NO_EMPTY) as $token) {
            $query->where(fn ($q) => $q->where('name', 'like', '%'.$token.'%')->orWhere('sku', 'like', '%'.$token.'%')
                ->orWhere('barcode', $token)->when($aliases, fn ($q) => $q->orWhere('aliases', 'like', '%'.$token.'%'))->orWhere('mpn', 'like', '%'.$token.'%')->orWhere('color', 'like', '%'.$token.'%')
                ->orWhere('size', 'like', '%'.$token.'%')->orWhere('options', 'like', '%'.$token.'%')
                ->orWhereHas('group', fn ($g) => $g->where('name', 'like', '%'.$token.'%'))
                ->orWhereHas('legacyCodeAlias', fn ($a) => $a->where('old_sku', $token)));
        }

        return $query->orderByRaw('CASE WHEN sku = ? OR barcode = ? THEN 0 ELSE 1 END', [$term, $term])->orderBy('name')->orderBy('id');
    }

    public function records(array $ids, bool $lock = false)
    {
        WorkspaceAccess::check('Inventory', 'inventory.view');

        return Product::with(['media', 'group.media'])->whereIn('id', $ids)->orderBy('id')->when($lock, fn ($q) => $q->lockForUpdate())->get()->keyBy('id');
    }

    public function purchaseItems(?array $skus = null): array
    {
        WorkspaceAccess::check('Inventory', 'inventory.view');

        return Product::query()->when($skus !== null, fn ($q) => $q->whereIn('sku', $skus))
            ->orderBy('name')->get(['id', 'sku', 'name', 'size', 'color', 'options'])
            ->mapWithKeys(fn ($product) => [(string) $product->sku => ['product' => $product->id, 'name' => collect([$product->name, $product->color, $product->size, ...array_values($product->options ?? [])])->flatten()->filter(fn ($v) => is_scalar($v) && (string) $v !== '')->implode(' · ')]])->all();
    }

    public function idsBySku(array $skus): array
    {
        WorkspaceAccess::check('Inventory', 'inventory.manage');

        return Product::whereIn('sku', $skus)->pluck('id', 'sku')->all();
    }
}

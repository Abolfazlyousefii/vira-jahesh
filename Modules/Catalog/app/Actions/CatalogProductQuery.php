<?php

namespace Modules\Catalog\Actions;

use App\Support\ModuleAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Models\CatalogDefinition;
use Modules\Catalog\Models\Product;
use Modules\Catalog\Support\CatalogFeatures;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Inventory\Actions\CatalogStockProjection;

final class CatalogProductQuery
{
    public static function normalize(string $value): string
    {
        return strtr(WorkspaceAccess::digits($value), ['ي' => 'ی', 'ك' => 'ک', 'أ' => 'ا', 'إ' => 'ا', 'آ' => 'آ']);
    }

    public function stockEnabled(): bool
    {
        return app(ModuleAccess::class)->available('Inventory') && auth()->user()->can('inventory.view');
    }

    public function skus(array $f): Builder
    {
        WorkspaceAccess::check('Catalog', 'catalog.view');
        foreach (['min', 'max'] as $key) {
            if (isset($f[$key]) && is_string($f[$key])) {
                $f[$key] = WorkspaceAccess::digits($f[$key]);
            }
        }
        Validator::make($f, [
            'mode' => 'in:products,variants', 'sort' => 'in:newest,oldest,name,price,most,least',
            'lifecycle' => 'in:active,draft,archived,all', 'stock' => 'nullable|in:available,empty,low,enough,blocked,reserved',
            'min' => 'nullable|integer|min:0|max:1000000000000', 'max' => 'nullable|integer|min:0|max:1000000000000',
            'sale' => 'nullable|in:active,inactive', 'image' => 'nullable|in:with,without', 'price' => 'nullable|in:with,without',
            'warehouse' => 'nullable|integer|min:1', 'category' => 'nullable|string|max:100', 'brand' => 'nullable|string|max:80',
            'kind' => 'nullable|in:simple,variants', 'search' => 'nullable|string|max:160',
        ], [], ['min' => 'حداقل قیمت', 'max' => 'حداکثر قیمت', 'stock' => 'وضعیت موجودی'])->validate();
        if (isset($f['min'],$f['max']) && $f['min'] !== '' && $f['max'] !== '' && (int) $f['min'] > (int) $f['max']) {
            throw ValidationException::withMessages(['max' => 'حداکثر قیمت نباید کمتر از حداقل باشد.']);
        }
        $q = Product::query()->select('products.*');
        $life = $f['lifecycle'] ?? 'active';
        if ($life !== 'all') {
            $q->where('lifecycle', $life);
        }
        foreach (['category', 'brand'] as $field) {
            if (($f[$field] ?? '') !== '') {
                $q->whereIn($field, $field === 'category' ? CatalogDefinition::categoryScope($f[$field]) : [$f[$field]]);
            }
        }
        if (($f['kind'] ?? '') === 'simple') {
            $q->whereNull('group_id');
        }
        if (($f['kind'] ?? '') === 'variants') {
            $q->whereNotNull('group_id');
        }
        foreach (['min' => '>=', 'max' => '<='] as $key => $op) {
            if (($f[$key] ?? '') !== '') {
                $q->where('price_toman', $op, $f[$key]);
            }
        }
        if (($f['price'] ?? '') === 'without') {
            $q->whereNull('price_toman');
        }
        if (($f['price'] ?? '') === 'with') {
            $q->whereNotNull('price_toman');
        }
        if (($f['sale'] ?? '') === 'active') {
            $q->sellable();
        } elseif (($f['sale'] ?? '') === 'inactive') {
            $q->where(fn ($w) => $w->where('is_active', false)->orWhere('sale_enabled', false)->orWhereHas('group', fn ($g) => $g->where('sale_enabled', false)));
        }
        if (($f['image'] ?? '') !== '') {
            $method = $f['image'] === 'with' ? 'where' : 'whereNot';
            $q->$method(fn ($w) => $w->whereHas('media')->orWhereHas('group.media'));
        }
        $term = self::normalize($f['search'] ?? '');
        if (mb_strlen($term) >= 2) {
            $aliases = CatalogFeatures::enabled('compatibility');
            foreach (preg_split('/\s+/u', $term, -1, PREG_SPLIT_NO_EMPTY) as $word) {
                $word = str_replace(['%', '_'], ['\\%', '\\_'], $word);
                $q->where(function ($w) use ($word, $aliases): void {
                    if ($aliases) {
                        $w->orWhere('products.aliases', 'like', '%'.$word.'%');
                    }
                    foreach (['name', 'sku', 'barcode', 'mpn', 'gtin', 'options', 'brand', 'category'] as $field) {
                        $w->orWhereRaw("REPLACE(REPLACE(products.$field, 'ي', 'ی'), 'ك', 'ک') LIKE ?", ['%'.$word.'%']);
                    }
                    $w->orWhereHas('group', fn ($g) => $g->where('sku', $word)->orWhere('mpn', 'like', '%'.$word.'%'))
                        ->orWhereHas('legacyCodeAlias', fn ($a) => $a->where('old_sku', 'like', '%'.$word.'%'));
                });
            }
            $q->selectRaw('CASE WHEN products.sku = ? OR products.barcode = ? OR products.gtin = ? THEN 0 ELSE 1 END as identity_rank', [$term, $term, $term])->orderBy('identity_rank');
        }
        if ($this->stockEnabled()) {
            app(CatalogStockProjection::class)->apply($q, empty($f['warehouse']) ? null : (int) $f['warehouse'], $f['stock'] ?? '');
        } else {
            abort_if(! empty($f['warehouse']) || ! empty($f['stock']) || in_array($f['sort'] ?? '', ['most', 'least'], true), 403);
        }

        return $q;
    }

    public function rows(array $f): Builder
    {
        $matched = $this->skus($f);
        $q = clone $matched;
        $byStock = in_array($f['sort'] ?? '', ['most', 'least'], true);
        $ranked = mb_strlen(self::normalize($f['search'] ?? '')) >= 2;
        if (($f['mode'] ?? 'products') === 'products') {
            $aggregate = DB::query()->fromSub((clone $matched)->reorder(), 'matched')
                ->selectRaw('MIN(id) as representative_id, MIN(price_toman) as sort_price')
                ->groupBy('group_id')->groupByRaw('CASE WHEN group_id IS NULL THEN id ELSE NULL END');
            if ($ranked) {
                $aggregate->selectRaw('MIN(identity_rank) as identity_rank');
            }
            if ($byStock) {
                $aggregate->selectRaw('SUM(free) as sort_free');
            }
            $q = Product::query()->joinSub($aggregate, 'matching_family', fn ($join) => $join->on('products.id', '=', 'matching_family.representative_id'))
                ->select('products.*')->addSelect('matching_family.sort_price');
            if ($byStock) {
                $q->addSelect('matching_family.sort_free');
            }
            if ($ranked) {
                $q->addSelect('matching_family.identity_rank')->orderBy('identity_rank');
            }
        } elseif ($ranked || $byStock) {
            // Cursor predicates must compare a real projected column, not re-quote
            // a parameterized CASE expression as a qualified column name.
            $q = Product::query()->fromSub((clone $matched)->reorder(), 'products')
                ->select('products.*')->when($ranked, fn ($builder) => $builder->orderBy('identity_rank'));
        }
        $q->with(['media', 'group.media', 'group' => fn ($g) => $g->withCount('variants')]);

        return match ($f['sort'] ?? 'newest') {
            'most','least' => $q->orderBy(($f['mode'] ?? 'products') === 'products' ? 'sort_free' : 'free', $f['sort'] === 'most' ? 'desc' : 'asc')->orderBy('products.id'),
            'name' => $q->orderBy('products.name')->orderBy('products.id'),
            'price' => $q->orderBy(($f['mode'] ?? 'products') === 'products' ? 'sort_price' : 'products.price_toman')->orderBy('products.id'),
            'oldest' => $q->orderBy('products.id'),
            default => $q->orderByDesc('products.id'),
        };
    }

    public function summary(array $f, array $representatives): array
    {
        $q = $this->skus($f)->reorder();
        if (($f['mode'] ?? 'products') === 'variants') {
            return $q->whereIn('products.id', collect($representatives)->pluck('id'))->get()->mapWithKeys(fn ($p) => ['p'.$p->id => (object) ['matching' => 1, 'low' => $p->price_toman, 'high' => $p->price_toman, 'unpriced' => $p->price_toman === null ? 1 : 0, 'physical' => $p->physical, 'blocked' => $p->blocked, 'free' => $p->free, 'low_count' => $p->free > 0 && $p->free <= $p->minimum_stock ? 1 : 0]])->all();
        }
        $groups = collect($representatives)->pluck('group_id')->filter()->unique()->all();
        $ids = collect($representatives)->whereNull('group_id')->pluck('id')->all();
        $q->where(fn ($w) => $w->whereIn('group_id', $groups)->orWhereIn('products.id', $ids));
        $aggregate = DB::query()->fromSub($q, 'matched')->selectRaw('group_id, CASE WHEN group_id IS NULL THEN id ELSE NULL END as single_id, COUNT(*) as matching, MIN(price_toman) as low, MAX(price_toman) as high, SUM(CASE WHEN price_toman IS NULL THEN 1 ELSE 0 END) as unpriced')
            ->groupBy('group_id')->groupByRaw('CASE WHEN group_id IS NULL THEN id ELSE NULL END');
        $aggregate->selectRaw('SUM(CASE WHEN is_active AND sale_enabled AND lifecycle = ? THEN 1 ELSE 0 END) as active_count, COUNT(DISTINCT unit) as unit_count', ['active']);
        if ($this->stockEnabled()) {
            $aggregate->selectRaw('SUM(physical) as physical, SUM(blocked) as blocked, SUM(free) as free, SUM(CASE WHEN free > 0 AND free <= minimum_stock THEN 1 ELSE 0 END) as low_count');
        }

        return $aggregate->get()->keyBy(fn ($r) => $r->group_id ? 'g'.$r->group_id : 'p'.$r->single_id)->all();
    }
}

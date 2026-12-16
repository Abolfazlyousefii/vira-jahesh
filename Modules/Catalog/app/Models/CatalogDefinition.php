<?php

namespace Modules\Catalog\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Modules\Catalog\Support\CatalogFeatures;

class CatalogDefinition extends Model
{
    protected $fillable = ['kind', 'name', 'parent_id', 'values', 'type', 'axes', 'specs', 'is_active', 'version'];

    protected function casts(): array
    {
        return ['axes' => 'array', 'specs' => 'array', 'values' => 'array', 'is_active' => 'boolean', 'version' => 'integer', 'parent_id' => 'integer'];
    }

    public static function pathFor(self $row, Collection $rows): string
    {
        $parts = [$row->name];
        $seen = [$row->id => true];
        while ($row->parent_id && ! isset($seen[$row->parent_id]) && ($row = $rows->get($row->parent_id))) {
            $seen[$row->id] = true;
            array_unshift($parts, $row->name);
        }

        return implode(' / ', $parts);
    }

    public static function categoryScope(string $name): array
    {
        if (! CatalogFeatures::enabled('library')) {
            return [$name];
        }
        $rows = self::where('kind', 'category')->get(['name', 'id', 'parent_id']);
        $root = $rows->firstWhere('name', $name);
        if (! $root) {
            return [$name];
        }
        $children = $rows->groupBy('parent_id');
        $pending = [$root];
        $names = [];
        while ($current = array_pop($pending)) {
            if (isset($names[$current->id])) {
                continue;
            }
            $names[$current->id] = $current->name;
            foreach ($children->get($current->id, []) as $child) {
                $pending[] = $child;
            }
        }

        return array_values($names);
    }

    public static function usable(Collection $entries): Collection
    {
        $byId = $entries->keyBy('id');

        return $entries->filter(function ($item) use ($byId) {
            if (! $item->is_active) {
                return false;
            }
            foreach (array_merge($item->axes ?? [], $item->specs ?? []) as $id) {
                if (! $byId->get($id)?->is_active) {
                    return false;
                }
            }
            while ($item->parent_id) {
                $item = $byId->get($item->parent_id);
                if (! $item?->is_active) {
                    return false;
                }
            }

            return true;
        })->keyBy('id');
    }
}

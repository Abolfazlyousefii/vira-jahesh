<?php

namespace Modules\Catalog\Support;

use Illuminate\Support\Facades\DB;

final class CatalogFeatures
{
    public const LABELS = ['library' => 'اطلاعات پایه و ویژگی‌ها', 'templates' => 'الگوهای دسته‌بندی', 'matrix' => 'انتخاب ترکیبی تنوع‌ها', 'compatibility' => 'نام‌های سازگار و جست‌وجو'];

    public static function allowed(string $key): bool
    {
        return isset(self::LABELS[$key]) && config('vira.catalog_features.'.$key, false)
            && ($key !== 'templates' || self::allowed('library'));
    }

    public static function available(): bool
    {
        return collect(array_keys(self::LABELS))->contains(fn ($key) => self::allowed($key));
    }

    public static function switches(): array
    {
        return DB::table('catalog_feature_switches')->pluck('enabled', 'feature')->map(fn ($v) => (bool) $v)->all();
    }

    public static function enabled(string $key, ?array $switches = null): bool
    {
        if (! self::allowed($key)) {
            return false;
        }
        $switches ??= self::switches();

        return ($switches[$key] ?? false) && ($key !== 'templates' || ($switches['library'] ?? false));
    }

    public static function flags(): array
    {
        $switches = self::switches();

        return collect(array_keys(self::LABELS))->mapWithKeys(fn ($key) => [$key => self::enabled($key, $switches)])->all();
    }
}

<?php

namespace Modules\Storefront\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Modules\Storefront\Support\SiteSettings;

class SiteProfile extends Model
{
    protected $table = 'storefront_site_profiles';

    protected $fillable = ['settings'];

    protected $casts = ['settings' => 'array'];

    public static function values(): array
    {
        return array_replace(array_fill_keys(SiteSettings::keys(), ''), [
            'title' => config('vira.brand', 'ویرا'), 'description' => '',
            'phone' => '', 'email' => '', 'address' => '', 'footer' => '',
            'allow_indexing_main_page' => 'off', 'allow_indexing_product_page' => 'off',
        ], static::find(1)?->settings ?? []);
    }

    public static function mediaUrl(string $key): ?string
    {
        $path = self::values()[$key] ?? '';

        return $path && str_starts_with($path, 'site-branding/') && ! str_contains($path, '..') && Storage::disk('public')->exists($path)
            ? '/storage/'.$path : null;
    }
}

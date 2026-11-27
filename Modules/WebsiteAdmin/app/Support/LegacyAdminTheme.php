<?php

namespace Modules\WebsiteAdmin\Support;

final class LegacyAdminTheme
{
    public function path(): string
    {
        return config('vira.website_admin.theme_path', storage_path('app/private/legacy-shop-1.19.8/compat/admin'));
    }

    public function ready(): bool
    {
        return is_file($this->path().'/shell.blade.php') && is_file(public_path('legacy-shop-admin/asset-manifest.json'));
    }
}

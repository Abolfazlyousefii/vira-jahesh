<?php

namespace Modules\WebsiteAdmin\Providers;

use App\Support\ModuleServiceProvider;
use Illuminate\Support\Facades\View;
use Modules\WebsiteAdmin\Support\LegacyAdminTheme;

class WebsiteAdminServiceProvider extends ModuleServiceProvider
{
    protected string $module = 'WebsiteAdmin';

    public function boot(): void
    {
        parent::boot();
        $theme = app(LegacyAdminTheme::class);
        if ($theme->ready()) {
            View::addNamespace('legacyadmin', $theme->path());
        }
    }
}

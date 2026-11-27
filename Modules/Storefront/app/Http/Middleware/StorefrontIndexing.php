<?php

namespace Modules\Storefront\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Storefront\Models\SiteProfile;

final class StorefrontIndexing
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);
        $key = $request->routeIs('storefront.home') ? 'allow_indexing_main_page' : 'allow_indexing_product_page';
        $response->headers->set('X-Robots-Tag', SiteProfile::values()[$key] === 'on' ? 'index, follow' : 'noindex, nofollow');

        return $response;
    }
}

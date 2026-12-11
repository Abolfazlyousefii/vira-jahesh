<?php

namespace App\Http\Middleware;

use App\Support\ProductionSecurityProfile;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class ProductionTransport
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! app()->environment('production')) {
            return $next($request);
        }

        if ($request->is('.env', '.env.*', '.git', '.git/*', 'vendor', 'vendor/*', 'database', 'database/*', 'storage/app', 'storage/app/*', 'storage/logs/*', 'internal/original-shop-session')) {
            return $this->reject($request, 404);
        }

        $canonical = app(ProductionSecurityProfile::class)->canonicalUrl();
        if ($canonical === null || config('session.driver') !== 'database') {
            return $this->reject($request, 503);
        }
        if (strcasecmp($request->getHost(), parse_url($canonical, PHP_URL_HOST)) !== 0) {
            return $this->reject($request, 400);
        }
        if (! $request->isSecure()) {
            if (! in_array($request->method(), ['GET', 'HEAD'], true)) {
                return $this->reject($request, 403);
            }

            return app(SecurityHeaders::class)->apply($request, redirect()->away($canonical.$request->getRequestUri(), 308)->header('Cache-Control', 'no-store, private'));
        }

        return app(SecurityHeaders::class)->apply($request, $next($request));
    }

    private function reject(Request $request, int $status): Response
    {
        return app(SecurityHeaders::class)->apply($request, response('این درخواست در دسترس نیست؛ اتصال و تنظیمات امن سامانه را بررسی کنید.', $status)
            ->header('Cache-Control', 'no-store, private')->header('Content-Type', 'text/plain; charset=UTF-8'));
    }
}

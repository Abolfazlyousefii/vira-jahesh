<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        return $this->apply($request, $next($request));
    }

    public function apply(Request $request, Response $response): Response
    {
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('Referrer-Policy', $request->is('account/security*', 'two-factor-challenge') ? 'no-referrer' : 'strict-origin-when-cross-origin');
        if (app()->environment('production') && $request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=86400');
            $response->headers->set('Content-Security-Policy', "object-src 'none'; base-uri 'self'; frame-ancestors 'self'");
            $response->headers->set('Permissions-Policy', 'camera=(self), geolocation=(self), microphone=()');
        }
        // Do not trigger another user/database lookup while rendering an exception.
        if (auth()->guard('web')->hasUser() || $request->is('panel', 'panel/*', 'site-admin', 'site-admin/*', 'workspace', 'admin',
            'account', 'account/*', 'login', 'login/*', 'logout', 'forgot-password', 'reset-password', 'reset-password/*',
            'two-factor-challenge', 'user/*', 'livewire*', 'internal/original-shop-session')) {
            $response->headers->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }
}

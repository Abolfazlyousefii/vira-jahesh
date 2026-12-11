<?php

use App\Http\Middleware\ProductionTransport;
use App\Http\Middleware\RequireModule;
use App\Http\Middleware\RequireWebsiteAccess;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\TrustInstallationProxies;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Session\Middleware\AuthenticateSession;
use Modules\Core\Http\Middleware\RequireActiveAccount;
use Modules\Core\Http\Middleware\TwoFactorBoundary;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->replace(TrustProxies::class, TrustInstallationProxies::class);
        $middleware->append(ProductionTransport::class);
        $middleware->alias([
            'module.active' => RequireModule::class,
            'website.access' => RequireWebsiteAccess::class,
        ]);
        $middleware->web(append: [SecurityHeaders::class, RequireActiveAccount::class, AuthenticateSession::class, TwoFactorBoundary::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['code', 'recovery_code']);
        $exceptions->respond(fn ($response) => app(SecurityHeaders::class)->apply(request(), $response));
    })->create();

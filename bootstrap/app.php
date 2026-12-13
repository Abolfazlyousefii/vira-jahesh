<?php

use App\Http\Middleware\ProductionTransport;
use App\Http\Middleware\RequireModule;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\TrustInstallationProxies;
use App\Http\Responses\PersianErrorResponse;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;
use Modules\Core\Http\Middleware\RequireActiveAccount;
use Modules\Core\Http\Middleware\TwoFactorBoundary;
use Symfony\Component\HttpFoundation\Response;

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
        ]);
        $middleware->web(append: [SecurityHeaders::class, RequireActiveAccount::class, AuthenticateSession::class, TwoFactorBoundary::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['code', 'recovery_code']);
        $exceptions->respond(function (Response $response, Throwable $error, Request $request): Response {
            $response = app(PersianErrorResponse::class)->apply($response, $error);

            return app(SecurityHeaders::class)->apply($request, $response);
        });
    })->create();

<?php

use App\Http\Controllers\HealthController;
use App\Http\Controllers\WhmcsWebhookController;
use App\Http\Middleware\AddSecurityHeaders;
use App\Http\Middleware\EnsureAccountActive;
use App\Http\Middleware\TrackUserSession;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Let monitoring keep reaching /up during `php artisan down`.
PreventRequestsDuringMaintenance::except('/up');

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        then: function (): void {
            // Deliberately outside the "web" group: sessions live in Redis, and
            // the health check must still answer when Redis is down.
            Route::get('/up', HealthController::class)->name('health');
            Route::post('/hooks/whmcs', WhmcsWebhookController::class)
                ->middleware('throttle:whmcs-hook')
                ->name('hooks.whmcs');
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Only accept the APP_URL host and its subdomains (inactive locally and in tests).
        $middleware->trustHosts();
        $middleware->append(AddSecurityHeaders::class);
        $middleware->appendToGroup('web', [
            EnsureAccountActive::class,
            TrackUserSession::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['epp_code']);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->expectsJson(),
        );
    })->create();

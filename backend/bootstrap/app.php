<?php

use App\Http\Middleware\CheckStoreAccess;
use App\Http\Middleware\EnsureRole;
use App\Rules\WholeVnd;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => EnsureRole::class,
            'store.access' => CheckStoreAccess::class,
        ]);

        $middleware->trimStrings(except: WholeVnd::FIELDS);
        $middleware->convertEmptyStringsToNull(except: [
            fn (Request $request) => $request->is('api/payrolls', 'api/positions', 'api/positions/*'),
        ]);

        $middleware->api(prepend: ['web']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();

<?php

use App\Exceptions\ApiErrorRenderer;
use App\Http\Middleware\EnsureUserIsAdmin;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // API only: there is no login page, so an unauthenticated request must never be redirected
        // (it would fail with 500 "Route [login] not defined"); it ends as the JSON 401.
        $middleware->redirectGuestsTo(fn () => null);

        $middleware->alias(['admin' => EnsureUserIsAdmin::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Single error format {message, code, errors?} for every API route (R7).
        $exceptions->render((new ApiErrorRenderer)(...));
    })->create();

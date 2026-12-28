<?php

use App\Exceptions\ApiErrorRenderer;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

// Uses the raw path: $request->is() never matches a path with malformed UTF-8.
$isApi = fn (Request $request): bool => str_starts_with($request->path(), 'api/');

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        apiPrefix: 'api/v1',
    )
    ->withMiddleware(function (Middleware $middleware) use ($isApi): void {
        $middleware->trimStrings(except: ['currentPassword', 'passwordConfirmation']);
        $middleware->statefulApi();

        // There is no login page here; API guests get a 401 instead of a redirect.
        $middleware->redirectGuestsTo(fn (Request $request) => $isApi($request) ? null : '/');
    })
    ->withExceptions(function (Exceptions $exceptions) use ($isApi): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $isApi($request) || $request->expectsJson(),
        );
        $exceptions->render(
            fn (Throwable $e, Request $request) => $isApi($request) ? (new ApiErrorRenderer)->render($e) : null,
        );
    })->create();

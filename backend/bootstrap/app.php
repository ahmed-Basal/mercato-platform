<?php

declare(strict_types=1);

use App\Shared\Kernel\DomainException;
use App\Shared\Platform\Http\Middleware\AuthenticateJwtMiddleware;
use App\Shared\Platform\Http\Middleware\RequireRoleMiddleware;
use App\Shared\Platform\Http\Middleware\ResolveTenantMiddleware;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: '',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'tenant' => ResolveTenantMiddleware::class,
            'jwt' => AuthenticateJwtMiddleware::class,
            'role' => RequireRoleMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (DomainException $e, Request $request) {
            return response()->json([
                'status' => $e->statusCode >= 500 ? 'error' : 'fail',
                'code' => $e->errorCode,
                'message' => $e->getMessage(),
                'details' => $e->details !== [] ? $e->details : null,
            ], $e->statusCode);
        });
    })->create();

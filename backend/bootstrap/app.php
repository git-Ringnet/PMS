<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prependToGroup('api', \App\Http\Middleware\SwitchBranchDatabase::class);
        $middleware->appendToGroup('api', \App\Http\Middleware\LogActivity::class);
        $middleware->appendToGroup('api', \App\Http\Middleware\BlockNightAuditRequests::class);
        $middleware->appendToGroup('api', \App\Http\Middleware\RejectViewOnlyScreenWrites::class);
        $middleware->alias([
            'permission' => \App\Http\Middleware\RequirePermission::class,
            'permission.write' => \App\Http\Middleware\RequireWritePermission::class,
        ]);
        $middleware->redirectGuestsTo(function (Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return null;
            }
            return '/login';
        });
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*'),
        );
        // Trả 401 JSON thay vì redirect khi token hết hạn/không hợp lệ trên API
        $exceptions->render(function (\Illuminate\Auth\AuthenticationException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthenticated. Please login again.',
                ], 401);
            }
        });
    })->create();

<?php

use App\Exceptions\RoomTransitionException;
use App\Exceptions\ShiftException;
use App\Http\Middleware\EnsureDevice;
use App\Http\Middleware\EnsureMobileUser;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\EnsureWebAccess;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['sidebar_state']);

        $middleware->alias([
            'device' => EnsureDevice::class,
            'mobile' => EnsureMobileUser::class,
            'role' => EnsureRole::class,
        ]);

        // Check the device before the login, so a blocked device is told it is blocked.
        $middleware->prependToPriorityList(before: AuthenticatesRequests::class, prepend: EnsureDevice::class);

        $middleware->web(append: [
            HandleInertiaRequests::class,
            EnsureWebAccess::class,
            EnsurePasswordChanged::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (RoomTransitionException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json(['message' => $e->getMessage(), 'errors' => ['room' => [$e->getMessage()]]], 422);
            }

            return back()->withErrors(['room' => $e->getMessage()]);
        });

        $exceptions->render(function (ShiftException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json(['message' => $e->getMessage(), 'errors' => ['shift' => [$e->getMessage()]]], 422);
            }

            return back()->withErrors(['shift' => $e->getMessage()]);
        });
    })->create();

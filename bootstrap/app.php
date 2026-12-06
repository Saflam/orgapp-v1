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
        health: '/up',
        then: function () {
            // Organization pages must use Laravel's web middleware so sessions,
            // cookies, CSRF protection, and Auth::user() work on tenant hosts.
            \Illuminate\Support\Facades\Route::middleware('web')
                ->group(base_path('routes/organization.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Allow same-origin browser requests to authenticated API routes to use
        // the existing web session and CSRF protection through Sanctum.
        $middleware->statefulApi();

        $middleware->alias([
            'organization' => \App\Http\Middleware\ResolveOrganization::class,
            'organization.access' => \App\Http\Middleware\EnsureOrganizationAccess::class,
            'module' => \App\Http\Middleware\EnsureModuleEnabled::class,
            'system.admin' => \App\Http\Middleware\EnsureSystemAdmin::class,
            'permission' => \App\Http\Middleware\PermissionMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) =>
                $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (
            \DomainException $e,
            Request $request
        ) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'message' => $e->getMessage(),
                ], 422);
            }

            return null;
        });
    })
    ->create();
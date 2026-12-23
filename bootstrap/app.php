<?php

use Illuminate\Foundation\Application;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Inertia\Inertia;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'portal.user' => \App\Http\Middleware\EnsurePortalUser::class,
            'role' => \App\Http\Middleware\EnsureUserHasRole::class,
            'permission' => \App\Http\Middleware\EnsureUserHasPermission::class,
            'context.access' => \App\Http\Middleware\EnsureEntityContextAccess::class,
            'plan.feature' => \App\Http\Middleware\EnsurePlanFeature::class,
            'organization.license' => \App\Http\Middleware\EnsureOrganizationLicenseActive::class,
            'license.manager' => \App\Http\Middleware\EnsureLicenseManager::class,
            'client.integration' => \App\Http\Middleware\AuthenticateClientAppIntegration::class,
            'client.package.size' => \App\Http\Middleware\EnsureClientPackagePayloadSize::class,
            'client.integration.throttle' => \App\Http\Middleware\ThrottleClientAppIntegration::class,
        ]);

        $middleware->web(append: [
            \App\Http\Middleware\HandleInertiaRequests::class,
            \Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets::class,
        ]);

        //
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (AuthorizationException $e, Request $request) {
            if ($request->expectsJson()) {
                return null;
            }

            return Inertia::render('AccessDenied')
                ->toResponse($request)
                ->setStatusCode(403);
        });

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*'),
        );
    })->create();

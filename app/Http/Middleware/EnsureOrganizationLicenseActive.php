<?php

namespace App\Http\Middleware;

use App\Services\PlanFeatureService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureOrganizationLicenseActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return $next($request);
        }

        if ($request->routeIs(
            'license-activation.index',
            'organization.license.activate',
            'organization.license.claim',
            'organization.license.refresh',
            'offline-activation-codes.reset-index',
            'offline-activation-codes.reset',
            'offline-activation-codes.devices.destroy',
            'platform.offline-activation-resets',
            'current-context.update',
            'current-context.destroy',
            'logout',
            'verification.notice',
            'verification.verify',
            'verification.send',
            'password.confirm',
            'password.update',
        )) {
            return $next($request);
        }

        if ($user->isSuperAdmin()) {
            return $next($request);
        }

        $license = app(PlanFeatureService::class)->licenseForUser($user);

        if ($license?->isActive()) {
            return $next($request);
        }

        return redirect()->route('license-activation.index');
    }
}
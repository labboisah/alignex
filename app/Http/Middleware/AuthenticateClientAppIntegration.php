<?php

namespace App\Http\Middleware;

use App\Models\ClientAppIntegration;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateClientAppIntegration
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();
        if (! is_string($token)
            || ! preg_match('/^([0-9a-f-]{36})\.([A-Za-z0-9]{64})$/D', $token, $matches)) {
            abort(401, 'A valid client integration bearer token is required.');
        }

        $integration = ClientAppIntegration::query()
            ->with('owner')
            ->where('client_id', $matches[1])
            ->where('status', ClientAppIntegration::STATUS_ACTIVE)
            ->first();

        if (! $integration
            || ! $integration->owner
            || $integration->owner->getAttribute('status') !== 'active'
            || ! app(\App\Services\Licensing\OrganizationLicenseEntitlements::class)->isActive($integration->owner)
            || ! hash_equals($integration->token_hash, hash('sha256', $matches[2]))) {
            abort(401, 'The client integration credential is invalid or inactive.');
        }

        $integration->forceFill(['last_used_at' => now()])->saveQuietly();
        $request->attributes->set('client_app_integration', $integration);

        return $next($request);
    }
}

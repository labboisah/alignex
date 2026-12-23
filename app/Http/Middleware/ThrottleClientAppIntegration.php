<?php

namespace App\Http\Middleware;

use App\Models\ClientAppIntegration;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

class ThrottleClientAppIntegration
{
    public function handle(Request $request, Closure $next, int $maxAttempts = 120): Response
    {
        $integration = $request->attributes->get('client_app_integration');
        abort_unless($integration instanceof ClientAppIntegration, 401);

        $route = $request->route();
        $key = 'client-app-integration:'.$integration->id.':'.($route?->uri() ?? $request->path()).':'.$maxAttempts;
        if (RateLimiter::tooManyAttempts($key, $maxAttempts)) {
            return response()->json([
                'message' => 'The integration request limit has been reached.',
                'retry_after_seconds' => RateLimiter::availableIn($key),
            ], 429)->header('Retry-After', (string) RateLimiter::availableIn($key));
        }

        RateLimiter::hit($key, 60);

        return $next($request);
    }
}

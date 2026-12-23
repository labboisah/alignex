<?php

namespace App\Services;

use App\Models\ClientAppIntegration;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ClientAppIntegrationAuditService
{
    /**
     * @param  array<string, mixed>  $metadata
     */
    public function record(
        ClientAppIntegration $integration,
        string $eventType,
        array $metadata = [],
        ?User $actor = null,
        ?Request $request = null,
    ): void {
        DB::table('client_app_integration_events')->insert([
            'organization_id' => $integration->organization_id,
            'client_app_integration_id' => $integration->id,
            'actor_user_id' => $actor?->id,
            'client_id' => $integration->client_id,
            'event_type' => $eventType,
            'metadata' => json_encode($metadata, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent(),
            'occurred_at' => now(),
        ]);
    }
}

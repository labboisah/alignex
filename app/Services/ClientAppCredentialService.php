<?php

namespace App\Services;

use App\Models\ClientAppIntegration;
use App\Services\ClientAppOwnerService;
use Illuminate\Database\Eloquent\Model;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;

class ClientAppCredentialService
{
    /**
     * @return array{integration: ClientAppIntegration, token: string, webhook_secret: string}
     */
    public function create(Model $owner, User $creator, string $name, ?string $platform, string $resultWebhookUrl): array
    {
        app(ClientAppOwnerService::class)->assertClientIntegrationEntitled($owner);

        $clientId = (string) Str::uuid();
        $secret = Str::random(64);
        $webhookSecret = Str::random(64);
        $integration = ClientAppIntegration::query()->create([
            'organization_id' => $owner instanceof \App\Models\Organization ? $owner->getKey() : null,
            'owner_type' => $owner->getMorphClass(),
            'owner_id' => $owner->getKey(),
            'created_by' => $creator->id,
            'client_id' => $clientId,
            'name' => $name,
            'platform' => $platform,
            'result_webhook_url' => $resultWebhookUrl,
            'token_hash' => hash('sha256', $secret),
            'token_prefix' => substr($secret, 0, 8),
            'webhook_secret' => $webhookSecret,
            'scopes' => ClientAppIntegration::SCOPES,
            'status' => ClientAppIntegration::STATUS_ACTIVE,
        ]);

        return [
            'integration' => $integration,
            'token' => $clientId.'.'.$secret,
            'webhook_secret' => $webhookSecret,
        ];
    }

    /**
     * @return array{integration: ClientAppIntegration, token: string, webhook_secret: string}
     */
    public function rotate(ClientAppIntegration $integration): array
    {
        $owner = $integration->owner;
        abort_unless($owner, 403, 'The client integration owner is unavailable.');
        app(ClientAppOwnerService::class)->assertClientIntegrationEntitled($owner);

        $secret = Str::random(64);
        $webhookSecret = Str::random(64);
        $integration->forceFill([
            'token_hash' => hash('sha256', $secret),
            'token_prefix' => substr($secret, 0, 8),
            'webhook_secret' => $webhookSecret,
            'status' => ClientAppIntegration::STATUS_ACTIVE,
            'revoked_at' => null,
        ])->save();

        return [
            'integration' => $integration,
            'token' => $integration->client_id.'.'.$secret,
            'webhook_secret' => $webhookSecret,
        ];
    }

    public function revoke(ClientAppIntegration $integration): void
    {
        $integration->forceFill([
            'status' => ClientAppIntegration::STATUS_REVOKED,
            'revoked_at' => now(),
        ])->save();
    }

    public function restore(ClientAppIntegration $integration): void
    {
        $owner = $integration->owner;
        abort_unless($owner, 403, 'The client integration owner is unavailable.');
        app(ClientAppOwnerService::class)->assertClientIntegrationEntitled($owner);

        $integration->forceFill([
            'status' => ClientAppIntegration::STATUS_ACTIVE,
            'revoked_at' => null,
        ])->save();
    }

    public function delete(ClientAppIntegration $integration, ?User $actor = null, ?Request $request = null): void
    {
        abort_unless(
            $integration->status === ClientAppIntegration::STATUS_REVOKED,
            409,
            'Revoke the client app before deleting it.',
        );

        $hasPackages = DB::table('client_exam_packages')
            ->where('client_app_integration_id', $integration->id)
            ->exists();
        $hasDeliveries = DB::table('client_app_result_deliveries')
            ->where('client_app_integration_id', $integration->id)
            ->exists();

        abort_if(
            $hasPackages || $hasDeliveries,
            409,
            'This client app has exam or result history and cannot be permanently deleted.',
        );

        app(ClientAppIntegrationAuditService::class)->record(
            $integration,
            'integration.deleted',
            [],
            $actor,
            $request,
        );
        $integration->delete();
    }
}

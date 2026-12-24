<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ClientAppIntegration;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ClientAppIntegrationController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $integration = $request->attributes->get('client_app_integration');
        abort_unless($integration instanceof ClientAppIntegration, 401);

        $owner = $integration->owner;
        abort_unless($owner, 401);
        $identity = [
            'id' => $owner->getKey(),
            'name' => $owner->getAttribute('name'),
            'type' => app(\App\Services\ClientAppOwnerService::class)->type($owner),
        ];

        return response()->json([
            'integration' => [
                'client_id' => $integration->client_id,
                'name' => $integration->name,
                'owner' => $identity,
                ...($owner instanceof Organization ? ['organization' => $identity] : []),
                'scopes' => $integration->scopes,
                'status' => $integration->status,
            ],
            'contract_version' => 'alignex.exam-package.v1',
        ]);
    }
}

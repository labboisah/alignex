<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ClientAppIntegration;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ClientAppIntegrationController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $integration = $request->attributes->get('client_app_integration');
        abort_unless($integration instanceof ClientAppIntegration, 401);

        return response()->json([
            'integration' => [
                'client_id' => $integration->client_id,
                'name' => $integration->name,
                'organization' => [
                    'id' => $integration->organization->id,
                    'name' => $integration->organization->name,
                ],
                'scopes' => $integration->scopes,
                'status' => $integration->status,
            ],
            'contract_version' => 'alignex.exam-package.v1',
        ]);
    }
}

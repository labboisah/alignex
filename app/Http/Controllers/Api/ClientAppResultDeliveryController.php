<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ClientAppIntegration;
use App\Services\ClientAppResultPublisher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ClientAppResultDeliveryController extends Controller
{
    public function acknowledge(Request $request, string $eventId, ClientAppResultPublisher $publisher): JsonResponse
    {
        $integration = $request->attributes->get('client_app_integration');
        abort_unless($integration instanceof ClientAppIntegration, 401);
        abort_unless($integration->hasScope('results:receive'), 403, 'The integration cannot acknowledge result deliveries.');

        $newlyAcknowledged = $publisher->acknowledge($integration, $eventId, $request);

        return response()->json([
            'event_id' => $eventId,
            'acknowledged' => true,
            'already_acknowledged' => ! $newlyAcknowledged,
        ]);
    }
}

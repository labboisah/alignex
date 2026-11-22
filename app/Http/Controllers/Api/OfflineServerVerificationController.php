<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\OfflineServerVerificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class OfflineServerVerificationController extends Controller
{
    public function store(Request $request, OfflineServerVerificationService $verification): JsonResponse
    {
        $validated = $request->validate([
            'license_key' => ['required', 'string', 'max:255'],
            'device_id' => ['required', 'string', 'max:120'],
            'installation_uuid' => ['nullable', 'uuid'],
            'grant_uuid' => ['nullable', 'uuid'],
        ]);

        try {
            $result = $verification->verify(
                $validated['license_key'],
                $validated['device_id'],
                $validated['installation_uuid'] ?? null,
                $validated['grant_uuid'] ?? null,
            );

            return response()->json($result, 200);
        } catch (ValidationException $exception) {
            return response()->json([
                'valid' => false,
                'message' => collect($exception->errors())->flatten()->first(),
            ], 409);
        }
    }
}

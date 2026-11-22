<?php

namespace App\Services;

use App\Models\OfflineServerActivation;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class OfflineServerVerificationService
{
    /**
     * @return array<string, mixed>
     */
    public function verify(string $licenseKey, string $deviceId, ?string $installationUuid = null, ?string $grantUuid = null): array
    {
        $activation = OfflineServerActivation::query()
            ->where('status', 'activated')
            ->where('license_key', $licenseKey)
            ->where('device_id', $deviceId)
            ->when($installationUuid, fn ($query) => $query->where('installation_uuid', $installationUuid))
            ->when($grantUuid, fn ($query) => $query->where('kernelbridge_grant_uuid', $grantUuid))
            ->first();

        if (! $activation) {
            throw ValidationException::withMessages([
                'license_key' => 'The offline server license is not active for this device.',
            ]);
        }

        if ($activation->expires_at && $activation->expires_at->isPast()) {
            throw ValidationException::withMessages([
                'license_key' => 'The offline server license has expired.',
            ]);
        }

        return [
            'valid' => true,
            'status' => 'active',
            'license_key' => $activation->license_key,
            'device_id' => $activation->device_id,
            'installation_uuid' => $activation->installation_uuid,
            'grant_uuid' => $activation->kernelbridge_grant_uuid,
            'organization_id' => $activation->organization_id,
            'center_name' => $activation->center_name,
            'expires_at' => $activation->expires_at?->toISOString(),
            'activated_at' => $activation->activated_at?->toISOString(),
        ];
    }
}

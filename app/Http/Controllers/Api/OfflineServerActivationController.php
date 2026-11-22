<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\OfflineActivationCode;
use App\Models\OfflineServerActivation;
use App\Models\User;
use App\Services\PlanFeatureService;
use App\Services\ServerBenchmarkService;
use App\Services\Licensing\KernelBridgeLicenseService;
use App\Services\Licensing\OrganizationLicenseEntitlements;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OfflineServerActivationController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'activation_code' => ['required', 'string', 'max:120'],
            'device_id' => ['required', 'string', 'max:120'],
            'installation_uuid' => ['nullable', 'uuid'],
            'admin_email' => ['required', 'string', 'max:255'],
            'admin_password' => ['required', 'string', 'max:255'],
            'center_name' => ['nullable', 'string', 'max:255'],
            'cpu_cores' => ['nullable', 'integer', 'min:1'],
            'ram_gb' => ['nullable', 'integer', 'min:1'],
            'storage_gb' => ['nullable', 'integer', 'min:1'],
            'os' => ['nullable', 'string', 'max:255'],
        ]);

        $adminEmail = trim($validated['admin_email']);
        $admin = User::query()->where('email', $adminEmail)->first();

        if (! $admin || ! $admin->isPortalUser() || ! Hash::check($validated['admin_password'], $admin->password)) {
            return response()->json(['message' => 'Invalid platform admin email or password.'], 401);
        }

        $activationCode = $this->findActivationCode($validated['activation_code']);

        if (! $activationCode) {
            throw ValidationException::withMessages([
                'activation_code' => 'Activation code is invalid.',
            ]);
        }

        if ($activationCode->status !== OfflineActivationCode::STATUS_ACTIVE) {
            return response()->json(['message' => 'Activation code is not active.'], 403);
        }

        if ($activationCode->expires_at && $activationCode->expires_at->isPast()) {
            return response()->json(['message' => 'Activation code has expired.'], 410);
        }

        if (! $this->adminCanUseActivationCode($admin, $activationCode)) {
            return response()->json(['message' => 'This admin is not allowed to activate this offline server.'], 403);
        }

        $existingDeviceActivation = $activationCode->activations()
            ->where('status', 'activated')
            ->where('device_id', $validated['device_id'])
            ->latest()
            ->first();

        $maxDevices = max((int) $activationCode->max_activations, 1);
        $activeDeviceCount = $activationCode->activations()
            ->where('status', 'activated')
            ->when($existingDeviceActivation, fn ($query) => $query->whereKeyNot($existingDeviceActivation->id))
            ->count();

        if (! $existingDeviceActivation && $activeDeviceCount >= $maxDevices) {
            return response()->json(['message' => "Activation code has reached its device limit ({$maxDevices}). Remove an old device from Manage Activation before activating another device."], 409);
        }

        $installationUuid = $existingDeviceActivation?->installation_uuid ?? ($validated['installation_uuid'] ?? null);
        $license = $this->activeLicenseFor($activationCode);

        if ($license === false) {
            return response()->json(['message' => 'The organization license is not active. Renew it in KernelBridge before activating a server.'], 403);
        }

        if ($license !== null) {
            if (! $installationUuid) {
                return response()->json(['message' => 'This AlignEx Server version must be updated before it can activate with the linked KernelBridge license.'], 422);
            }

            if ($existingDeviceActivation
                && filled($validated['installation_uuid'] ?? null)
                && ! hash_equals((string) $existingDeviceActivation->installation_uuid, (string) $validated['installation_uuid'])) {
                return response()->json(['message' => 'This server already has a different KernelBridge installation identity. Revoke its existing installation before reactivating it.'], 409);
            }

            try {
                $kernelBridgeActivation = app(KernelBridgeLicenseService::class)->issuePlatformInstallationCode(
                    $license,
                    $installationUuid,
                    $validated['center_name'] ?? null,
                );
            } catch (ValidationException $exception) {
                return response()->json(['message' => (string) collect($exception->errors())->flatten()->first()], 409);
            }
        } else {
            $kernelBridgeActivation = null;
        }

        $serverBenchmarkMatch = null;
        if (isset($validated['cpu_cores'], $validated['ram_gb'], $validated['storage_gb'])) {
            $serverBenchmarkMatch = app(ServerBenchmarkService::class)->matchForExam(
                (int) $validated['cpu_cores'],
                (int) $validated['ram_gb'],
                (int) $validated['storage_gb'],
                (int) ($activationCode->max_activations > 0 ? $activationCode->max_activations : 1),
            );
        }

        $activation = DB::transaction(function () use ($activationCode, $validated, $request, $existingDeviceActivation, $adminEmail, $installationUuid, $serverBenchmarkMatch, $license): OfflineServerActivation {
            $now = now();
            $licenseExpiresAt = $license !== null ? $license->expires_at : ($activationCode->license_expires_at ?: $now->copy()->addYear());
            $licenseKey = $existingDeviceActivation?->license_key ?: 'offline-'.Str::lower(Str::random(48));
            $hardwareSummary = array_filter([
                'cpu_cores' => $validated['cpu_cores'] ?? null,
                'ram_gb' => $validated['ram_gb'] ?? null,
                'storage_gb' => $validated['storage_gb'] ?? null,
                'os' => $validated['os'] ?? null,
            ], fn ($value) => $value !== null && $value !== '');

            /** @var OfflineServerActivation $activation */
            $activation = OfflineServerActivation::query()->updateOrCreate(
                [
                    'offline_activation_code_id' => $activationCode->id,
                    'device_id' => $validated['device_id'],
                ],
                [
                    'organization_id' => $activationCode->organization_id,
                    'cbt_center_id' => $activationCode->cbt_center_id,
                    'admin_email' => $adminEmail,
                    'center_name' => $validated['center_name'] ?? $activationCode->cbtCenter?->name,
                    'license_key' => $licenseKey,
                    'kernelbridge_grant_uuid' => $existingDeviceActivation?->kernelbridge_grant_uuid,
                    'installation_uuid' => $installationUuid,
                    'server_benchmark_id' => $serverBenchmarkMatch['benchmark']?->id ?? null,
                    'cpu_cores' => $validated['cpu_cores'] ?? null,
                    'ram_gb' => $validated['ram_gb'] ?? null,
                    'storage_gb' => $validated['storage_gb'] ?? null,
                    'os' => $validated['os'] ?? null,
                    'hardware_summary' => $hardwareSummary,
                    'status' => 'activated',
                    'activated_at' => $now,
                    'expires_at' => $licenseExpiresAt,
                    'request_payload' => [
                        ...$request->only(['activation_code', 'device_id', 'center_name']),
                        'admin_email' => $adminEmail,
                        'installation_uuid' => $installationUuid,
                        'hardware_summary' => $hardwareSummary,
                    ],
                ],
            );

            $activeActivations = $activationCode->activations()
                ->where('status', 'activated')
                ->latest('activated_at')
                ->get();
            $latest = $activeActivations->first();

            $activationCode->forceFill([
                'activation_count' => $activeActivations->count(),
                'last_activated_at' => $latest?->activated_at,
                'last_device_id' => $latest?->device_id,
                'last_admin_email' => $latest?->admin_email,
            ])->save();

            return $activation;
        });

        $activation->load(['organization.pricingPlan', 'cbtCenter.pricingPlan', 'cbtCenter.organization.pricingPlan']);
        $planOwner = $this->licenseOwnerFor($activationCode);
        $planFeatures = app(PlanFeatureService::class);

        return response()->json([
            'license_key' => $activation->license_key,
            'organization_name' => $activation->organization?->name ?? 'AlignEx Organization',
            'center_name' => $activation->cbtCenter?->name ?? $activation->center_name ?? 'Offline Center',
            'center_id' => $activation->cbt_center_id ? (string) $activation->cbt_center_id : null,
            'portal_url' => $request->root(),
            'sync_token' => $activation->license_key,
            'plan' => $planFeatures->planSummaryForOwner($planOwner),
            'plan_features' => $planFeatures->featuresForOwner($planOwner),
            'admin_name' => $admin->name,
            'device_id' => $validated['device_id'],
            'same_device' => $existingDeviceActivation !== null,
            'activated_at' => $activation->activated_at?->toISOString(),
            'expires_at' => $activation->expires_at?->toISOString(),
            'status' => 'activated',
            'kernelbridge' => $kernelBridgeActivation ? [
                'activation_code' => $kernelBridgeActivation['activation_code'],
                'installation_uuid' => $kernelBridgeActivation['installation_uuid'],
                'expires_at' => $kernelBridgeActivation['expires_at'],
            ] : null,
        ]);
    }

    public function deactivate(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'license_key' => ['required', 'string', 'max:255'],
            'device_id' => ['required', 'string', 'max:120'],
            'admin_email' => ['required', 'string', 'max:255'],
            'admin_password' => ['required', 'string', 'max:255'],
        ]);

        $admin = User::query()->where('email', trim($validated['admin_email']))->first();

        if (! $admin || ! $admin->isPortalUser() || ! Hash::check($validated['admin_password'], $admin->password)) {
            return response()->json(['message' => 'Invalid platform admin email or password.'], 401);
        }

        $activation = OfflineServerActivation::query()
            ->with('activationCode')
            ->where('license_key', $validated['license_key'])
            ->where('device_id', $validated['device_id'])
            ->where('status', 'activated')
            ->first();

        if (! $activation || ! $activation->activationCode || ! $this->adminCanUseActivationCode($admin, $activation->activationCode)) {
            return response()->json(['message' => 'This active server activation was not found or cannot be deactivated by this admin.'], 403);
        }

        if (filled($activation->kernelbridge_grant_uuid)) {
            try {
                $owner = $this->licenseOwnerFor($activation->activationCode);
                $license = app(OrganizationLicenseEntitlements::class)->licenseFor($owner);
                app(KernelBridgeLicenseService::class)->revokeInstallationGrant(
                    $activation->kernelbridge_grant_uuid,
                    app(KernelBridgeLicenseService::class)->apiBaseUrlForLicense($license),
                );
            } catch (ValidationException $exception) {
                return response()->json(['message' => (string) collect($exception->errors())->flatten()->first()], 502);
            }
        }

        DB::transaction(function () use ($activation): void {
            $activation->forceFill([
                'status' => 'revoked',
                'updated_at' => now(),
            ])->save();

            $this->syncActivationCodeUsage($activation->activationCode);
        });

        return response()->json(['success' => true, 'status' => 'revoked']);
    }

    private function findActivationCode(string $plainCode): ?OfflineActivationCode
    {
        return OfflineActivationCode::query()
            ->with(['organization', 'cbtCenter'])
            ->where('status', OfflineActivationCode::STATUS_ACTIVE)
            ->get()
            ->first(fn (OfflineActivationCode $activationCode): bool => Hash::check($plainCode, $activationCode->code_hash));
    }

    /**
     * Null: organization is not license-managed. False: license inactive. Otherwise the license.
     */
    private function activeLicenseFor(OfflineActivationCode $activationCode): \App\Models\OrganizationLicenseAssociation|false|null
    {
        $entitlements = app(OrganizationLicenseEntitlements::class);
        $license = $entitlements->licenseFor($this->licenseOwnerFor($activationCode));

        if (! $license) {
            return config('kernelbridge.require_license') ? false : null;
        }

        return $license->isActive() ? $license : false;
    }

    private function licenseOwnerFor(OfflineActivationCode $activationCode): ?\Illuminate\Database\Eloquent\Model
    {
        if ($activationCode->licenseOwner) {
            return $activationCode->licenseOwner;
        }

        $center = $activationCode->cbtCenter;

        if ($center && app(OrganizationLicenseEntitlements::class)->licenseFor($center)) {
            return $center;
        }

        return $activationCode->organization;
    }

    private function syncActivationCodeUsage(OfflineActivationCode $activationCode): void
    {
        $activeActivations = $activationCode->activations()
            ->where('status', 'activated')
            ->latest('activated_at')
            ->get();
        $latest = $activeActivations->first();

        $activationCode->forceFill([
            'activation_count' => $activeActivations->count(),
            'last_activated_at' => $latest?->activated_at,
            'last_device_id' => $latest?->device_id,
            'last_admin_email' => $latest?->admin_email,
        ])->save();
    }

    private function adminCanUseActivationCode(User $admin, OfflineActivationCode $activationCode): bool
    {
        if ($admin->isSuperAdmin()) {
            return true;
        }

        if ($activationCode->created_by_user_id === $admin->id) {
            return true;
        }

        if ($activationCode->license_owner_type && $activationCode->license_owner_id) {
            $owner = app(PlanFeatureService::class)->licenseOwnerForUser($admin);
            if (! $owner || $owner->getMorphClass() !== $activationCode->license_owner_type
                || (string) $owner->getKey() !== (string) $activationCode->license_owner_id) {
                return false;
            }
        }

        if ($activationCode->organization_id && ! $admin->canAccessOrganization($activationCode->organization_id)) {
            return false;
        }

        if ($activationCode->cbt_center_id && ! $admin->canAccessCbtCenter($activationCode->cbt_center_id)) {
            return false;
        }

        return $admin->hasPermission('downloadOfflineServer') || $admin->hasPermission('manageExams') || $admin->hasPermission('manageCenters');
    }
}

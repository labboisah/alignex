<?php

namespace App\Http\Controllers;

use App\Models\OfflineActivationCode;
use App\Models\OfflineServerActivation;
use App\Services\PlanFeatureService;
use App\Services\Licensing\OrganizationLicenseEntitlements;
use App\Support\AccessControl;
use App\Support\PlanFeatures;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use KernelBridge\LicensingClient\Services\LicenseCacheService;
use KernelBridge\LicensingClient\Services\DeploymentProfile as LicensingDeploymentProfile;
use KernelBridge\LicensingClient\Models\DeploymentProfile as DeploymentProfileRecord;
use Inertia\Inertia;
use Inertia\Response;

class OfflineActivationCodeController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $yearlyCode = $this->yearlyCodeForUser($user->id);
        $planFeatures = app(PlanFeatureService::class);
        $owner = $planFeatures->licenseOwnerForUser($user);
        $entitlements = app(OrganizationLicenseEntitlements::class);
        $license = $entitlements->licenseFor($owner);
        $featureGrants = $license
            ? collect($entitlements->features($license))
                ->filter(fn (bool $enabled): bool => $enabled)
                ->map(fn (bool $enabled, string $key): array => [
                    'key' => $key,
                    'label' => PlanFeatures::labels()[$key] ?? str($key)->headline()->toString(),
                ])
                ->values()
                ->all()
            : [];
        if ($license) {
            $rawEntitlements = (array) $license->entitlements;
            $legacyFeatureAliases = [
                'delivery_online' => 'online_delivery',
                'delivery_offline' => 'offline_delivery',
                'sms_enabled' => 'sms_notifications',
            ];
            $directFeatureKeys = array_merge(
                array_keys(PlanFeatures::labels()),
                array_keys((array) config('entitlement_framework.feature_capabilities', [])),
            );
            $rawFeatureGrants = collect(array_keys($rawEntitlements))
                ->map(function (string $rawKey) use ($rawEntitlements, $legacyFeatureAliases, $directFeatureKeys): ?array {
                    $key = $legacyFeatureAliases[$rawKey] ?? $rawKey;
                    $catalogKey = 'alignex.feature.';
                    $planKey = str_starts_with($rawKey, 'alignex.feature.')
                        ? substr($rawKey, strlen($catalogKey))
                        : $key;
                    $planKey = str_replace('.', '-', $planKey);
                    $matchedKey = collect(array_keys(PlanFeatures::labels()))
                        ->first(function (string $featureKey) use ($rawKey, $key, $planKey): bool {
                            return $rawKey === $featureKey
                                || $key === $featureKey
                                || str_ends_with($rawKey, '.'.$featureKey);
                        });
                    if (! $matchedKey) {
                        return null;
                    }
                    $value = $rawEntitlements[$rawKey];
                    $enabled = is_string($value)
                        ? in_array(strtolower(trim($value)), ['enabled', 'on', 'yes', 'true'], true)
                        : filter_var($value, FILTER_VALIDATE_BOOLEAN);

                    return $enabled ? [
                        'key' => $matchedKey,
                        'label' => PlanFeatures::labels()[$matchedKey],
                    ] : null;
                })
                ->filter()
                ->unique('key')
                ->values()
                ->all();
            $featureGrants = collect([...$featureGrants, ...$rawFeatureGrants])
                ->unique('key')
                ->values()
                ->all();
        }
        $limitDefinitions = (array) config('entitlement_framework.limit_capabilities', []);
        $limitGrants = $license
            ? collect($limitDefinitions)
                ->map(function (array $definition, string $key) use ($entitlements, $license): array {
                    $limitKey = str_replace('alignex.limit.', '', $key);
                    $value = $entitlements->limit($license, $limitKey);

                    return [
                        'key' => $key,
                        'label' => (string) ($definition['description'] ?? str($limitKey)->headline()->toString()),
                        'value' => $value,
                        'unit' => (string) ($definition['unit'] ?? ''),
                    ];
                })
                ->filter(fn (array $limit): bool => $limit['value'] !== null)
                ->values()
                ->all()
            : [];
        if ($license) {
            $legacyLimits = [
                'max_server_installations' => ['label' => 'Offline server installations', 'unit' => 'server installations'],
                'max_candidates' => ['label' => 'Candidates', 'unit' => 'candidates'],
                'max_exams_per_month' => ['label' => 'Exams per month', 'unit' => 'exams'],
            ];
            $legacyLimitGrants = collect($legacyLimits)
                ->map(function (array $definition, string $key) use ($entitlements, $license): array {
                    $value = $entitlements->limit($license, $key);

                    return [
                        'key' => $key,
                        'label' => $definition['label'],
                        'value' => $value,
                        'unit' => $definition['unit'],
                    ];
                })
                ->filter(fn (array $limit): bool => $limit['value'] !== null)
                ->reject(fn (array $legacy) => collect($limitGrants)->contains(
                    fn (array $catalogLimit): bool => $catalogLimit['key'] === 'alignex.limit.'.ltrim($legacy['key'], '.')
                        || (
                            $legacy['key'] === 'max_server_installations'
                            && $catalogLimit['key'] === 'alignex.limit.max_server'
                        )
                        || (
                            $legacy['key'] === 'max_candidates'
                            && $catalogLimit['key'] === 'alignex.limit.max_candidates'
                        )
                ))
                ->values()
                ->all();
            $limitGrants = [...$limitGrants, ...$legacyLimitGrants];
            $rawLimits = (array) $license->entitlements;
            $rawLimitGrants = collect($legacyLimits)
                ->map(function (array $definition, string $key) use ($rawLimits): ?array {
                    if (! array_key_exists($key, $rawLimits) || ! is_numeric($rawLimits[$key])) {
                        return null;
                    }

                    return [
                        'key' => $key,
                        'label' => $definition['label'],
                        'value' => (int) $rawLimits[$key],
                        'unit' => $definition['unit'],
                    ];
                })
                ->filter()
                ->reject(fn (array $rawLimit) => collect($limitGrants)->contains(
                    fn (array $limit): bool => $limit['key'] === 'alignex.limit.'.ltrim($rawLimit['key'], '.')
                        || (
                            $rawLimit['key'] === 'max_server_installations'
                            && $limit['key'] === 'alignex.limit.max_server'
                        )
                        || (
                            $rawLimit['key'] === 'max_candidates'
                            && $limit['key'] === 'alignex.limit.max_candidates'
                        )
                        || (
                            $rawLimit['key'] === 'max_exams_per_month'
                            && $limit['key'] === 'alignex.limit.max_exams'
                        )
                ))
                ->values()
                ->all();
            $limitGrants = [...$limitGrants, ...$rawLimitGrants];
        }
        $canManageActivationCodes = $user->canManageOrganizationLicense()
            && $license?->isActive();
        $signedEntitlementDiagnostics = [
            'licensed' => false,
            'signature_verified' => false,
            'plan_name' => null,
            'features' => [],
            'limits' => [],
            'last_verified_at' => null,
            'trusted_public_keys_count' => 0,
            'profile_ready' => false,
        ];
        try {
            $cache = app(LicenseCacheService::class);
            $profile = app(LicensingDeploymentProfile::class);
            $trustedKeys = (array) config('kernelbridge-licensing.entitlement_public_keys', []);
            $profileReady = true;
            try {
                $profile->assertReady();
            } catch (\Throwable) {
                $profileReady = DeploymentProfileRecord::query()
                    ->where('product_code', $profile->productCode())
                    ->latest()
                    ->get()
                    ->contains(fn (DeploymentProfileRecord $record): bool => hash_equals(
                        $record->fingerprint,
                        $profile->fingerprint(),
                    ));
            }
            $state = $cache->state();
            $claims = $cache->signatureIsValid($state)
                ? json_decode(
                    $state->server_signed_entitlements['payload_json'] ?? '',
                    true,
                    512,
                    JSON_THROW_ON_ERROR,
                )
                : null;
            $payload = is_array($state->entitlement_payload) ? $state->entitlement_payload : [];
            $signedEntitlementDiagnostics = [
                'licensed' => $cache->hasUsableLicense(),
                'signature_verified' => is_array($claims),
                'plan_name' => data_get($claims, 'subscription.primary_package')
                    ?? data_get($payload, 'subscription.primary_package'),
                'features' => is_array($payload['features'] ?? null) ? array_keys(array_filter(
                    $payload['features'],
                    fn (mixed $grant): bool => is_array($grant)
                        && (($grant['enabled'] ?? false) === true),
                )) : [],
                'limits' => is_array($payload['features'] ?? null) ? collect($payload['features'])
                    ->filter(fn (mixed $grant): bool => is_array($grant)
                        && array_key_exists('limit', $grant)
                        && $grant['limit'] !== null)
                    ->map(fn (mixed $grant, string $key): array => [
                        'key' => $key,
                        'value' => $grant['limit'],
                    ])
                    ->values()
                    ->all() : [],
                'last_verified_at' => $state->last_successful_verification_at?->toISOString(),
                'trusted_public_keys_count' => count($trustedKeys),
                'profile_ready' => $profileReady,
            ];
        } catch (\Throwable) {
            $signedEntitlementDiagnostics['licensed'] = false;
        }
        $codes = $canManageActivationCodes ? OfflineActivationCode::query()
            ->with(['creator:id,name,email', 'organization:id,name', 'cbtCenter:id,name', 'licenseOwner', 'activations'])
            ->where('license_owner_type', $owner->getMorphClass())
            ->where('license_owner_id', $owner->getKey())
            ->latest()
            ->limit(100)
            ->get()
            ->map(fn (OfflineActivationCode $code): array => $this->activationCodeRow($code)) : collect();

        return Inertia::render('OfflineActivationCodes/Index', [
            'codes' => $codes,
            'canGenerateCode' => $canManageActivationCodes && $yearlyCode === null,
            'canManageActivationCodes' => $canManageActivationCodes,
            'canManageLicense' => $user->canManageOrganizationLicense() && $owner !== null,
            'generationLockedUntil' => $yearlyCode?->created_at?->copy()->addYear()->toISOString(),
            'licenseEntitlements' => [
                'planName' => data_get($license?->provider_metadata, 'plan_name'),
                'status' => $license?->status,
                'expiresAt' => $license?->expires_at?->toISOString(),
                'lastVerifiedAt' => $license?->last_verified_at?->toISOString(),
                'features' => $featureGrants,
                'limits' => $limitGrants,
                'raw' => $license ? (array) $license->entitlements : [],
            ],
            'signedEntitlementDiagnostics' => $signedEntitlementDiagnostics,
        ]);
    }

    public function registeredServers(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user?->canManageOrganizationLicense(), 403);

        $planFeatures = app(PlanFeatureService::class);
        $owner = $planFeatures->licenseOwnerForUser($user);
        abort_unless($owner && $user->canManageOrganizationLicense(), 403);
        $servers = OfflineServerActivation::query()
            ->with(['activationCode.activations', 'activationCode.organization', 'activationCode.cbtCenter'])
            ->whereHas('activationCode', fn ($query) => $query
                ->where('license_owner_type', $owner->getMorphClass())
                ->where('license_owner_id', $owner->getKey()))
            ->latest('activated_at')
            ->limit(500)
            ->get()
            ->map(function (OfflineServerActivation $activation): array {
                $code = $activation->activationCode;

                return [
                    'id' => $activation->id,
                    'device_id' => $activation->device_id,
                    'center_name' => $activation->cbtCenter?->name ?? $activation->center_name ?? $code?->cbtCenter?->name,
                    'admin_email' => $activation->admin_email,
                    'status' => $activation->status,
                    'activated_at' => $activation->activated_at?->toISOString(),
                    'expires_at' => $activation->expires_at?->toISOString(),
                    'offline_activation_code' => $code ? $this->decryptCode($code) : 'Unavailable',
                    'activation_code_status' => $code?->status,
                    'activation_code_expires_at' => $code?->expires_at?->toISOString(),
                    'activation_code_device_limit' => $code?->max_activations,
                    'active_devices' => $code?->activations->where('status', 'activated')->count() ?? 0,
                ];
            });

        return Inertia::render('RegisteredServers/Index', [
            'ownerName' => $owner->name,
            'servers' => $servers,
        ]);
    }

    public function resetIndex(Request $request): Response
    {
        abort_unless($request->user()?->isSuperAdmin(), 403);

        $codes = OfflineActivationCode::query()
            ->with([
                'creator:id,name,email,role,organization_id,center_id,school_id,secondary_school_id,professional_school_id,cbt_center_id',
                'creator.organization:id,name',
                'creator.center:id,name',
                'creator.school:id,name',
                'creator.secondarySchool:id,name',
                'creator.professionalSchool:id,name',
                'creator.cbtCenter:id,name',
                'organization:id,name',
                'cbtCenter:id,name',
                'activations' => fn ($query) => $query->latest('activated_at'),
            ])
            ->latest()
            ->limit(200)
            ->get()
            ->map(fn (OfflineActivationCode $code): array => $this->activationManagementRow($code));

        return Inertia::render('OfflineActivationCodes/ResetIndex', [
            'codes' => $codes,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->hasPermission('downloadOfflineServer'), 403);

        $user = $request->user();
        $planFeatures = app(PlanFeatureService::class);
        $owner = $planFeatures->licenseOwnerForUser($user);
        abort_unless($owner && $user->canManageOrganizationLicense(), 403);
        $license = app(OrganizationLicenseEntitlements::class)->licenseFor($owner);
        if (! $license?->isActive()) {
            return back()->withErrors(['activation_code' => 'An active KernelBridge license is required to generate an offline server activation code.']);
        }
        $centerId = $owner instanceof \App\Models\CbtCenter ? $owner->id : null;
        $organizationId = $owner instanceof \App\Models\Organization ? $owner->id : null;

        $yearlyCode = $this->yearlyCodeForUser($user->id);

        if ($yearlyCode) {
            return back()->withErrors([
                'activation_code' => 'You can only generate one offline activation code in a year. Use the existing code or wait until '.($yearlyCode->created_at?->copy()->addYear()->toDayDateTimeString() ?? 'the current yearly lock expires').'.',
            ]);
        }

        $plainCode = 'AX-OFFLINE-'.Str::upper(Str::random(6)).'-'.Str::upper(Str::random(6));
        $maxDevices = $this->maxDeviceActivationsForUser($user);

        OfflineActivationCode::query()->create([
            'created_by_user_id' => $user->id,
            'organization_id' => $organizationId,
            'cbt_center_id' => $centerId,
            'license_owner_type' => $owner->getMorphClass(),
            'license_owner_id' => $owner->getKey(),
            'label' => 'Offline server activation',
            'code_hash' => Hash::make($plainCode),
            'code_encrypted' => Crypt::encryptString($plainCode),
            'status' => OfflineActivationCode::STATUS_ACTIVE,
            'max_activations' => $maxDevices,
            'activation_count' => 0,
            'expires_at' => null,
            'license_expires_at' => $license->expires_at,
        ]);

        return redirect()
            ->route('offline-activation-codes.index')
            ->with('success', 'Offline activation code generated.')
            ->with('activation_code', $plainCode);
    }

    public function reset(Request $request, OfflineActivationCode $offlineActivationCode): RedirectResponse
    {
        abort_unless($request->user()?->isSuperAdmin(), 403);

        $this->revokeGrants(OfflineServerActivation::query()
            ->where('offline_activation_code_id', $offlineActivationCode->id)
            ->where('status', 'activated')
            ->get());

        DB::transaction(function () use ($offlineActivationCode): void {
            OfflineServerActivation::query()
                ->where('offline_activation_code_id', $offlineActivationCode->id)
                ->where('status', 'activated')
                ->update([
                    'status' => 'revoked',
                    'updated_at' => now(),
                ]);

            $offlineActivationCode->forceFill([
                'activation_count' => 0,
                'last_activated_at' => null,
                'last_device_id' => null,
                'last_admin_email' => null,
            ])->save();
        });

        return redirect()
            ->route('offline-activation-codes.reset-index')
            ->with('success', 'Activation code reset. It can now be used on another device.');
    }

    public function removeDevice(Request $request, OfflineActivationCode $offlineActivationCode, OfflineServerActivation $activation): RedirectResponse
    {
        abort_unless($request->user()?->isSuperAdmin(), 403);
        abort_unless((int) $activation->offline_activation_code_id === (int) $offlineActivationCode->id, 404);

        $this->revokeGrants(collect([$activation]));

        DB::transaction(function () use ($offlineActivationCode, $activation): void {
            $activation->forceFill([
                'status' => 'revoked',
                'updated_at' => now(),
            ])->save();

            $this->syncActivationCodeUsage($offlineActivationCode);
        });

        return redirect()
            ->route('offline-activation-codes.reset-index')
            ->with('success', 'Device removed. The activation code can now be used on another device.');
    }

    private function decryptCode(OfflineActivationCode $code): string
    {
        if (! $code->code_encrypted) {
            return 'Unavailable';
        }

        try {
            return Crypt::decryptString($code->code_encrypted);
        } catch (\Throwable) {
            return 'Unavailable';
        }
    }

    /**
     * @param  \Illuminate\Support\Collection<int, OfflineServerActivation>  $activations
     */
    private function revokeGrants($activations): void
    {
        foreach ($activations->filter(fn (OfflineServerActivation $activation): bool => filled($activation->kernelbridge_grant_uuid)) as $activation) {
            try {
                $activation->loadMissing('activationCode.organization', 'activationCode.cbtCenter');
                $code = $activation->activationCode;
                $entitlements = app(\App\Services\Licensing\OrganizationLicenseEntitlements::class);
                $owner = $code?->cbtCenter && $entitlements->licenseFor($code->cbtCenter)
                    ? $code->cbtCenter
                    : $code?->organization;
                $license = $entitlements->licenseFor($owner);
                $service = app(\App\Services\Licensing\KernelBridgeLicenseService::class);
                $service->revokeInstallationGrant(
                    $activation->kernelbridge_grant_uuid,
                    $service->apiBaseUrlForLicense($license),
                );
            } catch (\Illuminate\Validation\ValidationException $exception) {
                abort(502, (string) collect($exception->errors())->flatten()->first());
            }
        }
    }

    private function yearlyCodeForUser(int $userId): ?OfflineActivationCode
    {
        return OfflineActivationCode::query()
            ->where('created_by_user_id', $userId)
            ->where('created_at', '>=', now()->subYear())
            ->latest()
            ->first();
    }

    /**
     * @return array<string, mixed>
     */
    private function activationManagementRow(OfflineActivationCode $code): array
    {
        $creator = $code->creator;
        $owner = $this->activationOwner($code);
        $licenseOwner = $code->licenseOwner
            ?? $code->cbtCenter
            ?? $code->organization
            ?? $creator?->cbtCenter
            ?? $creator?->organization;
        $license = $licenseOwner
            ? app(OrganizationLicenseEntitlements::class)->licenseFor($licenseOwner)
            : null;
        $activeActivations = $code->activations
            ->where('status', 'activated')
            ->values();
        $activeCount = $activeActivations->count();
        $maxActivations = max((int) $code->max_activations, 1);

        return [
            'id' => $code->id,
            'code' => $this->decryptCode($code),
            'label' => $code->label,
            'status' => $code->status,
            'created_by' => $creator?->name,
            'creator_email' => $creator?->email,
            'creator_role' => $creator?->role ? AccessControl::roleLabel($creator->role) : null,
            'owner_type' => $owner['type'],
            'owner_name' => $owner['name'],
            'organization_name' => $code->organization?->name ?? $creator?->organization?->name,
            'center_name' => $code->cbtCenter?->name ?? $creator?->cbtCenter?->name ?? $creator?->center?->name,
            'activation_count' => $activeCount,
            'max_activations' => $maxActivations,
            'remaining_activations' => max(0, $maxActivations - $activeCount),
            'license_expires_at' => ($license ? $license->expires_at : $code->license_expires_at)?->toISOString(),
            'last_activated_at' => $code->last_activated_at?->toISOString(),
            'last_device_id' => $code->last_device_id,
            'last_admin_email' => $code->last_admin_email,
            'created_at' => $code->created_at?->toISOString(),
            'can_reset' => $activeCount > 0 || filled($code->last_device_id),
            'devices' => $activeActivations
                ->map(fn (OfflineServerActivation $activation): array => [
                    'id' => $activation->id,
                    'device_id' => $activation->device_id,
                    'admin_email' => $activation->admin_email,
                    'center_name' => $activation->center_name,
                    'status' => $activation->status,
                    'activated_at' => $activation->activated_at?->toISOString(),
                    'expires_at' => $activation->expires_at?->toISOString(),
                ])
                ->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function activationCodeRow(OfflineActivationCode $code): array
    {
        $activeCount = $code->activations->where('status', 'activated')->count();
        $maxActivations = max((int) $code->max_activations, 1);
        $license = app(OrganizationLicenseEntitlements::class)->licenseFor($code->licenseOwner ?? $code->organization);

        return [
            'id' => $code->id,
            'code' => $this->decryptCode($code),
            'label' => $code->label,
            'status' => $code->status,
            'created_by' => $code->creator?->name,
            'organization_name' => $code->organization?->name,
            'center_name' => $code->cbtCenter?->name,
            'activation_count' => $activeCount,
            'max_activations' => $maxActivations,
            'remaining_activations' => max(0, $maxActivations - $activeCount),
            'expires_at' => $code->expires_at?->toISOString(),
            'license_expires_at' => $code->license_expires_at?->toISOString(),
            'last_activated_at' => $code->last_activated_at?->toISOString(),
            'last_device_id' => $code->last_device_id,
            'last_admin_email' => $code->last_admin_email,
            'created_at' => $code->created_at?->toISOString(),
        ];
    }

    private function maxDeviceActivationsForUser($user): int
    {
        $service = app(PlanFeatureService::class);
        $license = $service->licenseForUser($user);
        $limit = $license
            ? app(\App\Services\Licensing\OrganizationLicenseEntitlements::class)->installationLimit($license)
            : $service->limitForUser($user, 'max_devices');

        if (is_infinite((float) $limit)) {
            return 1000;
        }

        return is_numeric($limit) && (int) $limit > 0 ? (int) $limit : 1;
    }

    private function syncActivationCodeUsage(OfflineActivationCode $code): void
    {
        $activeActivations = OfflineServerActivation::query()
            ->where('offline_activation_code_id', $code->id)
            ->where('status', 'activated')
            ->latest('activated_at')
            ->get();
        $latest = $activeActivations->first();

        $code->forceFill([
            'activation_count' => $activeActivations->count(),
            'last_activated_at' => $latest?->activated_at,
            'last_device_id' => $latest?->device_id,
            'last_admin_email' => $latest?->admin_email,
        ])->save();
    }

    /**
     * @return array{type: string, name: string|null}
     */
    private function activationOwner(OfflineActivationCode $code): array
    {
        $creator = $code->creator;

        return match (true) {
            $code->cbtCenter !== null => ['type' => 'CBT Center', 'name' => $code->cbtCenter->name],
            $creator?->cbtCenter !== null => ['type' => 'CBT Center', 'name' => $creator->cbtCenter->name],
            $creator?->center !== null => ['type' => 'Center', 'name' => $creator->center->name],
            $creator?->secondarySchool !== null => ['type' => 'Secondary School', 'name' => $creator->secondarySchool->name],
            $creator?->professionalSchool !== null => ['type' => 'Professional School', 'name' => $creator->professionalSchool->name],
            $creator?->school !== null => ['type' => 'School', 'name' => $creator->school->name],
            $code->organization !== null => ['type' => 'Organization', 'name' => $code->organization->name],
            $creator?->organization !== null => ['type' => 'Organization', 'name' => $creator->organization->name],
            default => ['type' => 'Platform', 'name' => null],
        };
    }
}

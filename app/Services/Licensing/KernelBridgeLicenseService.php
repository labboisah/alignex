<?php

namespace App\Services\Licensing;

use App\Models\OfflineActivationCode;
use App\Models\OfflineServerActivation;
use App\Models\Organization;
use App\Models\OrganizationLicenseAssociation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;

class KernelBridgeLicenseService
{
    /**
     * Stage A: claim an activation code for one organization (uses no installation slot).
     * The activation code is never stored.
     */
    public function redeemActivationCode(Organization $organization, string $activationCode, ?string $platformUrl = null): OrganizationLicenseAssociation
    {
        return $this->redeemActivationCodeForOwner($organization, $activationCode, $platformUrl);
    }

    public function redeemActivationCodeForOwner(Model $owner, string $activationCode, ?string $platformUrl = null): OrganizationLicenseAssociation
    {
        $code = trim($activationCode);

        if ($code === '') {
            throw ValidationException::withMessages(['activation_code' => 'A valid activation code is required.']);
        }

        $apiBaseUrl = $platformUrl !== null
            ? $this->normalizeApiBaseUrl($platformUrl)
            : $this->normalizeApiBaseUrl((string) config('kernelbridge.api_url'));

        $this->assertConfigured('activation_code');

        $existing = app(OrganizationLicenseEntitlements::class)->licenseFor($owner);
        $existingLinkStatus = data_get($existing?->provider_metadata, 'account_link_status');
        if ($existing && ! in_array($existingLinkStatus, ['pending', 'rejected', 'revoked'], true)) {
            throw ValidationException::withMessages(['license' => 'A KernelBridge license is already linked to this account.']);
        }

        $businessUuid = $this->businessUuid($owner);

        $response = $this->client($apiBaseUrl)->post('/platform/account-links/requests', [
            'activation_code' => $code,
            'business_uuid' => $businessUuid,
        ]);

        $this->failOnError($response, 'activation_code');

        $payload = (array) ($response->json('data') ?? $response->json());
        if (blank($payload['uuid'] ?? null) || blank($payload['license_uuid'] ?? null)
            || blank($payload['subscription_uuid'] ?? null) || ($payload['business_uuid'] ?? null) !== $businessUuid) {
            throw ValidationException::withMessages(['activation_code' => 'KernelBridge returned an incomplete or mismatched account-link request.']);
        }

        return $this->persistAccountLink($owner, $payload, $apiBaseUrl, $existing);
    }

    public function requestAccountLinkForOwner(Model $owner): OrganizationLicenseAssociation
    {
        $license = app(OrganizationLicenseEntitlements::class)->licenseFor($owner);

        if (! $license || data_get($license->provider_metadata, 'account_link_status') !== 'rejected') {
            throw ValidationException::withMessages(['license' => 'A rejected KernelBridge account link is required before requesting another link.']);
        }

        $this->assertConfigured('license');
        $apiBaseUrl = rtrim((string) config('kernelbridge.api_url'), '/');
        if ($apiBaseUrl === '') {
            $apiBaseUrl = rtrim((string) data_get($license->provider_metadata, 'api_base_url', ''), '/');
        }
        $response = $this->client($apiBaseUrl)->post('/platform/account-links/requests', [
            'license_uuid' => $license->license_uuid,
            'business_uuid' => $license->business_uuid,
        ]);
        $this->failOnError($response, 'license');

        $payload = (array) ($response->json('data') ?? $response->json());
        if (blank($payload['uuid'] ?? null) || ($payload['license_uuid'] ?? null) !== $license->license_uuid
            || blank($payload['subscription_uuid'] ?? null) || ($payload['business_uuid'] ?? null) !== $license->business_uuid) {
            throw ValidationException::withMessages(['license' => 'KernelBridge returned an incomplete or mismatched account-link request.']);
        }

        return $this->persistAccountLink($owner, $payload, $apiBaseUrl, $license);
    }

    public function resetStaleAccountLinkForOwner(Model $owner): void
    {
        $license = app(OrganizationLicenseEntitlements::class)->licenseFor($owner);
        abort_unless($license, 404, 'No linked KernelBridge license is available to reset.');

        DB::transaction(function () use ($owner, $license): void {
            $codes = OfflineActivationCode::query()
                ->where('license_owner_type', $owner->getMorphClass())
                ->where('license_owner_id', $owner->getKey())
                ->get();
            $activationIds = $codes->pluck('id');

            OfflineServerActivation::query()
                ->whereIn('offline_activation_code_id', $activationIds)
                ->update(['status' => 'revoked', 'updated_at' => now()]);
            OfflineActivationCode::query()
                ->whereKey($activationIds)
                ->update(['status' => OfflineActivationCode::STATUS_REVOKED, 'updated_at' => now()]);

            $license->delete();
        });
    }

    public function unlinkAccountForOwner(Model $owner): void
    {
        $license = app(OrganizationLicenseEntitlements::class)->licenseFor($owner);
        $linkUuid = data_get($license?->provider_metadata, 'account_link_uuid');

        if (! $license || ! is_string($linkUuid) || $linkUuid === '') {
            throw ValidationException::withMessages(['license' => 'No KernelBridge account link is available to unlink.']);
        }

        $this->assertConfigured('license');
        $apiBaseUrl = (string) data_get($license->provider_metadata, 'api_base_url', config('kernelbridge.api_url'));
        $response = $this->client($apiBaseUrl)->delete('/platform/account-links/'.rawurlencode($linkUuid));
        $this->failOnError($response, 'license');

        $payload = (array) ($response->json('data') ?? $response->json());
        if (($payload['uuid'] ?? null) !== $linkUuid
            || ($payload['license_uuid'] ?? null) !== $license->license_uuid
            || ($payload['business_uuid'] ?? null) !== $license->business_uuid
            || ($payload['status'] ?? null) !== 'revoked') {
            throw ValidationException::withMessages(['license' => 'KernelBridge returned an incomplete or mismatched unlink response.']);
        }

        DB::transaction(function () use ($owner, $license): void {
            $codes = OfflineActivationCode::query()
                ->where('license_owner_type', $owner->getMorphClass())
                ->where('license_owner_id', $owner->getKey())
                ->get();
            $activationIds = $codes->pluck('id');

            OfflineServerActivation::query()
                ->whereIn('offline_activation_code_id', $activationIds)
                ->update(['status' => 'revoked', 'updated_at' => now()]);
            OfflineActivationCode::query()
                ->whereKey($activationIds)
                ->update(['status' => OfflineActivationCode::STATUS_REVOKED, 'updated_at' => now()]);

            $license->delete();
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function persistAccountLink(
        Model $owner,
        array $payload,
        string $apiBaseUrl,
        ?OrganizationLicenseAssociation $existing,
    ): OrganizationLicenseAssociation {
        $status = $payload['status'] ?? 'pending';
        if (! in_array($status, ['pending', 'approved', 'rejected', 'revoked'], true)) {
            throw ValidationException::withMessages(['activation_code' => 'KernelBridge returned an unsupported account-link status.']);
        }

        $attributes = [
            'organization_id' => $owner instanceof Organization ? $owner->id : null,
            'license_owner_type' => $owner->getMorphClass(),
            'license_owner_id' => $owner->getKey(),
            'business_uuid' => $this->businessUuid($owner),
            'provider' => 'kernelbridge',
            'product_code' => strtoupper((string) ($payload['product_code'] ?? $this->productCode())),
            'license_uuid' => $payload['license_uuid'],
            'subscription_uuid' => $payload['subscription_uuid'],
            'status' => $status === 'approved' ? ($payload['license_status'] ?? 'active') : $status,
            'expires_at' => $payload['ends_at'] ?? $payload['expires_at'] ?? null,
            'grace_expires_at' => $payload['grace_expires_at'] ?? null,
            'last_verified_at' => now(),
            'entitlements' => $this->normalizeEntitlements(
                $this->extractEntitlementPayload($payload),
            ),
            'entitlement_revision' => isset($payload['entitlement_revision'])
                ? (int) $payload['entitlement_revision']
                : null,
            'entitlement_framework' => $this->extractEntitlementFramework($payload),
            'provider_metadata' => [
                'activation_code_redacted' => true,
                'api_base_url' => $apiBaseUrl,
                'account_link_uuid' => $payload['uuid'],
                'account_link_status' => $status,
                'provider_status' => $payload['license_status'] ?? 'active',
                'plan_uuid' => data_get($payload, 'plan.uuid'),
                'plan_name' => data_get($payload, 'plan.name'),
            ],
        ];

        if ($existing) {
            $existing->forceFill($attributes)->save();

            return $existing->refresh();
        }

        return OrganizationLicenseAssociation::query()->create($attributes);
    }

    public function platformUrl(): string
    {
        try {
            return $this->normalizeApiBaseUrl((string) config('kernelbridge.api_url'));
        } catch (ValidationException) {
            return '';
        }
    }

    /**
     * Stage C: refresh status and entitlements from KernelBridge.
     */
    public function refresh(Organization $organization): OrganizationLicenseAssociation
    {
        return $this->refreshOwner($organization);
    }

    public function refreshOwner(Model $owner): OrganizationLicenseAssociation
    {
        $license = app(OrganizationLicenseEntitlements::class)->licenseFor($owner);

        if (! $license || blank($license->subscription_uuid)) {
            throw ValidationException::withMessages(['license' => 'No linked KernelBridge subscription is available to refresh.']);
        }

        $this->assertConfigured('license');

        $apiBaseUrl = rtrim((string) config('kernelbridge.api_url'), '/');
        if ($apiBaseUrl === '') {
            $apiBaseUrl = rtrim((string) data_get($license->provider_metadata, 'api_base_url', ''), '/');
        }
        $linkUuid = data_get($license->provider_metadata, 'account_link_uuid');
        $linkStatus = data_get($license->provider_metadata, 'account_link_status');
        if (is_string($linkUuid) && $linkUuid !== '') {
            $linkResponse = $this->client($apiBaseUrl)->get('/platform/account-links/'.rawurlencode($linkUuid));
            if ($linkResponse->successful()) {
                $link = $linkResponse->json('data', []);
                if (! is_array($link) || ($link['license_uuid'] ?? null) !== $license->license_uuid
                    || ($link['business_uuid'] ?? null) !== $license->business_uuid) {
                    throw ValidationException::withMessages(['license' => 'KernelBridge returned account-link data for a different license or account.']);
                }
                $linkStatus = $link['status'] ?? $linkStatus;
                $metadata = (array) $license->provider_metadata;
                $metadata['account_link_status'] = $linkStatus;
                $metadata['provider_status'] = $link['license_status'] ?? $metadata['provider_status'] ?? 'active';
                        $normalizedLinkEntitlements = $this->normalizeEntitlements(
                            $this->extractEntitlementPayload($link),
                        );
                $license->forceFill([
                    'status' => $linkStatus === 'approved' ? ($link['license_status'] ?? 'active') : ($linkStatus ?? 'pending'),
                    'expires_at' => $link['ends_at'] ?? $link['expires_at'] ?? $license->expires_at,
                    'grace_expires_at' => $link['grace_expires_at'] ?? $license->grace_expires_at,
                    'entitlements' => $normalizedLinkEntitlements === []
                        ? $license->entitlements
                        : $normalizedLinkEntitlements,
                    'entitlement_revision' => isset($link['entitlement_revision'])
                        ? (int) $link['entitlement_revision']
                        : $license->entitlement_revision,
                    'entitlement_framework' => $this->extractEntitlementFramework($link)
                        ?? $license->entitlement_framework,
                    'provider_metadata' => $metadata,
                    'last_verified_at' => now(),
                ])->save();
            } elseif (! in_array($linkResponse->status(), [403, 404], true)) {
                $this->failOnError($linkResponse, 'license');
            }
        }

        $subscriptionResponse = $this->client($apiBaseUrl)->get('/subscriptions/status', ['subscription_uuid' => $license->subscription_uuid]);
        $entitlementsResponse = $this->client($apiBaseUrl)->get('/entitlements', ['subscription_uuid' => $license->subscription_uuid]);

        if ($subscriptionResponse->status() === 404) {
            throw ValidationException::withMessages([
                'license' => 'KernelBridge could not find the stored subscription. Verify that the configured API credential belongs to this AlignEx product and subscription.',
            ]);
        }
        if ($entitlementsResponse->status() === 404) {
            throw ValidationException::withMessages([
                'license' => 'KernelBridge could not find entitlements for the stored subscription. Verify the configured API credential and subscription linkage.',
            ]);
        }

        $this->failOnError($subscriptionResponse, 'license');
        $this->failOnError($entitlementsResponse, 'license');

        $subscription = $subscriptionResponse->json('data', []);
        $entitlements = $entitlementsResponse->json('data', []);

        if (! is_array($subscription) || ! is_array($entitlements)
            || ($subscription['uuid'] ?? null) !== $license->subscription_uuid
            || ($entitlements['subscription_uuid'] ?? null) !== $license->subscription_uuid) {
            throw ValidationException::withMessages(['license' => 'KernelBridge returned invalid or mismatched subscription data.']);
        }

        $metadata = (array) $license->provider_metadata;
        $metadata['plan_uuid'] = data_get($subscription, 'plan.uuid');
        $metadata['plan_name'] = data_get($subscription, 'plan.name');
        $metadata['provider_status'] = $subscription['status'] ?? $license->status;
        unset($metadata['last_reconcile_error'], $metadata['last_reconcile_error_at']);

        $refreshedEntitlements = [
            ...$this->normalizeEntitlements(
                $this->extractEntitlementPayload($subscription),
            ),
            ...$this->normalizeEntitlements(
                $this->extractEntitlementPayload($entitlements),
            ),
        ];
        $existingEntitlements = (array) $license->entitlements;
        $entitlementProjection = $refreshedEntitlements === []
            ? $existingEntitlements
            : [...$existingEntitlements, ...$refreshedEntitlements];

        $license->forceFill([
            'status' => $linkStatus === null || $linkStatus === 'approved'
                ? ($subscription['status'] ?? $license->status)
                : $linkStatus,
            'expires_at' => $subscription['ends_at'] ?? null,
            'grace_expires_at' => $subscription['grace_ends_at'] ?? null,
            'provider_metadata' => $metadata,
            'entitlements' => $entitlementProjection,
            'entitlement_revision' => isset($entitlements['entitlement_revision'])
                ? (int) $entitlements['entitlement_revision']
                : $license->entitlement_revision,
            'entitlement_framework' => $this->extractEntitlementFramework($entitlements)
                ?? $this->extractEntitlementFramework($subscription)
                ?? $license->entitlement_framework,
            'last_verified_at' => now(),
        ])->save();

        return $license->refresh();
    }

    public function refreshAccountLinkStatus(Model $owner, string $linkUuid): string
    {
        $license = app(OrganizationLicenseEntitlements::class)->licenseFor($owner);
        $storedLinkUuid = data_get($license?->provider_metadata, 'account_link_uuid');

        if (! $license || ! is_string($storedLinkUuid) || ! hash_equals($storedLinkUuid, $linkUuid)) {
            abort(404);
        }

        $apiBaseUrl = (string) data_get($license->provider_metadata, 'api_base_url', config('kernelbridge.api_url'));
        $response = $this->client($apiBaseUrl)->get('/platform/account-links/'.rawurlencode($linkUuid));
        $this->failOnError($response, 'license');
        $link = $response->json('data', []);

        if (! is_array($link)
            || ($link['uuid'] ?? null) !== $linkUuid
            || ($link['license_uuid'] ?? null) !== $license->license_uuid
            || ($link['business_uuid'] ?? null) !== $license->business_uuid
            || ! in_array($link['status'] ?? null, ['pending', 'approved', 'rejected', 'revoked'], true)) {
            throw ValidationException::withMessages(['license' => 'KernelBridge returned account-link data for a different license or account.']);
        }

        $metadata = (array) $license->provider_metadata;
        $metadata['account_link_status'] = $link['status'];
        $metadata['provider_status'] = $link['license_status'] ?? $metadata['provider_status'] ?? $license->status;
        $metadata['plan_uuid'] = data_get($link, 'plan.uuid', $metadata['plan_uuid'] ?? null);
        $metadata['plan_name'] = data_get($link, 'plan.name', $metadata['plan_name'] ?? null);

        $normalizedLinkEntitlements = $this->normalizeEntitlements(
            $this->extractEntitlementPayload($link),
        );

        $license->forceFill([
            'status' => $link['status'] === 'approved'
                ? ($link['license_status'] ?? $license->status)
                : $link['status'],
            'expires_at' => $link['ends_at'] ?? $link['expires_at'] ?? $license->expires_at,
            'grace_expires_at' => $link['grace_expires_at'] ?? $license->grace_expires_at,
            'entitlements' => $normalizedLinkEntitlements === []
                ? (array) $license->entitlements
                : $normalizedLinkEntitlements,
            'entitlement_revision' => isset($link['entitlement_revision'])
                ? (int) $link['entitlement_revision']
                : $license->entitlement_revision,
            'entitlement_framework' => $this->extractEntitlementFramework($link)
                ?? $license->entitlement_framework,
            'provider_metadata' => $metadata,
            'last_verified_at' => now(),
        ])->save();

        return $link['status'];
    }

    public function refreshLicense(OrganizationLicenseAssociation $license): OrganizationLicenseAssociation
    {
        $owner = $license->licenseOwner;

        if (! $owner && $license->organization) {
            $owner = $license->organization;
        }

        if (! $owner) {
            throw ValidationException::withMessages(['license' => 'The license owner could not be resolved.']);
        }

        return $this->refreshOwner($owner);
    }

    /**
     * Stage B: reserve one installation slot for a server. The credential is returned once.
     *
     * @return array<string, mixed>
     */
    public function issueInstallationGrant(
        Model $owner,
        OrganizationLicenseAssociation $license,
        string $deviceId,
        string $installationUuid,
        ?string $centerUuid = null,
    ): array {
        $this->assertConfigured('license');

        $apiBaseUrl = (string) data_get($license->provider_metadata, 'api_base_url', config('kernelbridge.api_url'));
        $response = $this->client($apiBaseUrl)->post('/licenses/installation-grants', [
            'license_uuid' => $license->license_uuid,
            'business_uuid' => $license->business_uuid ?: $this->businessUuid($owner),
            'branch_uuid' => $centerUuid ?? ($license->business_uuid ?: $this->businessUuid($owner)),
            'device_uuid' => $this->deviceUuid($deviceId),
            'installation_uuid' => $installationUuid,
        ]);

        $this->failOnError($response, 'license');

        $payload = $response->json('data', []);

        if (! is_array($payload) || blank($payload['grant_uuid'] ?? null) || blank($payload['credential'] ?? null)) {
            throw ValidationException::withMessages(['license' => 'KernelBridge did not return a valid installation grant.']);
        }

        return $payload;
    }

    /**
     * Issue a one-time platform-account activation code for the client installation.
     *
     * @return array{link_uuid: string, installation_uuid: string, activation_code: string, expires_at: string}
     */
    public function issuePlatformInstallationCode(
        OrganizationLicenseAssociation $license,
        string $installationUuid,
        ?string $deviceName = null,
    ): array {
        $this->assertConfigured('license');

        $linkUuid = data_get($license->provider_metadata, 'account_link_uuid');
        if (! is_string($linkUuid) || $linkUuid === '') {
            throw ValidationException::withMessages([
                'license' => 'The linked KernelBridge account does not have a valid account-link identifier. Refresh the license.',
            ]);
        }

        $apiBaseUrl = (string) data_get($license->provider_metadata, 'api_base_url', config('kernelbridge.api_url'));
        $response = $this->client($apiBaseUrl)->post(
            '/platform/account-links/'.rawurlencode($linkUuid).'/activation-codes',
            [
                'installation_uuid' => $installationUuid,
                ...($deviceName !== null ? ['device_name' => $deviceName] : []),
            ],
        );

        $this->failOnError($response, 'license');
        $payload = $response->json('data', []);

        if (! is_array($payload)
            || ($payload['link_uuid'] ?? null) !== $linkUuid
            || ($payload['installation_uuid'] ?? null) !== $installationUuid
            || blank($payload['activation_code'] ?? null)
            || blank($payload['expires_at'] ?? null)) {
            throw ValidationException::withMessages([
                'license' => 'KernelBridge returned an incomplete or mismatched installation activation code.',
            ]);
        }

        return $payload;
    }

    public function revokeInstallationGrant(string $grantUuid, ?string $apiBaseUrl = null): void
    {
        $this->assertConfigured('license');

        $this->failOnError($this->client($apiBaseUrl)->post('/licenses/installation-grants/'.$grantUuid.'/revoke'), 'license');
    }

    public function apiBaseUrlForLicense(?OrganizationLicenseAssociation $license): ?string
    {
        $apiBaseUrl = data_get($license?->provider_metadata, 'api_base_url');

        return is_string($apiBaseUrl) && $apiBaseUrl !== '' ? $apiBaseUrl : null;
    }

    /**
     * KernelBridge requires a UUID per device; derive a stable one from the AlignEx device id.
     */
    public function deviceUuid(string $deviceId): string
    {
        return Uuid::uuid5(Uuid::NAMESPACE_URL, 'alignex-device:'.$deviceId)->toString();
    }

    /**
     * @return array<string, mixed>
     */
    private function extractEntitlementFramework(array $payload): ?array
    {
        foreach ([
            'entitlement_framework',
            'plan.entitlement_framework',
            'data.entitlement_framework',
        ] as $path) {
            $value = str_contains($path, '.')
                ? data_get($payload, $path)
                : ($payload[$path] ?? null);

            if (is_object($value)) {
                $value = json_decode(json_encode($value, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
            }
            if (is_array($value) && $value !== []) {
                return $value;
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function extractEntitlementPayload(array $payload): mixed
    {
        foreach ([
            'entitlements',
            'plan.entitlements',
            'plan.features',
            'plan.grants',
            'features',
            'grants',
        ] as $path) {
            $value = str_contains($path, '.')
                ? data_get($payload, $path)
                : ($payload[$path] ?? null);

            if (is_array($value) && $value !== []) {
                return $value;
            }
        }

        return [];
    }

    /**
     * @return array<string, mixed>
     */
    public function normalizeEntitlements(mixed $entitlements): array
    {
        if (! is_array($entitlements)) {
            if (is_object($entitlements)) {
                $entitlements = json_decode(json_encode($entitlements, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
            } else {
                return [];
            }
        }

        if (array_is_list($entitlements)) {
            return collect($entitlements)
                ->filter(fn (mixed $item): bool => is_array($item) && filled($item['key'] ?? $item['feature_key'] ?? null))
                ->mapWithKeys(function (array $item): array {
                    $key = (string) ($item['key'] ?? $item['feature_key']);
                    $rawEnabled = $item['enabled'] ?? $item['grant_enabled'] ?? true;
                    $enabled = is_bool($rawEnabled)
                        ? $rawEnabled
                        : in_array(strtolower(trim((string) $rawEnabled)), ['enabled','on','yes','true','1'], true);
                    $limit = $item['limit'] ?? $item['limit_value'] ?? null;

                    return [$key => $enabled === false
                        ? false
                        : (in_array($limit, [null, 'enabled'], true) ? $enabled : $limit)];
                })
                ->all();
        }

        $direct = collect($entitlements)
            ->map(function (mixed $grant): mixed {
                if (! is_array($grant)) {
                    return $grant;
                }

                if (array_key_exists('limit', $grant)) {
                    $rawEnabled = $grant['enabled'] ?? true;
                    $enabled = is_bool($rawEnabled)
                        ? $rawEnabled
                        : in_array(strtolower(trim((string) $rawEnabled)), ['enabled','on','yes','true','1'], true);
                    return $enabled === false
                        ? false
                        : (in_array($grant['limit'], [null, 'enabled'], true) ? $enabled : $grant['limit']);
                }

                $rawEnabled = $grant['enabled'] ?? $grant;
                if (is_bool($rawEnabled)) {
                    return $rawEnabled;
                }
                if (is_string($rawEnabled)) {
                    $normalized = strtolower(trim($rawEnabled));
                    if (in_array($normalized, ['enabled','on','yes','true','1'], true)) {
                        return true;
                    }
                    if (in_array($normalized, ['disabled','off','no','false','0'], true)) {
                        return false;
                    }
                }
                return $rawEnabled;
            })
            ->all();

        foreach (['entitlements', 'features', 'grants'] as $container) {
            if (isset($entitlements[$container]) && is_array($entitlements[$container])) {
                $nested = $this->normalizeEntitlements($entitlements[$container]);
                $direct = [...$direct, ...$nested];
            }
        }

        return $direct;
    }

    private function productCode(): string
    {
        return strtoupper((string) config('kernelbridge.product_code', 'ALIGNEX'));
    }

    private function businessUuid(Model $owner): string
    {
        if ($owner instanceof Organization && filled($owner->uuid)) {
            return $owner->uuid;
        }

        $existing = app(OrganizationLicenseEntitlements::class)->licenseFor($owner);

        if (filled($existing?->business_uuid)) {
            return $existing->business_uuid;
        }

        return Uuid::uuid5(
            Uuid::NAMESPACE_URL,
            'alignex-license-owner:'.$owner->getMorphClass().':'.$owner->getKey(),
        )->toString();
    }

    protected function client(?string $apiBaseUrl = null): PendingRequest
    {
        return Http::baseUrl(rtrim($apiBaseUrl ?: (string) config('kernelbridge.api_url'), '/'))
            ->connectTimeout(5)
            ->timeout(15)
            ->acceptJson()
            ->withHeaders(['X-KernelBridge-Product' => $this->productCode()])
            ->withToken((string) config('kernelbridge.api_token'));
    }

    private function failOnError(Response $response, string $field): void
    {
        if ($response->successful()) {
            return;
        }

        $message = $response->json('error.message')
            ?? $response->json('message')
            ?? collect($response->json('errors', []))->flatten()->first()
            ?? sprintf('KernelBridge request failed with HTTP %d.', $response->status());

        if ($response->status() === 401) {
            $message = 'KernelBridge rejected the configured API credential (HTTP 401). Verify KERNELBRIDGE_API_TOKEN is current and belongs to the configured KernelBridge environment.';
        }
        if ($response->status() === 403 && $message === 'This credential is restricted to installation licensing.') {
            $message = 'AlignEx is using an installation-only KernelBridge credential. Ask the deployment administrator to configure a product platform credential with the licensing:account-link scope in KERNELBRIDGE_API_TOKEN.';
        }
        if ($response->status() === 403
            && str_contains((string) $response->json('error.message'), 'insufficient_scope')) {
            $message = 'The configured KernelBridge API credential lacks the required licensing:account-link or entitlement scope. Configure a product-platform credential in KERNELBRIDGE_API_TOKEN.';
        }

        throw ValidationException::withMessages([$field => (string) $message]);
    }

    private function assertConfigured(string $field): void
    {
        if (trim((string) config('kernelbridge.api_token')) === '') {
            throw ValidationException::withMessages([$field => 'KernelBridge API credentials are not configured. Set KERNELBRIDGE_API_TOKEN.']);
        }
    }

    private function normalizeApiBaseUrl(string $platformUrl): string
    {
        $requested = parse_url(trim($platformUrl));

        if (! is_array($requested)) {
            throw ValidationException::withMessages([
                'platform_url' => 'Use an HTTPS domain URL, or an HTTP IP address with an explicit port.',
            ]);
        }

        $scheme = strtolower((string) ($requested['scheme'] ?? ''));
        $host = strtolower(trim((string) ($requested['host'] ?? ''), '[]'));
        $port = $requested['port'] ?? null;
        $isIpAddress = filter_var($host, FILTER_VALIDATE_IP) !== false;
        $isDomain = $host === 'localhost'
            || filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false;
        $validTransport = $scheme === 'https' && ($isIpAddress || $isDomain)
            || $scheme === 'http' && $isIpAddress && $port !== null;

        if (! $validTransport
            || isset($requested['user'])
            || isset($requested['pass'])
            || isset($requested['query'])
            || isset($requested['fragment'])
            || ! is_int($port) && $port !== null) {
            throw ValidationException::withMessages([
                'platform_url' => 'Use an HTTPS domain URL, or an HTTP IP address with an explicit port.',
            ]);
        }

        $renderHost = str_contains($host, ':') ? '['.$host.']' : $host;
        $baseUrl = $scheme.'://'.$renderHost.($port !== null ? ':'.$port : '');
        $path = trim((string) ($requested['path'] ?? ''), '/');

        if ($path === '') {
            $path = 'api/v1';
        } elseif (! str_ends_with($path, 'api/v1')) {
            $path .= '/api/v1';
        }

        return $baseUrl.'/'.$path;
    }
}

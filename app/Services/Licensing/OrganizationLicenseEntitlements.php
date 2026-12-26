<?php

namespace App\Services\Licensing;

use App\Models\Organization;
use App\Models\OrganizationLicenseAssociation;
use App\Support\PlanFeatures;
use Illuminate\Database\Eloquent\Model;

/**
 * Reads effective features and limits from the KernelBridge license projection.
 */
class OrganizationLicenseEntitlements
{
    public function licenseFor(?Model $owner): ?OrganizationLicenseAssociation
    {
        if (! $owner || ! $owner->exists) {
            return null;
        }

        $license = OrganizationLicenseAssociation::query()
            ->where('provider', 'kernelbridge')
            ->where('license_owner_type', $owner->getMorphClass())
            ->where('license_owner_id', $owner->getKey())
            ->first();

        if ($license) {
            return $license;
        }

        $organizationId = $owner instanceof Organization
            ? $owner->getKey()
            : $owner->getAttribute('organization_id');

        return $organizationId
            ? OrganizationLicenseAssociation::query()
                ->where('provider', 'kernelbridge')
                ->where('organization_id', $organizationId)
                ->first()
            : null;
    }

    public function isLicensed(?Model $owner): bool
    {
        return $this->licenseFor($owner) !== null;
    }

    public function isActive(?Model $owner): bool
    {
        return $this->licenseFor($owner)?->isActive() ?? false;
    }

    /**
     * @return array<string, bool>
     */
    public function features(OrganizationLicenseAssociation $license): array
    {
        $active = $license->isActive();
        $entitlements = (array) $license->entitlements;
        $framework = (array) $license->entitlement_framework;
        $frameworkGrants = (array) ($framework['grants'] ?? []);
        $aliases = (array) config('kernelbridge.feature_aliases', []);
        $catalogCapabilities = (array) config('entitlement_framework.feature_capabilities', []);

        return collect(PlanFeatures::labels())
            ->map(function (string $label, string $key) use ($active, $entitlements, $frameworkGrants, $aliases, $catalogCapabilities): bool {
                if (! $active) {
                    return false;
                }

                $catalogKey = $catalogCapabilities[$key] ?? null;
                if (is_string($catalogKey) && isset($frameworkGrants[$catalogKey])) {
                    $grant = $frameworkGrants[$catalogKey];
                    if (is_array($grant)
                        && ($grant['type'] ?? null) === 'capability') {
                        return ($grant['enabled'] ?? false) === true;
                    }
                }

                $value = $entitlements[$key] ?? null;

                if ($value === null && is_string($catalogCapabilities[$key] ?? null)) {
                    $value = $entitlements[$catalogCapabilities[$key]] ?? null;
                }

                if ($value === null) {
                    $alias = array_search($key, $aliases, true);
                    $value = $alias !== false ? ($entitlements[$alias] ?? null) : null;
                }

                if ($value === null && in_array($key, ['exam_package_import', 'result_package_export'], true)) {
                    $value = $entitlements['delivery_offline'] ?? null;
                }

                if ($value === null && $key === 'offline_activation') {
                    $limitKey = (string) config('kernelbridge.installation_limit_key', 'max_server_installations');
                    $limit = $entitlements[$limitKey] ?? $entitlements['max_server_installations'] ?? null;

                    return $limit === 'unlimited' || (is_numeric($limit) && (float) $limit > 0);
                }

                if (is_string($value)) {
                    $normalized = strtolower(trim($value));
                    if (in_array($normalized, ['enabled', 'on', 'yes', 'true'], true)) {
                        return true;
                    }
                    if (in_array($normalized, ['disabled', 'off', 'no', 'false'], true)) {
                        return false;
                    }
                }

                return filter_var($value, FILTER_VALIDATE_BOOLEAN);
            })
            ->all();
    }

    public function limit(OrganizationLicenseAssociation $license, string $key): int|float|null
    {
        $entitlements = (array) $license->entitlements;
        $framework = (array) $license->entitlement_framework;
        $frameworkGrants = (array) ($framework['grants'] ?? []);
        $catalogKey = 'alignex.limit.'.ltrim($key, '.');
        $keys = [$catalogKey, $key];

        if (isset($frameworkGrants[$catalogKey])) {
            $grant = $frameworkGrants[$catalogKey];
            if (is_array($grant) && ($grant['type'] ?? null) === 'limit') {
                return ($grant['state'] ?? null) === 'unlimited'
                    ? INF
                    : (is_numeric($grant['value'] ?? null) ? (float) $grant['value'] : null);
            }
        }

        $legacyAliases = [
            'max_exams' => 'max_exams_per_month',
            'max_candidates' => 'max_candidates',
            'max_server' => 'max_server_installations',
            'max_server_installations' => 'max_server_installations',
        ];
        if (isset($legacyAliases[$key])) {
            $keys[] = $legacyAliases[$key];
        }

        if ($key === 'max_server' || $key === (string) config('kernelbridge.installation_limit_key', 'max_server_installations')) {
            $keys[] = (string) config('kernelbridge.installation_limit_key', 'max_server_installations');
            $keys[] = 'alignex.limit.max_server';
            $keys[] = 'max_server_installations';
        }

        $value = null;
        foreach (array_unique($keys) as $entitlementKey) {
            if (array_key_exists($entitlementKey, $entitlements)) {
                $value = $entitlements[$entitlementKey];
                break;
            }
        }

        if ($value === null) {
            foreach (array_unique($keys) as $entitlementKey) {
                $value = data_get($entitlements, $entitlementKey);

                if ($value !== null) {
                    break;
                }
            }
        }

        if (is_array($value)) {
            if (array_key_exists('enabled', $value) && ! filter_var($value['enabled'], FILTER_VALIDATE_BOOLEAN)) {
                return 0;
            }

            $value = $value['limit'] ?? null;
        }

        if ($value === false) {
            return 0;
        }

        if ($value === 'unlimited') {
            return INF;
        }

        return is_numeric($value) ? (int) $value : null;
    }

    public function installationLimit(OrganizationLicenseAssociation $license): int|float
    {
        $limitKey = (string) config('kernelbridge.installation_limit_key', 'max_server_installations');
        $limit = $this->limit($license, $limitKey);
        if ($limit === null && $limitKey !== 'max_server_installations') {
            $limit = $this->limit($license, 'max_server_installations');
        }

        return $limit === null ? 1 : $limit;
    }
}

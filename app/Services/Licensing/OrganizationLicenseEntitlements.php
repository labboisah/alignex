<?php

namespace App\Services\Licensing;

use App\Models\Organization;
use App\Models\OrganizationLicenseAssociation;
use Illuminate\Database\Eloquent\Model;
use App\Support\PlanFeatures;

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

        return OrganizationLicenseAssociation::query()
            ->where('provider', 'kernelbridge')
            ->where(function ($query) use ($owner): void {
                $query->where(function ($ownerQuery) use ($owner): void {
                    $ownerQuery->where('license_owner_type', $owner->getMorphClass())
                        ->where('license_owner_id', $owner->getKey());
                });

                if ($owner instanceof Organization) {
                    $query->orWhere('organization_id', $owner->getKey());
                }
            })
            ->first();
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
        $aliases = (array) config('kernelbridge.feature_aliases', []);

        return collect(PlanFeatures::labels())
            ->map(function (string $label, string $key) use ($active, $entitlements, $aliases): bool {
                if (! $active) {
                    return false;
                }

                $value = $entitlements[$key] ?? null;

                if ($value === null) {
                    $alias = array_search($key, $aliases, true);
                    $value = $alias !== false ? ($entitlements[$alias] ?? null) : null;
                }

                if ($value === null && in_array($key, ['exam_package_import', 'result_package_export'], true)) {
                    $value = $entitlements['delivery_offline'] ?? null;
                }

                if ($value === null && $key === 'offline_activation') {
                    $limit = $entitlements['max_server_installations'] ?? null;
                    return $limit === 'unlimited' || (is_numeric($limit) && (float) $limit > 0);
                }

                return filter_var($value, FILTER_VALIDATE_BOOLEAN);
            })
            ->all();
    }

    public function limit(OrganizationLicenseAssociation $license, string $key): int|float|null
    {
        $value = data_get((array) $license->entitlements, $key);

        if ($value === 'unlimited') {
            return INF;
        }

        return is_numeric($value) ? (int) $value : null;
    }

    public function installationLimit(OrganizationLicenseAssociation $license): int|float
    {
        $limit = $this->limit($license, (string) config('kernelbridge.installation_limit_key', 'max_server_installations'));

        return $limit === null ? 1 : $limit;
    }
}

<?php

namespace App\Services;

use App\Models\CbtCenter;
use App\Models\Institution;
use App\Models\Organization;
use App\Models\OrganizationLicenseAssociation;
use App\Models\PricingPlan;
use App\Models\ProfessionalSchool;
use App\Models\SecondarySchool;
use App\Models\User;
use App\Services\Licensing\OrganizationLicenseEntitlements;
use App\Support\PlanFeatures;
use Illuminate\Database\Eloquent\Model;

class PlanFeatureService
{
    public function planForUser(User $user): ?PricingPlan
    {
        if ($user->institution_id !== null) {
            $institutionPlan = $this->planForOwner($user->institution);

            if ($institutionPlan) {
                return $institutionPlan;
            }

            $organizationPlan = $this->planForOwner($user->organization);

            if ($organizationPlan) {
                return $organizationPlan;
            }

            return PricingPlan::query()->where('slug', 'enterprise')->first();
        }

        $owner = $this->ownerForUser($user);

        return $this->planForOwner($owner);
    }

    public function hasFeature(User $user, string $feature): bool
    {
        $license = $this->licenseForUser($user);

        if ($user->isSuperAdmin()) {
            return $license?->isActive() && ($this->licenseFeatures($license)[$feature] ?? false);
        }

        if ($license) {
            return $this->licenseFeatures($license)[$feature] ?? false;
        }

        $plan = $this->planForUser($user);

        if (! $plan) {
            return false;
        }

        return (bool) data_get($plan->features ?? [], $feature, false);
    }

    /**
     * @return array<string, bool>
     */
    public function featuresForOwner(?Model $owner): array
    {
        $license = $this->licenseForOwner($owner);

        if ($license) {
            return $this->licenseFeatures($license);
        }

        $features = $this->planForOwner($owner)?->features ?? [];

        return collect(PlanFeatures::labels())
            ->map(fn (string $label, string $key): bool => (bool) ($features[$key] ?? false))
            ->all();
    }

    /**
     * @return array<string, bool>
     */
    public function featuresForUser(User $user): array
    {
        if ($user->isSuperAdmin()) {
            $license = $this->licenseForUser($user);

            return $license
                ? $this->licenseFeatures($license)
                : collect(PlanFeatures::labels())->map(fn (): bool => false)->all();
        }

        $license = $this->licenseForUser($user);

        if ($license) {
            return $this->licenseFeatures($license);
        }

        $features = $this->planForUser($user)?->features ?? [];

        return collect(PlanFeatures::labels())
            ->map(fn (string $label, string $key): bool => (bool) ($features[$key] ?? false))
            ->all();
    }

    /**
     * @return array{id: int|null, slug: string|null, name: string|null}
     */
    public function planSummaryForUser(User $user): array
    {
        if ($user->isSuperAdmin()) {
            $license = $this->licenseForUser($user);

            return [
                'id' => null,
                'slug' => $license ? strtolower((string) $license->product_code) : null,
                'name' => data_get($license?->provider_metadata, 'plan_name', 'No active plan'),
            ];
        }

        $plan = $this->planForUser($user);

        return [
            'id' => $plan?->id,
            'slug' => $plan?->slug,
            'name' => $plan?->name,
        ];
    }

    /**
     * @return array{id: int|null, slug: string|null, name: string|null}
     */
    public function planSummaryForOwner(?Model $owner): array
    {
        $license = $this->licenseForOwner($owner);
        if ($license) {
            return [
                'id' => null,
                'slug' => strtolower((string) $license->product_code),
                'name' => data_get($license->provider_metadata, 'plan_name'),
            ];
        }

        $plan = $this->planForOwner($owner);

        return [
            'id' => $plan?->id,
            'slug' => $plan?->slug,
            'name' => $plan?->name,
        ];
    }

    /**
     * Limit for the user's scope. A linked license is authoritative; otherwise the pricing plan applies.
     */
    public function limitForUser(User $user, string $key): int|float|null
    {
        return $this->limitForOwner($this->limitOwnerForUser($user), $key);
    }

    public function limitForOwner(?Model $owner, string $key): int|float|null
    {
        $license = $this->licenseForOwner($owner);

        if ($license) {
            return app(OrganizationLicenseEntitlements::class)->limit($license, $key);
        }

        $planLimitKey = $key === 'max_exams' ? 'max_exams_per_month' : $key;
        $value = data_get($this->planForOwner($owner)?->limits ?? [], $planLimitKey);

        return is_numeric($value) ? (int) $value : null;
    }

    public function limitOwnerForUser(User $user): ?Model
    {
        return $this->limitOwnerForOwner($this->licenseOwnerForUser($user));
    }

    public function limitOwnerForOwner(?Model $owner): ?Model
    {
        if (! $owner) {
            return null;
        }

        $license = $this->licenseForOwner($owner);

        if ($license) {
            return $license->licenseOwner ?? $license->organization ?? $owner;
        }

        if ($owner && $this->planForOwner($owner)) {
            return $owner;
        }

        if ($owner && method_exists($owner, 'organization')) {
            $owner->loadMissing('organization');

            if ($owner->organization && $this->planForOwner($owner->organization)) {
                return $owner->organization;
            }
        }

        return $owner;
    }

    public function licenseForUser(User $user): ?OrganizationLicenseAssociation
    {
        return $this->licenseForOwner($this->licenseOwnerForUser($user));
    }

    public function licenseOwnerForUser(User $user): ?Model
    {
        return $this->ownerForUser($user);
    }

    public function organizationForUser(User $user): ?Organization
    {
        $owner = $this->ownerForUser($user);

        if ($owner instanceof Organization) {
            return $owner;
        }

        if ($owner && method_exists($owner, 'organization')) {
            $owner->loadMissing('organization');

            return $owner->organization;
        }

        return null;
    }

    private function licenseForOwner(?Model $owner): ?OrganizationLicenseAssociation
    {
        return app(OrganizationLicenseEntitlements::class)->licenseFor($owner);
    }

    /**
     * @return array<string, bool>
     */
    private function licenseFeatures(OrganizationLicenseAssociation $license): array
    {
        return app(OrganizationLicenseEntitlements::class)->features($license);
    }

    private function ownerForUser(User $user): ?Model
    {
        if ($user->isSuperAdmin()) {
            $context = app(CurrentContextService::class)->current($user);

            if (! $context) {
                return null;
            }

            return match ($context['type']) {
                'organization' => Organization::query()->find($context['id']),
                'institution' => Institution::query()->find($context['id']),
                'secondary_school' => SecondarySchool::query()->find($context['id']),
                'professional_school' => ProfessionalSchool::query()->find($context['id']),
                'cbt_center' => CbtCenter::query()->find($context['id']),
                default => null,
            };
        }

        return match (true) {
            $user->organization_id !== null => $user->organization,
            $user->institution_id !== null => $user->institution,
            $user->secondary_school_id !== null => $user->secondarySchool,
            $user->professional_school_id !== null => $user->professionalSchool,
            $user->cbt_center_id !== null => $user->cbtCenter,
            $user->school_id !== null => $user->school,
            $user->center_id !== null => $user->center,
            default => null,
        };
    }

    private function planForOwner(?Model $owner): ?PricingPlan
    {
        if (! $owner) {
            return null;
        }

        if (method_exists($owner, 'pricingPlan')) {
            $owner->loadMissing('pricingPlan');

            $plan = $owner->getRelation('pricingPlan');

            if ($plan) {
                return $plan;
            }
        }

        if (method_exists($owner, 'organization')) {
            $owner->loadMissing('organization.pricingPlan');

            return $owner->organization?->pricingPlan;
        }

        return null;
    }
}

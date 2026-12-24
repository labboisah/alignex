<?php

namespace App\Services;

use App\Models\CbtCenter;
use App\Models\Center;
use App\Models\Institution;
use App\Models\Organization;
use App\Models\ProfessionalSchool;
use App\Models\School;
use App\Models\SecondarySchool;
use App\Models\User;
use Illuminate\Database\Eloquent\Model as EloquentModel;
use Illuminate\Support\Facades\Schema;

class ClientAppOwnerService
{
    public function currentForUser(User $user): ?EloquentModel
    {
        $context = app(CurrentContextService::class)->current($user);
        if (! $context) {
            return null;
        }

        $model = match ([$context['type'], $context['source'] ?? null]) {
            ['organization', null] => Organization::class,
            ['institution', null] => Institution::class,
            ['secondary_school', 'legacy_school'] => School::class,
            ['secondary_school', null] => SecondarySchool::class,
            ['professional_school', null] => ProfessionalSchool::class,
            ['cbt_center', 'legacy_center'] => Center::class,
            ['cbt_center', null] => CbtCenter::class,
            default => null,
        };

        return $model ? $model::query()->find($context['id']) : null;
    }

    public function type(EloquentModel $owner): string
    {
        return match (true) {
            $owner instanceof Organization => 'organization',
            $owner instanceof Institution => 'institution',
            $owner instanceof SecondarySchool => 'secondary_school',
            $owner instanceof ProfessionalSchool => 'professional_school',
            $owner instanceof CbtCenter => 'cbt_center',
            $owner instanceof School => 'school',
            $owner instanceof Center => 'center',
            default => throw new \LogicException('Unsupported client app integration owner.'),
        };
    }

    /**
     * @return array<string, int|string>
     */
    public function ownershipAttributes(EloquentModel $owner, string $table): array
    {
        $type = $this->type($owner);
        $column = $type.'_id';
        $attributes = [
            'owner_type' => $type,
            'owner_id' => $owner->getKey(),
        ];

        if (Schema::hasColumn($table, $column)) {
            $attributes[$column] = $owner->getKey();
        }

        return $attributes;
    }

    /**
     * @return array<string, int|string>
     */
    public function examOwnershipAttributes(EloquentModel $owner): array
    {
        $type = $this->type($owner);

        return [
            'exam_owner_type' => match ($type) {
                'school' => 'secondary_school',
                'center' => 'cbt_center',
                default => $type,
            },
            'exam_owner_id' => $owner->getKey(),
        ];
    }

    public function hasClientIntegrationEntitlement(EloquentModel $owner): bool
    {
        if ($owner->getAttribute('status') !== 'active') {
            return false;
        }

        $entitlements = app(\App\Services\Licensing\OrganizationLicenseEntitlements::class);
        $license = $entitlements->licenseFor($owner);

        return $license !== null
            && $license->isActive()
            && ($entitlements->features($license)['api_integration'] ?? false);
    }

    public function assertClientIntegrationEntitled(EloquentModel $owner): void
    {
        abort_unless($owner->getAttribute('status') === 'active', 409, 'Activate this entity before registering client apps.');

        $entitlements = app(\App\Services\Licensing\OrganizationLicenseEntitlements::class);
        $license = $entitlements->licenseFor($owner);
        abort_unless($license && $license->isActive(), 403, 'An active license is required before registering client apps.');
        abort_unless(
            $entitlements->features($license)['api_integration'] ?? false,
            403,
            'The active license does not include the API integration entitlement.',
        );
    }
}

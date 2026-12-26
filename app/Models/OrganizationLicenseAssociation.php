<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

#[Fillable(['organization_id', 'license_owner_type', 'license_owner_id', 'business_uuid', 'provider', 'product_code', 'license_uuid', 'subscription_uuid', 'status', 'expires_at', 'grace_expires_at', 'last_verified_at', 'entitlements', 'entitlement_revision', 'entitlement_framework', 'provider_metadata'])]
class OrganizationLicenseAssociation extends Model
{
    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'grace_expires_at' => 'datetime',
            'last_verified_at' => 'datetime',
            'entitlements' => 'array',
            'entitlement_framework' => 'array',
            'provider_metadata' => 'array',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function licenseOwner(): MorphTo
    {
        return $this->morphTo();
    }

    public function isActive(): bool
    {
        if (! in_array($this->status, (array) config('kernelbridge.active_statuses', []), true)) {
            return false;
        }

        $end = $this->grace_expires_at ?? $this->expires_at;

        return $end === null || $end->isFuture();
    }
}

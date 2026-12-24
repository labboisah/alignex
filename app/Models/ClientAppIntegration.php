<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

#[Fillable(['organization_id', 'owner_type', 'owner_id', 'created_by', 'client_id', 'name', 'platform', 'result_webhook_url', 'token_hash', 'token_prefix', 'webhook_secret', 'scopes', 'status', 'last_used_at', 'revoked_at'])]
#[Hidden(['token_hash', 'webhook_secret'])]
class ClientAppIntegration extends Model
{
    public const STATUS_ACTIVE = 'active';
    public const STATUS_REVOKED = 'revoked';

    public const SCOPES = [
        'exam-packages:publish',
        'delivery-status:read',
        'candidate-launch:issue',
        'results:receive',
    ];

    protected function casts(): array
    {
        return [
            'scopes' => 'array',
            'webhook_secret' => 'encrypted',
            'last_used_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function owner(): MorphTo
    {
        return $this->morphTo();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function packages(): HasMany
    {
        return $this->hasMany(ClientExamPackage::class);
    }

    public function candidateMappings(): HasMany
    {
        return $this->hasMany(ClientAppCandidateMapping::class);
    }

    public function hasScope(string $scope): bool
    {
        return in_array($scope, $this->scopes ?? [], true);
    }

}

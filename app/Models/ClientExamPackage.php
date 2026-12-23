<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'client_app_integration_id',
    'package_id',
    'revision',
    'content_hash',
    'external_exam_id',
    'exam_id',
    'status',
    'accepted_at',
])]
class ClientExamPackage extends Model
{
    public const STATUS_ACCEPTED = 'accepted';
    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_SUPERSEDED = 'superseded';

    protected function casts(): array
    {
        return [
            'revision' => 'integer',
            'accepted_at' => 'datetime',
        ];
    }

    public function integration(): BelongsTo
    {
        return $this->belongsTo(ClientAppIntegration::class, 'client_app_integration_id');
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    public function candidates(): HasMany
    {
        return $this->hasMany(ClientExamPackageCandidate::class);
    }
}

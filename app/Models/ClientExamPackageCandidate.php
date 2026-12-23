<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'client_exam_package_id',
    'external_candidate_id',
    'candidate_id',
    'attempt_id',
    'status',
    'launch_token_hash',
    'launch_token_expires_at',
    'launch_token_used_at',
])]
class ClientExamPackageCandidate extends Model
{
    protected function casts(): array
    {
        return [
            'launch_token_expires_at' => 'datetime',
            'launch_token_used_at' => 'datetime',
        ];
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(ClientExamPackage::class, 'client_exam_package_id');
    }

    public function candidate(): BelongsTo
    {
        return $this->belongsTo(Candidate::class);
    }

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(CandidateExamAttempt::class, 'attempt_id');
    }
}

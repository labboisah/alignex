<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AcademyExamPackage extends Model
{
    public function getRouteKeyName(): string
    {
        return 'package_id';
    }

    protected $fillable = [
        'package_id',
        'package_hash',
        'exam_id',
        'candidate_id',
        'attempt_id',
        'external_exam_id',
        'external_candidate_id',
        'academy_result_url',
        'academy_return_url',
        'status',
        'acknowledged_at',
        'started_at',
        'submitted_at',
        'expires_at',
        'launch_token_hash',
        'launch_token_expires_at',
        'launch_token_used_at',
    ];

    protected function casts(): array
    {
        return [
            'acknowledged_at' => 'datetime',
            'started_at' => 'datetime',
            'submitted_at' => 'datetime',
            'expires_at' => 'datetime',
            'launch_token_expires_at' => 'datetime',
            'launch_token_used_at' => 'datetime',
        ];
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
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

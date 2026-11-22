<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'owner_type',
    'owner_id',
    'organization_id',
    'institution_id',
    'faculty_id',
    'department_id',
    'school_id',
    'center_id',
    'secondary_school_id',
    'professional_school_id',
    'programme_id',
    'course_id',
    'cbt_center_id',
    'training_batch_id',
    'student_id',
    'user_id',
    'candidate_number',
    'first_name',
    'last_name',
    'email',
    'phone',
    'nin',
    'photo',
    'date_of_birth',
    'metadata',
    'status',
])]
class Candidate extends Model
{
    use HasFactory, HasUlids, SoftDeletes;

    public const STATUS_ACTIVE = 'active';
    public const STATUS_INACTIVE = 'inactive';
    public const STATUS_SUSPENDED = 'suspended';

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'metadata' => 'array',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function faculty(): BelongsTo
    {
        return $this->belongsTo(Faculty::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function secondarySchool(): BelongsTo
    {
        return $this->belongsTo(SecondarySchool::class);
    }

    public function professionalSchool(): BelongsTo
    {
        return $this->belongsTo(ProfessionalSchool::class);
    }

    public function cbtCenter(): BelongsTo
    {
        return $this->belongsTo(CbtCenter::class);
    }

    public function trainingBatch(): BelongsTo
    {
        return $this->belongsTo(TrainingBatch::class);
    }

    public function programme(): BelongsTo
    {
        return $this->belongsTo(Programme::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function center(): BelongsTo
    {
        return $this->belongsTo(Center::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(CandidateExamAttempt::class);
    }

    public function examSessions(): BelongsToMany
    {
        return $this->belongsToMany(ExamSession::class, 'exam_session_candidates')
            ->withTimestamps()
            ->withPivot(['exam_id']);
    }

    public function performanceProfiles(): HasMany
    {
        return $this->hasMany(CandidatePerformanceProfile::class);
    }

    public function assignedExams(): BelongsToMany
    {
        return $this->belongsToMany(Exam::class, 'exam_candidates')
            ->withPivot('status')
            ->withTimestamps();
    }

    public function candidateGroups(): BelongsToMany
    {
        return $this->belongsToMany(CandidateGroup::class, 'candidate_group_candidate')->withTimestamps();
    }
}

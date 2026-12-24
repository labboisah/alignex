<?php

namespace App\Services;

use App\Models\CbtCenter;
use App\Models\Center;
use App\Models\Course;
use App\Models\Department;
use App\Models\Exam;
use App\Models\Institution;
use App\Models\Organization;
use App\Models\ProfessionalSchool;
use App\Models\QuestionBank;
use App\Models\School;
use App\Models\SecondarySchool;
use App\Models\User;
use App\Services\Licensing\OrganizationLicenseEntitlements;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model as EloquentModel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use LogicException;

class EntitlementLimitService
{
    public function withinUserScope(User $user, \Closure $callback): mixed
    {
        return DB::transaction(function () use ($user, $callback): mixed {
            $this->lockUserScope($user);

            return $callback($this);
        });
    }

    public function withinOwnerScope(EloquentModel $owner, \Closure $callback): mixed
    {
        return DB::transaction(function () use ($owner, $callback): mixed {
            $this->lockOwner($owner);

            return $callback($this);
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function ownerForAttributes(array $attributes): ?EloquentModel
    {
        $type = $attributes['exam_owner_type'] ?? $attributes['owner_type'] ?? null;
        $id = $attributes['exam_owner_id'] ?? $attributes['owner_id'] ?? null;

        if (! $type || ! $id) {
            [$type, $id] = match (true) {
                ! empty($attributes['institution_id']) => ['institution', $attributes['institution_id']],
                ! empty($attributes['organization_id']) => ['organization', $attributes['organization_id']],
                ! empty($attributes['secondary_school_id']) => ['secondary_school', $attributes['secondary_school_id']],
                ! empty($attributes['professional_school_id']) => ['professional_school', $attributes['professional_school_id']],
                ! empty($attributes['cbt_center_id']) => ['cbt_center', $attributes['cbt_center_id']],
                ! empty($attributes['school_id']) => ['school', $attributes['school_id']],
                ! empty($attributes['center_id']) => ['center', $attributes['center_id']],
                default => [null, null],
            };
        }

        if (! $id) {
            return null;
        }

        return match ($type) {
            'organization' => Organization::query()->find($id),
            'institution' => Institution::query()->find($id),
            'secondary_school' => SecondarySchool::query()->find($id) ?? School::query()->find($id),
            'professional_school' => ProfessionalSchool::query()->find($id),
            'cbt_center' => CbtCenter::query()->find($id),
            'school' => School::query()->find($id),
            'center' => Center::query()->find($id),
            default => null,
        };
    }

    /**
     * Lock the account scope while a caller checks its current usage and writes new records.
     */
    public function lockUserScope(User $user): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Entitlement limits must be checked inside a database transaction.');
        }

        $owner = app(PlanFeatureService::class)->limitOwnerForUser($user);

        if ($owner?->exists) {
            DB::table($owner->getTable())
                ->where($owner->getKeyName(), $owner->getKey())
                ->lockForUpdate()
                ->first();
        }
    }

    /**
     * @param  class-string<EloquentModel>  $modelClass
     */
    public function countForUserScope(User $user, string $modelClass, ?\Closure $scope = null): int
    {
        $owner = app(PlanFeatureService::class)->limitOwnerForUser($user);

        if (! $owner) {
            return 0;
        }

        return $this->countForOwner($owner, $modelClass, $scope);
    }

    public function countForUserScopeInCurrentCalendarMonth(User $user, string $modelClass, string $key, ?\Closure $scope = null): int
    {
        $owner = app(PlanFeatureService::class)->limitOwnerForUser($user);

        if (! $owner) {
            return 0;
        }

        return $this->countForOwnerInCurrentCalendarMonth($owner, $modelClass, $key, $scope);
    }

    /**
     * @param  class-string<EloquentModel>  $modelClass
     */
    public function countForOwner(EloquentModel $owner, string $modelClass, ?\Closure $scope = null): int
    {
        $owner = app(PlanFeatureService::class)->limitOwnerForOwner($owner) ?? $owner;
        $query = $modelClass::query();
        $this->applyOwnerScope($query, $owner);

        if ($scope) {
            $scope($query);
        }

        return $query->count();
    }

    /**
     * @param  class-string<EloquentModel>  $modelClass
     */
    public function countForOwnerInCurrentCalendarMonth(
        EloquentModel $owner,
        string $modelClass,
        string $key,
        ?\Closure $scope = null,
    ): int {
        $owner = app(PlanFeatureService::class)->limitOwnerForOwner($owner) ?? $owner;
        $query = $modelClass::query();
        $this->applyOwnerScope($query, $owner);

        $definitions = (array) config('entitlement_framework.limit_capabilities', []);
        $definition = $definitions['alignex.limit.'.ltrim($key, '.')] ?? [];
        $period = (array) ($definition['period'] ?? []);
        $timezone = (string) ($period['time_zone'] ?? config('app.timezone', 'UTC'));
        $now = CarbonImmutable::now($timezone);
        $start = $now->startOfMonth()->setTimezone('UTC');
        $end = $now->addMonthNoOverflow()->startOfMonth()->setTimezone('UTC');

        $query->where('created_at', '>=', $start->format('Y-m-d H:i:s'))
            ->where('created_at', '<', $end->format('Y-m-d H:i:s'));

        if ($scope) {
            $scope($query);
        }

        return $query->count();
    }

    public function assertWithinLimit(
        User $user,
        string $key,
        int $current,
        int $requested = 1,
        string $attribute = 'limit',
        string $resource = 'records',
    ): void {
        $this->assertOwnerLimit(
            app(PlanFeatureService::class)->limitOwnerForUser($user),
            $key,
            $current,
            $requested,
            $attribute,
            $resource,
        );
    }

    public function assertWithinOwnerLimit(
        EloquentModel $owner,
        string $key,
        int $current,
        int $requested = 1,
        string $attribute = 'limit',
        string $resource = 'records',
    ): void {
        $this->assertOwnerLimit($owner, $key, $current, $requested, $attribute, $resource);
    }

    public function assertExamParticipantCount(Exam $exam, int $candidateCount): void
    {
        $owner = $this->ownerForExam($exam);
        $this->assertOwnerLimit($owner, 'max_exam_candidate', 0, $candidateCount, 'candidate_ids', 'candidates per exam');
    }

    public function lockQuestionBank(QuestionBank $questionBank): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Entitlement limits must be checked inside a database transaction.');
        }

        $questionBank->newQuery()
            ->whereKey($questionBank->getKey())
            ->lockForUpdate()
            ->firstOrFail();
    }

    public function assertQuestionBankQuestionCount(QuestionBank $questionBank, int $current, int $requested = 1): void
    {
        $this->assertOwnerLimit(
            $this->ownerForQuestionBank($questionBank),
            'max_bank_questions',
            $current,
            $requested,
            'question_bank_id',
            'questions in this question bank',
        );
    }

    public function assertCandidateCount(EloquentModel $owner, int $current, int $requested = 1): void
    {
        $this->assertOwnerLimit(
            $owner,
            'max_candidates',
            $current,
            $requested,
            'candidate',
            'candidates per calendar month',
        );
    }

    public function countForQuestionBankInCurrentCalendarMonth(QuestionBank $questionBank): int
    {
        $model = $questionBank->questions();
        $definitions = (array) config('entitlement_framework.limit_capabilities', []);
        $definition = $definitions['alignex.limit.max_bank_questions'] ?? [];
        $period = (array) ($definition['period'] ?? []);
        $timezone = (string) ($period['time_zone'] ?? config('app.timezone', 'UTC'));
        $now = CarbonImmutable::now($timezone);
        $start = $now->startOfMonth()->setTimezone('UTC');
        $end = $now->addMonthNoOverflow()->startOfMonth()->setTimezone('UTC');

        return $model
            ->where('created_at', '>=', $start->format('Y-m-d H:i:s'))
            ->where('created_at', '<', $end->format('Y-m-d H:i:s'))
            ->count();
    }

    public function lockOwner(?EloquentModel $owner): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Entitlement limits must be checked inside a database transaction.');
        }

        $owner = $owner ? app(PlanFeatureService::class)->limitOwnerForOwner($owner) : null;

        if ($owner?->exists) {
            DB::table($owner->getTable())
                ->where($owner->getKeyName(), $owner->getKey())
                ->lockForUpdate()
                ->first();
        }
    }

    public function lockExamScope(Exam $exam): void
    {
        $this->lockOwner($this->ownerForExam($exam));
    }

    private function assertOwnerLimit(
        ?EloquentModel $owner,
        string $key,
        int $current,
        int $requested,
        string $attribute,
        string $resource,
    ): void {
        $owner = $owner ? app(PlanFeatureService::class)->limitOwnerForOwner($owner) : null;
        $limit = app(PlanFeatureService::class)->limitForOwner($owner, $key);

        if ($limit === null) {
            $license = app(OrganizationLicenseEntitlements::class)->licenseFor($owner);

            if ($license?->isActive()) {
                throw ValidationException::withMessages([
                    $attribute => "Your active KernelBridge license does not include the {$key} limit entitlement.",
                ]);
            }

            return;
        }

        if (is_infinite((float) $limit)) {
            return;
        }

        if ($current + $requested > $limit) {
            $maximum = number_format((float) $limit, 0, '.', ',');

            throw ValidationException::withMessages([
                $attribute => "Your license allows a maximum of {$maximum} {$resource}.",
            ]);
        }
    }

    private function ownerForExam(Exam $exam): ?EloquentModel
    {
        $type = $exam->effectiveOwnerType();
        $id = $exam->exam_owner_id ?? $exam->owner_id ?? match ($type) {
            Exam::OWNER_ORGANIZATION => $exam->organization_id,
            Exam::OWNER_INSTITUTION => $exam->institution_id,
            Exam::OWNER_SECONDARY_SCHOOL => $exam->secondary_school_id ?? $exam->school_id,
            Exam::OWNER_PROFESSIONAL_SCHOOL => $exam->professional_school_id,
            Exam::OWNER_CBT_CENTER => $exam->cbt_center_id ?? $exam->center_id,
            default => null,
        };

        if (! $id) {
            return null;
        }

        return match ($type) {
            Exam::OWNER_ORGANIZATION => Organization::query()->find($id),
            Exam::OWNER_INSTITUTION => Institution::query()->find($id),
            Exam::OWNER_SECONDARY_SCHOOL => SecondarySchool::query()->find($id) ?? School::query()->find($id),
            Exam::OWNER_PROFESSIONAL_SCHOOL => ProfessionalSchool::query()->find($id),
            Exam::OWNER_CBT_CENTER => CbtCenter::query()->find($id),
            default => null,
        };
    }

    private function ownerForQuestionBank(QuestionBank $questionBank): ?EloquentModel
    {
        $type = $questionBank->owner_type;
        $id = $questionBank->owner_id;

        if (! $type || ! $id) {
            [$type, $id] = match (true) {
                $questionBank->institution_id !== null => ['institution', $questionBank->institution_id],
                $questionBank->organization_id !== null => ['organization', $questionBank->organization_id],
                $questionBank->secondary_school_id !== null => ['secondary_school', $questionBank->secondary_school_id],
                $questionBank->professional_school_id !== null => ['professional_school', $questionBank->professional_school_id],
                $questionBank->cbt_center_id !== null => ['cbt_center', $questionBank->cbt_center_id],
                $questionBank->school_id !== null => ['school', $questionBank->school_id],
                $questionBank->center_id !== null => ['center', $questionBank->center_id],
                default => [null, null],
            };
        }

        if (! $id) {
            return null;
        }

        return match ($type) {
            'organization' => Organization::query()->find($id),
            'institution' => Institution::query()->find($id),
            'secondary_school' => SecondarySchool::query()->find($id) ?? School::query()->find($id),
            'professional_school' => ProfessionalSchool::query()->find($id),
            'cbt_center' => CbtCenter::query()->find($id),
            'school' => School::query()->find($id),
            'center' => Center::query()->find($id),
            default => null,
        };
    }

    private function applyOwnerScope(Builder $query, EloquentModel $owner): void
    {
        $table = $query->getModel()->getTable();
        $organizationId = $owner instanceof Organization
            ? $owner->getKey()
            : $owner->getAttribute('organization_id');

        if ($owner instanceof Organization && Schema::hasColumn($table, 'organization_id')) {
            $query->where('organization_id', $owner->getKey());

            return;
        }

        if ($owner instanceof Organization && in_array($query->getModel()::class, [Course::class, Department::class], true)) {
            $query->where(function (Builder $scope) use ($organizationId): void {
                if ($scope->getModel() instanceof Course) {
                    $scope->whereHas('institution', fn (Builder $relation) => $relation->where('organization_id', $organizationId))
                        ->orWhereHas('professionalSchool', fn (Builder $relation) => $relation->where('organization_id', $organizationId));
                } else {
                    $scope->whereHas('institution', fn (Builder $relation) => $relation->where('organization_id', $organizationId));
                }
            });

            return;
        }

        $column = match (true) {
            $owner instanceof Organization => 'organization_id',
            $owner instanceof Institution => 'institution_id',
            $owner instanceof SecondarySchool => 'secondary_school_id',
            $owner instanceof ProfessionalSchool => 'professional_school_id',
            $owner instanceof CbtCenter => 'cbt_center_id',
            $owner instanceof School => 'school_id',
            $owner instanceof Center => 'center_id',
            default => null,
        };
        $ownerType = match (true) {
            $owner instanceof Organization => 'organization',
            $owner instanceof Institution => 'institution',
            $owner instanceof SecondarySchool => 'secondary_school',
            $owner instanceof ProfessionalSchool => 'professional_school',
            $owner instanceof CbtCenter => 'cbt_center',
            $owner instanceof School => 'school',
            $owner instanceof Center => 'center',
            default => null,
        };

        $hasColumn = $column && Schema::hasColumn($table, $column);
        $hasOwnerPair = Schema::hasColumn($table, 'owner_type') && Schema::hasColumn($table, 'owner_id');

        if (! $hasColumn && ! $hasOwnerPair) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->where(function (Builder $scope) use ($hasColumn, $column, $owner, $hasOwnerPair, $ownerType): void {
            if ($hasColumn) {
                $scope->where($column, $owner->getKey());
            }

            if ($hasOwnerPair && $ownerType) {
                $method = $hasColumn ? 'orWhere' : 'where';
                $scope->{$method}(fn (Builder $ownerScope) => $ownerScope
                    ->where('owner_type', $ownerType)
                    ->where('owner_id', $owner->getKey()));
            }
        });
    }
}

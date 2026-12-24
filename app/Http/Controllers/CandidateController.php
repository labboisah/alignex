<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCandidateRequest;
use App\Http\Requests\UpdateCandidateRequest;
use App\Http\Resources\CandidateResource;
use App\Http\Resources\ExamResource;
use App\Models\Candidate;
use App\Models\CandidateGroup;
use App\Models\Center;
use App\Models\Department;
use App\Models\Exam;
use App\Models\Organization;
use App\Models\School;
use App\Models\Student;
use App\Models\StudentGroup;
use App\Services\CurrentContextService;
use App\Services\EntitlementLimitService;
use App\Services\ExamParticipantAssignmentService;
use App\Services\RecordDeletionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CandidateController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Candidate::class);

        return Inertia::render('Candidates/Index', [
            'candidates' => CandidateResource::collection(
                $this->scopedCandidates($request)
                    ->with(['organization', 'school', 'center'])
                    ->with(['institution', 'department'])
                    ->withCount('assignedExams')
                    ->latest()
                    ->get()
            ),
            'exams' => ExamResource::collection($this->scopedExams($request)->with('examType')->latest()->get()),
            'candidateGroups' => $this->candidateGroupOptions($request),
            'departments' => $this->departmentOptions($request),
            'importReport' => $request->session()->get('candidate_import_report'),
            'can' => ['create' => $request->user()->can('create', Candidate::class)],
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', Candidate::class);

        return Inertia::render('Candidates/Create', [
            ...$this->formOptions($request),
        ]);
    }

    public function store(StoreCandidateRequest $request): RedirectResponse
    {
        $candidate = $this->persistCandidate($request);

        return redirect()->route('candidates.show', $candidate)->with('success', 'Candidate created.');
    }

    public function show(Candidate $candidate): Response
    {
        Gate::authorize('view', $candidate);

        return Inertia::render('Candidates/Show', [
            'candidate' => CandidateResource::make($candidate->load(['organization', 'school', 'center', 'assignedExams.examType'])),
        ]);
    }

    public function edit(Request $request, Candidate $candidate): Response
    {
        Gate::authorize('update', $candidate);

        return Inertia::render('Candidates/Edit', [
            'candidate' => CandidateResource::make($candidate->load(['organization', 'school', 'center'])),
            ...$this->formOptions($request),
        ]);
    }

    public function update(UpdateCandidateRequest $request, Candidate $candidate): RedirectResponse
    {
        $this->persistCandidate($request, $candidate);

        return redirect()->route('candidates.show', $candidate)->with('success', 'Candidate updated.');
    }

    public function destroy(Candidate $candidate): RedirectResponse
    {
        Gate::authorize('delete', $candidate);

        app(RecordDeletionService::class)->delete($candidate);

        return back()->with('success', 'Candidate deleted.');
    }

    public function template(): StreamedResponse
    {
        Gate::authorize('create', Candidate::class);

        return response()->streamDownload(function (): void {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['full_name', 'registration_number', 'email', 'phone', 'date_of_birth', 'status']);
            fputcsv($output, ['Ada Okafor', 'REG-001', 'ada@example.com', '08030000000', '2008-04-12', 'active']);
            fclose($output);
        }, 'candidate_import_template.csv', ['Content-Type' => 'text/csv']);
    }

    public function import(Request $request): RedirectResponse
    {
        Gate::authorize('create', Candidate::class);

        $data = $request->validate([
            'candidate_group_id' => ['required', 'exists:candidate_groups,id'],
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:4096'],
        ]);

        $candidateGroup = $this->scopedCandidateGroups($request)->whereKey($data['candidate_group_id'])->firstOrFail();
        $tenant = $this->tenantForCandidateGroup($candidateGroup);
        $rows = $this->csvRows($request->file('file')->getRealPath());
        $created = [];
        $failed = [];
        $duplicates = [];
        $seen = [];
        $limits = app(EntitlementLimitService::class);
        $owner = $limits->ownerForAttributes($tenant);
        if ($owner) {
            $limits->withinOwnerScope($owner, function () use ($limits, $owner, $rows): void {
                $limits->assertCandidateCount(
                    $owner,
                    $limits->countForOwnerInCurrentCalendarMonth($owner, Candidate::class, 'max_candidates'),
                    count($rows),
                );
            });
        }

        foreach ($rows as $index => $row) {
            $line = $index + 2;
            $registrationNumber = strtoupper(trim((string) ($row['registration_number'] ?? '')));

            try {
                if ($registrationNumber === '') {
                    throw ValidationException::withMessages(['registration_number' => 'Registration number is required.']);
                }

                $duplicateKey = implode(':', [$tenant['organization_id'] ?? '', $tenant['institution_id'] ?? '', $tenant['department_id'] ?? '', $tenant['school_id'] ?? '', $tenant['center_id'] ?? '', $tenant['cbt_center_id'] ?? '', $registrationNumber]);

                if (isset($seen[$duplicateKey])) {
                    $duplicates[] = ['row' => $line, 'registration_number' => $registrationNumber, 'reason' => 'Duplicate in uploaded file.'];

                    continue;
                }

                $seen[$duplicateKey] = true;

                if ($this->candidateExists($tenant, $registrationNumber)) {
                    $duplicates[] = ['row' => $line, 'registration_number' => $registrationNumber, 'reason' => 'Candidate already exists.'];

                    continue;
                }

                $fullName = trim((string) ($row['full_name'] ?? trim((string) ($row['first_name'] ?? '').' '.(string) ($row['last_name'] ?? ''))));
                [$firstName, $lastName] = $this->splitFullName($fullName);

                validator([
                    'full_name' => $fullName,
                    'status' => filled($row['status'] ?? null) ? strtolower(trim((string) $row['status'])) : Candidate::STATUS_ACTIVE,
                    'email' => $row['email'] ?? null,
                    'date_of_birth' => $row['date_of_birth'] ?? null,
                ], [
                    'full_name' => ['required', 'string', 'max:255'],
                    'status' => [Rule::in([Candidate::STATUS_ACTIVE, Candidate::STATUS_INACTIVE, Candidate::STATUS_SUSPENDED])],
                    'email' => ['nullable', 'email'],
                    'date_of_birth' => ['nullable', 'date'],
                ])->validate();

                $candidate = Candidate::create([
                    ...$tenant,
                    'candidate_number' => $registrationNumber,
                    'first_name' => $firstName,
                    'last_name' => $lastName,
                    'email' => filled($row['email'] ?? null) ? trim((string) $row['email']) : null,
                    'phone' => filled($row['phone'] ?? null) ? trim((string) $row['phone']) : null,
                    'date_of_birth' => filled($row['date_of_birth'] ?? null) ? $row['date_of_birth'] : null,
                    'status' => filled($row['status'] ?? null) ? strtolower(trim((string) $row['status'])) : Candidate::STATUS_ACTIVE,
                    'metadata' => ['source' => 'csv_import'],
                ]);

                $candidateGroup->candidates()->syncWithoutDetaching([$candidate->id]);

                $created[] = ['row' => $line, 'registration_number' => $registrationNumber, 'name' => trim($candidate->first_name.' '.$candidate->last_name)];
            } catch (\Throwable $exception) {
                $failed[] = ['row' => $line, 'registration_number' => $registrationNumber ?: 'N/A', 'reason' => $exception instanceof ValidationException ? $exception->errors()[array_key_first($exception->errors())][0] : $exception->getMessage()];
            }
        }

        $report = [
            'successful' => $created,
            'failed' => $failed,
            'duplicates' => $duplicates,
            'error_report_url' => $this->writeErrorReport([...$failed, ...$duplicates]),
        ];

        return back()
            ->with('success', count($created).' candidates imported into '.$candidateGroup->name.'.')
            ->with('candidate_import_report', $report);
    }

    public function assignments(Request $request): Response
    {
        Gate::authorize('viewAny', Candidate::class);

        $exam = $request->filled('exam_id')
            ? $this->scopedExams($request)->whereKey($request->exam_id)->first()
            : $this->scopedExams($request)->latest()->first();

        return Inertia::render('Candidates/Assignments', [
            'exams' => ExamResource::collection($this->scopedExams($request)->with('examType')->latest()->get()),
            'selectedExam' => $exam ? ExamResource::make($exam->load('examType')) : null,
            'candidates' => CandidateResource::collection($this->scopedCandidates($request)->with(['organization', 'school', 'center'])->withCount('assignedExams')->orderBy('last_name')->get()),
            'assignedCandidates' => $exam ? CandidateResource::collection($exam->candidates()->with(['organization', 'school', 'center'])->withCount('assignedExams')->orderBy('last_name')->get()) : ['data' => []],
            'studentGroups' => $exam?->effectiveOwnerType() === Exam::OWNER_SECONDARY_SCHOOL ? $this->secondaryStudentGroups($request, $exam) : [],
            'assignedStudents' => $exam?->effectiveOwnerType() === Exam::OWNER_SECONDARY_SCHOOL ? $this->assignedStudents($exam) : [],
        ]);
    }

    public function assign(Request $request): RedirectResponse
    {
        Gate::authorize('create', Candidate::class);

        $data = $request->validate([
            'exam_id' => ['required', 'exists:exams,id'],
            'candidate_ids' => ['sometimes', 'array', 'min:1'],
            'candidate_ids.*' => ['required', 'exists:candidates,id'],
            'student_group_id' => ['sometimes', 'required', 'exists:student_groups,id'],
        ]);

        $exam = $this->scopedExams($request)->whereKey($data['exam_id'])->firstOrFail();

        if ($exam->effectiveOwnerType() === Exam::OWNER_SECONDARY_SCHOOL) {
            $request->validate(['student_group_id' => ['required', 'exists:student_groups,id']]);
            $group = $this->secondaryStudentGroupScope($request, $exam)->whereKey($data['student_group_id'])->firstOrFail();
            $studentIds = $group->students()->pluck('students.id')->map(fn ($id) => (string) $id)->all();

            app(ExamParticipantAssignmentService::class)->syncStudents($exam, $studentIds);
            $exam->forceFill([
                'settings' => [
                    ...($exam->settings ?? []),
                    'secondary_student_group_id' => $group->id,
                    'secondary_student_ids' => $studentIds,
                ],
            ])->save();

            return back()->with('success', count($studentIds).' students assigned from '.$group->name.'.');
        }

        $request->validate([
            'candidate_ids' => ['required', 'array', 'min:1'],
            'candidate_ids.*' => ['required', 'exists:candidates,id'],
        ]);

        $candidateIds = $this->scopedCandidates($request)->whereIn('id', $data['candidate_ids'])->pluck('id');

        DB::transaction(function () use ($exam, $candidateIds): void {
            $limits = app(EntitlementLimitService::class);
            $limits->lockExamScope($exam);
            $existingCount = $exam->candidates()->count();
            $alreadyAssignedCount = $exam->candidates()->whereIn('candidates.id', $candidateIds)->count();
            $limits->assertExamParticipantCount($exam, $existingCount + $candidateIds->count() - $alreadyAssignedCount);

            foreach ($candidateIds as $candidateId) {
                $exam->candidates()->syncWithoutDetaching([
                    $candidateId => ['status' => 'assigned'],
                ]);
            }
        });

        return back()->with('success', $candidateIds->count().' candidates assigned.');
    }

    public function unassign(Request $request, Exam $exam, Candidate $candidate): RedirectResponse
    {
        Gate::authorize('update', $exam);
        Gate::authorize('update', $candidate);

        $exam->candidates()->detach($candidate->id);

        return back()->with('success', 'Candidate removed from exam.');
    }

    public function errorReport(string $filename): mixed
    {
        Gate::authorize('create', Candidate::class);

        $path = 'candidate-import-errors/'.basename($filename);
        abort_unless(Storage::exists($path), 404);

        return Storage::download($path);
    }

    private function persistCandidate(StoreCandidateRequest|UpdateCandidateRequest $request, ?Candidate $candidate = null): Candidate
    {
        $data = $request->validated();
        $tenant = $candidate
            ? [
                'organization_id' => $candidate->organization_id,
                'institution_id' => $candidate->institution_id,
                'faculty_id' => $candidate->faculty_id,
                'department_id' => $candidate->department_id,
                'school_id' => $candidate->school_id,
                'center_id' => $candidate->center_id,
            ]
            : $this->tenantFor($request, $data);
        $metadata = $candidate?->metadata ?? [];
        [$firstName, $lastName] = $this->splitFullName($data['full_name'] ?? trim(($data['first_name'] ?? '').' '.($data['last_name'] ?? '')));

        if ($request->hasFile('photo')) {
            $metadata['photo_path'] = $request->file('photo')->store('candidate-photos', 'public');
        }

        $payload = [
            ...$tenant,
            'candidate_number' => strtoupper($data['registration_number']),
            'first_name' => $firstName,
            'last_name' => $lastName,
            'email' => $data['email'] ?? null,
            'phone' => $data['phone'] ?? null,
            'date_of_birth' => $data['date_of_birth'] ?? null,
            'metadata' => $metadata,
            'status' => $data['status'],
        ];

        if ($candidate) {
            $candidate->update($payload);

            return $candidate;
        }

        $candidate = DB::transaction(function () use ($payload, $tenant): Candidate {
            $limits = app(EntitlementLimitService::class);
            $owner = $limits->ownerForAttributes($tenant);

            if ($owner) {
                $limits->lockOwner($owner);
                $limits->assertCandidateCount(
                    $owner,
                    $limits->countForOwnerInCurrentCalendarMonth($owner, Candidate::class, 'max_candidates'),
                );
            }

            return Candidate::create($payload);
        });

        return $candidate;
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function splitFullName(string $fullName): array
    {
        $parts = preg_split('/\s+/', trim($fullName), 2) ?: [];

        return [
            $parts[0] ?? '',
            $parts[1] ?? '',
        ];
    }

    private function scopedCandidates(Request $request)
    {
        $user = $request->user();
        $organization = $request->route('organization');
        $institutionId = $this->institutionId($request);
        $departmentId = $request->query('department_id');

        return Candidate::query()
            ->when($request->query('scope') === 'autoboot', fn ($query) => $query->whereHas('organization', fn ($organization) => $organization->where('code', 'AUTOBOOT-SYNTHETIC')))
            ->when($organization, fn ($query) => $query->where('organization_id', $organization->id))
            ->when($institutionId, fn ($query) => $query->where('institution_id', $institutionId))
            ->when(! $institutionId, fn ($query) => $query->whereNull('institution_id'))
            ->when($departmentId && $institutionId, fn ($query) => $query->where('department_id', $departmentId))
            ->when($user->isInstitutionLecturer(), fn ($query) => $query->where('department_id', $user->department_id))
            ->when(! $user->isSuperAdmin() && $user->organization_id, fn ($query) => $query->where('organization_id', $user->organization_id))
            ->when(! $user->isSuperAdmin() && $user->school_id, fn ($query) => $query->where('school_id', $user->school_id))
            ->when(! $user->isSuperAdmin() && $user->center_id, fn ($query) => $query->where('center_id', $user->center_id))
            ->when(! $user->isSuperAdmin() && $user->secondary_school_id, fn ($query) => $query->where('secondary_school_id', $user->secondary_school_id))
            ->when(! $user->isSuperAdmin() && $user->professional_school_id, fn ($query) => $query->where('professional_school_id', $user->professional_school_id))
            ->when(! $user->isSuperAdmin() && $user->cbt_center_id, fn ($query) => $query->where('cbt_center_id', $user->cbt_center_id));
    }

    private function scopedExams(Request $request)
    {
        $user = $request->user();
        $organization = $request->route('organization');
        $institutionId = $this->institutionId($request);

        return Exam::query()
            ->when($request->query('scope') === 'autoboot', fn ($query) => $query->whereHas('organization', fn ($organization) => $organization->where('code', 'AUTOBOOT-SYNTHETIC')))
            ->when($organization, fn ($query) => $query->where('organization_id', $organization->id))
            ->when($institutionId, fn ($query) => $query->where('institution_id', $institutionId))
            ->when(! $institutionId, fn ($query) => $query->whereNull('institution_id'))
            ->when(! $user->isSuperAdmin() && $user->organization_id, fn ($query) => $query->where('organization_id', $user->organization_id))
            ->when(! $user->isSuperAdmin() && $user->school_id, fn ($query) => $query->where('school_id', $user->school_id))
            ->when(! $user->isSuperAdmin() && $user->center_id, fn ($query) => $query->where('center_id', $user->center_id))
            ->when(! $user->isSuperAdmin() && $user->secondary_school_id, fn ($query) => $query->where('secondary_school_id', $user->secondary_school_id))
            ->when(! $user->isSuperAdmin() && $user->professional_school_id, fn ($query) => $query->where('professional_school_id', $user->professional_school_id))
            ->when(! $user->isSuperAdmin() && $user->cbt_center_id, fn ($query) => $query->where('cbt_center_id', $user->cbt_center_id));
    }

    private function secondaryStudentGroups(Request $request, Exam $exam): array
    {
        return $this->secondaryStudentGroupScope($request, $exam)
            ->with(['schoolClass:id,name', 'students.schoolClass:id,name'])
            ->withCount('students')
            ->orderBy('name')
            ->get()
            ->map(fn (StudentGroup $group) => [
                'id' => $group->id,
                'name' => $group->name,
                'class_name' => $group->schoolClass?->name,
                'students_count' => $group->students_count,
                'students' => $group->students->map(fn (Student $student) => $this->studentAssignmentRow($student))->values(),
            ])
            ->all();
    }

    private function secondaryStudentGroupScope(Request $request, Exam $exam)
    {
        $user = $request->user();

        return StudentGroup::query()
            ->whereHas('schoolClass', fn ($query) => $query
                ->when($exam->secondary_school_id, fn ($scope) => $scope->where('secondary_school_id', $exam->secondary_school_id))
                ->when($exam->school_id, fn ($scope) => $scope->where('school_id', $exam->school_id))
                ->when(! $user->isSuperAdmin() && $user->secondary_school_id, fn ($scope) => $scope->where('secondary_school_id', $user->secondary_school_id))
                ->when(! $user->isSuperAdmin() && $user->school_id, fn ($scope) => $scope->where('school_id', $user->school_id)));
    }

    private function assignedStudents(Exam $exam): array
    {
        $studentIds = $exam->participants()
            ->where('participant_type', 'student')
            ->pluck('participant_id')
            ->all();

        return Student::query()
            ->whereIn('id', $studentIds)
            ->with('schoolClass:id,name')
            ->orderBy('admission_number')
            ->get()
            ->map(fn (Student $student) => $this->studentAssignmentRow($student))
            ->all();
    }

    private function studentAssignmentRow(Student $student): array
    {
        return [
            'id' => $student->id,
            'full_name' => trim($student->first_name.' '.$student->last_name),
            'registration_number' => $student->admission_number,
            'class_name' => $student->schoolClass?->name,
            'status' => $student->status,
        ];
    }

    private function tenantFor(Request $request, array $data): array
    {
        $user = $request->user();

        if ($user->isOrganizationAdmin() || ($user->isExaminer() && $user->organization_id)) {
            return ['organization_id' => $user->organization_id, 'school_id' => null, 'center_id' => null];
        }

        if ($this->institutionId($request)) {
            $department = Department::query()
                ->whereKey($data['department_id'] ?? null)
                ->where('institution_id', $this->institutionId($request))
                ->first();

            if (! $department) {
                throw ValidationException::withMessages(['department_id' => 'Choose a department within this institution.']);
            }

            return [
                'organization_id' => $department->institution?->organization_id,
                'institution_id' => $department->institution_id,
                'faculty_id' => $department->faculty_id,
                'department_id' => $department->id,
                'school_id' => null,
                'center_id' => null,
            ];
        }

        if ($request->route('organization') && $user->isSuperAdmin()) {
            return ['organization_id' => $request->route('organization')->id, 'school_id' => null, 'center_id' => null];
        }

        if ($user->isSchoolAdmin() || ($user->isExaminer() && $user->school_id)) {
            return ['organization_id' => null, 'school_id' => $user->school_id, 'center_id' => null];
        }

        if ($user->isCenterAdmin() || ($user->isExaminer() && $user->center_id)) {
            return ['organization_id' => null, 'school_id' => null, 'center_id' => $user->center_id];
        }

        $tenant = ['organization_id' => $data['organization_id'] ?: null, 'school_id' => $data['school_id'] ?: null, 'center_id' => $data['center_id'] ?: null];

        if ($user->isSuperAdmin() && collect($tenant)->filter(fn ($value) => filled($value))->count() === 1) {
            return $tenant;
        }

        throw ValidationException::withMessages(['organization_id' => 'Choose exactly one organization, school, or center scope.']);
    }

    private function tenantForExam(Exam $exam): array
    {
        return [
            'organization_id' => $exam->organization_id,
            'institution_id' => $exam->institution_id,
            'department_id' => $exam->department_id,
            'school_id' => $exam->school_id,
            'center_id' => $exam->center_id,
        ];
    }

    private function tenantForCandidateGroup(CandidateGroup $candidateGroup): array
    {
        if ($candidateGroup->cbt_center_id) {
            return [
                'owner_type' => Exam::OWNER_CBT_CENTER,
                'owner_id' => $candidateGroup->cbt_center_id,
                'organization_id' => $candidateGroup->organization_id,
                'school_id' => null,
                'center_id' => null,
                'cbt_center_id' => $candidateGroup->cbt_center_id,
            ];
        }

        if ($candidateGroup->institution_id) {
            return [
                'owner_type' => Exam::OWNER_INSTITUTION,
                'owner_id' => $candidateGroup->institution_id,
                'organization_id' => $candidateGroup->organization_id,
                'institution_id' => $candidateGroup->institution_id,
                'faculty_id' => $candidateGroup->faculty_id,
                'department_id' => $candidateGroup->department_id,
                'school_id' => null,
                'center_id' => null,
            ];
        }

        return [
            'organization_id' => $candidateGroup->organization_id,
            'school_id' => null,
            'center_id' => null,
        ];
    }

    private function candidateExists(array $tenant, string $registrationNumber): bool
    {
        return Candidate::query()
            ->where('candidate_number', $registrationNumber)
            ->when($tenant['organization_id'] ?? null, fn ($query, $organizationId) => $query->where('organization_id', $organizationId))
            ->when($tenant['institution_id'] ?? null, fn ($query, $institutionId) => $query->where('institution_id', $institutionId))
            ->when($tenant['department_id'] ?? null, fn ($query, $departmentId) => $query->where('department_id', $departmentId))
            ->when($tenant['school_id'] ?? null, fn ($query, $schoolId) => $query->where('school_id', $schoolId))
            ->when($tenant['center_id'] ?? null, fn ($query, $centerId) => $query->where('center_id', $centerId))
            ->when($tenant['cbt_center_id'] ?? null, fn ($query, $centerId) => $query->where('cbt_center_id', $centerId))
            ->exists();
    }

    private function scopedCandidateGroups(Request $request)
    {
        $user = $request->user();
        $institutionId = $this->institutionId($request);

        return CandidateGroup::query()
            ->when($request->query('scope') === 'autoboot', fn ($query) => $query->whereHas('organization', fn ($organization) => $organization->where('code', 'AUTOBOOT-SYNTHETIC')))
            ->when($institutionId, fn ($query) => $query->where('institution_id', $institutionId))
            ->when(! $institutionId, fn ($query) => $query->whereNull('institution_id'))
            ->when($request->query('department_id') && $institutionId, fn ($query) => $query->where('department_id', $request->query('department_id')))
            ->when($user->isInstitutionLecturer(), fn ($query) => $query->where('department_id', $user->department_id))
            ->when(! $user->isSuperAdmin() && $user->organization_id, fn ($query) => $query->where('organization_id', $user->organization_id))
            ->when(! $user->isSuperAdmin() && $user->cbt_center_id, fn ($query) => $query->where('cbt_center_id', $user->cbt_center_id))
            ->when(! $user->isSuperAdmin() && ! $user->cbt_center_id, fn ($query) => $query->whereNull('cbt_center_id'));
    }

    private function candidateGroupOptions(Request $request)
    {
        return $this->scopedCandidateGroups($request)
            ->where('status', CandidateGroup::STATUS_ACTIVE)
            ->orderBy('name')
            ->get(['id', 'department_id', 'name', 'code'])
            ->map(fn (CandidateGroup $group) => [
                'id' => $group->id,
                'department_id' => $group->department_id,
                'department_name' => $group->department?->name,
                'name' => $group->name,
                'code' => $group->code,
            ]);
    }

    private function formOptions(Request $request): array
    {
        return [
            'organizations' => $request->user()->isSuperAdmin()
                ? Organization::query()->when($request->query('scope') === 'autoboot', fn ($query) => $query->where('code', 'AUTOBOOT-SYNTHETIC'))->orderBy('name')->get(['id', 'name', 'code'])
                : [],
            'schools' => $request->user()->isSuperAdmin() ? School::query()->orderBy('name')->get(['id', 'name', 'code']) : [],
            'centers' => $request->user()->isSuperAdmin() ? Center::query()->orderBy('name')->get(['id', 'name', 'code']) : [],
            'departments' => $this->departmentOptions($request),
            'statuses' => [
                ['value' => Candidate::STATUS_ACTIVE, 'label' => 'Active'],
                ['value' => Candidate::STATUS_INACTIVE, 'label' => 'Inactive'],
                ['value' => Candidate::STATUS_SUSPENDED, 'label' => 'Suspended'],
            ],
        ];
    }

    private function institutionId(Request $request): ?int
    {
        $user = $request->user();
        $context = app(CurrentContextService::class)->current($user);

        return (($context['type'] ?? null) === 'institution' ? (int) $context['id'] : null)
            ?? ($user->institution_id ? (int) $user->institution_id : null);
    }

    private function departmentOptions(Request $request): array
    {
        $institutionId = $this->institutionId($request);

        if (! $institutionId) {
            return [];
        }

        return Department::query()
            ->where('institution_id', $institutionId)
            ->when($request->user()->isInstitutionLecturer(), fn ($query) => $query->whereKey($request->user()->department_id))
            ->orderBy('name')
            ->get(['id', 'name', 'code'])
            ->map(fn (Department $department) => [
                'id' => $department->id,
                'name' => $department->name,
                'code' => $department->code,
            ])
            ->all();
    }

    /**
     * @return array<int, array<string, string>>
     */
    private function csvRows(string $path): array
    {
        $handle = fopen($path, 'r');
        $headers = array_map(fn ($header) => str($header)->lower()->trim()->replace(' ', '_')->toString(), fgetcsv($handle) ?: []);
        $rows = [];

        while (($values = fgetcsv($handle)) !== false) {
            if (count(array_filter($values, fn ($value) => filled($value))) === 0) {
                continue;
            }

            $rows[] = array_combine($headers, array_pad($values, count($headers), '')) ?: [];
        }

        fclose($handle);

        return $rows;
    }

    private function writeErrorReport(array $rows): ?string
    {
        if ($rows === []) {
            return null;
        }

        $filename = 'candidate_import_errors_'.now()->format('Ymd_His').'.csv';
        $path = 'candidate-import-errors/'.$filename;
        $content = "row,registration_number,reason\n";

        foreach ($rows as $row) {
            $content .= implode(',', array_map(fn ($value) => '"'.str_replace('"', '""', (string) $value).'"', [$row['row'], $row['registration_number'], $row['reason']]))."\n";
        }

        Storage::put($path, $content);

        return route('candidates.import-errors', ['filename' => $filename]);
    }
}

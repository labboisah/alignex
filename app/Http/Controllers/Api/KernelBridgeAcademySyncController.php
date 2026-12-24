<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Candidate;
use App\Models\Exam;
use App\Models\ExamType;
use App\Models\Organization;
use App\Models\User;
use App\Services\EntitlementLimitService;
use App\Services\ExamParticipantAssignmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class KernelBridgeAcademySyncController extends Controller
{
    public function candidate(Request $request): JsonResponse
    {
        $this->authorizeSignature($request);
        $data = $request->validate([
            'organization_id' => ['nullable', 'integer'],
            'candidate.external_id' => ['required', 'string', 'max:100'],
            'candidate.candidate_number' => ['required', 'string', 'max:100'],
            'candidate.first_name' => ['required', 'string', 'max:100'],
            'candidate.last_name' => ['required', 'string', 'max:100'],
            'candidate.email' => ['nullable', 'email', 'max:255'],
            'candidate.phone' => ['nullable', 'string', 'max:30'],
            'candidate.status' => ['nullable', 'in:active,inactive,suspended'],
        ]);

        $organizationId = $data['organization_id']
            ?? (int) config('kernelbridge.academy_organization_id');
        if (! $organizationId) {
            throw ValidationException::withMessages([
                'organization_id' => 'KERNELBRIDGE_ACADEMY_ORGANIZATION_ID is required.',
            ]);
        }
        $organization = Organization::query()->findOrFail($organizationId);
        $candidateData = $data['candidate'];

        $candidate = DB::transaction(function () use ($organization, $candidateData) {
            $candidate = Candidate::query()->updateOrCreate(
                [
                    'organization_id' => $organization->id,
                    'candidate_number' => $candidateData['candidate_number'],
                ],
                [
                    'owner_type' => Exam::OWNER_ORGANIZATION,
                    'owner_id' => $organization->id,
                    'first_name' => $candidateData['first_name'],
                    'last_name' => $candidateData['last_name'],
                    'email' => $candidateData['email'] ?? null,
                    'phone' => $candidateData['phone'] ?? null,
                    'status' => $candidateData['status'] ?? Candidate::STATUS_ACTIVE,
                    'metadata' => [
                        'source' => 'kernelbridge_academy',
                        'external_id' => $candidateData['external_id'],
                    ],
                ],
            );

            return $candidate;
        });

        return response()->json([
            'candidate' => [
                'id' => $candidate->id,
                'candidate_number' => $candidate->candidate_number,
                'external_id' => $candidateData['external_id'],
            ],
        ]);
    }

    public function exam(Request $request, ExamParticipantAssignmentService $assignment): JsonResponse
    {
        $this->authorizeSignature($request);
        $data = $request->validate([
            'organization_id' => ['nullable', 'integer'],
            'exam.external_id' => ['required', 'string', 'max:100'],
            'exam.code' => ['required', 'string', 'max:100'],
            'exam.title' => ['required', 'string', 'max:255'],
            'exam.exam_category' => ['required', 'in:assessment,recruitment,certification,professional,practice,general,terminal'],
            'exam.exam_mode' => ['required', 'in:traditional,adaptive'],
            'exam.delivery_mode' => ['required', 'in:online,offline,hybrid'],
            'exam.starts_at' => ['required', 'date'],
            'exam.ends_at' => ['required', 'date', 'after:exam.starts_at'],
            'exam.duration_minutes' => ['required', 'integer', 'min:1'],
            'exam.attempt_limit' => ['nullable', 'integer', 'min:1'],
            'exam.candidate_alignex_ids' => ['nullable', 'array'],
            'exam.candidate_alignex_ids.*' => ['required', 'string', 'max:26'],
        ]);

        $organizationId = $data['organization_id']
            ?? (int) config('kernelbridge.academy_organization_id');
        if (! $organizationId) {
            throw ValidationException::withMessages([
                'organization_id' => 'KERNELBRIDGE_ACADEMY_ORGANIZATION_ID is required.',
            ]);
        }
        $organization = Organization::query()->findOrFail($organizationId);
        $examData = $data['exam'];
        $examType = ExamType::query()->firstOrCreate(
            ['code' => 'general'],
            ['name' => 'General', 'status' => ExamType::STATUS_ACTIVE],
        );
        $creatorId = (int) (config('kernelbridge.academy_sync_user_id')
            ?: User::query()->where('role', 'super_admin')->value('id')
            ?: User::query()->value('id'));
        if (! $creatorId) {
            throw ValidationException::withMessages([
                'exam' => 'AlignEx has no portal user available for the integration sync.',
            ]);
        }

        $exam = DB::transaction(function () use ($organization, $examType, $creatorId, $examData) {
            $limits = app(EntitlementLimitService::class);
            $limits->lockOwner($organization);
            $examCode = strtoupper($examData['code']);

            if (! Exam::query()->where('code', $examCode)->exists()) {
                $limits->assertWithinOwnerLimit(
                    $organization,
                    'max_exams',
                    $limits->countForOwnerInCurrentCalendarMonth($organization, Exam::class, 'max_exams'),
                    attribute: 'exam',
                    resource: 'exams',
                );
            }

            $exam = Exam::query()->updateOrCreate(
                ['code' => $examCode],
                [
                    'organization_id' => $organization->id,
                    'owner_type' => Exam::OWNER_ORGANIZATION,
                    'owner_id' => $organization->id,
                    'exam_owner_type' => Exam::OWNER_ORGANIZATION,
                    'exam_owner_id' => $organization->id,
                    'exam_type_id' => $examType->id,
                    'created_by' => $creatorId,
                    'title' => $examData['title'],
                    'mode' => $examData['exam_mode'],
                    'exam_mode' => $examData['exam_mode'],
                    'exam_category' => $examData['exam_category'],
                    'delivery_mode' => $examData['delivery_mode'],
                    'starts_at' => $examData['starts_at'],
                    'ends_at' => $examData['ends_at'],
                    'duration_minutes' => $examData['duration_minutes'],
                    'total_marks' => 0,
                    'pass_mark' => 0,
                    'timezone' => config('app.timezone', 'UTC'),
                    'status' => Exam::STATUS_SCHEDULED,
                    'settings' => [
                        'shuffle_questions' => false,
                        'shuffle_options' => false,
                        'participant_candidate_ids' => $examData['candidate_alignex_ids'] ?? [],
                        'kernelbridge_academy' => [
                            'external_id' => $examData['external_id'],
                        ],
                    ],
                ],
            );

            $assignment = $examData['candidate_alignex_ids'] ?? [];
            $assignment = app(ExamParticipantAssignmentService::class)->syncCandidates($exam, $assignment);

            return $exam;
        });

        return response()->json([
            'exam' => [
                'id' => $exam->id,
                'code' => $exam->code,
                'external_id' => $examData['external_id'],
            ],
        ]);
    }

    private function authorizeSignature(Request $request): void
    {
        $secret = (string) config('kernelbridge.academy_integration_secret');
        $signature = (string) $request->header('X-KernelBridge-Signature');
        if ($secret === '' || ! preg_match('/^t=(\d+),v1=([a-f0-9]{64})$/', $signature, $match)) {
            abort(401);
        }
        if (abs(time() - (int) $match[1]) > 300) {
            abort(401);
        }
        $valid = hash_equals(
            hash_hmac('sha256', $match[1].'.'.$request->getContent(), $secret),
            $match[2],
        );
        abort_unless($valid, 401);
    }
}

<?php

namespace App\Services;

use App\Models\AcademyExamPackage;
use App\Models\Candidate;
use App\Models\CandidateExamAttempt;
use App\Models\CandidatePaper;
use App\Models\Exam;
use App\Models\ExamParticipant;
use App\Models\ExamSubject;
use App\Models\ExamType;
use App\Models\Organization;
use App\Models\Question;
use App\Models\QuestionBank;
use App\Models\QuestionOption;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AcademyExamPackageService
{
    public function acknowledge(array $payload): AcademyExamPackage
    {
        $packageId = (string) ($payload['package_id'] ?? '');
        if ($packageId === '') {
            throw ValidationException::withMessages(['package_id' => 'A package ID is required.']);
        }

        $organizationId = (int) (config('kernelbridge.academy_organization_id') ?: 0);
        if (! $organizationId) {
            throw ValidationException::withMessages([
                'organization_id' => 'KERNELBRIDGE_ACADEMY_ORGANIZATION_ID is required.',
            ]);
        }

        $organization = Organization::query()->findOrFail($organizationId);
        $examData = $payload['exam'];
        $candidateData = $payload['candidate'];
        $questionsData = $payload['questions'];
        $packageHash = (string) $payload['package_hash'];
        unset($payload['package_hash']);
        $computedPackageHash = hash('sha256', json_encode(
            $payload,
            JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
        ));
        if (! hash_equals($computedPackageHash, $packageHash)) {
            abort(422, 'The package hash does not match its content.');
        }
        $payload['package_hash'] = $packageHash;

        return DB::transaction(function () use (
            $packageId,
            $organization,
            $examData,
            $candidateData,
            $questionsData,
            $packageHash,
        ): AcademyExamPackage {
            $existing = AcademyExamPackage::query()->where('package_id', $packageId)->first();
            if ($existing) {
                if (! hash_equals($existing->package_hash, $packageHash)) {
                    abort(409, 'A package ID cannot be reused with different content.');
                }

                return $existing;
            }

            $limits = app(EntitlementLimitService::class);
            $limits->lockOwner($organization);

            $existingCandidate = Candidate::query()
                ->where('organization_id', $organization->id)
                ->where('candidate_number', $candidateData['candidate_number'])
                ->exists();
            if (! $existingCandidate) {
                $limits->assertCandidateCount(
                    $organization,
                    $limits->countForOwnerInCurrentCalendarMonth($organization, Candidate::class, 'max_candidates'),
                );
            }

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
                    'status' => Candidate::STATUS_ACTIVE,
                    'metadata' => [
                        'source' => 'kernelbridge_academy',
                        'external_id' => $candidateData['external_id'],
                    ],
                ],
            );

            $examType = ExamType::query()->firstOrCreate(
                ['code' => 'general'],
                ['name' => 'General', 'status' => ExamType::STATUS_ACTIVE],
            );
            $creatorId = (int) (config('kernelbridge.academy_sync_user_id')
                ?: User::query()->where('role', 'super_admin')->value('id')
                ?: User::query()->value('id'));
            if (! $creatorId) {
                throw ValidationException::withMessages(['exam' => 'No AlignEx integration administrator is configured.']);
            }

            $examCode = strtoupper($examData['code']);
            $existingExam = Exam::query()->where('code', $examCode)->first();
            if (! $existingExam) {
                $limits->assertWithinOwnerLimit(
                    $organization,
                    'max_exams',
                    $limits->countForOwnerInCurrentCalendarMonth($organization, Exam::class, 'max_exams'),
                    attribute: 'exam',
                    resource: 'exams',
                );
            }
            $settings = array_replace_recursive(
                $existingExam?->settings ?? [],
                [
                    'kernelbridge_academy' => [
                        'external_id' => $examData['external_id'],
                        'attempt_limit' => (int) $examData['attempt_limit'],
                    ],
                ],
            );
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
                    'mode' => Exam::MODE_TRADITIONAL,
                    'exam_mode' => Exam::MODE_TRADITIONAL,
                    'exam_category' => Exam::CATEGORY_ASSESSMENT,
                    'delivery_mode' => 'online',
                    'starts_at' => $examData['starts_at'],
                    'ends_at' => $examData['ends_at'],
                    'duration_minutes' => $examData['duration_minutes'],
                    'pass_mark' => 0,
                    'timezone' => config('app.timezone', 'Africa/Lagos'),
                    'status' => Exam::STATUS_ACTIVE,
                    'settings' => [
                        ...$settings,
                        'shuffle_questions' => false,
                        'shuffle_options' => false,
                        'allow_back_navigation' => true,
                        'participant_candidate_ids' => array_values(array_unique([
                            ...data_get($settings, 'participant_candidate_ids', []),
                            $candidate->id,
                        ])),
                    ],
                ],
            );

            $subjectCode = 'KBA-'.substr(preg_replace('/[^A-Z0-9]/', '', strtoupper($examData['title'])) ?: 'EXAM', 0, 20);
            if (! Subject::query()->where('organization_id', $organization->id)->where('code', $subjectCode)->exists()) {
                $limits->assertWithinOwnerLimit(
                    $organization,
                    'max_subjects',
                    $limits->countForOwner($organization, Subject::class),
                    attribute: 'package_id',
                    resource: 'subjects',
                );
            }
            $subject = Subject::query()->updateOrCreate(
                [
                    'organization_id' => $organization->id,
                    'code' => $subjectCode,
                ],
                [
                    'owner_type' => Exam::OWNER_ORGANIZATION,
                    'owner_id' => $organization->id,
                    'name' => $examData['title'],
                    'description' => 'KernelBridge Academy package',
                    'status' => Subject::STATUS_ACTIVE,
                ],
            );
            $bankCode = 'KBA-PKG-'.$examData['external_id'];
            if (! QuestionBank::query()->where('organization_id', $organization->id)->where('code', $bankCode)->exists()) {
                $limits->assertWithinOwnerLimit(
                    $organization,
                    'max_banks',
                    $limits->countForOwnerInCurrentCalendarMonth($organization, QuestionBank::class, 'max_banks'),
                    attribute: 'package_id',
                    resource: 'question banks',
                );
            }
            $bank = QuestionBank::query()->updateOrCreate(
                [
                    'organization_id' => $organization->id,
                    'code' => $bankCode,
                ],
                [
                    'owner_type' => Exam::OWNER_ORGANIZATION,
                    'owner_id' => $organization->id,
                    'subject_id' => $subject->id,
                    'created_by' => $creatorId,
                    'name' => $examData['title'].' Package',
                    'status' => QuestionBank::STATUS_ACTIVE,
                ],
            );

            $attemptCount = CandidateExamAttempt::withTrashed()
                ->where('candidate_id', $candidate->id)
                ->where('exam_id', $exam->id)
                ->count();
            if ($attemptCount >= (int) $examData['attempt_limit']) {
                throw ValidationException::withMessages([
                    'package_id' => 'The candidate has reached the exam attempt limit.',
                ]);
            }
            if (CandidateExamAttempt::withTrashed()
                ->where('candidate_id', $candidate->id)
                ->where('exam_id', $exam->id)
                ->whereIn('status', [
                    CandidateExamAttempt::STATUS_NOT_STARTED,
                    CandidateExamAttempt::STATUS_IN_PROGRESS,
                ])
                ->exists()) {
                throw ValidationException::withMessages([
                    'package_id' => 'The candidate already has an open attempt for this exam.',
                ]);
            }

            $candidateAlreadyAssigned = $exam->candidates()->whereKey($candidate->id)->exists();
            $limits->assertWithinOwnerLimit(
                $organization,
                'max_exam_candidate',
                $exam->candidates()->count(),
                $candidateAlreadyAssigned ? 0 : 1,
                'candidate',
                'candidates per exam',
            );

            $externalQuestionIds = collect($questionsData)->pluck('external_id')->all();
            $existingExternalQuestionIds = $externalQuestionIds === []
                ? []
                : Question::query()
                    ->where('question_bank_id', $bank->id)
                    ->whereIn('scoring_metadata->kernelbridge_external_id', $externalQuestionIds)
                    ->pluck('scoring_metadata->kernelbridge_external_id')
                    ->all();
            $limits->assertWithinOwnerLimit(
                $organization,
                'max_bank_questions',
                $limits->countForQuestionBankInCurrentCalendarMonth($bank),
                count(array_diff($externalQuestionIds, $existingExternalQuestionIds)),
                'questions',
                'questions in this question bank',
            );

            $totalMarksCents = 0;
            foreach ($questionsData as $index => $questionData) {
                $question = Question::query()
                    ->where('question_bank_id', $bank->id)
                    ->where('subject_id', $subject->id)
                    ->where('scoring_metadata->kernelbridge_external_id', $questionData['external_id'])
                    ->first();
                $questionAttributes = [
                    'created_by' => $creatorId,
                    'question_type' => $questionData['question_type'],
                    'marks' => (string) $questionData['marks'],
                    'negative_marks' => 0,
                    'status' => Question::STATUS_APPROVED,
                    'difficulty' => 'medium',
                    'stem' => $questionData['prompt'],
                    'scoring_metadata' => [
                        'kernelbridge_external_id' => $questionData['external_id'],
                    ],
                ];
                if ($question) {
                    $question->update($questionAttributes);
                } else {
                    $question = Question::query()->create([
                        'question_bank_id' => $bank->id,
                        'subject_id' => $subject->id,
                        ...$questionAttributes,
                    ]);
                }
                foreach ($questionData['options'] as $optionIndex => $optionData) {
                    QuestionOption::query()->updateOrCreate(
                        [
                            'question_id' => $question->id,
                            'external_id' => $optionData['external_id'],
                        ],
                        [
                            'label' => chr(65 + $optionIndex),
                            'option_text' => $optionData['text'],
                            'display_order' => $optionIndex + 1,
                            'is_correct' => (bool) $optionData['is_correct'],
                        ],
                    );
                }
                [$whole, $fraction] = array_pad(explode('.', (string) $questionData['marks'], 2), 2, '0');
                $totalMarksCents += ((int) $whole * 100) + (int) str_pad(substr($fraction, 0, 2), 2, '0');
            }
            $totalMarks = sprintf('%d.%02d', intdiv($totalMarksCents, 100), $totalMarksCents % 100);

            ExamSubject::query()->updateOrCreate(
                [
                    'exam_id' => $exam->id,
                    'subject_id' => $subject->id,
                ],
                [
                    'question_bank_id' => $bank->id,
                    'display_order' => 1,
                    'question_count' => count($questionsData),
                    'marks_per_question' => count($questionsData) > 0
                        ? sprintf(
                            '%d.%02d',
                            intdiv(
                                intdiv($totalMarksCents * 2 + count($questionsData), count($questionsData) * 2),
                                100,
                            ),
                            intdiv($totalMarksCents * 2 + count($questionsData), count($questionsData) * 2) % 100,
                        )
                        : '0.00',
                    'total_marks' => $totalMarks,
                    'selection_rules' => ['package_question_external_ids' => collect($questionsData)->pluck('external_id')->all()],
                ],
            );

            $exam->forceFill(['total_marks' => $totalMarks])->save();
            $exam->candidates()->syncWithoutDetaching([$candidate->id => ['status' => ExamParticipant::STATUS_ASSIGNED]]);
            $participant = ExamParticipant::query()->updateOrCreate(
                [
                    'exam_id' => $exam->id,
                    'participant_type' => ExamParticipant::TYPE_CANDIDATE,
                    'participant_id' => $candidate->id,
                ],
                ['status' => ExamParticipant::STATUS_ASSIGNED],
            );
            $attempt = CandidateExamAttempt::query()->updateOrCreate(
                [
                    'candidate_id' => $candidate->id,
                    'exam_id' => $exam->id,
                    'attempt_number' => $attemptCount + 1,
                ],
                [
                    'exam_participant_id' => $participant->id,
                    'participant_type' => ExamParticipant::TYPE_CANDIDATE,
                    'participant_id' => $candidate->id,
                    'access_code_hash' => Hash::make(Str::random(32)),
                    'status' => CandidateExamAttempt::STATUS_NOT_STARTED,
                    'total_questions' => count($questionsData),
                    'total_marks' => $totalMarks,
                ],
            );

            $questions = $bank->questions()->where('subject_id', $subject->id)->orderBy('created_at')->get();
            $packageQuestionIds = collect($questionsData)->pluck('external_id')->all();
            $orderedQuestions = $questions->filter(
                fn (Question $question) => in_array(
                    data_get($question->scoring_metadata, 'kernelbridge_external_id'),
                    $packageQuestionIds,
                    true,
                ),
            )->values();
            foreach ($orderedQuestions as $index => $question) {
                CandidatePaper::query()->updateOrCreate(
                    [
                        'attempt_id' => $attempt->id,
                        'question_id' => $question->id,
                    ],
                    [
                        'exam_participant_id' => $participant->id,
                        'question_order' => $index + 1,
                        'option_order' => $question->options()->orderBy('display_order')->pluck('id')->values()->all(),
                        'marks' => (float) $question->marks,
                    ],
                );
            }

            $package = AcademyExamPackage::query()->create([
                'package_id' => $packageId,
                'package_hash' => $packageHash,
                'exam_id' => $exam->id,
                'candidate_id' => $candidate->id,
                'attempt_id' => $attempt->id,
                'external_exam_id' => $examData['external_id'],
                'external_candidate_id' => $candidateData['external_id'],
                'academy_result_url' => $examData['result_url'],
                'academy_return_url' => $examData['return_url'],
                'status' => 'acknowledged',
                'acknowledged_at' => now(),
                'expires_at' => $examData['ends_at'],
            ]);

            $launchUrl = rtrim((string) config('app.url'), '/').'/exam/login';

            $package->setRelation('exam', $exam);
            $package->setRelation('candidate', $candidate);
            $package->setRelation('attempt', $attempt);

            return $package;
        });
    }
}

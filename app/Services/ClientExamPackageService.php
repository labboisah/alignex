<?php

namespace App\Services;

use App\Models\Candidate;
use App\Models\CandidateExamAttempt;
use App\Models\CandidatePaper;
use App\Models\ClientAppCandidateMapping;
use App\Models\ClientAppIntegration;
use App\Models\ClientExamPackage;
use App\Models\ClientExamPackageCandidate;
use App\Models\Exam;
use App\Models\ExamParticipant;
use App\Models\ExamSubject;
use App\Models\ExamType;
use App\Models\Question;
use App\Models\QuestionBank;
use App\Models\QuestionOption;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use JsonException;

class ClientExamPackageService
{
    /**
     * @param  array<string, mixed>  $payload
     * @return array{package: ClientExamPackage, created: bool}
     */
    public function publish(ClientAppIntegration $integration, array $payload): array
    {
        $content = $payload;
        unset($content['package_hash']);
        $computedHash = $this->contentHash($content);
        $providedHash = (string) ($payload['package_hash'] ?? '');
        if (! hash_equals($computedHash, $providedHash)) {
            abort(422, 'The package hash does not match the canonical package content.');
        }

        try {
            return DB::transaction(function () use ($integration, $payload, $providedHash): array {
                $existing = ClientExamPackage::query()
                    ->where('client_app_integration_id', $integration->id)
                    ->where('package_id', $payload['package_id'])
                    ->where('revision', $payload['revision'])
                    ->lockForUpdate()
                    ->first();

                if ($existing) {
                    $this->assertSameContent($existing, $providedHash);

                    return ['package' => $existing, 'created' => false];
                }

                $package = $this->importPackage($integration, $payload, $providedHash);

                return ['package' => $package, 'created' => true];
            }, 3);
        } catch (QueryException $exception) {
            $existing = ClientExamPackage::query()
                ->where('client_app_integration_id', $integration->id)
                ->where('package_id', $payload['package_id'])
                ->where('revision', $payload['revision'])
                ->first();

            if (! $existing) {
                throw $exception;
            }

            $this->assertSameContent($existing, $providedHash);

            return ['package' => $existing, 'created' => false];
        }
    }

    /**
     * @param  array<string, mixed>  $content
     *
     * @throws JsonException
     */
    public function contentHash(array $content): string
    {
        return hash('sha256', json_encode(
            $this->canonicalize($content),
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        ));
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function importPackage(ClientAppIntegration $integration, array $payload, string $contentHash): ClientExamPackage
    {
        $organization = $integration->organization;
        abort_unless($organization && $organization->status === 'active', 403, 'The integration organization is inactive.');
        $creator = $integration->creator
            ?? $organization->users()->where('role', User::ROLE_ORGANIZATION_ADMIN)->first()
            ?? User::query()->where('role', User::ROLE_SUPER_ADMIN)->first();
        if (! $creator) {
            throw ValidationException::withMessages([
                'integration' => 'An active AlignEx administrator is required before this organization can publish exams.',
            ]);
        }

        $limits = app(EntitlementLimitService::class);
        $limits->lockOwner($organization);
        $limits->assertWithinOwnerLimit(
            $organization,
            'max_exams',
            $limits->countForOwnerInCurrentCalendarMonth($organization, Exam::class, 'max_exams'),
            attribute: 'exam',
            resource: 'exams',
        );
        $limits->assertWithinOwnerLimit(
            $organization,
            'max_banks',
            $limits->countForOwnerInCurrentCalendarMonth($organization, QuestionBank::class, 'max_banks'),
            attribute: 'package_id',
            resource: 'question banks',
        );
        $limits->assertWithinOwnerLimit(
            $organization,
            'max_subjects',
            $limits->countForOwner($organization, Subject::class),
            attribute: 'package_id',
            resource: 'subjects',
        );
        $limits->assertWithinOwnerLimit(
            $organization,
            'max_exam_candidate',
            0,
            count($payload['candidates']),
            'candidates',
            'candidates per exam',
        );
        $limits->assertCandidateCount(
            $organization,
            $limits->countForOwnerInCurrentCalendarMonth($organization, Candidate::class, 'max_candidates'),
            count($payload['candidates']),
        );
        $limits->assertWithinOwnerLimit(
            $organization,
            'max_bank_questions',
            0,
            count($payload['questions']),
            'questions',
            'questions in this question bank',
        );

        $previousPackages = ClientExamPackage::query()
            ->where('client_app_integration_id', $integration->id)
            ->where('package_id', $payload['package_id'])
            ->lockForUpdate()
            ->get();
        if ($previousPackages->contains(fn (ClientExamPackage $previous) => $previous->revision >= $payload['revision'])) {
            abort(409, 'A package revision must be greater than every previously published revision.');
        }
        foreach ($previousPackages as $previous) {
            $hasStartedAttempt = $previous->candidates()
                ->whereHas('attempt', fn ($query) => $query
                    ->whereNotNull('started_at')
                    ->orWhere('status', '!=', CandidateExamAttempt::STATUS_NOT_STARTED))
                ->exists();
            if ($hasStartedAttempt) {
                abort(409, 'A new revision cannot replace a package with a started or completed attempt.');
            }
            $previous->forceFill(['status' => ClientExamPackage::STATUS_SUPERSEDED])->save();
            $previous->candidates()->update([
                'status' => ClientExamPackage::STATUS_SUPERSEDED,
                'launch_token_hash' => null,
                'launch_token_expires_at' => null,
            ]);
        }

        $examData = $payload['exam'];
        $questionsData = collect($payload['questions'])->keyBy('external_id');
        $packageCode = strtoupper(substr(hash('sha256', $integration->client_id.'|'.$payload['package_id'].'|'.$payload['revision']), 0, 20));
        $examType = ExamType::query()->firstOrCreate(
            ['code' => 'general'],
            ['name' => 'General', 'status' => ExamType::STATUS_ACTIVE],
        );
        $subject = Subject::query()->create([
            'owner_type' => Exam::OWNER_ORGANIZATION,
            'owner_id' => $organization->id,
            'organization_id' => $organization->id,
            'name' => $examData['title'],
            'code' => 'EXT-S-'.substr($packageCode, 0, 12),
            'description' => 'Questions imported from a client app package.',
            'status' => Subject::STATUS_ACTIVE,
        ]);
        $bank = QuestionBank::query()->create([
            'owner_type' => Exam::OWNER_ORGANIZATION,
            'owner_id' => $organization->id,
            'organization_id' => $organization->id,
            'subject_id' => $subject->id,
            'created_by' => $creator->id,
            'name' => $examData['title'].' package revision '.$payload['revision'],
            'code' => 'EXT-B-'.substr($packageCode, 0, 12),
            'description' => 'Immutable imported package '.$payload['package_id'],
            'status' => QuestionBank::STATUS_ACTIVE,
        ]);
        $exam = Exam::query()->create([
            'organization_id' => $organization->id,
            'owner_type' => Exam::OWNER_ORGANIZATION,
            'owner_id' => $organization->id,
            'exam_owner_type' => Exam::OWNER_ORGANIZATION,
            'exam_owner_id' => $organization->id,
            'exam_type_id' => $examType->id,
            'question_bank_id' => $bank->id,
            'created_by' => $creator->id,
            'title' => $examData['title'],
            'code' => 'EXT-'.$packageCode,
            'description' => 'Published by external client app.',
            'mode' => Exam::MODE_TRADITIONAL,
            'exam_mode' => Exam::MODE_TRADITIONAL,
            'exam_category' => $examData['category'],
            'delivery_mode' => 'online',
            'starts_at' => $examData['starts_at'],
            'ends_at' => $examData['ends_at'],
            'duration_minutes' => $examData['duration_minutes'],
            'total_marks' => 0,
            'pass_mark' => $examData['pass_mark'],
            'timezone' => $examData['timezone'] ?? config('app.timezone', 'UTC'),
            'status' => Exam::STATUS_ACTIVE,
            'result_release_settings' => ['release_mode' => 'manual'],
            'settings' => [
                'shuffle_questions' => false,
                'shuffle_options' => false,
                'allow_back_navigation' => true,
                'show_result_immediately' => false,
                'client_app_integration_id' => $integration->id,
                'client_package_id' => $payload['package_id'],
                'client_package_revision' => (int) $payload['revision'],
            ],
        ]);

        $questionsByExternalId = [];
        $totalMarksCents = 0;
        foreach ($questionsData as $index => $questionData) {
            $question = Question::query()->create([
                'question_bank_id' => $bank->id,
                'subject_id' => $subject->id,
                'created_by' => $creator->id,
                'question_type' => $questionData['question_type'],
                'stem' => $questionData['prompt'],
                'difficulty' => 'medium',
                'marks' => (string) $questionData['marks'],
                'negative_marks' => 0,
                'status' => Question::STATUS_APPROVED,
                'scoring_metadata' => [
                    'client_app_integration_id' => $integration->id,
                    'external_question_id' => $questionData['external_id'],
                ],
            ]);
            $questionOptions = [];
            foreach ($questionData['options'] ?? [] as $optionIndex => $optionData) {
                $option = QuestionOption::query()->create([
                    'question_id' => $question->id,
                    'external_id' => $optionData['external_id'],
                    'label' => chr(65 + $optionIndex),
                    'option_text' => $optionData['text'],
                    'display_order' => $optionIndex + 1,
                    'is_correct' => (bool) $optionData['is_correct'],
                ]);
                $questionOptions[$optionData['external_id']] = $option;
            }
            $questionsByExternalId[$questionData['external_id']] = [
                'question' => $question,
                'options' => $questionOptions,
            ];
            $totalMarksCents += $this->toCents((string) $questionData['marks']);
        }

        $totalMarks = $this->fromCents($totalMarksCents);
        ExamSubject::query()->create([
            'exam_id' => $exam->id,
            'subject_id' => $subject->id,
            'question_bank_id' => $bank->id,
            'display_order' => 1,
            'question_count' => count($questionsData),
            'total_marks' => $totalMarks,
            'selection_rules' => ['external_question_ids' => $questionsData->keys()->values()->all()],
        ]);
        $exam->forceFill(['total_marks' => $totalMarks])->save();

        $package = ClientExamPackage::query()->create([
            'client_app_integration_id' => $integration->id,
            'package_id' => $payload['package_id'],
            'revision' => $payload['revision'],
            'content_hash' => $contentHash,
            'external_exam_id' => $examData['external_id'],
            'exam_id' => $exam->id,
            'status' => ClientExamPackage::STATUS_ACCEPTED,
            'accepted_at' => now(),
        ]);

        foreach ($payload['candidates'] as $candidateData) {
            $candidate = $this->candidateForPackage($integration, $organization->id, $candidateData);
            $exam->candidates()->syncWithoutDetaching([
                $candidate->id => ['status' => ExamParticipant::STATUS_ASSIGNED],
            ]);
            $participant = ExamParticipant::query()->create([
                'exam_id' => $exam->id,
                'participant_type' => ExamParticipant::TYPE_CANDIDATE,
                'participant_id' => (string) $candidate->id,
                'status' => ExamParticipant::STATUS_ASSIGNED,
            ]);

            $paperQuestions = collect($candidateData['paper'])
                ->sortBy('question_order')
                ->values();
            $candidateTotalMarksCents = $paperQuestions->sum(
                fn (array $paperQuestion) => $this->toCents(
                    (string) $questionsByExternalId[$paperQuestion['question_external_id']]['question']->marks,
                ),
            );

            $attempt = CandidateExamAttempt::query()->create([
                'candidate_id' => $candidate->id,
                'exam_participant_id' => $participant->id,
                'participant_type' => ExamParticipant::TYPE_CANDIDATE,
                'participant_id' => (string) $candidate->id,
                'exam_id' => $exam->id,
                'access_code_hash' => Hash::make(Str::random(32)),
                'attempt_number' => 1,
                'status' => CandidateExamAttempt::STATUS_NOT_STARTED,
                'total_questions' => $paperQuestions->count(),
                'total_marks' => $this->fromCents($candidateTotalMarksCents),
            ]);

            foreach ($paperQuestions as $paperQuestion) {
                $sourceQuestion = $questionsByExternalId[$paperQuestion['question_external_id']];
                $orderedOptions = collect($paperQuestion['option_order'] ?? [])
                    ->map(fn (string $externalOptionId) => $sourceQuestion['options'][$externalOptionId]->id)
                    ->values()
                    ->all();
                CandidatePaper::query()->create([
                    'attempt_id' => $attempt->id,
                    'exam_participant_id' => $participant->id,
                    'question_id' => $sourceQuestion['question']->id,
                    'question_order' => $paperQuestion['question_order'],
                    'option_order' => $orderedOptions,
                    'marks' => $sourceQuestion['question']->marks,
                ]);
            }

            ClientExamPackageCandidate::query()->create([
                'client_exam_package_id' => $package->id,
                'external_candidate_id' => $candidateData['external_id'],
                'candidate_id' => $candidate->id,
                'attempt_id' => $attempt->id,
                'status' => 'assigned',
            ]);
        }

        app(ClientAppIntegrationAuditService::class)->record($integration, 'package.published', [
            'package_id' => $package->package_id,
            'revision' => $package->revision,
            'package_hash' => $package->content_hash,
            'exam_id' => $package->exam_id,
            'candidate_count' => count($payload['candidates']),
            'question_count' => count($questionsData),
        ]);

        return $package;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function candidateForPackage(ClientAppIntegration $integration, int $organizationId, array $data): Candidate
    {
        $mapping = ClientAppCandidateMapping::query()
            ->where('client_app_integration_id', $integration->id)
            ->where('external_candidate_id', $data['external_id'])
            ->first();

        if ($mapping) {
            $candidate = $mapping->candidate;
            $candidate->update([
                'first_name' => $data['first_name'],
                'last_name' => $data['last_name'],
                'email' => $data['email'] ?? null,
                'phone' => $data['phone'] ?? null,
                'metadata' => [
                    ...($candidate->metadata ?? []),
                    'client_app_candidate_number' => $data['candidate_number'],
                ],
                'status' => Candidate::STATUS_ACTIVE,
            ]);

            return $candidate;
        }

        $candidate = Candidate::query()->create([
            'organization_id' => $organizationId,
            'owner_type' => Exam::OWNER_ORGANIZATION,
            'owner_id' => $organizationId,
            'candidate_number' => 'EXT'.$integration->id.'-'.strtoupper(substr(hash('sha256', $data['external_id']), 0, 20)),
            'first_name' => $data['first_name'],
            'last_name' => $data['last_name'],
            'email' => $data['email'] ?? null,
            'phone' => $data['phone'] ?? null,
            'metadata' => [
                'source' => 'client_app',
                'client_app_integration_id' => $integration->id,
                'external_candidate_id' => $data['external_id'],
                'client_app_candidate_number' => $data['candidate_number'],
            ],
            'status' => Candidate::STATUS_ACTIVE,
        ]);
        ClientAppCandidateMapping::query()->create([
            'client_app_integration_id' => $integration->id,
            'external_candidate_id' => $data['external_id'],
            'candidate_id' => $candidate->id,
        ]);

        return $candidate;
    }

    /**
     * @param  array<string, mixed>  $content
     * @return array<string|int, mixed>
     */
    private function canonicalize(array $content): array
    {
        if (array_is_list($content)) {
            return array_map(
                fn (mixed $value) => is_array($value) ? $this->canonicalize($value) : $value,
                $content,
            );
        }

        ksort($content, SORT_STRING);
        foreach ($content as $key => $value) {
            if (is_array($value)) {
                $content[$key] = $this->canonicalize($value);
            }
        }

        return $content;
    }

    private function assertSameContent(ClientExamPackage $package, string $contentHash): void
    {
        if (! hash_equals($package->content_hash, $contentHash)) {
            abort(409, 'A package revision cannot be reused with different content.');
        }
    }

    private function toCents(string $amount): int
    {
        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '0');

        return ((int) $whole * 100) + (int) str_pad(substr($fraction, 0, 2), 2, '0');
    }

    private function fromCents(int $cents): string
    {
        return sprintf('%d.%02d', intdiv($cents, 100), $cents % 100);
    }
}

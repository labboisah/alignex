<?php

namespace Tests\Feature;

use App\Models\Candidate;
use App\Models\Exam;
use App\Models\ExamSession;
use App\Models\Organization;
use App\Models\User;
use App\Services\ExamSessionAssignmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ExamSessionBatchingTest extends TestCase
{
    use RefreshDatabase;

    public function test_candidates_can_be_grouped_into_exam_batches_without_overlap(): void
    {
        $organization = Organization::factory()->create();
        $manager = User::factory()->create([
            'organization_id' => $organization->id,
            'role' => User::ROLE_ORGANIZATION_ADMIN,
        ]);

        $exam = Exam::factory()->create([
            'organization_id' => $organization->id,
            'created_by' => $manager->id,
        ]);

        $first = Candidate::factory()->create(['organization_id' => $organization->id]);
        $second = Candidate::factory()->create(['organization_id' => $organization->id]);
        $third = Candidate::factory()->create(['organization_id' => $organization->id]);

        $service = app(ExamSessionAssignmentService::class);

        $hallA = $exam->sessions()->create([
            'name' => 'Hall A',
            'status' => ExamSession::STATUS_PENDING,
            'starts_at' => $exam->starts_at,
            'ends_at' => $exam->ends_at,
            'settings' => ['batch_mode' => 'manual'],
        ]);

        $service->syncCandidates($hallA, [$first->id, $second->id]);

        $hallB = $exam->sessions()->create([
            'name' => 'Hall B',
            'status' => ExamSession::STATUS_PENDING,
            'starts_at' => $exam->starts_at,
            'ends_at' => $exam->ends_at,
            'settings' => ['batch_mode' => 'manual'],
        ]);

        try {
            $service->syncCandidates($hallB, [$second->id, $third->id]);
            $this->fail('Duplicate assignment across exam batches should be blocked.');
        } catch (ValidationException $exception) {
            $this->assertSame('The selected candidates are already assigned to another batch for this exam.', $exception->errors()['candidate_ids'][0]);
        }

        $this->assertDatabaseHas('exam_session_candidates', [
            'exam_id' => $exam->id,
            'candidate_id' => $first->id,
        ]);

        $this->assertDatabaseHas('exam_session_candidates', [
            'exam_id' => $exam->id,
            'candidate_id' => $second->id,
        ]);

        $this->assertDatabaseCount('exam_session_candidates', 2);
    }
}

<?php

namespace App\Services;

use App\Models\Candidate;
use App\Models\Exam;
use App\Models\ExamSession;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ExamSessionAssignmentService
{
    /**
     * @param  array<int|string>  $candidateIds
     */
    public function syncCandidates(ExamSession $session, array $candidateIds): Collection
    {
        $candidateIds = collect($candidateIds)
            ->filter(fn ($id) => filled($id))
            ->map(fn ($id) => (string) $id)
            ->unique()
            ->values();

        return DB::transaction(function () use ($session, $candidateIds): Collection {
            $exam = Exam::query()->whereKey($session->exam_id)->lockForUpdate()->firstOrFail();
            $limits = app(EntitlementLimitService::class);
            $limits->lockExamScope($exam);

            $conflicts = DB::table('exam_session_candidates')
                ->where('exam_id', $session->exam_id)
                ->whereIn('candidate_id', $candidateIds->all())
                ->when($session->exists, fn ($query) => $query->where('exam_session_id', '!=', $session->id))
                ->pluck('candidate_id')
                ->unique()
                ->values()
                ->all();

            if ($conflicts !== []) {
                throw ValidationException::withMessages([
                    'candidate_ids' => 'The selected candidates are already assigned to another batch for this exam.',
                ]);
            }

            $otherSessionCandidates = DB::table('exam_session_candidates')
                ->where('exam_id', $session->exam_id)
                ->when($session->exists, fn ($query) => $query->where('exam_session_id', '!=', $session->id))
                ->pluck('candidate_id');
            $examCandidates = $exam->candidates()->pluck('candidates.id');
            $totalCandidates = $otherSessionCandidates
                ->merge($examCandidates)
                ->merge($candidateIds)
                ->unique()
                ->count();
            $limits->assertExamParticipantCount($exam, $totalCandidates);

            $existing = DB::table('exam_session_candidates')
                ->where('exam_session_id', $session->id)
                ->pluck('candidate_id')
                ->all();

            $toRemove = array_diff($existing, $candidateIds->all());

            if ($toRemove !== []) {
                DB::table('exam_session_candidates')
                    ->where('exam_session_id', $session->id)
                    ->whereIn('candidate_id', $toRemove)
                    ->delete();
            }

            foreach ($candidateIds as $candidateId) {
                DB::table('exam_session_candidates')->updateOrInsert(
                    [
                        'exam_session_id' => $session->id,
                        'candidate_id' => $candidateId,
                    ],
                    [
                        'exam_id' => $session->exam_id,
                        'updated_at' => now(),
                        'created_at' => now(),
                    ]
                );
            }

            return Candidate::query()->whereIn('id', $candidateIds->all())->get();
        });
    }
}

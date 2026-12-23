<?php

namespace App\Http\Controllers;

use App\Models\Exam;
use App\Models\ExamSession;
use App\Services\ExamSessionAssignmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ExamSessionController extends Controller
{
    public function store(Request $request, Exam $exam, ExamSessionAssignmentService $assignmentService): RedirectResponse
    {
        Gate::authorize('update', $exam);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'candidate_ids' => ['sometimes', 'array'],
            'candidate_ids.*' => ['string', 'exists:candidates,id'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'capacity' => ['nullable', 'integer', 'min:1'],
        ]);

        $candidateIds = collect($data['candidate_ids'] ?? [])
            ->filter(fn ($value) => filled($value))
            ->map(fn ($value) => (string) $value)
            ->unique()
            ->values()
            ->all();

        $conflictingCandidateIds = DB::table('exam_session_candidates')
            ->where('exam_id', $exam->id)
            ->whereIn('candidate_id', $candidateIds)
            ->pluck('candidate_id')
            ->map(fn ($value) => (string) $value)
            ->unique()
            ->values()
            ->all();

        if ($conflictingCandidateIds !== []) {
            throw ValidationException::withMessages([
                'candidate_ids' => 'The selected candidates are already assigned to another batch for this exam.',
            ]);
        }

        DB::transaction(function () use ($exam, $data, $candidateIds, $assignmentService): void {
            $session = $exam->sessions()->create([
                'name' => trim($data['name']),
                'status' => ExamSession::STATUS_PENDING,
                'starts_at' => $data['starts_at'] ?? $exam->starts_at,
                'ends_at' => $data['ends_at'] ?? $exam->ends_at,
                'capacity' => $data['capacity'] ?? null,
                'settings' => [
                    'batch_mode' => 'manual',
                    'source' => 'exam-management',
                ],
            ]);

            $assignmentService->syncCandidates($session, $candidateIds);
        });

        return back()->with('success', 'Exam batch created successfully.');
    }

    public function update(Request $request, Exam $exam, ExamSession $examSession, ExamSessionAssignmentService $assignmentService): RedirectResponse
    {
        Gate::authorize('update', $exam);

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'candidate_ids' => ['sometimes', 'array'],
            'candidate_ids.*' => ['string', 'exists:candidates,id'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'capacity' => ['nullable', 'integer', 'min:1'],
        ]);

        DB::transaction(function () use ($exam, $examSession, $data, $assignmentService): void {
            $examSession->fill([
                'name' => $data['name'] ?? $examSession->name,
                'starts_at' => $data['starts_at'] ?? $examSession->starts_at,
                'ends_at' => $data['ends_at'] ?? $examSession->ends_at,
                'capacity' => $data['capacity'] ?? $examSession->capacity,
            ])->save();

            if (array_key_exists('candidate_ids', $data)) {
                $candidateIds = collect($data['candidate_ids'] ?? [])
                    ->filter(fn ($value) => filled($value))
                    ->map(fn ($value) => (string) $value)
                    ->unique()
                    ->values()
                    ->all();

                $conflictingCandidateIds = DB::table('exam_session_candidates')
                    ->where('exam_id', $exam->id)
                    ->where('exam_session_id', '!=', $examSession->id)
                    ->whereIn('candidate_id', $candidateIds)
                    ->pluck('candidate_id')
                    ->map(fn ($value) => (string) $value)
                    ->unique()
                    ->values()
                    ->all();

                if ($conflictingCandidateIds !== []) {
                    throw ValidationException::withMessages([
                        'candidate_ids' => 'The selected candidates are already assigned to another batch for this exam.',
                    ]);
                }

                $assignmentService->syncCandidates($examSession, $candidateIds);
            }
        });

        return back()->with('success', 'Exam batch updated successfully.');
    }

    public function destroy(Exam $exam, ExamSession $examSession): RedirectResponse
    {
        Gate::authorize('update', $exam);

        $examSession->delete();

        return back()->with('success', 'Exam batch removed successfully.');
    }
}

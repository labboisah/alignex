<?php

namespace App\Services;

use App\Events\ExamMonitorEvent;
use App\Models\AdaptiveAttemptState;
use App\Models\AdaptiveLevel;
use App\Models\CandidateExamAttempt;
use App\Models\Exam;
use App\Models\ExamAuditLog;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class ExamMonitorService
{
    /**
     * @return array<string, int>
     */
    public function summary(Exam $exam): array
    {
        $attempts = $this->attempts($exam);

        return [
            'total_candidates' => $exam->candidates()->count(),
            'logged_in' => $attempts->whereNotNull('started_at')->count(),
            'active' => $attempts->filter(fn ($attempt) => $this->statusFor($attempt) === 'active')->count(),
            'submitted' => $attempts->whereIn('status', [CandidateExamAttempt::STATUS_SUBMITTED, CandidateExamAttempt::STATUS_AUTO_SUBMITTED])->count(),
            'disconnected' => $attempts->filter(fn ($attempt) => $this->statusFor($attempt) === 'disconnected')->count(),
            'disqualified' => $attempts->where('status', CandidateExamAttempt::STATUS_DISQUALIFIED)->count(),
            'suspicious' => $attempts->sum(fn ($attempt) => $this->suspiciousCount($attempt)),
        ];
    }

    /**
     * @return Collection<int, CandidateExamAttempt>
     */
    public function attempts(Exam $exam): Collection
    {
        return CandidateExamAttempt::query()
            ->where('exam_id', $exam->id)
            ->with(['candidate', 'answers', 'auditLogs', 'proctoringEvents'])
            ->whereNull('retake_cancelled_at')
            ->whereNotExists(function ($newer): void {
                $newer->selectRaw('1')->from('candidate_exam_attempts as newer')
                    ->whereColumn('newer.exam_id', 'candidate_exam_attempts.exam_id')
                    ->whereColumn('newer.candidate_id', 'candidate_exam_attempts.candidate_id')
                    ->whereColumn('newer.attempt_number', '>', 'candidate_exam_attempts.attempt_number')
                    ->whereNull('newer.deleted_at')->whereNull('newer.retake_cancelled_at')
                    ->where(function ($active): void {
                        $active->whereNull('newer.retake_ends_at')->orWhere('newer.retake_ends_at', '>', now())
                            ->orWhere('newer.status', '!=', CandidateExamAttempt::STATUS_NOT_STARTED);
                    });
            })
            ->where(function ($visible): void {
                $visible->whereNull('retake_ends_at')->orWhere('retake_ends_at', '>', now())
                    ->orWhere('status', '!=', CandidateExamAttempt::STATUS_NOT_STARTED);
            })
            ->whereNotIn('id', AdaptiveLevel::query()->select('attempt_id')->whereExists(function ($query): void {
                $query->selectRaw('1')->from('adaptive_levels as later')
                    ->whereColumn('later.progression_id', 'adaptive_levels.progression_id')
                    ->whereColumn('later.number', '>', 'adaptive_levels.number');
            }))
            ->get();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function rows(Exam $exam): array
    {
        return $this->attempts($exam)
            ->map(fn (CandidateExamAttempt $attempt) => $this->row($attempt))
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function row(CandidateExamAttempt $attempt): array
    {
        $attempt->loadMissing(['candidate', 'answers', 'auditLogs', 'proctoringEvents']);
        $adaptive = app(AdaptiveMonitorService::class)->row($attempt);
        $answered = $adaptive['committed'] ?? $attempt->answers->filter(fn ($answer) => ! empty($answer->selected_option_ids))->count();

        return [
            'attempt_id' => $attempt->id,
            'adaptive' => $adaptive,
            'candidate_name' => trim(($attempt->candidate?->first_name ?? '').' '.($attempt->candidate?->last_name ?? '')),
            'registration_number' => $attempt->candidate?->candidate_number,
            'status' => $this->statusFor($attempt),
            'progress' => $attempt->total_questions > 0 ? round(($answered / $attempt->total_questions) * 100) : 0,
            'answered_questions' => $answered,
            'total_questions' => $attempt->total_questions,
            'login_time' => $attempt->started_at?->toISOString(),
            'remaining_time' => $this->remainingSeconds($attempt),
            'remaining_time_label' => $this->formatSeconds($this->remainingSeconds($attempt)),
            'suspicious_event_count' => $this->suspiciousCount($attempt),
            'ip_address' => $attempt->ip_address,
            'last_seen_at' => $this->lastSeenAt($attempt)?->toISOString(),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function feed(Exam $exam, int $limit = 50): array
    {
        $audit = $exam->auditLogs()
            ->with('attempt.candidate')
            ->latest('occurred_at')
            ->limit($limit)
            ->get()
            ->map(fn ($log) => [
                'id' => 'audit-'.$log->id,
                'type' => $this->feedType($log->event_type),
                'candidate_name' => $log->attempt?->candidate ? trim($log->attempt->candidate->first_name.' '.$log->attempt->candidate->last_name) : null,
                'registration_number' => $log->attempt?->candidate?->candidate_number,
                'message' => str($log->event_type)->replace('_', ' ')->headline()->toString(),
                'occurred_at' => $log->occurred_at?->toISOString(),
                'snapshot_url' => null,
            ]);

        $events = $exam->proctoringEvents()
            ->with('candidate')
            ->latest('occurred_at')
            ->limit($limit)
            ->get()
            ->map(fn ($event) => [
                'id' => 'event-'.$event->id,
                'type' => $event->event_type === 'webcam_heartbeat' ? 'webcam' : 'suspicious',
                'candidate_name' => $event->candidate ? trim($event->candidate->first_name.' '.$event->candidate->last_name) : null,
                'registration_number' => $event->candidate?->candidate_number,
                'message' => str($event->event_type)->replace('_', ' ')->headline()->toString(),
                'occurred_at' => $event->occurred_at?->toISOString(),
                'snapshot_url' => data_get($event->payload ?? [], 'snapshot_path') ? route('exams.monitor.evidence', ['exam' => $exam->id, 'event' => $event->id], false) : null,
            ]);

        return $audit
            ->concat($events)
            ->sortByDesc('occurred_at')
            ->take($limit)
            ->values()
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function events(Exam $exam, int $limit = 100): array
    {
        return $exam->proctoringEvents()
            ->with('candidate')
            ->latest('occurred_at')
            ->limit($limit)
            ->get()
            ->map(fn ($event) => [
                'id' => $event->id,
                'candidate_name' => $event->candidate ? trim($event->candidate->first_name.' '.$event->candidate->last_name) : null,
                'registration_number' => $event->candidate?->candidate_number,
                'event_type' => $event->event_type,
                'severity' => $event->severity,
                'source' => $event->source,
                'snapshot_url' => data_get($event->payload ?? [], 'snapshot_path') ? route('exams.monitor.evidence', ['exam' => $exam->id, 'event' => $event->id], false) : null,
                'occurred_at' => $event->occurred_at?->toISOString(),
                'payload' => collect($event->payload ?? [])->except(['snapshot_path', 'snapshot_url', 'webcam_snapshot'])->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    public function broadcast(Exam $exam, string $type, CandidateExamAttempt $attempt, array $extra = []): void
    {
        $freshAttempt = $attempt->fresh(['candidate', 'answers', 'auditLogs', 'proctoringEvents']) ?? $attempt;

        try {
            broadcast(new ExamMonitorEvent($exam->id, $type, [
                'row' => $this->row($freshAttempt),
                ...$extra,
            ]));
        } catch (\Throwable $exception) {
            Log::warning('Exam monitor broadcast failed.', [
                'exam_id' => $exam->id,
                'attempt_id' => $attempt->id,
                'event_type' => $type,
                'message' => $exception->getMessage(),
            ]);
        }
    }

    public function endExam(Exam $exam, User $actor): void
    {
        DB::transaction(function () use ($exam, $actor): void {
            $exam->forceFill([
                'status' => Exam::STATUS_COMPLETED,
                'ends_at' => now(),
            ])->save();

            foreach ($this->attempts($exam) as $attempt) {
                if (app(AdaptiveLifecycleService::class)->handles($attempt)) {
                    app(AdaptiveLifecycleService::class)->endBySupervisor($attempt, $actor);
                }
            }

            // Retakes have independent windows. Closing the original exam must not
            // complete a future/cancelled retake and replace an existing result.
            $exam->attempts()
                ->whereNull('retake_of_attempt_id')
                ->whereNotIn('id', AdaptiveAttemptState::select('attempt_id'))
                ->whereIn('status', [
                    CandidateExamAttempt::STATUS_NOT_STARTED,
                    CandidateExamAttempt::STATUS_IN_PROGRESS,
                ])
                ->update([
                    'status' => CandidateExamAttempt::STATUS_AUTO_SUBMITTED,
                    'auto_submitted_at' => now(),
                    'submitted_at' => now(),
                    'updated_at' => now(),
                ]);
        }, 3);
    }

    public function adjustAttemptTime(Exam $exam, CandidateExamAttempt $attempt, User $actor, int $minutes, ?string $reason = null): CandidateExamAttempt
    {
        if ($attempt->status === CandidateExamAttempt::STATUS_NOT_STARTED) {
            throw ValidationException::withMessages(['exam' => 'This attempt has not started yet.']);
        }

        if (in_array($attempt->status, [CandidateExamAttempt::STATUS_SUBMITTED, CandidateExamAttempt::STATUS_AUTO_SUBMITTED, CandidateExamAttempt::STATUS_DISQUALIFIED], true)) {
            throw ValidationException::withMessages(['exam' => 'This attempt is already closed and cannot have its time adjusted.']);
        }

        return DB::transaction(function () use ($exam, $attempt, $actor, $minutes, $reason): CandidateExamAttempt {
            $attempt = CandidateExamAttempt::query()->where('exam_id', $exam->id)->whereKey($attempt->id)->lockForUpdate()->firstOrFail();
            $previousDueAt = $attempt->server_due_at?->copy();
            $adjustedDueAt = $attempt->server_due_at ? $attempt->server_due_at->copy()->addMinutes($minutes) : now()->addMinutes($minutes);

            if ($exam->ends_at && $adjustedDueAt->greaterThan($exam->ends_at)) {
                $adjustedDueAt = $exam->ends_at;
            }

            $attempt->update([
                'server_due_at' => $adjustedDueAt,
            ]);

            ExamAuditLog::query()->create([
                'exam_id' => $exam->id,
                'exam_session_id' => $attempt->exam_session_id,
                'candidate_exam_attempt_id' => $attempt->id,
                'actor_user_id' => $actor->id,
                'actor_type' => 'supervisor',
                'event_type' => 'candidate_time_adjusted',
                'description' => $reason ?: 'Candidate exam time adjusted by supervisor.',
                'metadata' => [
                    'minutes' => $minutes,
                    'previous_due_at' => $previousDueAt?->toISOString(),
                    'adjusted_due_at' => $adjustedDueAt->toISOString(),
                    'reason' => $reason,
                ],
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
                'occurred_at' => now(),
            ]);

            $this->broadcast($exam, 'candidate_time_adjusted', $attempt, ['reason' => $reason, 'minutes' => $minutes]);

            return $attempt->refresh();
        });
    }

    public function resetAttempt(Exam $exam, CandidateExamAttempt $attempt, User $actor, string $reason): CandidateExamAttempt
    {
        if (app(AdaptiveLifecycleService::class)->handles($attempt)) {
            throw ValidationException::withMessages(['exam' => 'Adaptive history cannot be reset. Use its progression lifecycle.']);
        }
        if ($exam->ends_at && $exam->ends_at->isPast()) {
            throw ValidationException::withMessages(['exam' => 'This exam has ended. Candidate attempts can no longer be reset.']);
        }

        return DB::transaction(function () use ($exam, $attempt, $actor, $reason): CandidateExamAttempt {
            $attempt = CandidateExamAttempt::query()
                ->where('exam_id', $exam->id)
                ->whereKey($attempt->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($attempt->retake_of_attempt_id || CandidateExamAttempt::where('retake_of_attempt_id', $attempt->id)->exists()) {
                throw ValidationException::withMessages(['exam' => 'Retake history cannot be reset. Schedule another retake from the results page.']);
            }

            $attempt->answers()->update([
                'submitted_at' => null,
                'score_awarded' => null,
                'scored_at' => null,
            ]);

            $startedAt = $attempt->started_at ?? now();
            $dueAt = now()->addMinutes((int) $exam->duration_minutes);

            if ($exam->ends_at && $exam->ends_at->lessThan($dueAt)) {
                $dueAt = $exam->ends_at;
            }

            $attempt->update([
                'status' => CandidateExamAttempt::STATUS_IN_PROGRESS,
                'started_at' => $startedAt,
                'server_due_at' => $dueAt,
                'submitted_at' => null,
                'auto_submitted_at' => null,
                'disqualified_at' => null,
                'disqualification_reason' => null,
                'score' => null,
                'result_status' => null,
                'result_hash' => null,
            ]);

            ExamAuditLog::query()->create([
                'exam_id' => $exam->id,
                'exam_session_id' => $attempt->exam_session_id,
                'candidate_exam_attempt_id' => $attempt->id,
                'actor_user_id' => $actor->id,
                'actor_type' => 'supervisor',
                'event_type' => 'candidate_reset',
                'description' => 'Candidate attempt reset by supervisor.',
                'metadata' => [
                    'reason' => $reason,
                    'reset_reason_category' => str_contains(strtolower($reason), 'device') ? 'device_change' : 'supervisor_intervention',
                ],
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
                'occurred_at' => now(),
            ]);

            $this->broadcast($exam, 'candidate_reset', $attempt, ['reason' => $reason]);

            return $attempt->refresh();
        });
    }

    public function remainingSeconds(CandidateExamAttempt $attempt): int
    {
        if (! $attempt->server_due_at || in_array($attempt->status, [CandidateExamAttempt::STATUS_SUBMITTED, CandidateExamAttempt::STATUS_AUTO_SUBMITTED, CandidateExamAttempt::STATUS_DISQUALIFIED], true)) {
            return 0;
        }

        return max(0, now()->diffInSeconds($attempt->server_due_at, false));
    }

    private function statusFor(CandidateExamAttempt $attempt): string
    {
        if ($attempt->status === CandidateExamAttempt::STATUS_DISQUALIFIED) {
            return 'disqualified';
        }

        if (in_array($attempt->status, [CandidateExamAttempt::STATUS_SUBMITTED, CandidateExamAttempt::STATUS_AUTO_SUBMITTED], true)) {
            return 'submitted';
        }

        if (! $attempt->started_at) {
            return 'not_started';
        }

        if ($this->remainingSeconds($attempt) <= 0) {
            return 'disconnected';
        }

        $lastSeen = $this->lastSeenAt($attempt);

        if ($lastSeen && $lastSeen->lessThan(now()->subMinutes(2))) {
            return 'disconnected';
        }

        return 'active';
    }

    private function suspiciousCount(CandidateExamAttempt $attempt): int
    {
        return $attempt->proctoringEvents
            ->whereIn('severity', ['warning', 'high', 'critical'])
            ->count();
    }

    private function lastSeenAt(CandidateExamAttempt $attempt)
    {
        return collect([
            $attempt->started_at,
            $attempt->answers->max('saved_at'),
            $attempt->auditLogs->max('occurred_at'),
            $attempt->proctoringEvents->max('occurred_at'),
        ])->filter()->max();
    }

    private function feedType(string $eventType): string
    {
        return match ($eventType) {
            'login_success' => 'login',
            'answer_saved' => 'answer_saved',
            'submission', 'auto_submit' => 'submitted',
            'candidate_reset' => 'candidate_reset',
            'disqualified' => 'disqualified',
            'disconnected' => 'disconnected',
            default => str_contains($eventType, 'focus') || str_contains($eventType, 'tab') || str_contains($eventType, 'blur') || str_contains($eventType, 'fullscreen') || str_contains($eventType, 'copy') || str_contains($eventType, 'paste') || str_contains($eventType, 'right_click') || str_contains($eventType, 'print_screen') ? 'suspicious' : $eventType,
        };
    }

    private function formatSeconds(int $seconds): string
    {
        return sprintf('%02d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60);
    }
}

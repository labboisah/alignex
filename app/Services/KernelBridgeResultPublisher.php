<?php

namespace App\Services;

use App\Models\AcademyExamPackage;
use App\Models\CandidateExamAttempt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class KernelBridgeResultPublisher
{
    public function enqueue(CandidateExamAttempt $attempt): void
    {
        if (! (bool) config('kernelbridge.academy_sync_enabled')) {
            return;
        }

        $attempt->loadMissing(['exam', 'candidate']);
        $package = AcademyExamPackage::query()
            ->where('attempt_id', $attempt->id)
            ->first();
        $exam = $attempt->exam;
        $candidate = $attempt->candidate;
        if ($exam === null || $candidate === null) {
            Log::warning('KernelBridge result could not be queued because attempt identity is incomplete.', [
                'attempt_id' => $attempt->id,
            ]);

            return;
        }

        $payload = [
            'event_id' => 'alignex-result-'.$attempt->id,
            'package_id' => $package?->package_id,
            'attempt_id' => (string) $attempt->id,
            'exam_id' => (string) $exam->id,
            'candidate_id' => (string) $candidate->id,
            'external_exam_id' => $package?->external_exam_id
                ?? data_get($exam->settings ?? [], 'kernelbridge_academy.external_id'),
            'external_candidate_id' => $package?->external_candidate_id
                ?? data_get($candidate->metadata ?? [], 'external_id'),
            'status' => $attempt->status,
            'result_status' => $attempt->result_status,
            'score' => (string) ($attempt->score ?? '0'),
            'total_marks' => (string) ($attempt->total_marks ?? '0'),
            'percentage' => (string) ($attempt->percentage ?? '0'),
            'grade' => $attempt->grade,
            'submitted_at' => $attempt->submitted_at?->toIso8601String(),
            'result_hash' => $attempt->result_hash,
        ];

        DB::table('kernelbridge_result_deliveries')->insertOrIgnore([
            'attempt_id' => $attempt->id,
            'package_id' => $package?->package_id,
            'event_id' => $payload['event_id'],
            'payload' => json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            'attempts' => 0,
            'available_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function deliverForAttempt(string $attemptId): void
    {
        $delivery = DB::table('kernelbridge_result_deliveries')
            ->where('attempt_id', $attemptId)
            ->whereNull('delivered_at')
            ->first();
        if ($delivery) {
            $this->deliver($delivery);
        }
    }

    public function retryPending(int $limit = 100): int
    {
        $deliveries = DB::table('kernelbridge_result_deliveries')
            ->whereNull('delivered_at')
            ->where('available_at', '<=', now())
            ->orderBy('id')
            ->limit(max($limit, 1))
            ->get();

        foreach ($deliveries as $delivery) {
            $this->deliver($delivery);
        }

        return $deliveries->count();
    }

    private function deliver(object $delivery): void
    {
        $secret = (string) config('kernelbridge.academy_webhook_secret');
        $baseUrl = rtrim((string) config('kernelbridge.academy_api_url'), '/');

        try {
            if ($secret === '' || $baseUrl === '') {
                throw new \RuntimeException('KernelBridge Academy webhook configuration is incomplete.');
            }

            $body = json_encode(
                json_decode($delivery->payload, true, flags: JSON_THROW_ON_ERROR),
                JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
            );
            $timestamp = (string) now()->timestamp;
            $signature = 't='.$timestamp.',v1='.hash_hmac('sha256', $timestamp.'.'.$body, $secret);

            Http::connectTimeout(3)
                ->timeout(10)
                ->withHeaders([
                    'Accept' => 'application/json',
                    'Content-Type' => 'application/json',
                    'X-KernelBridge-Signature' => $signature,
                ])
                ->withBody($body, 'application/json')
                ->post($baseUrl.'/webhooks/alignex/results')
                ->throw();

            DB::table('kernelbridge_result_deliveries')
                ->where('id', $delivery->id)
                ->update([
                    'attempts' => $delivery->attempts + 1,
                    'delivered_at' => now(),
                    'last_error' => null,
                    'updated_at' => now(),
                ]);
        } catch (Throwable $exception) {
            $attempts = $delivery->attempts + 1;
            $delaySeconds = min(3600, 60 * (2 ** min($attempts, 6)));
            DB::table('kernelbridge_result_deliveries')
                ->where('id', $delivery->id)
                ->update([
                    'attempts' => $attempts,
                    'available_at' => now()->addSeconds($delaySeconds),
                    'last_error' => mb_substr($exception->getMessage(), 0, 2000),
                    'updated_at' => now(),
                ]);
            Log::warning('KernelBridge result delivery failed and will be retried.', [
                'attempt_id' => $delivery->attempt_id,
                'event_id' => $delivery->event_id,
                'attempts' => $attempts,
                'error' => $exception->getMessage(),
            ]);
        }
    }
}

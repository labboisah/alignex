<?php

namespace App\Services;

use App\Models\CandidateExamAttempt;
use App\Models\ClientAppIntegration;
use App\Models\ClientExamPackage;
use App\Models\ClientExamPackageCandidate;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Crypt;
use JsonException;
use Throwable;

class ClientAppResultPublisher
{
    public function __construct(private readonly ClientWebhookUrlPolicy $urlPolicy) {}

    public function enqueue(CandidateExamAttempt $attempt): void
    {
        $packageCandidate = ClientExamPackageCandidate::query()
            ->with(['package.integration', 'candidate', 'attempt.exam'])
            ->where('attempt_id', $attempt->id)
            ->first();
        $integration = $packageCandidate?->package?->integration;
        if (! $packageCandidate || ! $integration || ! $integration->hasScope('results:receive')) {
            return;
        }

        $attempt->loadMissing(['exam', 'candidate']);
        if (! $attempt->exam || ! $attempt->candidate) {
            Log::warning('Client app result could not be queued because attempt identity is incomplete.', [
                'attempt_id' => $attempt->id,
                'integration_id' => $integration->id,
            ]);

            return;
        }

        $eventId = 'alignex-result-'.$attempt->id;
        $disqualified = $attempt->status === CandidateExamAttempt::STATUS_DISQUALIFIED;
        $payload = [
            'event_id' => $eventId,
            'event_type' => $disqualified ? 'exam.attempt.disqualified' : 'exam.attempt.completed',
            'contract_version' => 'alignex.result.v1',
            'integration_id' => $integration->client_id,
            'package' => [
                'package_id' => $packageCandidate->package->package_id,
                'revision' => $packageCandidate->package->revision,
                'package_hash' => $packageCandidate->package->content_hash,
                'external_exam_id' => $packageCandidate->package->external_exam_id,
            ],
            'candidate' => [
                'external_id' => $packageCandidate->external_candidate_id,
            ],
            'delivery' => [
                'attempt_id' => (string) $attempt->id,
                'exam_id' => (string) $attempt->exam_id,
                'status' => $attempt->status,
                'submitted_at' => $attempt->submitted_at?->toIso8601String(),
                ...($disqualified ? [
                    'disqualified_at' => $attempt->disqualified_at?->toIso8601String(),
                    'disqualification_reason' => $attempt->disqualification_reason,
                ] : []),
            ],
            'result' => [
                'status' => $disqualified ? 'disqualified' : $attempt->result_status,
                'score' => $disqualified ? null : (string) ($attempt->score ?? '0'),
                'total_marks' => $disqualified ? null : (string) ($attempt->total_marks ?? '0'),
                'percentage' => $disqualified ? null : (string) ($attempt->percentage ?? '0'),
                'grade' => $disqualified ? null : $attempt->grade,
                'result_hash' => $disqualified ? null : $attempt->result_hash,
            ],
        ];

        DB::table('client_app_result_deliveries')->insertOrIgnore([
            'client_app_integration_id' => $integration->id,
            'attempt_id' => $attempt->id,
            'event_id' => $eventId,
            'callback_url' => $integration->result_webhook_url,
            'webhook_secret' => Crypt::encryptString($integration->webhook_secret),
            'payload' => json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            'attempts' => 0,
            'available_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $packageCandidate->forceFill(['status' => 'completed'])->save();
        $package = $packageCandidate->package;
        if ($package->candidates()->whereNotIn('status', ['completed'])->doesntExist()) {
            $package->forceFill(['status' => ClientExamPackage::STATUS_COMPLETED])->save();
        }
    }

    public function deliverForAttempt(string $attemptId): void
    {
        $delivery = DB::table('client_app_result_deliveries')
            ->where('attempt_id', $attemptId)
            ->whereNull('acknowledged_at')
            ->first();
        if ($delivery) {
            $this->deliver($delivery);
        }
    }

    public function retryPending(int $limit = 100): int
    {
        $deliveries = DB::table('client_app_result_deliveries')
            ->whereNull('acknowledged_at')
            ->where('available_at', '<=', now())
            ->where(function ($query): void {
                $query->whereNull('processing_at')
                    ->orWhere('processing_at', '<', now()->subMinutes(5));
            })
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
        $claimed = DB::table('client_app_result_deliveries')
            ->where('id', $delivery->id)
            ->whereNull('acknowledged_at')
            ->where('available_at', '<=', now())
            ->where(function ($query): void {
                $query->whereNull('processing_at')
                    ->orWhere('processing_at', '<', now()->subMinutes(5));
            })
            ->update(['processing_at' => now(), 'updated_at' => now()]);
        if ($claimed !== 1) {
            return;
        }

        try {
            $integration = ClientAppIntegration::query()->findOrFail($delivery->client_app_integration_id);
            $this->urlPolicy->assertSafe((string) $delivery->callback_url);
            $body = json_encode(
                json_decode($delivery->payload, true, flags: JSON_THROW_ON_ERROR),
                JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
            );
            $timestamp = (string) now()->timestamp;
            $secret = Crypt::decryptString($delivery->webhook_secret);
            $signature = 't='.$timestamp.',v1='.hash_hmac('sha256', $timestamp.'.'.$body, $secret);

            $response = Http::connectTimeout(3)
                ->timeout(10)
                ->withOptions(['allow_redirects' => false])
                ->withHeaders([
                    'Accept' => 'application/json',
                    'Content-Type' => 'application/json',
                    'X-AlignEx-Event-Id' => $delivery->event_id,
                    'X-AlignEx-Signature' => $signature,
                ])
                ->withBody($body, 'application/json')
                ->post($delivery->callback_url);
            $response->throw();
            $httpStatus = $response->status();

            DB::transaction(function () use ($delivery, $integration, $httpStatus): void {
                $current = DB::table('client_app_result_deliveries')
                    ->where('id', $delivery->id)
                    ->lockForUpdate()
                    ->first();
                if (! $current) {
                    return;
                }
                $acknowledged = $current->acknowledged_at !== null;
                $attempts = (int) $current->attempts + 1;
                $retryDelay = min(3600, 60 * (2 ** min($attempts, 6)));

                DB::table('client_app_result_deliveries')
                    ->where('id', $delivery->id)
                    ->update([
                        'attempts' => $attempts,
                        'processing_at' => null,
                        'delivered_at' => now(),
                        'available_at' => $acknowledged ? $current->available_at : now()->addSeconds($retryDelay),
                        'last_http_status' => $httpStatus,
                        'last_error' => null,
                        'updated_at' => now(),
                    ]);
                app(ClientAppIntegrationAuditService::class)->record($integration, 'result.delivery_http_accepted', [
                    'event_id' => $delivery->event_id,
                    'attempt_id' => $delivery->attempt_id,
                    'http_status' => $httpStatus,
                ]);
            });
        } catch (Throwable $exception) {
            $attempts = $delivery->attempts + 1;
            $delaySeconds = min(3600, 60 * (2 ** min($attempts, 6)));
            $httpStatus = $exception instanceof RequestException
                ? $exception->response->status()
                : null;
            $updated = DB::table('client_app_result_deliveries')
                ->where('id', $delivery->id)
                ->whereNull('acknowledged_at')
                ->update([
                    'attempts' => $attempts,
                    'processing_at' => null,
                    'available_at' => now()->addSeconds($delaySeconds),
                    'last_http_status' => $httpStatus,
                    'last_error' => mb_substr($exception->getMessage(), 0, 2000),
                    'updated_at' => now(),
                ]);
            if ($updated !== 1) {
                return;
            }
            Log::warning('Client app result delivery failed and will be retried.', [
                'attempt_id' => $delivery->attempt_id,
                'integration_id' => $delivery->client_app_integration_id,
                'event_id' => $delivery->event_id,
                'attempts' => $attempts,
                'error' => $exception->getMessage(),
            ]);
            $integration = ClientAppIntegration::query()->findOrFail($delivery->client_app_integration_id);
            app(ClientAppIntegrationAuditService::class)->record($integration, 'result.delivery_failed', [
                'event_id' => $delivery->event_id,
                'attempt_id' => $delivery->attempt_id,
                'attempts' => $attempts,
                'http_status' => $httpStatus,
                'error_type' => $exception::class,
            ]);
        }
    }

    public function acknowledge(ClientAppIntegration $integration, string $eventId, Request $request): bool
    {
        return DB::transaction(function () use ($integration, $eventId, $request): bool {
            $delivery = DB::table('client_app_result_deliveries')
                ->where('client_app_integration_id', $integration->id)
                ->where('event_id', $eventId)
                ->lockForUpdate()
                ->first();
            abort_unless($delivery, 404, 'Result delivery was not found for this integration.');

            if ($delivery->acknowledged_at !== null) {
                return false;
            }

            DB::table('client_app_result_deliveries')
                ->where('id', $delivery->id)
                ->whereNull('acknowledged_at')
                ->update([
                    'acknowledged_at' => now(),
                    'last_error' => null,
                    'updated_at' => now(),
                ]);

            app(ClientAppIntegrationAuditService::class)->record($integration, 'result.delivery_acknowledged', [
                'event_id' => $eventId,
                'attempt_id' => $delivery->attempt_id,
            ], null, $request);

            return true;
        });
    }
}

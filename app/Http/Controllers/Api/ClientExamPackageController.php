<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ClientExamPackageRequest;
use App\Models\CandidateExamAttempt;
use App\Models\ClientAppIntegration;
use App\Models\ClientExamPackage;
use App\Models\ClientExamPackageCandidate;
use App\Services\ClientExamPackageService;
use App\Services\ClientAppIntegrationAuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ClientExamPackageController extends Controller
{
    public function store(ClientExamPackageRequest $request, ClientExamPackageService $packages, ClientAppIntegrationAuditService $audit): JsonResponse
    {
        $integration = $this->integration($request);
        abort_unless($integration->hasScope('exam-packages:publish'), 403, 'The integration cannot publish exam packages.');

        $result = $packages->publish($integration, $request->validated());
        $package = $result['package'];
        if (! $result['created']) {
            $audit->record($integration, 'package.publish_replayed', [
                'package_id' => $package->package_id,
                'revision' => $package->revision,
                'package_hash' => $package->content_hash,
            ], null, $request);
        }

        return response()->json([
            'status' => $package->status,
            'package_id' => $package->package_id,
            'revision' => $package->revision,
            'package_hash' => $package->content_hash,
            'exam_id' => (string) $package->exam_id,
            'candidate_count' => $package->candidates()->count(),
            'launch_endpoint' => url('/api/integrations/v1/candidate-launches'),
        ], $result['created'] ? 201 : 200);
    }

    public function launch(Request $request, ClientAppIntegrationAuditService $audit): JsonResponse
    {
        $integration = $this->integration($request);
        abort_unless($integration->hasScope('candidate-launch:issue'), 403, 'The integration cannot issue candidate launch links.');
        $data = $request->validate([
            'package_id' => ['required', 'string', 'max:100'],
            'revision' => ['required', 'integer', 'min:1'],
            'external_candidate_id' => ['required', 'string', 'max:100'],
        ]);
        $token = Str::random(64);

        $expiresAt = DB::transaction(function () use ($integration, $data, $token, $audit, $request): \Illuminate\Support\Carbon {
            $package = ClientExamPackage::query()
                ->where('client_app_integration_id', $integration->id)
                ->where('package_id', $data['package_id'])
                ->where('revision', $data['revision'])
                ->lockForUpdate()
                ->firstOrFail();
            abort_unless(
                in_array($package->status, [ClientExamPackage::STATUS_ACCEPTED, ClientExamPackage::STATUS_IN_PROGRESS], true)
                    && $package->exam?->ends_at?->isFuture(),
                409,
                'This package is not available to launch.',
            );
            $packageCandidate = ClientExamPackageCandidate::query()
                ->where('client_exam_package_id', $package->id)
                ->where('external_candidate_id', $data['external_candidate_id'])
                ->lockForUpdate()
                ->firstOrFail();
            abort_unless(
                in_array($packageCandidate->attempt?->status, [
                    CandidateExamAttempt::STATUS_NOT_STARTED,
                    CandidateExamAttempt::STATUS_IN_PROGRESS,
                ], true),
                409,
                'This candidate attempt is no longer available to start or resume.',
            );

            $expiresAt = now()->addMinutes(5);
            if ($package->exam->ends_at->lessThan($expiresAt)) {
                $expiresAt = $package->exam->ends_at;
            }
            $packageCandidate->forceFill([
                'status' => 'launch_issued',
                'launch_token_hash' => hash('sha256', $token),
                'launch_token_expires_at' => $expiresAt,
                'launch_token_used_at' => null,
            ])->save();
            $audit->record($integration, 'candidate.launch_issued', [
                'package_id' => $package->package_id,
                'revision' => $package->revision,
                'external_candidate_id' => $packageCandidate->external_candidate_id,
                'expires_at' => $expiresAt->toIso8601String(),
            ], null, $request);

            return $expiresAt;
        });

        return response()->json([
            'package_id' => $data['package_id'],
            'revision' => (int) $data['revision'],
            'external_candidate_id' => $data['external_candidate_id'],
            'launch_url' => rtrim((string) config('app.url'), '/').'/exam/login#launch_token='.rawurlencode($token),
            'expires_at' => $expiresAt->toISOString(),
        ]);
    }

    public function status(Request $request, string $packageId, int $revision): JsonResponse
    {
        $integration = $this->integration($request);
        abort_unless($integration->hasScope('delivery-status:read'), 403, 'The integration cannot read delivery status.');
        $package = ClientExamPackage::query()
            ->with(['candidates.attempt'])
            ->where('client_app_integration_id', $integration->id)
            ->where('package_id', $packageId)
            ->where('revision', $revision)
            ->firstOrFail();

        $attempts = $package->candidates->map(function (ClientExamPackageCandidate $candidate) use ($integration): array {
            $resultDelivery = DB::table('client_app_result_deliveries')
                ->where('client_app_integration_id', $integration->id)
                ->where('attempt_id', $candidate->attempt_id)
                ->first(['attempts', 'delivered_at', 'acknowledged_at', 'last_http_status']);

            return [
                'external_candidate_id' => $candidate->external_candidate_id,
                'status' => $candidate->attempt?->status ?? $candidate->status,
                'result_status' => $candidate->attempt?->result_status,
                'submitted_at' => $candidate->attempt?->submitted_at?->toIso8601String(),
                'result_delivery_status' => ! $resultDelivery
                    ? 'not_queued'
                    : ($resultDelivery->acknowledged_at
                        ? 'acknowledged'
                        : ($resultDelivery->delivered_at ? 'awaiting_acknowledgement' : 'pending')),
                'result_delivery_attempts' => (int) ($resultDelivery->attempts ?? 0),
                'result_delivery_acknowledged_at' => $resultDelivery?->acknowledged_at,
                'result_delivery_last_http_status' => $resultDelivery?->last_http_status,
            ];
        });
        $terminal = $attempts->every(fn (array $candidate): bool => in_array(
            $candidate['status'],
            ['submitted', 'auto_submitted', 'disqualified'],
            true,
        ));
        $hasStarted = $attempts->contains(fn (array $candidate): bool => in_array(
            $candidate['status'],
            ['in_progress', 'submitted', 'auto_submitted', 'disqualified'],
            true,
        ));

        return response()->json([
            'package_id' => $package->package_id,
            'revision' => $package->revision,
            'package_hash' => $package->content_hash,
            'status' => $terminal
                ? ClientExamPackage::STATUS_COMPLETED
                : ($hasStarted ? ClientExamPackage::STATUS_IN_PROGRESS : $package->status),
            'candidate_count' => $attempts->count(),
            'completed_count' => $attempts->filter(fn (array $candidate): bool => in_array(
                $candidate['status'],
                ['submitted', 'auto_submitted', 'disqualified'],
                true,
            ))->count(),
            'candidates' => $attempts,
        ]);
    }

    private function integration(Request $request): ClientAppIntegration
    {
        $integration = $request->attributes->get('client_app_integration');
        abort_unless($integration instanceof ClientAppIntegration, 401);

        return $integration;
    }
}

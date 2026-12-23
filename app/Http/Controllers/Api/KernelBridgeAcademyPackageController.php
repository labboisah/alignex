<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AcademyExamPackage;
use App\Services\AcademyExamPackageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class KernelBridgeAcademyPackageController extends Controller
{
    public function store(Request $request, AcademyExamPackageService $packages): JsonResponse
    {
        $this->authorizeSignature($request);
        $payload = $request->validate([
            'package_id' => ['required', 'string', 'max:100'],
            'package_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'exam.external_id' => ['required', 'string', 'max:100'],
            'exam.code' => ['required', 'string', 'max:100'],
            'exam.title' => ['required', 'string', 'max:255'],
            'exam.starts_at' => ['required', 'date'],
            'exam.ends_at' => ['required', 'date', 'after:exam.starts_at'],
            'exam.duration_minutes' => ['required', 'integer', 'min:1'],
            'exam.attempt_limit' => ['required', 'integer', 'min:1'],
            'exam.delivery_mode' => ['required', 'in:online,offline,hybrid'],
            'exam.return_url' => ['required', 'url', 'max:2048'],
            'exam.result_url' => ['required', 'url', 'max:2048'],
            'candidate.external_id' => ['required', 'string', 'max:100'],
            'candidate.candidate_number' => ['required', 'string', 'max:100'],
            'candidate.first_name' => ['required', 'string', 'max:100'],
            'candidate.last_name' => ['required', 'string', 'max:100'],
            'candidate.email' => ['nullable', 'email', 'max:255'],
            'candidate.phone' => ['nullable', 'string', 'max:30'],
            'questions' => ['required', 'array', 'min:1'],
            'questions.*.external_id' => ['required', 'string', 'max:100'],
            'questions.*.question_type' => ['required', 'in:single_choice,multiple_choice,true_false,essay'],
            'questions.*.prompt' => ['required', 'string'],
            'questions.*.marks' => ['required', 'numeric', 'min:0', 'regex:/^\d+(?:\.\d{1,2})?$/'],
            'questions.*.options' => ['array'],
            'questions.*.options.*.external_id' => ['required', 'string', 'max:100'],
            'questions.*.options.*.text' => ['required', 'string'],
            'questions.*.options.*.is_correct' => ['required', 'boolean'],
        ]);

        $package = $packages->acknowledge($payload);

        $launchUrl = rtrim((string) config('app.url'), '/').'/exam/login';

        return response()->json([
            'status' => $package->status,
            'package_id' => $package->package_id,
            'package_hash' => $package->package_hash,
            'exam_id' => (string) $package->exam_id,
            'candidate_id' => (string) $package->candidate_id,
            'attempt_id' => (string) $package->attempt_id,
            'launch_url' => $launchUrl,
        ]);
    }

    public function confirm(Request $request, AcademyExamPackage $package): JsonResponse
    {
        $this->authorizeSignature($request);
        $data = $request->validate([
            'package_id' => ['required', 'string', 'max:100'],
        ]);
        abort_unless(hash_equals($package->package_id, $data['package_id']), 409);

        if (! in_array($package->status, ['acknowledged', 'confirmed'], true)
            || $package->expires_at?->isPast()
            || ! in_array($package->attempt?->status, ['not_started', 'in_progress'], true)) {
            abort(409, 'This candidate package is not available to launch.');
        }

        $launchToken = Str::random(64);
        $tokenExpiresAt = now()->addMinutes(5);
        if ($package->expires_at && $package->expires_at->lessThan($tokenExpiresAt)) {
            $tokenExpiresAt = $package->expires_at;
        }

        $package->forceFill([
            'status' => 'confirmed',
            'started_at' => now(),
            'launch_token_hash' => hash('sha256', $launchToken),
            'launch_token_expires_at' => $tokenExpiresAt,
            'launch_token_used_at' => null,
        ])->save();

        $launchUrl = rtrim((string) config('app.url'), '/')
            .'/exam/login#launch_token='.rawurlencode($launchToken);

        return response()->json([
            'status' => 'confirmed',
            'package_id' => $package->package_id,
            'package_hash' => $package->package_hash,
            'exam_id' => (string) $package->exam_id,
            'candidate_id' => (string) $package->candidate_id,
            'attempt_id' => (string) $package->attempt_id,
            'launch_url' => $launchUrl,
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
        abort_unless(hash_equals(
            hash_hmac('sha256', $match[1].'.'.$request->getContent(), $secret),
            $match[2],
        ), 401);
    }
}

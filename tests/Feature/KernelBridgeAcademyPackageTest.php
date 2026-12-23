<?php

namespace Tests\Feature;

use App\Models\AcademyExamPackage;
use App\Models\Organization;
use App\Models\User;
use App\Services\KernelBridgeResultPublisher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class KernelBridgeAcademyPackageTest extends TestCase
{
    use RefreshDatabase;

    protected Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();
        $this->organization = Organization::factory()->create(['status' => Organization::STATUS_ACTIVE]);
        User::factory()->create([
            'role' => 'super_admin',
            'organization_id' => $this->organization->id,
        ]);
        config([
            'kernelbridge.academy_integration_secret' => 'shared-academy-secret',
            'kernelbridge.academy_organization_id' => $this->organization->id,
        ]);
    }

    public function test_signed_candidate_package_is_acknowledged(): void
    {
        $payload = [
            'package_id' => 'KBA-PKG-TEST-1',
            'exam' => [
                'external_id' => 'KBA-EXAM-1',
                'code' => 'KBA-EXAM-1',
                'title' => 'Computer Studies Exam',
                'starts_at' => now()->subHour()->toIso8601String(),
                'ends_at' => now()->addHours(2)->toIso8601String(),
                'duration_minutes' => 60,
                'attempt_limit' => 1,
                'delivery_mode' => 'online',
                'return_url' => 'http://academy.test/student/assessments/1/return',
                'result_url' => 'http://academy.test/webhooks/alignex/results',
            ],
            'candidate' => [
                'external_id' => 'KBA-STUDENT-1',
                'candidate_number' => 'KB-2026-000001',
                'first_name' => 'Ada',
                'last_name' => 'Lovelace',
                'email' => 'ada@example.com',
                'phone' => '08000000000',
            ],
            'questions' => [[
                'external_id' => 'KBA-Q-1',
                'question_type' => 'multiple_choice',
                'prompt' => 'What is 2 + 2?',
                'marks' => '5.00',
                'options' => [
                    ['external_id' => 'KBA-O-1', 'text' => '4', 'is_correct' => true],
                    ['external_id' => 'KBA-O-2', 'text' => '3', 'is_correct' => false],
                ],
            ]],
        ];
        $payload['package_hash'] = hash('sha256', json_encode(
            $payload,
            JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
        ));

        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        $timestamp = (string) now()->timestamp;
        $signature = 't='.$timestamp.',v1='.hash_hmac(
            'sha256',
            $timestamp.'.'.$body,
            'shared-academy-secret',
        );

        $response = $this->call('POST', '/api/integrations/kernelbridge/packages', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_KERNELBRIDGE_SIGNATURE' => $signature,
        ], $body);

        $response->assertOk();
        $package = AcademyExamPackage::query()->where('package_id', 'KBA-PKG-TEST-1')->firstOrFail();
        $this->assertSame('acknowledged', $package->status);
        $this->assertNotNull($package->attempt_id);
        $this->assertSame($payload['package_hash'], $package->package_hash);
        $this->assertDatabaseCount('candidate_papers', 1);
        $response->assertJsonPath('status', 'acknowledged');

        $changedPayload = $payload;
        $changedPayload['questions'][0]['prompt'] = 'Changed after acknowledgment';
        $changedPayload['package_hash'] = hash('sha256', json_encode(
            array_diff_key($changedPayload, ['package_hash' => true]),
            JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
        ));
        $changedBody = json_encode($changedPayload, JSON_THROW_ON_ERROR);
        $changedTimestamp = (string) now()->timestamp;
        $changedSignature = 't='.$changedTimestamp.',v1='.hash_hmac(
            'sha256',
            $changedTimestamp.'.'.$changedBody,
            'shared-academy-secret',
        );
        $this->call('POST', '/api/integrations/kernelbridge/packages', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_KERNELBRIDGE_SIGNATURE' => $changedSignature,
        ], $changedBody)->assertConflict();
    }

    public function test_signed_package_confirm_updates_started_state(): void
    {
        $payload = [
            'package_id' => 'KBA-PKG-CONFIRM-1',
            'exam' => [
                'external_id' => 'KBA-EXAM-2',
                'code' => 'KBA-EXAM-2',
                'title' => 'Confirm Exam',
                'starts_at' => now()->subHour()->toIso8601String(),
                'ends_at' => now()->addHour()->toIso8601String(),
                'duration_minutes' => 30,
                'attempt_limit' => 1,
                'delivery_mode' => 'online',
                'return_url' => 'http://academy.test/student/assessments/2/return',
                'result_url' => 'http://academy.test/webhooks/alignex/results',
            ],
            'candidate' => [
                'external_id' => 'KBA-STUDENT-2',
                'candidate_number' => 'KB-2026-000002',
                'first_name' => 'Grace',
                'last_name' => 'Hopper',
                'email' => 'grace@example.com',
                'phone' => '08000000001',
            ],
            'questions' => [[
                'external_id' => 'KBA-Q-2',
                'question_type' => 'single_choice',
                'prompt' => 'Which language?',
                'marks' => '1.00',
                'options' => [
                    ['external_id' => 'KBA-O-3', 'text' => 'COBOL', 'is_correct' => true],
                ],
            ]],
        ];
        $payload['package_hash'] = hash('sha256', json_encode(
            $payload,
            JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
        ));

        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        $timestamp = (string) now()->timestamp;
        $signature = 't='.$timestamp.',v1='.hash_hmac('sha256', $timestamp.'.'.$body, 'shared-academy-secret');
        $store = $this->call('POST', '/api/integrations/kernelbridge/packages', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_KERNELBRIDGE_SIGNATURE' => $signature,
        ], $body)->assertOk();

        $package = AcademyExamPackage::query()->where('package_id', 'KBA-PKG-CONFIRM-1')->firstOrFail();
        $confirmPayload = json_encode(['package_id' => $package->package_id], JSON_THROW_ON_ERROR);
        $confirmTimestamp = (string) now()->timestamp;
        $confirmSignature = 't='.$confirmTimestamp.',v1='.hash_hmac(
            'sha256',
            $confirmTimestamp.'.'.$confirmPayload,
            'shared-academy-secret',
        );

        $this->postJson('/api/candidate/login', [
            'exam_code' => 'KBA-EXAM-2',
            'identifier' => 'KB-2026-000002',
            'device_fingerprint' => 'academy-device',
        ])->assertForbidden();

        $confirmed = $this->call('POST', '/api/integrations/kernelbridge/packages/'.$package->package_id, [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_KERNELBRIDGE_SIGNATURE' => $confirmSignature,
        ], $confirmPayload)->assertOk();

        $this->assertSame('confirmed', $package->refresh()->status);
        $this->assertNotNull($package->started_at);
        $launchUrl = (string) $confirmed->json('launch_url');
        parse_str((string) parse_url($launchUrl, PHP_URL_FRAGMENT), $fragment);
        $this->assertNotEmpty($fragment['launch_token'] ?? null);
        $this->assertStringNotContainsString('identifier=', $launchUrl);

        $login = $this->postJson('/api/candidate/login', [
            'launch_token' => $fragment['launch_token'],
            'device_fingerprint' => 'academy-device',
        ]);
        $login->assertOk()
            ->assertJsonPath('attempt.status', 'in_progress')
            ->assertJsonMissing(['is_correct' => true]);
        $this->assertNotNull($package->refresh()->launch_token_used_at);

        $this->postJson('/api/candidate/login', [
            'launch_token' => $fragment['launch_token'],
            'device_fingerprint' => 'academy-device',
        ])->assertUnauthorized();
    }

    public function test_package_import_enforces_candidate_attempt_limit(): void
    {
        $payload = $this->candidatePackagePayload('KBA-PKG-LIMIT-1', 'KBA-EXAM-LIMIT', 'KB-2026-LIMIT');
        $this->sendSignedPackage($payload)->assertOk();

        $package = AcademyExamPackage::query()
            ->where('package_id', 'KBA-PKG-LIMIT-1')
            ->firstOrFail();
        $package->attempt()->update(['status' => 'submitted', 'submitted_at' => now()]);
        $package->update(['status' => 'submitted', 'submitted_at' => now()]);

        $nextPackage = $this->candidatePackagePayload('KBA-PKG-LIMIT-2', 'KBA-EXAM-LIMIT', 'KB-2026-LIMIT');
        $this->sendSignedPackage($nextPackage)->assertUnprocessable();
        $this->assertDatabaseCount('academy_exam_packages', 1);
    }

    public function test_failed_result_callback_is_durably_retried(): void
    {
        $this->sendSignedPackage(
            $this->candidatePackagePayload('KBA-PKG-OUTBOX', 'KBA-EXAM-OUTBOX', 'KB-2026-OUTBOX'),
        )->assertOk();
        $package = AcademyExamPackage::query()
            ->where('package_id', 'KBA-PKG-OUTBOX')
            ->firstOrFail();
        $attempt = $package->attempt;
        $attempt->update([
            'status' => 'submitted',
            'submitted_at' => now(),
            'score' => '5.00',
            'total_marks' => '5.00',
            'percentage' => '100.00',
            'result_hash' => str_repeat('c', 64),
        ]);
        $package->update(['status' => 'submitted', 'submitted_at' => now()]);

        config([
            'kernelbridge.academy_sync_enabled' => true,
            'kernelbridge.academy_api_url' => 'https://academy.test',
            'kernelbridge.academy_webhook_secret' => 'shared-academy-secret',
        ]);
        Http::preventStrayRequests();
        Http::fake([
            'https://academy.test/webhooks/alignex/results' => Http::sequence()
                ->push('temporarily unavailable', 503)
                ->push(['status' => 'received'], 200),
        ]);

        $publisher = app(KernelBridgeResultPublisher::class);
        $publisher->enqueue($attempt->refresh());
        $publisher->deliverForAttempt((string) $attempt->id);

        $this->assertDatabaseHas('kernelbridge_result_deliveries', [
            'attempt_id' => $attempt->id,
            'delivered_at' => null,
            'attempts' => 1,
        ]);

        $this->travel(3)->minutes();
        $this->assertSame(1, $publisher->retryPending());
        $this->assertDatabaseHas('kernelbridge_result_deliveries', [
            'attempt_id' => $attempt->id,
            'attempts' => 2,
        ]);
        $this->assertNotNull(
            DB::table('kernelbridge_result_deliveries')
                ->where('attempt_id', $attempt->id)
                ->value('delivered_at'),
        );
        Http::assertSentCount(2);
    }

    /**
     * @return array<string, mixed>
     */
    private function candidatePackagePayload(string $packageId, string $examId, string $candidateNumber): array
    {
        $payload = [
            'package_id' => $packageId,
            'exam' => [
                'external_id' => $examId,
                'code' => $examId,
                'title' => 'Computer Studies Exam',
                'starts_at' => now()->subHour()->toIso8601String(),
                'ends_at' => now()->addHours(2)->toIso8601String(),
                'duration_minutes' => 60,
                'attempt_limit' => 1,
                'delivery_mode' => 'online',
                'return_url' => 'http://academy.test/student/assessments/1/return',
                'result_url' => 'http://academy.test/student/assessments/1/result',
            ],
            'candidate' => [
                'external_id' => 'KBA-STUDENT-LIMIT',
                'candidate_number' => $candidateNumber,
                'first_name' => 'Ada',
                'last_name' => 'Lovelace',
            ],
            'questions' => [[
                'external_id' => 'KBA-Q-LIMIT',
                'question_type' => 'single_choice',
                'prompt' => 'What is 2 + 2?',
                'marks' => '5.00',
                'options' => [
                    ['external_id' => 'KBA-O-LIMIT-1', 'text' => '4', 'is_correct' => true],
                    ['external_id' => 'KBA-O-LIMIT-2', 'text' => '3', 'is_correct' => false],
                ],
            ]],
        ];
        $payload['package_hash'] = hash('sha256', json_encode(
            $payload,
            JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
        ));

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function sendSignedPackage(array $payload)
    {
        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        $timestamp = (string) now()->timestamp;
        $signature = 't='.$timestamp.',v1='.hash_hmac(
            'sha256',
            $timestamp.'.'.$body,
            'shared-academy-secret',
        );

        return $this->call('POST', '/api/integrations/kernelbridge/packages', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_KERNELBRIDGE_SIGNATURE' => $signature,
        ], $body);
    }
}

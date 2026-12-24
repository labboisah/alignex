<?php

namespace Tests\Feature;

use App\Models\ClientAppIntegration;
use App\Models\ClientExamPackage;
use App\Models\Institution;
use App\Models\Organization;
use App\Models\OrganizationLicenseAssociation;
use App\Models\User;
use App\Services\ClientAppCredentialService;
use App\Services\ClientAppResultPublisher;
use App\Services\ClientExamPackageService;
use App\Services\ClientWebhookUrlPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ClientExamPackageTest extends TestCase
{
    use RefreshDatabase;

    public function test_client_can_publish_an_immutable_package_and_issue_one_time_candidate_launches(): void
    {
        [, $token] = $this->createIntegration();
        $payload = $this->packagePayload();
        $payload['package_hash'] = app(ClientExamPackageService::class)->contentHash($payload);

        $published = $this->withToken($token)
            ->postJson('/api/integrations/v1/exam-packages', $payload)
            ->assertCreated()
            ->assertJsonPath('status', ClientExamPackage::STATUS_ACCEPTED)
            ->assertJsonPath('candidate_count', 2);

        $package = ClientExamPackage::query()->sole();
        $this->assertSame($payload['package_hash'], $package->content_hash);
        $this->assertDatabaseCount('candidate_exam_attempts', 2);
        $this->assertDatabaseCount('candidate_papers', 2);
        $this->assertDatabaseHas('client_app_integration_events', [
            'event_type' => 'package.published',
        ]);

        $paper = $package->exam->attempts()->firstOrFail()->papers()->firstOrFail();
        $optionsByExternalId = $package->exam->examSubjects()->firstOrFail()->subject->questionBanks()->firstOrFail()
            ->questions()->firstOrFail()->options()->get()->keyBy('external_id');
        $expectedOptionIds = collect(['opt-b', 'opt-a'])
            ->map(fn (string $externalId) => $optionsByExternalId[$externalId]->id)
            ->all();
        $this->assertSame($expectedOptionIds, $paper->option_order);

        $this->withToken($token)
            ->postJson('/api/integrations/v1/exam-packages', $payload)
            ->assertOk()
            ->assertJsonPath('exam_id', (string) $package->exam_id);
        $this->assertDatabaseCount('client_exam_packages', 1);
        $this->assertDatabaseCount('candidate_exam_attempts', 2);

        $changed = $payload;
        $changed['questions'][0]['prompt'] = 'Changed content';
        $changed['package_hash'] = app(ClientExamPackageService::class)->contentHash(
            array_diff_key($changed, ['package_hash' => true]),
        );
        $this->withToken($token)
            ->postJson('/api/integrations/v1/exam-packages', $changed)
            ->assertConflict();

        $launch = $this->withToken($token)
            ->postJson('/api/integrations/v1/candidate-launches', [
                'package_id' => $payload['package_id'],
                'revision' => $payload['revision'],
                'external_candidate_id' => 'candidate-1',
            ])
            ->assertOk();
        $launchUrl = (string) $launch->json('launch_url');
        parse_str((string) parse_url($launchUrl, PHP_URL_FRAGMENT), $fragment);
        $this->assertNotEmpty($fragment['launch_token'] ?? null);
        $this->assertStringNotContainsString('candidate_number=', $launchUrl);

        $login = $this->postJson('/api/candidate/login', [
            'launch_token' => $fragment['launch_token'],
            'device_fingerprint' => 'client-app-test-device',
        ]);
        $login->assertOk()
            ->assertJsonPath('attempt.status', 'in_progress')
            ->assertJsonMissing(['is_correct' => true]);
        $this->assertNotNull($package->candidates()->firstOrFail()->refresh()->launch_token_used_at);

        $nextRevision = $payload;
        $nextRevision['revision'] = 2;
        $nextRevision['package_hash'] = app(ClientExamPackageService::class)->contentHash(
            array_diff_key($nextRevision, ['package_hash' => true]),
        );
        $this->withToken($token)
            ->postJson('/api/integrations/v1/exam-packages', $nextRevision)
            ->assertConflict();

        $this->postJson('/api/candidate/login', [
            'launch_token' => $fragment['launch_token'],
            'device_fingerprint' => 'client-app-test-device',
        ])->assertUnauthorized();

        $replacement = $this->withToken($token)
            ->postJson('/api/integrations/v1/candidate-launches', [
                'package_id' => $payload['package_id'],
                'revision' => $payload['revision'],
                'external_candidate_id' => 'candidate-1',
            ])
            ->assertOk();
        parse_str((string) parse_url($replacement->json('launch_url'), PHP_URL_FRAGMENT), $replacementFragment);
        $this->postJson('/api/candidate/login', [
            'launch_token' => $replacementFragment['launch_token'],
            'device_fingerprint' => 'client-app-test-device',
        ])->assertOk()->assertJsonPath('attempt.status', 'in_progress');

        $this->withToken($token)
            ->getJson('/api/integrations/v1/exam-packages/'.$payload['package_id'].'/1')
            ->assertOk()
            ->assertJsonPath('status', ClientExamPackage::STATUS_IN_PROGRESS)
            ->assertJsonPath('completed_count', 0);
    }

    public function test_package_rejects_bad_hash_invalid_papers_and_cross_integration_replay(): void
    {
        [$integration, $token] = $this->createIntegration();
        $payload = $this->packagePayload();
        $payload['package_hash'] = str_repeat('a', 64);
        $this->withToken($token)->postJson('/api/integrations/v1/exam-packages', $payload)->assertUnprocessable();
        $this->assertDatabaseCount('client_exam_packages', 0);

        $payload = $this->packagePayload();
        $payload['candidates'][0]['paper'][0]['question_external_id'] = 'missing-question';
        $payload['package_hash'] = app(ClientExamPackageService::class)->contentHash(
            array_diff_key($payload, ['package_hash' => true]),
        );
        $this->withToken($token)->postJson('/api/integrations/v1/exam-packages', $payload)->assertUnprocessable();
        $this->assertDatabaseCount('client_exam_packages', 0);

        [$otherIntegration, $otherToken] = $this->createIntegration('Second client app');
        $payload = $this->packagePayload();
        $payload['package_hash'] = app(ClientExamPackageService::class)->contentHash($payload);
        $this->withToken($token)->postJson('/api/integrations/v1/exam-packages', $payload)->assertCreated();
        $this->withToken($otherToken)->postJson('/api/integrations/v1/exam-packages', $payload)->assertCreated();

        $this->assertSame(2, ClientExamPackage::query()->count());
        $this->assertNotSame(
            ClientExamPackage::query()->where('client_app_integration_id', $integration->id)->value('exam_id'),
            ClientExamPackage::query()->where('client_app_integration_id', $otherIntegration->id)->value('exam_id'),
        );
        $package = ClientExamPackage::query()->where('client_app_integration_id', $integration->id)->firstOrFail();
        $this->withToken($otherToken)
            ->getJson('/api/integrations/v1/exam-packages/'.$package->package_id.'/'.$package->revision)
            ->assertOk()
            ->assertJsonPath('package_hash', $package->content_hash);

        [, $unrelatedToken] = $this->createIntegration('Unrelated client app');
        $this->withToken($otherToken)
            ->getJson('/api/integrations/v1/me')
            ->assertJsonPath('integration.client_id', $otherIntegration->client_id);
        $this->withToken($unrelatedToken)
            ->getJson('/api/integrations/v1/exam-packages/'.$package->package_id.'/'.$package->revision)
            ->assertNotFound();
    }

    public function test_institution_integration_publishes_exam_data_only_to_its_institution_scope(): void
    {
        $institution = Institution::query()->create([
            'name' => 'Package Institution',
            'code' => 'PKG-INST',
            'institution_type' => 'university',
            'email' => 'package-institution@example.test',
            'status' => Institution::STATUS_ACTIVE,
        ]);
        OrganizationLicenseAssociation::query()->create([
            'license_owner_type' => Institution::class,
            'license_owner_id' => $institution->id,
            'provider' => 'kernelbridge',
            'product_code' => 'ALIGNEX',
            'status' => 'active',
            'entitlements' => [
                'api_integration' => true,
                'alignex.limit.max_exams' => 'unlimited',
                'alignex.limit.max_candidates' => 'unlimited',
                'alignex.limit.max_exam_candidate' => 'unlimited',
                'alignex.limit.max_banks' => 'unlimited',
                'alignex.limit.max_bank_questions' => 'unlimited',
                'alignex.limit.max_subjects' => 'unlimited',
            ],
        ]);
        $admin = User::factory()->create([
            'role' => User::ROLE_INSTITUTION_ADMIN,
            'institution_id' => $institution->id,
        ]);
        $issued = app(ClientAppCredentialService::class)->create(
            $institution,
            $admin,
            'Institution website',
            'php',
            'https://institution.example.test/webhooks/alignex',
        );
        $payload = $this->packagePayload();
        $payload['package_hash'] = app(ClientExamPackageService::class)->contentHash($payload);

        $this->withToken($issued['token'])
            ->postJson('/api/integrations/v1/exam-packages', $payload)
            ->assertCreated();

        $this->assertDatabaseHas('exams', [
            'institution_id' => $institution->id,
            'exam_owner_type' => 'institution',
            'exam_owner_id' => $institution->id,
        ]);
        $this->assertDatabaseHas('question_banks', [
            'institution_id' => $institution->id,
            'owner_type' => 'institution',
            'owner_id' => $institution->id,
        ]);
        $this->assertDatabaseHas('candidates', [
            'institution_id' => $institution->id,
            'owner_type' => 'institution',
            'owner_id' => $institution->id,
        ]);
    }

    public function test_oversized_package_body_is_rejected_before_validation(): void
    {
        [, $token] = $this->createIntegration();

        $this->withToken($token)
            ->postJson('/api/integrations/v1/exam-packages', [
                'padding' => str_repeat('x', 10_485_761),
            ])
            ->assertStatus(413);
    }

    public function test_package_publish_rate_limit_is_per_integration(): void
    {
        [, $token] = $this->createIntegration();
        $payload = $this->packagePayload();
        $payload['package_hash'] = app(ClientExamPackageService::class)->contentHash($payload);

        for ($request = 0; $request < 10; $request++) {
            $this->withToken($token)
                ->postJson('/api/integrations/v1/exam-packages', $payload)
                ->assertSuccessful();
        }

        $this->withToken($token)
            ->postJson('/api/integrations/v1/exam-packages', $payload)
            ->assertTooManyRequests();
    }

    public function test_result_callback_is_durable_signed_and_retried_without_changing_event(): void
    {
        [, $token] = $this->createIntegration();
        [, $otherToken] = $this->createIntegration('Other client app');
        $payload = $this->packagePayload();
        $payload['package_hash'] = app(ClientExamPackageService::class)->contentHash($payload);
        $this->withToken($token)->postJson('/api/integrations/v1/exam-packages', $payload)->assertCreated();

        $package = ClientExamPackage::query()->sole();
        $attempt = $package->candidates()->firstOrFail()->attempt;
        $attempt->update([
            'status' => 'submitted',
            'started_at' => now()->subMinutes(20),
            'submitted_at' => now(),
            'score' => '5.00',
            'total_marks' => '5.00',
            'percentage' => '100.00',
            'grade' => 'A',
            'result_status' => 'passed',
            'result_hash' => str_repeat('c', 64),
        ]);

        $this->mock(ClientWebhookUrlPolicy::class)
            ->shouldReceive('assertSafe')
            ->times(3);
        Http::preventStrayRequests();
        Http::fake([
            'https://client.example.com/webhooks/alignex/results' => Http::sequence()
                ->push('temporarily unavailable', 503)
                ->push(['status' => 'received'], 200)
                ->push(['status' => 'received'], 200),
        ]);

        $publisher = app(ClientAppResultPublisher::class);
        $publisher->enqueue($attempt->refresh());
        $publisher->enqueue($attempt->refresh());
        $this->assertDatabaseCount('client_app_result_deliveries', 1);
        $publisher->deliverForAttempt((string) $attempt->id);

        $delivery = DB::table('client_app_result_deliveries')->sole();
        $this->assertNull($delivery->delivered_at);
        $this->assertSame(1, $delivery->attempts);
        $this->assertSame($package->content_hash, data_get(json_decode($delivery->payload, true), 'package.package_hash'));

        $this->travel(3)->minutes();
        $this->assertSame(1, $publisher->retryPending());
        $delivery = DB::table('client_app_result_deliveries')->sole();
        $this->assertNotNull($delivery->delivered_at);
        $this->assertNull($delivery->acknowledged_at);
        $this->assertSame(2, $delivery->attempts);
        $this->withToken($token)
            ->getJson('/api/integrations/v1/exam-packages/'.$package->package_id.'/'.$package->revision)
            ->assertOk()
            ->assertJsonPath('candidates.0.result_delivery_status', 'awaiting_acknowledgement');
        $this->travel(5)->minutes();
        $this->assertSame(1, $publisher->retryPending());
        $this->assertDatabaseCount('client_app_result_deliveries', 1);
        $this->assertNull(DB::table('client_app_result_deliveries')->value('acknowledged_at'));
        $this->withToken($token)
            ->postJson('/api/integrations/v1/result-deliveries/'.$delivery->event_id.'/acknowledge')
            ->assertOk()
            ->assertJsonPath('acknowledged', true)
            ->assertJsonPath('already_acknowledged', false);
        $this->withToken($token)
            ->postJson('/api/integrations/v1/result-deliveries/'.$delivery->event_id.'/acknowledge')
            ->assertOk()
            ->assertJsonPath('already_acknowledged', true);
        $this->travel(1)->day();
        $this->assertSame(0, $publisher->retryPending());
        $this->withToken($otherToken)
            ->postJson('/api/integrations/v1/result-deliveries/'.$delivery->event_id.'/acknowledge')
            ->assertNotFound();
        $status = $this->withToken($token)
            ->getJson('/api/integrations/v1/exam-packages/'.$package->package_id.'/'.$package->revision)
            ->assertOk()
            ->assertJsonPath('candidates.0.result_delivery_status', 'acknowledged');
        $this->assertNotEmpty($status->json('candidates.0.result_delivery_acknowledged_at'));
        Http::assertSent(function (ClientRequest $request) use ($delivery): bool {
            $timestamp = explode(',', (string) $request->header('X-AlignEx-Signature')[0])[0];
            $timestamp = substr($timestamp, 2);
            $signature = explode(',', (string) $request->header('X-AlignEx-Signature')[0])[1];
            $signature = substr($signature, 3);

            return hash_equals(
                hash_hmac('sha256', $timestamp.'.'.$request->body(), 'client-webhook-secret'),
                $signature,
            ) && $request->header('X-AlignEx-Event-Id') === [$delivery->event_id];
        });
        Http::assertSentCount(3);
    }

    public function test_candidate_submission_queues_a_client_result_callback(): void
    {
        [, $token] = $this->createIntegration();
        $payload = $this->packagePayload();
        $payload['package_hash'] = app(ClientExamPackageService::class)->contentHash($payload);
        $this->withToken($token)->postJson('/api/integrations/v1/exam-packages', $payload)->assertCreated();
        $package = ClientExamPackage::query()->sole();

        $launch = $this->withToken($token)->postJson('/api/integrations/v1/candidate-launches', [
            'package_id' => $payload['package_id'],
            'revision' => $payload['revision'],
            'external_candidate_id' => 'candidate-1',
        ])->assertOk();
        parse_str((string) parse_url($launch->json('launch_url'), PHP_URL_FRAGMENT), $fragment);
        $login = $this->postJson('/api/candidate/login', [
            'launch_token' => $fragment['launch_token'],
            'device_fingerprint' => 'submission-test-device',
        ])->assertOk();

        $this->mock(ClientWebhookUrlPolicy::class)
            ->shouldReceive('assertSafe')
            ->atMost()
            ->once();
        Http::fake(['https://client.example.com/webhooks/alignex/results' => Http::response(['status' => 'received'])]);

        $this->withToken($login->json('exam_token'))
            ->postJson('/api/candidate/submit')
            ->assertOk()
            ->assertJsonPath('submitted', true);

        $attempt = $package->candidates()->where('external_candidate_id', 'candidate-1')->firstOrFail()->attempt;
        $this->assertDatabaseHas('client_app_result_deliveries', [
            'client_app_integration_id' => $package->client_app_integration_id,
            'attempt_id' => $attempt->id,
            'event_id' => 'alignex-result-'.$attempt->id,
        ]);
    }

    public function test_candidate_disqualification_queues_terminal_client_callback_without_a_score(): void
    {
        [, $token] = $this->createIntegration();
        $payload = $this->packagePayload();
        $payload['package_hash'] = app(ClientExamPackageService::class)->contentHash($payload);
        $this->withToken($token)->postJson('/api/integrations/v1/exam-packages', $payload)->assertCreated();
        $package = ClientExamPackage::query()->sole();
        $package->exam->forceFill(['settings' => ['max_tab_switches' => 1]])->save();

        $launch = $this->withToken($token)->postJson('/api/integrations/v1/candidate-launches', [
            'package_id' => $payload['package_id'],
            'revision' => $payload['revision'],
            'external_candidate_id' => 'candidate-1',
        ])->assertOk();
        parse_str((string) parse_url($launch->json('launch_url'), PHP_URL_FRAGMENT), $fragment);
        $login = $this->postJson('/api/candidate/login', [
            'launch_token' => $fragment['launch_token'],
            'device_fingerprint' => 'disqualification-test-device',
        ])->assertOk();

        $this->mock(ClientWebhookUrlPolicy::class)
            ->shouldReceive('assertSafe')
            ->once();
        Http::fake(['https://client.example.com/webhooks/alignex/results' => Http::response(['status' => 'received'])]);

        $this->withToken($login->json('exam_token'))
            ->postJson('/api/candidate/event', ['event_type' => 'window_blur'])
            ->assertOk()
            ->assertJsonPath('disqualified', false);
        $this->withToken($login->json('exam_token'))
            ->postJson('/api/candidate/event', ['event_type' => 'window_blur'])
            ->assertOk()
            ->assertJsonPath('disqualified', true);

        $delivery = DB::table('client_app_result_deliveries')->sole();
        $callback = json_decode($delivery->payload, true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('exam.attempt.disqualified', $callback['event_type']);
        $this->assertSame('disqualified', $callback['delivery']['status']);
        $this->assertSame('disqualified', $callback['result']['status']);
        $this->assertNull($callback['result']['score']);
        $this->assertSame('Maximum tab switches exceeded.', $callback['delivery']['disqualification_reason']);
    }

    /**
     * @return array{ClientAppIntegration, string}
     */
    private function createIntegration(string $name = 'Client app'): array
    {
        $organization = Organization::factory()->create(['status' => Organization::STATUS_ACTIVE]);
        OrganizationLicenseAssociation::query()->create([
            'organization_id' => $organization->id,
            'license_owner_type' => $organization->getMorphClass(),
            'license_owner_id' => $organization->id,
            'business_uuid' => $organization->uuid,
            'provider' => 'kernelbridge',
            'product_code' => 'ALIGNEX',
            'status' => 'active',
            'entitlements' => [
                'api_integration' => true,
                'alignex.limit.max_exams' => 'unlimited',
                'alignex.limit.max_candidates' => 'unlimited',
                'alignex.limit.max_exam_candidate' => 'unlimited',
                'alignex.limit.max_banks' => 'unlimited',
                'alignex.limit.max_bank_questions' => 'unlimited',
                'alignex.limit.max_subjects' => 'unlimited',
                'alignex.limit.max_courses' => 'unlimited',
                'alignex.limit.max_department' => 'unlimited',
                'alignex.limit.max_facilitator' => 'unlimited',
                'alignex.limit.max_teachers' => 'unlimited',
            ],
        ]);
        $admin = User::factory()->create([
            'role' => User::ROLE_ORGANIZATION_ADMIN,
            'organization_id' => $organization->id,
        ]);
        $issued = app(ClientAppCredentialService::class)->create(
            $organization,
            $admin,
            $name,
            'php',
            'https://client.example.com/webhooks/alignex/results',
        );
        $issued['integration']->forceFill(['webhook_secret' => 'client-webhook-secret'])->save();

        return [$issued['integration'], $issued['token']];
    }

    /**
     * @return array<string, mixed>
     */
    private function packagePayload(): array
    {
        return [
            'contract_version' => 'alignex.exam-package.v1',
            'package_id' => 'exam-package-2026-001',
            'revision' => 1,
            'exam' => [
                'external_id' => 'client-exam-001',
                'title' => 'Published Mathematics Exam',
                'category' => 'assessment',
                'delivery_mode' => 'online',
                'starts_at' => now()->subMinute()->toIso8601String(),
                'ends_at' => now()->addHour()->toIso8601String(),
                'duration_minutes' => 45,
                'attempt_limit' => 1,
                'pass_mark' => '2.50',
                'timezone' => 'UTC',
            ],
            'candidates' => [[
                'external_id' => 'candidate-1',
                'candidate_number' => 'C-001',
                'first_name' => 'Ada',
                'last_name' => 'Lovelace',
                'email' => 'ada@example.test',
                'paper' => [[
                    'question_external_id' => 'question-1',
                    'question_order' => 1,
                    'option_order' => ['opt-b', 'opt-a'],
                ]],
            ], [
                'external_id' => 'candidate-2',
                'candidate_number' => 'C-002',
                'first_name' => 'Grace',
                'last_name' => 'Hopper',
                'paper' => [[
                    'question_external_id' => 'question-1',
                    'question_order' => 1,
                    'option_order' => ['opt-a', 'opt-b'],
                ]],
            ]],
            'questions' => [[
                'external_id' => 'question-1',
                'question_type' => 'single_choice',
                'prompt' => 'What is 2 + 2?',
                'marks' => '5.00',
                'options' => [
                    ['external_id' => 'opt-a', 'text' => '4', 'is_correct' => true],
                    ['external_id' => 'opt-b', 'text' => '3', 'is_correct' => false],
                ],
            ]],
        ];
    }
}

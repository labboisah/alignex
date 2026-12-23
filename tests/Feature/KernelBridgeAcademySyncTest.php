<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KernelBridgeAcademySyncTest extends TestCase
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

    public function test_signed_candidate_sync_upserts_candidate(): void
    {
        $payload = [
            'organization_id' => $this->organization->id,
            'candidate' => [
                'external_id' => 'KBA-STUDENT-1',
                'candidate_number' => 'KB-2026-000001',
                'first_name' => 'Ada',
                'last_name' => 'Lovelace',
                'email' => 'ada@example.com',
                'phone' => '08000000000',
                'status' => 'active',
            ],
        ];
        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        $timestamp = (string) now()->timestamp;
        $signature = 't='.$timestamp.',v1='.hash_hmac(
            'sha256',
            $timestamp.'.'.$body,
            'shared-academy-secret',
        );

        $this->call('POST', '/api/integrations/kernelbridge/candidates', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_KERNELBRIDGE_SIGNATURE' => $signature,
        ], $body)->assertOk();

        $this->assertDatabaseHas('candidates', [
            'organization_id' => $this->organization->id,
            'candidate_number' => 'KB-2026-000001',
            'first_name' => 'Ada',
            'last_name' => 'Lovelace',
        ]);
    }

    public function test_signed_exam_sync_upserts_assessment_exam(): void
    {
        $payload = [
            'organization_id' => $this->organization->id,
            'exam' => [
                'external_id' => 'KBA-EXAM-1',
                'code' => 'KB-EXAM-1',
                'title' => 'Continuous Assessment',
                'exam_category' => 'assessment',
                'exam_mode' => 'traditional',
                'delivery_mode' => 'online',
                'starts_at' => now()->subHour()->toIso8601String(),
                'ends_at' => now()->addHours(2)->toIso8601String(),
                'duration_minutes' => 60,
                'attempt_limit' => 1,
                'candidate_alignex_ids' => [],
            ],
        ];
        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        $timestamp = (string) now()->timestamp;
        $signature = 't='.$timestamp.',v1='.hash_hmac(
            'sha256',
            $timestamp.'.'.$body,
            'shared-academy-secret',
        );

        $this->call('POST', '/api/integrations/kernelbridge/exams', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_KERNELBRIDGE_SIGNATURE' => $signature,
        ], $body)->assertOk();

        $this->assertDatabaseHas('exams', [
            'organization_id' => $this->organization->id,
            'code' => 'KB-EXAM-1',
            'title' => 'Continuous Assessment',
            'exam_category' => 'assessment',
            'mode' => 'traditional',
        ]);
    }

    public function test_unsigned_integration_request_is_rejected(): void
    {
        $payload = [
            'organization_id' => $this->organization->id,
            'candidate' => [
                'external_id' => 'KBA-STUDENT-2',
                'candidate_number' => 'KB-2026-000002',
                'first_name' => 'Grace',
                'last_name' => 'Hopper',
                'status' => 'active',
            ],
        ];

        $this->postJson('/api/integrations/kernelbridge/candidates', $payload)
            ->assertUnauthorized();
    }
}

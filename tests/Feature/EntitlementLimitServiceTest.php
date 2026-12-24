<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\Exam;
use App\Models\Candidate;
use App\Models\Organization;
use App\Models\OrganizationLicenseAssociation;
use App\Models\QuestionBank;
use App\Models\User;
use App\Services\EntitlementLimitService;
use App\Services\PlanFeatureService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class EntitlementLimitServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_account_entitlement_limits_subtenant_usage_and_rejects_over_limit_writes(): void
    {
        $organization = Organization::factory()->create();
        $institution = Institution::query()->create([
            'organization_id' => $organization->id,
            'name' => 'Test Institution',
            'code' => 'TEST-INSTITUTION',
        ]);
        $user = User::factory()->create([
            'role' => User::ROLE_INSTITUTION_ADMIN,
            'organization_id' => $organization->id,
            'institution_id' => $institution->id,
        ]);
        OrganizationLicenseAssociation::query()->create([
            'organization_id' => $organization->id,
            'license_owner_type' => $organization->getMorphClass(),
            'license_owner_id' => $organization->id,
            'provider' => 'kernelbridge',
            'product_code' => 'ALIGNEX',
            'status' => 'active',
            'entitlements' => [
                'alignex.limit.max_banks' => ['enabled' => true, 'limit' => 1],
            ],
        ]);
        QuestionBank::query()->create([
            'owner_type' => 'organization',
            'owner_id' => $organization->id,
            'organization_id' => $organization->id,
            'name' => 'Existing bank',
            'code' => 'EXISTING',
            'status' => QuestionBank::STATUS_ACTIVE,
        ]);

        $limits = app(EntitlementLimitService::class);

        $this->assertSame(1, $limits->countForUserScope($user, QuestionBank::class));
        $this->assertSame(1, app(PlanFeatureService::class)->limitForUser($user, 'max_banks'));

        $this->expectException(ValidationException::class);
        $limits->withinUserScope($user, function () use ($limits, $user): void {
            $limits->assertWithinLimit($user, 'max_banks', 1, 1, 'name', 'question banks');
        });
    }

    public function test_explicit_unlimited_limit_is_unbounded_and_missing_active_grant_is_rejected(): void
    {
        $organization = Organization::factory()->create();
        OrganizationLicenseAssociation::query()->create([
            'organization_id' => $organization->id,
            'license_owner_type' => $organization->getMorphClass(),
            'license_owner_id' => $organization->id,
            'provider' => 'kernelbridge',
            'product_code' => 'ALIGNEX',
            'status' => 'active',
            'entitlements' => ['alignex.limit.max_banks' => 'unlimited'],
        ]);

        $limits = app(EntitlementLimitService::class);

        $limits->assertWithinOwnerLimit($organization, 'max_banks', 100, 500);
        $this->assertNull(app(PlanFeatureService::class)->limitForOwner($organization, 'max_courses'));

        $this->expectException(ValidationException::class);
        $limits->assertWithinOwnerLimit($organization, 'max_courses', 0, 1);
    }

    public function test_unlicensed_owner_with_no_local_limit_keeps_existing_unbounded_behavior(): void
    {
        $organization = Organization::factory()->create();
        $this->assertNull(app(PlanFeatureService::class)->limitForOwner($organization, 'max_courses'));

        app(EntitlementLimitService::class)->assertWithinOwnerLimit($organization, 'max_courses', 100, 500);
    }

    public function test_exam_usage_only_counts_the_current_calendar_month(): void
    {
        $organization = Organization::factory()->create();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-15 12:00:00', 'UTC'));

        try {
            Exam::factory()->create([
                'organization_id' => $organization->id,
                'created_at' => '2026-11-30 22:59:59',
                'updated_at' => '2026-11-30 22:59:59',
            ]);
            Exam::factory()->create([
                'organization_id' => $organization->id,
                'created_at' => '2026-11-30 23:00:00',
                'updated_at' => '2026-11-30 23:00:00',
            ]);

            $limits = app(EntitlementLimitService::class);

            $this->assertSame(
                1,
                $limits->countForOwnerInCurrentCalendarMonth(
                    $organization,
                    Exam::class,
                    'max_exams',
                ),
            );
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_candidate_and_question_bank_usage_only_count_the_current_calendar_month(): void
    {
        $organization = Organization::factory()->create();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-15 12:00:00', 'UTC'));

        try {
            Candidate::factory()->create([
                'organization_id' => $organization->id,
                'created_at' => '2026-11-30 22:59:59',
                'updated_at' => '2026-11-30 22:59:59',
            ]);
            Candidate::factory()->create([
                'organization_id' => $organization->id,
                'created_at' => '2026-12-01 00:30:00',
                'updated_at' => '2026-12-01 00:30:00',
            ]);

            QuestionBank::factory()->create([
                'owner_type' => 'organization',
                'owner_id' => $organization->id,
                'organization_id' => $organization->id,
                'created_at' => '2026-12-02 00:30:00',
                'updated_at' => '2026-12-02 00:30:00',
            ]);

            $limits = app(EntitlementLimitService::class);

            $this->assertSame(
                1,
                $limits->countForOwnerInCurrentCalendarMonth($organization, Candidate::class, 'max_candidates'),
            );
            $this->assertSame(
                1,
                $limits->countForOwnerInCurrentCalendarMonth($organization, QuestionBank::class, 'max_banks'),
            );
        } finally {
            CarbonImmutable::setTestNow();
        }
    }
}

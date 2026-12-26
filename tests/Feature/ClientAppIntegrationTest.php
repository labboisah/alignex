<?php

namespace Tests\Feature;

use App\Models\ClientAppIntegration;
use App\Models\CbtCenter;
use App\Models\Center;
use App\Models\Institution;
use App\Models\Organization;
use App\Models\OrganizationLicenseAssociation;
use App\Models\ProfessionalSchool;
use App\Models\School;
use App\Models\SecondarySchool;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ClientAppIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_organization_admin_can_create_and_authenticate_a_client_app(): void
    {
        $organization = $this->createLicensedOrganization();
        $admin = User::factory()->create([
            'role' => User::ROLE_ORGANIZATION_ADMIN,
            'organization_id' => $organization->id,
        ]);

        $response = $this->actingAs($admin)->post(route('organizations.integrations.store', $organization), [
            'name' => 'Client Exams',
            'platform' => 'python',
            'result_webhook_url' => 'https://client.example.com/webhooks/alignex/results',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('client_integration_credentials');
        $credentials = $response->getSession()->get('client_integration_credentials');
        $this->assertSame(rtrim((string) config('app.url'), '/'), $credentials['base_url']);
        $integration = ClientAppIntegration::query()->sole();

        $this->assertSame($organization->id, $integration->organization_id);
        $this->assertSame(hash('sha256', substr($credentials['token'], 37)), $integration->token_hash);
        $this->assertSame(ClientAppIntegration::SCOPES, $integration->scopes);
        $this->assertDatabaseHas('client_app_integration_events', [
            'client_app_integration_id' => $integration->id,
            'event_type' => 'integration.created',
        ]);

        $this->withToken($credentials['token'])
            ->getJson('/api/integrations/v1/me')
            ->assertOk()
            ->assertJsonPath('integration.client_id', $integration->client_id)
            ->assertJsonPath('integration.organization.id', $organization->id)
            ->assertJsonMissingPath('integration.token_hash');

        $this->assertNotNull($integration->refresh()->last_used_at);
    }

    public function test_organization_admin_has_a_website_integrations_menu_item(): void
    {
        $organization = $this->createLicensedOrganization();
        $admin = User::factory()->create([
            'role' => User::ROLE_ORGANIZATION_ADMIN,
            'organization_id' => $organization->id,
        ]);

        $this->actingAs($admin)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.navigation', function ($navigation): bool {
                    $this->assertContains('/website-integrations', $navigation->pluck('href')->all());

                    return true;
                }));
    }

    public function test_client_credentials_require_the_api_integration_entitlement(): void
    {
        $organization = Organization::factory()->create(['status' => Organization::STATUS_ACTIVE]);
        OrganizationLicenseAssociation::query()->create([
            'organization_id' => $organization->id,
            'license_owner_type' => $organization->getMorphClass(),
            'license_owner_id' => $organization->id,
            'provider' => 'kernelbridge',
            'product_code' => 'ALIGNEX',
            'status' => 'active',
            'entitlements' => [],
        ]);
        $admin = User::factory()->create([
            'role' => User::ROLE_ORGANIZATION_ADMIN,
            'organization_id' => $organization->id,
        ]);

        $this->actingAs($admin)
            ->get('/website-integrations')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('hasApiIntegrationEntitlement', false)
                ->where('deliveries.current_page', 1)
                ->where('deliveries.total', 0)
                ->has('deliveries.data', 0));

        $this->actingAs($admin)
            ->post('/website-integrations', [
                'name' => 'Unlicensed Website',
                'platform' => 'php',
                'result_webhook_url' => 'https://client.example.test/webhooks/alignex',
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('client_app_integrations', 0);
    }

    public function test_website_integration_page_shows_one_time_environment_credentials(): void
    {
        $organization = $this->createLicensedOrganization();
        $admin = User::factory()->create([
            'role' => User::ROLE_ORGANIZATION_ADMIN,
            'organization_id' => $organization->id,
        ]);

        $response = $this->actingAs($admin)->post('/website-integrations', [
            'name' => 'Website Environment Test',
            'platform' => 'php',
            'result_webhook_url' => 'https://client.example.test/webhooks/alignex',
        ]);
        $response->assertRedirect()->assertSessionHas('client_integration_credentials');
        $credentials = $response->getSession()->get('client_integration_credentials');

        $this->get('/website-integrations')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('flash.client_integration_credentials.name', 'Website Environment Test')
                ->where('flash.client_integration_credentials.client_id', $credentials['client_id'])
                ->where('flash.client_integration_credentials.token', $credentials['token'])
                ->where('flash.client_integration_credentials.webhook_secret', $credentials['webhook_secret']));
    }

    public function test_api_integration_requests_stop_when_the_owner_loses_the_entitlement(): void
    {
        $organization = $this->createLicensedOrganization();
        $admin = User::factory()->create([
            'role' => User::ROLE_ORGANIZATION_ADMIN,
            'organization_id' => $organization->id,
        ]);
        $response = $this->actingAs($admin)->post(route('organizations.integrations.store', $organization), [
            'name' => 'Client Exams',
            'platform' => 'php',
            'result_webhook_url' => 'https://client.example.test/webhooks/alignex',
        ]);
        $token = $response->getSession()->get('client_integration_credentials')['token'];
        OrganizationLicenseAssociation::query()
            ->where('license_owner_type', $organization->getMorphClass())
            ->where('license_owner_id', $organization->id)
            ->sole()
            ->update(['entitlements' => []]);

        $this->withToken($token)->getJson('/api/integrations/v1/me')->assertForbidden();
        $this->actingAs($admin)
            ->post(route('organizations.integrations.rotate', [$organization, ClientAppIntegration::query()->sole()]))
            ->assertForbidden();
    }

    public function test_institution_admin_can_create_entity_scoped_website_credentials(): void
    {
        $institution = Institution::query()->create([
            'name' => 'Integration Test Institution',
            'code' => 'INT-TEST-'.fake()->unique()->numerify('####'),
            'institution_type' => 'university',
            'email' => 'institution@example.test',
            'status' => Institution::STATUS_ACTIVE,
        ]);
        OrganizationLicenseAssociation::query()->create([
            'license_owner_type' => Institution::class,
            'license_owner_id' => $institution->id,
            'provider' => 'kernelbridge',
            'product_code' => 'ALIGNEX',
            'status' => 'active',
            'entitlements' => ['api_integration' => true],
        ]);
        $admin = User::factory()->create([
            'role' => User::ROLE_INSTITUTION_ADMIN,
            'institution_id' => $institution->id,
        ]);

        $response = $this->actingAs($admin)->post('/website-integrations', [
            'name' => 'Institution Website',
            'platform' => 'php',
            'result_webhook_url' => 'https://institution.example.test/webhooks/alignex',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('client_integration_credentials');
        $credentials = $response->getSession()->get('client_integration_credentials');
        $this->assertSame(rtrim((string) config('app.url'), '/'), $credentials['base_url']);
        $integration = ClientAppIntegration::query()->sole();
        $this->assertSame(Institution::class, $integration->owner_type);
        $this->assertSame($institution->id, $integration->owner_id);
        $this->assertNull($integration->organization_id);
        $this->assertSame($institution->id, $integration->owner->id);

        $token = $credentials['token'];
        $this->withToken($token)
            ->getJson('/api/integrations/v1/me')
            ->assertOk()
            ->assertJsonPath('integration.owner.type', 'institution')
            ->assertJsonPath('integration.owner.id', $institution->id);

        $this->actingAs($admin)
            ->get('/dashboard')
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.navigation', function ($navigation): bool {
                    $this->assertContains('/website-integrations', $navigation->pluck('href')->all());

                    return true;
                }));
    }

    public function test_all_registered_entity_admin_roles_can_create_scoped_website_credentials(): void
    {
        $entities = [
            [
                Organization::class,
                User::ROLE_ORGANIZATION_ADMIN,
                'organization_id',
                fn () => Organization::factory()->create(['status' => Organization::STATUS_ACTIVE]),
            ],
            [
                Institution::class,
                User::ROLE_INSTITUTION_ADMIN,
                'institution_id',
                fn () => Institution::query()->create([
                    'name' => 'Institution '.fake()->unique()->numerify('####'),
                    'code' => 'INST-'.fake()->unique()->numerify('####'),
                    'institution_type' => 'university',
                    'email' => fake()->unique()->safeEmail(),
                    'status' => Institution::STATUS_ACTIVE,
                ]),
            ],
            [
                SecondarySchool::class,
                User::ROLE_SECONDARY_SCHOOL_ADMIN,
                'secondary_school_id',
                fn () => SecondarySchool::query()->create([
                    'name' => 'Secondary '.fake()->unique()->numerify('####'),
                    'code' => 'SEC-'.fake()->unique()->numerify('####'),
                    'contact_person' => 'Principal',
                    'email' => fake()->unique()->safeEmail(),
                    'status' => SecondarySchool::STATUS_ACTIVE,
                ]),
            ],
            [
                ProfessionalSchool::class,
                User::ROLE_PROFESSIONAL_SCHOOL_ADMIN,
                'professional_school_id',
                fn () => ProfessionalSchool::query()->create([
                    'name' => 'Professional '.fake()->unique()->numerify('####'),
                    'code' => 'PRO-'.fake()->unique()->numerify('####'),
                    'contact_person' => 'Registrar',
                    'email' => fake()->unique()->safeEmail(),
                    'status' => ProfessionalSchool::STATUS_ACTIVE,
                ]),
            ],
            [
                CbtCenter::class,
                User::ROLE_CBT_CENTER_ADMIN,
                'cbt_center_id',
                fn () => CbtCenter::query()->create([
                    'name' => 'CBT '.fake()->unique()->numerify('####'),
                    'code' => 'CBT-'.fake()->unique()->numerify('####'),
                    'location' => 'Test',
                    'contact_person' => 'Manager',
                    'email' => fake()->unique()->safeEmail(),
                    'status' => CbtCenter::STATUS_ACTIVE,
                ]),
            ],
            [
                School::class,
                User::ROLE_SCHOOL_ADMIN,
                'school_id',
                fn () => School::factory()->create(),
            ],
            [
                Center::class,
                User::ROLE_CENTER_ADMIN,
                'center_id',
                fn () => Center::factory()->create(),
            ],
        ];

        foreach ($entities as [$model, $role, $foreignKey, $createOwner]) {
            $owner = $createOwner();
            OrganizationLicenseAssociation::query()->create([
                'organization_id' => $owner instanceof Organization ? $owner->id : null,
                'license_owner_type' => $owner->getMorphClass(),
                'license_owner_id' => $owner->id,
                'provider' => 'kernelbridge',
                'product_code' => 'ALIGNEX',
                'status' => 'active',
                'entitlements' => ['api_integration' => true],
            ]);
            $admin = User::factory()->create([
                'role' => $role,
                $foreignKey => $owner->id,
            ]);

            $this->actingAs($admin)
                ->post('/website-integrations', [
                    'name' => 'Entity Website',
                    'platform' => 'php',
                    'result_webhook_url' => 'https://entity.example.test/webhooks/alignex',
                ])
                ->assertRedirect()
                ->assertSessionHas('client_integration_credentials');
        }

        $integrations = ClientAppIntegration::query()->get();
        $this->assertCount(count($entities), $integrations);
        foreach ($entities as [$model]) {
            $this->assertSame(1, $integrations->where('owner_type', $model)->count());
        }
    }

    public function test_invalid_revoked_and_cross_organization_credentials_are_rejected(): void
    {
        $organization = $this->createLicensedOrganization();
        $otherOrganization = $this->createLicensedOrganization();
        $admin = User::factory()->create([
            'role' => User::ROLE_ORGANIZATION_ADMIN,
            'organization_id' => $organization->id,
        ]);
        $otherAdmin = User::factory()->create([
            'role' => User::ROLE_ORGANIZATION_ADMIN,
            'organization_id' => $otherOrganization->id,
        ]);

        $response = $this->actingAs($admin)->post(route('organizations.integrations.store', $organization), [
            'name' => 'Client Exams',
            'platform' => 'java',
            'result_webhook_url' => 'https://client.example.com/webhooks/alignex/results',
        ]);
        $token = $response->getSession()->get('client_integration_credentials')['token'];
        $integration = ClientAppIntegration::query()->sole();

        $this->actingAs($admin)
            ->get(route('organizations.integrations.index', $organization))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('deliveries.current_page', 1)
                ->where('deliveries.total', 0)
                ->has('deliveries.data', 0));

        $this->actingAs($otherAdmin)
            ->get(route('organizations.integrations.index', $organization))
            ->assertForbidden();

        $this->withToken('invalid')->getJson('/api/integrations/v1/me')->assertUnauthorized();

        $this->actingAs($admin)
            ->post(route('organizations.integrations.revoke', [$organization, $integration]))
            ->assertRedirect();

        $this->withToken($token)->getJson('/api/integrations/v1/me')->assertUnauthorized();
    }

    public function test_a_revoked_client_app_can_be_restored_or_deleted(): void
    {
        $organization = $this->createLicensedOrganization();
        $admin = User::factory()->create([
            'role' => User::ROLE_ORGANIZATION_ADMIN,
            'organization_id' => $organization->id,
        ]);

        $this->actingAs($admin)->post(route('organizations.integrations.store', $organization), [
            'name' => 'Temporary Client',
            'platform' => 'php',
            'result_webhook_url' => 'https://client.example.com/webhooks/alignex/results',
        ]);
        $integration = ClientAppIntegration::query()->sole();

        $this->actingAs($admin)
            ->post(route('organizations.integrations.revoke', [$organization, $integration]))
            ->assertRedirect();
        $this->assertSame(ClientAppIntegration::STATUS_REVOKED, $integration->refresh()->status);

        $this->actingAs($admin)
            ->post(route('organizations.integrations.restore', [$organization, $integration]))
            ->assertRedirect();
        $this->assertSame(ClientAppIntegration::STATUS_ACTIVE, $integration->refresh()->status);
        $this->assertNull($integration->revoked_at);

        $this->actingAs($admin)
            ->post(route('organizations.integrations.revoke', [$organization, $integration]))
            ->assertRedirect();
        $this->actingAs($admin)
            ->delete(route('organizations.integrations.destroy', [$organization, $integration]))
            ->assertRedirect();

        $this->assertDatabaseMissing('client_app_integrations', ['id' => $integration->id]);
    }

    public function test_rotating_a_client_app_token_invalidates_the_previous_token(): void
    {
        $organization = $this->createLicensedOrganization();
        $admin = User::factory()->create([
            'role' => User::ROLE_ORGANIZATION_ADMIN,
            'organization_id' => $organization->id,
        ]);
        $response = $this->actingAs($admin)->post(route('organizations.integrations.store', $organization), [
            'name' => 'Client Exams',
            'platform' => 'go',
            'result_webhook_url' => 'https://client.example.com/webhooks/alignex/results',
        ]);
        $oldToken = $response->getSession()->get('client_integration_credentials')['token'];
        $integration = ClientAppIntegration::query()->sole();

        $rotated = $this->actingAs($admin)->post(
            route('organizations.integrations.rotate', [$organization, $integration]),
        );
        $rotated->assertRedirect()->assertSessionHas('client_integration_credentials');
        $newToken = $rotated->getSession()->get('client_integration_credentials')['token'];

        $this->withToken($oldToken)->getJson('/api/integrations/v1/me')->assertUnauthorized();
        $this->withToken($newToken)->getJson('/api/integrations/v1/me')->assertOk();
    }

    public function test_website_integration_rotation_records_an_audit_event_and_returns_credentials(): void
    {
        $organization = $this->createLicensedOrganization();
        $admin = User::factory()->create([
            'role' => User::ROLE_ORGANIZATION_ADMIN,
            'organization_id' => $organization->id,
        ]);
        $this->actingAs($admin)->post('/website-integrations', [
            'name' => 'Website Rotation Test',
            'platform' => 'php',
            'result_webhook_url' => 'https://client.example.test/webhooks/alignex',
        ])->assertRedirect();
        $integration = ClientAppIntegration::query()->sole();

        $this->post(route('website-integrations.rotate', $integration))
            ->assertRedirect()
            ->assertSessionHas('client_integration_credentials');

        $this->assertDatabaseHas('client_app_integration_events', [
            'client_app_integration_id' => $integration->id,
            'event_type' => 'integration.credentials_rotated',
        ]);
    }

    public function test_insecure_result_webhook_urls_are_rejected(): void
    {
        $organization = $this->createLicensedOrganization();
        $admin = User::factory()->create([
            'role' => User::ROLE_ORGANIZATION_ADMIN,
            'organization_id' => $organization->id,
        ]);

        $this->actingAs($admin)
            ->post(route('organizations.integrations.store', $organization), [
                'name' => 'Insecure callback',
                'platform' => 'php',
                'result_webhook_url' => 'http://127.0.0.1/internal',
            ])
            ->assertSessionHasErrors('result_webhook_url');

        $this->assertDatabaseCount('client_app_integrations', 0);
    }

    private function createLicensedOrganization(): Organization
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
            'entitlements' => ['api_integration' => true],
        ]);

        return $organization;
    }
}

<?php

namespace Tests\Feature;

use App\Models\ClientAppIntegration;
use App\Models\Organization;
use App\Models\OrganizationLicenseAssociation;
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
                ->where('auth.navigation', fn ($navigation) => $navigation->contains(
                    fn (array $item) => $item['label'] === 'Website Integrations'
                        && $item['href'] === "/organizations/{$organization->id}/integrations",
                )));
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

        $this->actingAs($otherAdmin)
            ->get(route('organizations.integrations.index', $organization))
            ->assertForbidden();

        $this->withToken('invalid')->getJson('/api/integrations/v1/me')->assertUnauthorized();

        $this->actingAs($admin)
            ->delete(route('organizations.integrations.destroy', [$organization, $integration]))
            ->assertRedirect();

        $this->withToken($token)->getJson('/api/integrations/v1/me')->assertUnauthorized();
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
            'entitlements' => [],
        ]);

        return $organization;
    }
}

<?php

namespace Tests\Feature;

use App\Models\OfflineActivationCode;
use App\Models\OfflineServerActivation;
use App\Models\Institution;
use App\Models\Organization;
use App\Models\OrganizationLicenseAssociation;
use App\Models\PricingPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class OfflineActivationCodeTest extends TestCase
{
    use RefreshDatabase;

    public function test_activation_code_screen_exposes_license_refresh_action(): void
    {
        $organization = Organization::factory()->create();
        OrganizationLicenseAssociation::query()->create([
            'organization_id' => $organization->id,
            'provider' => 'kernelbridge',
            'product_code' => 'ALIGNEX',
            'license_uuid' => '33333333-3333-4333-8333-333333333333',
            'subscription_uuid' => '44444444-4444-4444-8444-444444444444',
            'status' => 'active',
            'entitlements' => [
                'api_integration' => true,
                'delivery_online' => 'enabled',
                'delivery_offline' => 'enabled',
                'max_candidates' => '2500',
                'max_exams_per_month' => '25',
                'max_server_installations' => '1',
            ],
        ]);
        $admin = User::factory()->create([
            'role' => User::ROLE_ORGANIZATION_ADMIN,
            'organization_id' => $organization->id,
        ]);

        $this->actingAs($admin)
            ->get('/offline-activation-codes')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('OfflineActivationCodes/Index')
                ->where('canManageLicense', true)
                ->has('licenseEntitlements.features', 6)
                ->has('licenseEntitlements.limits', 4)
                ->where('licenseEntitlements.status', 'active'));
    }

    public function test_activation_code_screen_serializes_unlimited_entitlement_limits_safely(): void
    {
        $organization = Organization::factory()->create();
        OrganizationLicenseAssociation::query()->create([
            'organization_id' => $organization->id,
            'provider' => 'kernelbridge',
            'product_code' => 'ALIGNEX',
            'license_uuid' => '33333333-3333-4333-8333-333333333333',
            'subscription_uuid' => '44444444-4444-4444-8444-444444444444',
            'status' => 'active',
            'entitlements' => [
                'max_server_installations' => 'unlimited',
            ],
            'entitlement_framework' => [
                'grants' => [
                    'alignex.limit.max_candidates' => [
                        'type' => 'limit',
                        'state' => 'unlimited',
                    ],
                ],
            ],
        ]);
        $admin = User::factory()->create([
            'role' => User::ROLE_ORGANIZATION_ADMIN,
            'organization_id' => $organization->id,
        ]);

        $this->actingAs($admin)
            ->get('/offline-activation-codes')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('OfflineActivationCodes/Index')
                ->where('licenseEntitlements.limits.0.value', 'unlimited')
                ->where('licenseEntitlements.limits.1.value', 'unlimited'));
    }

    public function test_activation_code_detects_same_device_and_blocks_other_devices_until_reset(): void
    {
        $admin = User::factory()->create([
            'email' => 'admin@example.test',
            'password' => Hash::make('secret-password'),
            'role' => User::ROLE_SUPER_ADMIN,
        ]);
        $organizationAdmin = User::factory()->create([
            'role' => User::ROLE_ORGANIZATION_ADMIN,
        ]);

        $plainCode = 'AX-OFFLINE-TEST-CODE';
        $activationCode = OfflineActivationCode::query()->create([
            'created_by_user_id' => $admin->id,
            'label' => 'Offline server activation',
            'code_hash' => Hash::make($plainCode),
            'code_encrypted' => Crypt::encryptString($plainCode),
            'status' => OfflineActivationCode::STATUS_ACTIVE,
            'max_activations' => 1,
            'activation_count' => 0,
            'license_expires_at' => now()->addYear(),
        ]);

        $payload = [
            'activation_code' => $plainCode,
            'admin_email' => 'admin@example.test',
            'admin_password' => 'secret-password',
            'center_name' => 'Main Center',
        ];

        $firstActivationResponse = $this->postJson('/api/offline/activate', [
            ...$payload,
            'device_id' => 'device-one',
        ])
            ->assertOk()
            ->assertJsonPath('device_id', 'device-one')
            ->assertJsonPath('same_device', false);

        $this->assertNotEmpty($firstActivationResponse->json('sync_token'));
        $this->assertSame(1, $activationCode->refresh()->activation_count);
        $this->assertSame('device-one', $activationCode->last_device_id);

        $this->postJson('/api/offline/activate', [
            ...$payload,
            'device_id' => 'device-one',
        ])
            ->assertOk()
            ->assertJsonPath('same_device', true);

        $this->assertSame(1, $activationCode->refresh()->activation_count);

        $this->postJson('/api/offline/activate', [
            ...$payload,
            'device_id' => 'device-two',
        ])->assertConflict();

        $this->actingAs($organizationAdmin)
            ->get('/admin/manage-activation')
            ->assertForbidden();

        $this->actingAs($admin)
            ->get('/admin/manage-activation')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('OfflineActivationCodes/ResetIndex')
                ->where('codes.0.code', $plainCode)
            );

        $this->actingAs($admin)
            ->post("/admin/manage-activation/{$activationCode->id}/reset")
            ->assertRedirect('/admin/manage-activation');

        $this->assertSame(0, $activationCode->refresh()->activation_count);
        $this->assertNull($activationCode->last_device_id);
        $this->assertSame('revoked', OfflineServerActivation::query()->where('device_id', 'device-one')->value('status'));

        $this->postJson('/api/offline/activate', [
            ...$payload,
            'device_id' => 'device-two',
        ])
            ->assertOk()
            ->assertJsonPath('device_id', 'device-two')
            ->assertJsonPath('same_device', false);

        $this->assertSame(1, $activationCode->refresh()->activation_count);
        $this->assertSame('device-two', $activationCode->last_device_id);
    }

    public function test_revoked_device_activation_cannot_communicate_with_platform(): void
    {
        $admin = User::factory()->create([
            'email' => 'admin@example.test',
            'password' => Hash::make('secret-password'),
            'role' => User::ROLE_SUPER_ADMIN,
        ]);

        $plainCode = 'AX-OFFLINE-REVOKE-TEST';
        $activationCode = OfflineActivationCode::query()->create([
            'created_by_user_id' => $admin->id,
            'label' => 'Offline server activation',
            'code_hash' => Hash::make($plainCode),
            'code_encrypted' => Crypt::encryptString($plainCode),
            'status' => OfflineActivationCode::STATUS_ACTIVE,
            'max_activations' => 1,
            'activation_count' => 0,
            'license_expires_at' => now()->addYear(),
        ]);

        $activationResponse = $this->postJson('/api/offline/activate', [
            'activation_code' => $plainCode,
            'device_id' => 'device-one',
            'admin_email' => 'admin@example.test',
            'admin_password' => 'secret-password',
            'center_name' => 'Main Center',
        ])->assertOk();

        $syncToken = $activationResponse->json('sync_token');

        $activationCode->activations()->update(['status' => 'revoked']);

        $this->getJson('/api/offline/updates', [
            'Authorization' => "Bearer {$syncToken}",
            'X-AlignEx-Device-Id' => 'device-one',
            'X-AlignEx-Admin-Email' => 'admin@example.test',
            'X-AlignEx-Admin-Password' => 'secret-password',
        ])
            ->assertForbidden()
            ->assertJsonPath('message', 'This offline server device activation is not active. Reactivate it or restore the device from Manage Activation.');
    }

    public function test_super_admin_context_navigation_includes_manage_activation(): void
    {
        $organization = Organization::factory()->create();
        OrganizationLicenseAssociation::query()->create([
            'organization_id' => $organization->id,
            'provider' => 'kernelbridge',
            'product_code' => 'ALIGNEX',
            'license_uuid' => '22222222-2222-4222-8222-222222222222',
            'subscription_uuid' => '11111111-1111-4111-8111-111111111111',
            'status' => 'active',
            'entitlements' => [],
        ]);
        $admin = User::factory()->create([
            'role' => User::ROLE_SUPER_ADMIN,
            'active_context_type' => 'organization',
            'active_context_id' => $organization->id,
        ]);

        $response = $this->actingAs($admin)
            ->get('/dashboard');

        $response
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.navigation.0.label', 'Dashboard')
                ->etc()
            );

        $navigation = $response->viewData('page')['props']['auth']['navigation'];
        $adminSections = collect($navigation)->filter(fn (array $item) => ($item['label'] ?? null) === 'Admin');

        $this->assertTrue(collect($navigation)
            ->flatMap(fn (array $item) => $item['children'] ?? [$item])
            ->contains(fn (array $item) => ($item['label'] ?? null) === 'Manage Activation' && ($item['href'] ?? null) === '/admin/manage-activation'));
        $this->assertCount(1, $adminSections);
    }

    public function test_institution_admin_navigation_includes_offline_delivery_links(): void
    {
        $plan = PricingPlan::query()->where('slug', 'enterprise')->firstOrFail();
        $plan->update(['features' => array_merge($plan->features ?? [], ['offline_activation' => true])]);
        $organization = Organization::factory()->create(['pricing_plan_id' => $plan->id]);
        $institution = Institution::factory()->create(['organization_id' => $organization->id]);
        $admin = User::factory()->create([
            'role' => User::ROLE_INSTITUTION_ADMIN,
            'organization_id' => null,
            'institution_id' => $institution->id,
        ]);

        $navigation = $this->actingAs($admin)
            ->get('/dashboard')
            ->assertOk()
            ->viewData('page')['props']['auth']['navigation'];

        $items = collect($navigation)->flatMap(fn (array $item) => $item['children'] ?? [$item]);

        $this->assertTrue($items->contains(fn (array $item) => ($item['label'] ?? null) === 'Offline Server' && ($item['href'] ?? null) === '/offline-server/download'));
        $this->assertTrue($items->contains(fn (array $item) => ($item['label'] ?? null) === 'Client App' && ($item['href'] ?? null) === '/candidate-client/download'));
        $this->assertTrue($items->contains(fn (array $item) => ($item['label'] ?? null) === 'Activation Codes' && ($item['href'] ?? null) === '/offline-activation-codes'));
    }
}

<?php

namespace Tests\Feature;

use App\Models\OfflineActivationCode;
use App\Models\OfflineServerActivation;
use App\Models\CbtCenter;
use App\Models\Center;
use App\Models\Institution;
use App\Models\ServerBenchmark;
use App\Models\Organization;
use App\Models\OrganizationLicenseAssociation;
use App\Models\ProfessionalSchool;
use App\Models\School;
use App\Models\SecondarySchool;
use App\Models\User;
use App\Services\PlanFeatureService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class KernelBridgeLicensingTest extends TestCase
{
    use RefreshDatabase;

    private const SUBSCRIPTION = '11111111-1111-4111-8111-111111111111';

    private const LICENSE = '22222222-2222-4222-8222-222222222222';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'kernelbridge.api_url' => 'https://kb.test/api/v1',
            'kernelbridge.api_token' => 'real-token',
            'kernelbridge.webhook_secret' => 'whsec',
        ]);
    }

    public function test_organization_gets_a_uuid_and_claims_a_license_without_storing_the_code(): void
    {
        Http::fake([
            'kb.test/api/v1/platform/account-links/requests' => fn ($request) => $this->accountLinkResponse($request, [
                'plan' => ['uuid' => 'p', 'name' => 'Professional'],
            ]),
        ]);

        $organization = Organization::factory()->create();
        $this->assertNotEmpty($organization->uuid);

        $user = $this->orgAdmin($organization);

        $this->actingAs($user)
            ->get('/license-activation')
            ->assertOk()
            ->assertSee('Connect AlignEx to KernelBridge.')
            ->assertSee($organization->name)
            ->assertSee('vendor/kernelbridge-licensing/activation.css');

        $this->actingAs($user)
            ->post('/license-activation', [
                'activation_code' => 'KB-SECRET-CODE',
                'platform_url' => 'https://kb.test',
            ])
            ->assertSessionHasNoErrors();

        $license = $organization->kernelbridgeLicense()->first();
        $this->assertSame(self::SUBSCRIPTION, $license->subscription_uuid);
        $this->assertSame('pending', $license->status);
        $this->assertSame('pending', $license->provider_metadata['account_link_status']);
        $this->assertSame('Professional', $license->provider_metadata['plan_name']);
        $this->assertStringNotContainsString('KB-SECRET-CODE', json_encode($license->toArray()));
    }

    public function test_kernelbridge_activation_ui_starts_a_server_side_account_link_without_persisting_the_code(): void
    {
        Http::fake([
            'kb.test/api/v1/platform/account-links/requests' => fn ($request) => $this->accountLinkResponse($request),
        ]);

        $organization = Organization::factory()->create();
        $user = $this->orgAdmin($organization);

        Livewire::actingAs($user)
            ->test(\App\Livewire\OrganizationLicenseActivationPage::class)
            ->set('activationCode', 'KB-SECRET-CODE')
            ->call('activate')
            ->assertHasNoErrors()
            ->assertSee('This account-link request is still pending.');

        $license = $organization->kernelbridgeLicense()->firstOrFail();
        $this->assertSame('pending', $license->provider_metadata['account_link_status']);
        $this->assertStringNotContainsString('KB-SECRET-CODE', json_encode($license->toArray()));
        Http::assertSent(fn ($request) => $request->url() === 'https://kb.test/api/v1/platform/account-links/requests'
            && $request['activation_code'] === 'KB-SECRET-CODE'
            && $request['business_uuid'] === $organization->uuid);
    }

    public function test_kernelbridge_activation_ui_refreshes_only_the_current_organizations_link(): void
    {
        $organization = Organization::factory()->create();
        $linkUuid = '33333333-3333-4333-8333-333333333333';
        $license = $this->license($organization, []);
        $license->forceFill([
            'business_uuid' => $organization->uuid,
            'provider_metadata' => [
                'api_base_url' => 'https://kb.test/api/v1',
                'account_link_uuid' => $linkUuid,
                'account_link_status' => 'pending',
            ],
        ])->save();
        Http::fake([
            'kb.test/api/v1/platform/account-links/*' => Http::response(['data' => [
                'uuid' => $linkUuid,
                'license_uuid' => self::LICENSE,
                'business_uuid' => $organization->uuid,
                'status' => 'approved',
                'license_status' => 'active',
                'entitlements' => [],
            ]]),
        ]);

        Livewire::actingAs($this->orgAdmin($organization))
            ->test(\App\Livewire\OrganizationLicenseActivationPage::class)
            ->call('refreshAccountLinkStatus')
            ->assertHasNoErrors();

        $this->assertSame('approved', data_get($license->fresh()->provider_metadata, 'account_link_status'));
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/platform/account-links/'.$linkUuid));

        $otherOrganization = Organization::factory()->create();
        $this->actingAs($this->orgAdmin($otherOrganization))
            ->get('/organization/license/link/'.$linkUuid)
            ->assertNotFound();
    }

    public function test_kernelbridge_blade_activation_redirects_an_approved_active_link(): void
    {
        Http::fake([
            'kb.test/api/v1/platform/account-links/requests' => fn ($request) => $this->accountLinkResponse($request, [
                'status' => 'approved',
            ]),
        ]);
        $organization = Organization::factory()->create();

        Livewire::actingAs($this->orgAdmin($organization))
            ->test(\App\Livewire\OrganizationLicenseActivationPage::class)
            ->set('activationCode', 'KB-SECRET-CODE')
            ->call('activate')
            ->assertHasNoErrors()
            ->assertRedirect(route('dashboard'));

        $this->assertStringNotContainsString('KB-SECRET-CODE', json_encode($organization->kernelbridgeLicense()->firstOrFail()->toArray()));
    }

    public function test_kernelbridge_blade_activation_reports_connection_failure(): void
    {
        Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('Connection failed'));
        $organization = Organization::factory()->create();

        Livewire::actingAs($this->orgAdmin($organization))
            ->test(\App\Livewire\OrganizationLicenseActivationPage::class)
            ->set('activationCode', 'KB-SECRET-CODE')
            ->call('activate')
            ->assertHasErrors(['license'])
            ->assertSee('KernelBridge could not be reached.');

        $this->assertNull($organization->kernelbridgeLicense()->first());
    }

    public function test_kernelbridge_blade_activation_explains_installation_only_credential(): void
    {
        Http::fake([
            'kb.test/api/v1/platform/account-links/requests' => Http::response([
                'error' => [
                    'code' => 'forbidden',
                    'message' => 'This credential is restricted to installation licensing.',
                ],
            ], 403),
        ]);
        $organization = Organization::factory()->create();

        Livewire::actingAs($this->orgAdmin($organization))
            ->test(\App\Livewire\OrganizationLicenseActivationPage::class)
            ->set('activationCode', 'KB-SECRET-CODE')
            ->call('activate')
            ->assertHasErrors(['activationCode'])
            ->assertSee('AlignEx is using an installation-only KernelBridge credential.')
            ->assertSee('licensing:account-link');

        $this->assertNull($organization->kernelbridgeLicense()->first());
    }

    public function test_kernelbridge_blade_approved_link_with_inactive_license_does_not_redirect(): void
    {
        Http::fake([
            'kb.test/api/v1/platform/account-links/requests' => fn ($request) => $this->accountLinkResponse($request, [
                'status' => 'approved',
                'license_status' => 'expired',
            ]),
        ]);
        $organization = Organization::factory()->create();

        Livewire::actingAs($this->orgAdmin($organization))
            ->test(\App\Livewire\OrganizationLicenseActivationPage::class)
            ->set('activationCode', 'KB-SECRET-CODE')
            ->call('activate')
            ->assertHasNoErrors()
            ->assertNoRedirect()
            ->assertSee('The account link is approved, but the license is not active.');

        $this->assertFalse($organization->kernelbridgeLicense()->firstOrFail()->isActive());
    }

    public function test_kernelbridge_blade_activation_denies_a_deactivated_user(): void
    {
        Http::fake();
        $user = $this->orgAdmin(Organization::factory()->create());
        $page = Livewire::actingAs($user)->test(\App\Livewire\OrganizationLicenseActivationPage::class);
        $user->update(['status' => User::STATUS_INACTIVE]);

        $page->set('activationCode', 'KB-SECRET-CODE')->call('activate')->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_kernelbridge_blade_activation_denies_non_manager_actions(): void
    {
        Http::fake();
        $organization = Organization::factory()->create();
        $user = User::factory()->create([
            'role' => User::ROLE_TEACHER,
            'organization_id' => $organization->id,
        ]);

        Livewire::actingAs($user)
            ->test(\App\Livewire\OrganizationLicenseActivationPage::class)
            ->set('activationCode', 'KB-SECRET-CODE')
            ->call('activate')
            ->assertForbidden();

        Http::assertNothingSent();
    }

    public function test_kernelbridge_blade_activation_rate_limits_repeated_submissions(): void
    {
        Http::fake();
        $user = $this->orgAdmin(Organization::factory()->create());
        $page = Livewire::actingAs($user)->test(\App\Livewire\OrganizationLicenseActivationPage::class);

        for ($i = 0; $i < 10; $i++) {
            $page->set('activationCode', '')->call('activate')->assertHasErrors(['activationCode']);
        }

        $page->set('activationCode', 'KB-SECRET-CODE')
            ->call('activate')
            ->assertHasErrors(['license'])
            ->assertSee('Too many requests.');
        Http::assertNothingSent();
    }

    public function test_kernelbridge_blade_activation_can_reconnect_a_revoked_link(): void
    {
        $organization = Organization::factory()->create();
        $license = $this->license($organization, []);
        $license->forceFill([
            'business_uuid' => $organization->uuid,
            'status' => 'revoked',
            'provider_metadata' => [
                'account_link_uuid' => '33333333-3333-4333-8333-333333333333',
                'account_link_status' => 'revoked',
            ],
        ])->save();
        Http::fake([
            'kb.test/api/v1/platform/account-links/requests' => fn ($request) => $this->accountLinkResponse($request, [
                'status' => 'approved',
            ]),
        ]);

        Livewire::actingAs($this->orgAdmin($organization))
            ->test(\App\Livewire\OrganizationLicenseActivationPage::class)
            ->assertSee('This account link was revoked.')
            ->set('activationCode', 'KB-NEW-CODE')
            ->call('activate')
            ->assertHasNoErrors()
            ->assertRedirect(route('dashboard'));

        $this->assertSame('approved', data_get($license->fresh()->provider_metadata, 'account_link_status'));
    }

    public function test_kernelbridge_blade_unlink_revokes_only_the_current_owners_local_devices(): void
    {
        $organization = Organization::factory()->create();
        $other = Organization::factory()->create();
        $user = $this->orgAdmin($organization);
        $license = $this->license($organization, []);
        $license->forceFill(['business_uuid' => $organization->uuid])->save();
        $code = $this->offlineCode($organization, $user, 'OWNER-CODE');
        $otherCode = $this->offlineCode($other, $user, 'OTHER-CODE');
        foreach ([$code, $otherCode] as $i => $deviceCode) {
            OfflineServerActivation::query()->create([
                'offline_activation_code_id' => $deviceCode->id,
                'organization_id' => $deviceCode->organization_id,
                'device_id' => 'unlink-device-'.$i,
                'admin_email' => $user->email,
                'center_name' => 'Center',
                'license_key' => 'key-'.$i,
                'status' => 'activated',
                'activated_at' => now(),
                'expires_at' => now()->addYear(),
            ]);
        }
        Http::fake([
            'kb.test/api/v1/platform/account-links/*' => Http::response(['data' => [
                'uuid' => data_get($license->provider_metadata, 'account_link_uuid'),
                'license_uuid' => self::LICENSE,
                'business_uuid' => $organization->uuid,
                'status' => 'revoked',
            ]]),
        ]);

        Livewire::actingAs($user)
            ->test(\App\Livewire\OrganizationLicenseActivationPage::class)
            ->call('unlinkAccount')
            ->assertHasNoErrors()
            ->assertSee('KernelBridge account unlinked.');

        $this->assertDatabaseMissing('organization_license_associations', ['id' => $license->id]);
        $this->assertSame('revoked', $code->fresh()->status);
        $this->assertSame('revoked', $code->activations()->firstOrFail()->status);
        $this->assertSame('active', $otherCode->fresh()->status);
        $this->assertSame('activated', $otherCode->activations()->firstOrFail()->status);
    }

    public function test_stale_license_link_can_be_reset_for_relinking(): void
    {
        $organization = Organization::factory()->create();
        $license = $this->license($organization, ['delivery_online' => 'enabled']);
        $license->forceFill(['business_uuid' => $organization->uuid])->save();
        $user = $this->orgAdmin($organization);
        $code = $this->offlineCode($organization, $user, 'STALE-OWNER-CODE');
        OfflineServerActivation::query()->create([
            'offline_activation_code_id' => $code->id,
            'organization_id' => $organization->id,
            'device_id' => 'stale-device',
            'admin_email' => $user->email,
            'center_name' => 'Center',
            'license_key' => 'stale-key',
            'status' => 'activated',
            'activated_at' => now(),
            'expires_at' => now()->addYear(),
        ]);

        $this->actingAs($user)
            ->post(route('organization.license.relink'))
            ->assertRedirect(route('license-activation.index'));

        $this->assertDatabaseMissing('organization_license_associations', ['id' => $license->id]);
        $this->assertSame('revoked', $code->fresh()->status);
        $this->assertSame('revoked', $code->activations()->firstOrFail()->status);
    }

    public function test_kernelbridge_blade_unlink_rejects_mismatched_response_without_deleting_local_license(): void
    {
        $organization = Organization::factory()->create();
        $license = $this->license($organization, []);
        $license->forceFill(['business_uuid' => $organization->uuid])->save();
        Http::fake([
            'kb.test/api/v1/platform/account-links/*' => Http::response(['data' => [
                'uuid' => data_get($license->provider_metadata, 'account_link_uuid'),
                'license_uuid' => self::LICENSE,
                'business_uuid' => 'different-business',
                'status' => 'revoked',
            ]]),
        ]);

        Livewire::actingAs($this->orgAdmin($organization))
            ->test(\App\Livewire\OrganizationLicenseActivationPage::class)
            ->call('unlinkAccount')
            ->assertHasErrors(['license'])
            ->assertSee('KernelBridge returned an incomplete or mismatched unlink response.');

        $this->assertDatabaseHas('organization_license_associations', ['id' => $license->id]);
    }

    public function test_license_activation_uses_the_platform_url_entered_by_the_admin(): void
    {
        Http::fake([
            '*' => fn ($request) => $this->accountLinkResponse($request, [
                'plan' => ['uuid' => 'custom-plan', 'name' => 'Custom Host Plan'],
            ]),
        ]);

        $organization = Organization::factory()->create();
        $user = $this->orgAdmin($organization);

        $this->actingAs($user)
            ->post('/license-activation', [
                'activation_code' => 'KB-SECRET-CODE',
                'platform_url' => 'https://custom-kernelbridge.example',
            ])
            ->assertSessionHasNoErrors();

        Http::assertSent(fn ($request) => $request->url() === 'https://custom-kernelbridge.example/api/v1/platform/account-links/requests');
        $license = OrganizationLicenseAssociation::query()->firstOrFail();
        $this->assertSame('https://custom-kernelbridge.example/api/v1', $license->provider_metadata['api_base_url']);
        $this->assertSame('Custom Host Plan', $license->provider_metadata['plan_name']);
        Http::assertSent(fn ($request) => str_starts_with($request->url(), 'https://custom-kernelbridge.example/api/v1/'));
    }

    public function test_license_activation_rejects_http_domain_and_ip_without_port(): void
    {
        Http::fake();

        $organization = Organization::factory()->create();
        $user = $this->orgAdmin($organization);

        foreach (['http://kernelbridge.example', 'http://192.168.1.10'] as $platformUrl) {
            $this->actingAs($user)
                ->post('/license-activation', [
                    'activation_code' => 'KB-SECRET-CODE',
                    'platform_url' => $platformUrl,
                ])
                ->assertSessionHasErrors('platform_url');
        }

        Http::assertNothingSent();
    }

    public function test_license_activation_accepts_an_http_ip_address_with_a_port(): void
    {
        Http::fake([
            '*' => fn ($request) => $this->accountLinkResponse($request),
        ]);

        $organization = Organization::factory()->create();
        $user = $this->orgAdmin($organization);

        $this->actingAs($user)
            ->post('/license-activation', [
                'activation_code' => 'KB-SECRET-CODE',
                'platform_url' => 'http://192.168.1.10:8080',
            ])
            ->assertSessionHasNoErrors();

        Http::assertSent(fn ($request) => $request->url() === 'http://192.168.1.10:8080/api/v1/platform/account-links/requests');
    }

    public function test_standalone_institution_admin_can_claim_a_license_for_the_institution(): void
    {
        Http::fake([
            'kb.test/api/v1/platform/account-links/requests' => fn ($request) => $this->accountLinkResponse($request, [
                'plan' => ['uuid' => 'institution-plan', 'name' => 'Institution Plan'],
                'entitlements' => [
                    ['key' => 'online_delivery', 'enabled' => true],
                    ['key' => 'csv_export', 'enabled' => false],
                ],
            ]),
        ]);

        $institution = Institution::query()->create([
            'name' => 'Standalone Institute',
            'code' => 'STANDALONE-INST',
            'status' => 'active',
        ]);
        $admin = User::factory()->create([
            'role' => User::ROLE_INSTITUTION_ADMIN,
            'institution_id' => $institution->id,
        ]);

        $this->actingAs($admin)
            ->get('/license-activation')
            ->assertOk()
            ->assertSee($institution->name)
            ->assertSee('vendor/kernelbridge-licensing/activation.css');

        $this->post('/license-activation', [
            'activation_code' => 'KB-INSTITUTION-CODE',
            'platform_url' => 'https://kb.test',
        ])->assertRedirect('/license-activation');

        $license = OrganizationLicenseAssociation::query()
            ->where('license_owner_type', Institution::class)
            ->where('license_owner_id', $institution->id)
            ->firstOrFail();

        $this->assertNull($license->organization_id);
        $this->assertSame(self::LICENSE, $license->license_uuid);
        $this->assertSame(self::SUBSCRIPTION, $license->subscription_uuid);
        $this->assertSame('Institution Plan', $license->provider_metadata['plan_name']);
        $this->assertNotEmpty($license->business_uuid);
        $features = app(PlanFeatureService::class)->featuresForUser($admin);
        $this->assertFalse($features['online_delivery']);
        $this->assertFalse($features['csv_export']);
        Http::assertSent(fn ($request) => $request->url() === 'https://kb.test/api/v1/platform/account-links/requests'
            && $request['business_uuid'] === $license->business_uuid);
    }

    public function test_offline_server_activation_code_route_remains_separate_and_entitlement_gated(): void
    {
        $organization = Organization::factory()->create();
        $user = $this->orgAdmin($organization);
        $this->license($organization, ['offline_activation' => true]);

        $this->actingAs($user)
            ->get('/offline-activation-codes')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('OfflineActivationCodes/Index')
                ->where('canManageActivationCodes', true));

        $this->post('/offline-activation-codes')
            ->assertRedirect('/offline-activation-codes');
    }

    public function test_offline_code_and_server_activation_use_linked_plan_expiry_and_features(): void
    {
        $organization = Organization::factory()->create();
        $expiry = now()->addDays(37)->startOfSecond();
        $license = $this->license($organization, [
            'max_server_installations' => 2,
            'delivery_offline' => true,
            'csv_export' => false,
            'adaptive_exam' => true,
        ]);
        $license->forceFill(['expires_at' => $expiry, 'provider_metadata' => [
            'account_link_uuid' => '33333333-3333-4333-8333-333333333333',
            'account_link_status' => 'approved',
            'plan_name' => 'Professional',
        ]])->save();
        $admin = $this->orgAdmin($organization);
        $admin->forceFill(['password' => Hash::make('secret-password')])->save();

        $this->actingAs($admin)->post('/offline-activation-codes')->assertSessionHasNoErrors();
        $code = OfflineActivationCode::query()->firstOrFail();
        $this->assertSame($expiry->toISOString(), $code->license_expires_at->toISOString());
        $renewedExpiry = $expiry->copy()->addDays(10);
        $license->forceFill(['expires_at' => $renewedExpiry])->save();
        Http::fake([
            'kb.test/api/v1/platform/account-links/*/activation-codes' => Http::response(['data' => [
                'link_uuid' => '33333333-3333-4333-8333-333333333333',
                'installation_uuid' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
                'activation_code' => 'KB-ONE-TIME-CODE',
                'expires_at' => now()->addMinutes(15)->toISOString(),
            ]], 201),
        ]);

        $this->postJson('/api/offline/activate', [
            'activation_code' => Crypt::decryptString($code->code_encrypted),
            'admin_email' => $admin->email,
            'admin_password' => 'secret-password',
            'device_id' => 'expiry-device',
            'installation_uuid' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
        ])->assertOk()
            ->assertJsonPath('expires_at', $renewedExpiry->toISOString())
            ->assertJsonPath('plan.name', 'Professional')
            ->assertJsonPath('plan_features.adaptive_exam', true)
            ->assertJsonPath('plan_features.csv_export', false)
            ->assertJsonPath('plan_features.offline_delivery', true);
        $this->assertSame($renewedExpiry->toISOString(), OfflineServerActivation::query()->firstOrFail()->expires_at->toISOString());
    }

    public function test_normalized_disabled_entitlements_do_not_enable_features_or_limits(): void
    {
        $entitlements = app(\App\Services\Licensing\KernelBridgeLicenseService::class)->normalizeEntitlements([
            ['key' => 'adaptive_exam', 'enabled' => false, 'limit' => 'enabled'],
            ['key' => 'delivery_offline', 'enabled' => true, 'limit' => 'enabled'],
            ['key' => 'max_server_installations', 'enabled' => false, 'limit' => '5'],
        ]);
        $license = $this->license(Organization::factory()->create(), $entitlements);
        $features = app(\App\Services\Licensing\OrganizationLicenseEntitlements::class)->features($license);
        $this->assertFalse($features['adaptive_exam']);
        $this->assertTrue($features['offline_delivery']);
        $this->assertFalse($features['offline_activation']);
    }

    public function test_offline_server_activation_preserves_a_non_expiring_linked_license(): void
    {
        [$code, $plain, $admin] = $this->activationFixture(1, 1);
        $this->assertNull($code->organization->kernelbridgeLicense()->firstOrFail()->expires_at);
        Http::fake([
            'kb.test/api/v1/platform/account-links/*/activation-codes' => Http::response(['data' => [
                'link_uuid' => '33333333-3333-4333-8333-333333333333',
                'installation_uuid' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
                'activation_code' => 'KB-ONE-TIME-CODE',
                'expires_at' => now()->addMinutes(15)->toISOString(),
            ]], 201),
        ]);
        $this->postJson('/api/offline/activate', [
            'activation_code' => $plain,
            'admin_email' => $admin->email,
            'admin_password' => 'secret-password',
            'device_id' => 'non-expiring-device',
            'installation_uuid' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
        ])->assertOk()->assertJsonPath('expires_at', null);
        $this->assertNull(OfflineServerActivation::query()->where('device_id', 'non-expiring-device')->firstOrFail()->expires_at);
    }

    public function test_super_admin_can_open_the_server_benchmark_page(): void
    {
        $admin = User::factory()->create([
            'role' => User::ROLE_SUPER_ADMIN,
        ]);

        ServerBenchmark::query()->create([
            'name' => 'Midrange CBT Server',
            'cpu_model' => 'Intel i7',
            'cpu_cores' => 8,
            'ram_gb' => 16,
            'storage_gb' => 512,
            'os' => 'Windows 11 Pro',
            'approved_candidate_capacity' => 120,
            'recommended_exam_minutes' => 120,
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->get('/server-benchmarks')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('ServerBenchmarks/Index')
                ->has('benchmarks', 1)
                ->where('benchmarks.0.name', 'Midrange CBT Server'));
    }

    public function test_super_admin_can_manage_server_benchmarks_with_create_edit_and_delete(): void
    {
        $admin = User::factory()->create([
            'role' => User::ROLE_SUPER_ADMIN,
        ]);

        $this->actingAs($admin)
            ->post('/server-benchmarks', [
                'name' => 'Pilot Bench',
                'cpu_model' => 'Intel i7',
                'cpu_cores' => 8,
                'ram_gb' => 32,
                'storage_gb' => 500,
                'os' => 'Windows 11 Pro',
                'network' => '1 Gbps',
                'recommended_exam_minutes' => 120,
                'approved_candidate_capacity' => 15,
                'notes' => 'Initial pilot profile.',
                'is_active' => true,
            ])
            ->assertRedirect('/server-benchmarks');

        $benchmark = ServerBenchmark::query()->where('name', 'Pilot Bench')->firstOrFail();

        $this->actingAs($admin)
            ->patch('/server-benchmarks/'.$benchmark->id, [
                'name' => 'Pilot Bench Updated',
                'cpu_model' => 'Intel i7',
                'cpu_cores' => 8,
                'ram_gb' => 32,
                'storage_gb' => 500,
                'os' => 'Windows 11 Pro',
                'network' => '1 Gbps',
                'recommended_exam_minutes' => 150,
                'approved_candidate_capacity' => 25,
                'notes' => 'Updated pilot profile.',
                'is_active' => true,
            ])
            ->assertRedirect('/server-benchmarks');

        $this->assertSame('Pilot Bench Updated', $benchmark->fresh()->name);

        $this->actingAs($admin)
            ->delete('/server-benchmarks/'.$benchmark->id)
            ->assertRedirect('/server-benchmarks');

        $this->assertDatabaseMissing('server_benchmarks', ['id' => $benchmark->id]);
    }

    public function test_server_benchmark_service_recommends_the_right_capacity_for_offline_delivery(): void
    {
        ServerBenchmark::query()->create([
            'name' => 'Midrange CBT Server',
            'cpu_model' => 'Intel i7',
            'cpu_cores' => 8,
            'ram_gb' => 16,
            'storage_gb' => 512,
            'os' => 'Windows 11 Pro',
            'approved_candidate_capacity' => 120,
            'recommended_exam_minutes' => 120,
            'is_active' => true,
        ]);

        $service = app(\App\Services\ServerBenchmarkService::class);
        $result = $service->matchForExam(8, 16, 512, 180);

        $this->assertSame('Midrange CBT Server', $result['benchmark']->name);
        $this->assertSame(120, $result['approved_capacity']);
        $this->assertSame('Use a higher-capacity server or split the exam into smaller batches.', $result['action_message']);
    }

    public function test_offline_delivery_feature_is_supported_for_entity_owners(): void
    {
        $organization = Organization::factory()->create();
        $user = $this->orgAdmin($organization);
        $this->license($organization, ['online_delivery' => true]);

        $this->assertTrue(app(PlanFeatureService::class)->hasFeature($user, 'offline_delivery'));
        $this->assertTrue(app(PlanFeatureService::class)->hasFeature($user, 'offline_activation'));

        $this->actingAs($user)
            ->get('/offline-server/download')
            ->assertOk();
    }

    public function test_registered_servers_screen_shows_owner_codes_and_hides_other_organizations(): void
    {
        $organization = Organization::factory()->create();
        $otherOrganization = Organization::factory()->create();
        $user = $this->orgAdmin($organization);
        $this->license($organization, ['offline_activation' => true]);

        $code = $this->offlineCode($organization, $user, 'AX-OFFLINE-OWNER-CODE');
        $otherCode = $this->offlineCode($otherOrganization, $user, 'AX-OFFLINE-OTHER-CODE');

        OfflineServerActivation::query()->create([
            'offline_activation_code_id' => $code->id,
            'organization_id' => $organization->id,
            'device_id' => 'device-owner',
            'admin_email' => $user->email,
            'center_name' => 'Main Center',
            'license_key' => 'do-not-expose-owner',
            'status' => 'activated',
            'activated_at' => now(),
            'expires_at' => now()->addYear(),
        ]);
        OfflineServerActivation::query()->create([
            'offline_activation_code_id' => $otherCode->id,
            'organization_id' => $otherOrganization->id,
            'device_id' => 'device-other',
            'admin_email' => $user->email,
            'center_name' => 'Other Center',
            'license_key' => 'do-not-expose-other',
            'status' => 'activated',
            'activated_at' => now(),
            'expires_at' => now()->addYear(),
        ]);

        $this->actingAs($user)
            ->get('/registered-servers')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('RegisteredServers/Index')
                ->where('ownerName', $organization->name)
                ->has('servers', 1)
                ->where('servers.0.device_id', 'device-owner')
                ->where('servers.0.offline_activation_code', 'AX-OFFLINE-OWNER-CODE')
                ->where('servers.0.center_name', 'Main Center')
                ->missing('servers.0.license_key'));
    }

    public function test_registered_servers_sidebar_link_is_visible_to_owner_even_without_offline_entitlement(): void
    {
        $organization = Organization::factory()->create();
        $user = $this->orgAdmin($organization);
        $this->license($organization, ['online_delivery' => true, 'offline_activation' => false]);

        $dashboard = $this->actingAs($user)->get('/dashboard')->assertOk();
        $navigation = $dashboard->viewData('page')['props']['auth']['navigation'];

        $this->assertTrue(collect($navigation)
            ->flatMap(fn (array $item) => $item['children'] ?? [$item])
            ->contains(fn (array $item) => ($item['href'] ?? null) === '/registered-servers'));
        $this->assertTrue(collect($navigation)
            ->flatMap(fn (array $item) => $item['children'] ?? [$item])
            ->contains(fn (array $item) => ($item['href'] ?? null) === '/offline-server/download'));

        $this->get('/registered-servers')->assertOk();
        $this->get('/offline-server/download')->assertOk();
    }

    public function test_features_come_from_license_entitlements_and_inactive_license_disables_them(): void
    {
        $organization = Organization::factory()->create();
        $user = $this->orgAdmin($organization);
        $license = $this->license($organization, ['online_delivery' => true, 'sms_enabled' => true]);

        $service = app(PlanFeatureService::class);
        $features = $service->featuresForUser($user);

        $this->assertTrue($features['online_delivery']);
        $this->assertTrue($features['sms_notifications']);
        $this->assertFalse($features['webcam_proctoring']);

        $license->forceFill(['status' => 'expired'])->save();

        $this->assertFalse($service->featuresForUser($user->fresh())['online_delivery']);
    }

    public function test_unlicensed_organization_users_are_redirected_to_activation_and_can_view_it_read_only(): void
    {
        $organization = Organization::factory()->create();
        $this->license($organization, [])->forceFill(['status' => 'expired'])->save();
        $user = User::factory()->create([
            'role' => User::ROLE_TEACHER,
            'organization_id' => $organization->id,
        ]);

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertRedirect('/license-activation');

        $this->get('/license-activation')
            ->assertOk()
            ->assertSee('Your organization account activation is required. Please contact your administrator.');

        $this->get('/offline-activation-codes')->assertRedirect('/license-activation');
    }

    public function test_portal_user_without_an_organization_license_is_redirected_to_activation(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_TEACHER]);

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertRedirect('/license-activation');

        $this->get('/license-activation')
            ->assertOk()
            ->assertSee('Your organization account activation is required. Please contact your administrator.');
    }

    public function test_organization_linked_entity_admins_can_open_license_activation(): void
    {
        $organization = Organization::factory()->create();
        $institution = Institution::query()->create([
            'organization_id' => $organization->id,
            'name' => 'Linked Institution',
            'code' => 'LINKED-INST',
            'status' => 'active',
        ]);
        $secondarySchool = SecondarySchool::query()->create([
            'organization_id' => $organization->id,
            'name' => 'Linked Secondary School',
            'code' => 'LINKED-SEC',
            'contact_person' => 'Principal',
            'email' => 'principal@example.test',
            'status' => 'active',
        ]);
        $legacySchool = School::factory()->create();

        $admins = [
            [User::factory()->create([
                'role' => User::ROLE_INSTITUTION_ADMIN,
                'institution_id' => $institution->id,
            ]), $institution->name],
            [User::factory()->create([
                'role' => User::ROLE_SECONDARY_SCHOOL_ADMIN,
                'secondary_school_id' => $secondarySchool->id,
            ]), $secondarySchool->name],
            [User::factory()->create([
                'role' => User::ROLE_SCHOOL_ADMIN,
                'school_id' => $legacySchool->id,
                'organization_id' => $organization->id,
            ]), $organization->name],
        ];

        foreach ($admins as [$admin, $expectedOwnerName]) {
            $this->actingAs($admin)
                ->get('/license-activation')
                ->assertOk()
                ->assertSee($expectedOwnerName)
                ->assertSee('vendor/kernelbridge-licensing/activation.css');
        }
    }

    public function test_standalone_school_and_center_admins_can_open_license_activation(): void
    {
        $professionalSchool = ProfessionalSchool::query()->create([
            'name' => 'Standalone Professional School',
            'code' => 'STANDALONE-PRO',
            'contact_person' => 'Dean',
            'email' => 'dean@example.test',
            'status' => 'active',
        ]);
        $cbtCenter = CbtCenter::query()->create([
            'name' => 'Standalone CBT Center',
            'code' => 'STANDALONE-CBT',
            'location' => 'Lagos',
            'contact_person' => 'Manager',
            'email' => 'cbt@example.test',
            'status' => 'active',
        ]);
        $legacySchool = School::factory()->create();
        $legacyCenter = Center::factory()->create();

        $admins = [
            User::factory()->create([
                'role' => User::ROLE_PROFESSIONAL_SCHOOL_ADMIN,
                'professional_school_id' => $professionalSchool->id,
            ]),
            User::factory()->create([
                'role' => User::ROLE_CBT_CENTER_ADMIN,
                'cbt_center_id' => $cbtCenter->id,
            ]),
            User::factory()->create([
                'role' => User::ROLE_SCHOOL_ADMIN,
                'school_id' => $legacySchool->id,
            ]),
            User::factory()->create([
                'role' => User::ROLE_CENTER_ADMIN,
                'center_id' => $legacyCenter->id,
            ]),
        ];

        foreach ($admins as $admin) {
            $this->actingAs($admin)
                ->get('/license-activation')
                ->assertOk()
                ->assertSee('vendor/kernelbridge-licensing/activation.css');
        }
    }

    public function test_unlicensed_super_admin_in_organization_context_is_redirected_to_activation(): void
    {
        $organization = Organization::factory()->create();
        $admin = User::factory()->create([
            'role' => User::ROLE_SUPER_ADMIN,
            'active_context_type' => 'organization',
            'active_context_id' => $organization->id,
        ]);

        $this->actingAs($admin)
            ->get('/dashboard')
            ->assertRedirect('/license-activation');

        $this->get('/exams')
            ->assertRedirect('/license-activation');

        $this->get('/license-activation')
            ->assertOk()
            ->assertSee('Connect AlignEx to KernelBridge.');
    }

    public function test_super_admin_without_context_stays_on_the_platform_wide_dashboard(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);

        $this->actingAs($admin)
            ->get('/dashboard')
            ->assertOk();

        $this->get('/license-activation')
            ->assertOk()
            ->assertSee('Select an organization context before managing its activation.');
    }

    public function test_super_admin_platform_wide_dashboard_is_not_blocked_by_license_activation_gate(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'active_context_type' => null, 'active_context_id' => null]);

        $this->actingAs($admin)
            ->get('/dashboard')
            ->assertOk();
    }

    public function test_super_admin_can_switch_back_to_platform_wide_context(): void
    {
        $organization = Organization::factory()->create();
        $admin = User::factory()->create([
            'role' => User::ROLE_SUPER_ADMIN,
            'active_context_type' => 'organization',
            'active_context_id' => $organization->id,
        ]);

        $this->actingAs($admin)
            ->delete('/current-context')
            ->assertRedirect();

        $admin->refresh();

        $this->assertNull($admin->active_context_type);
        $this->assertNull($admin->active_context_id);
    }

    public function test_super_admin_plan_features_come_from_the_active_organization_license(): void
    {
        $organization = Organization::factory()->create();
        $admin = User::factory()->create([
            'role' => User::ROLE_SUPER_ADMIN,
            'active_context_type' => 'organization',
            'active_context_id' => $organization->id,
        ]);
        $this->license($organization, ['csv_export' => true, 'offline_activation' => false]);

        $features = app(PlanFeatureService::class)->featuresForUser($admin);

        $this->assertTrue($features['csv_export']);
        $this->assertFalse($features['offline_activation']);
        $this->assertFalse($features['adaptive_exam']);

        $dashboard = $this->actingAs($admin)->get('/dashboard')->assertOk();
        $navigation = $dashboard->viewData('page')['props']['auth']['navigation'];
        $this->assertTrue(collect($navigation)
            ->flatMap(fn (array $item) => $item['children'] ?? [$item])
            ->contains(fn (array $item) => ($item['href'] ?? null) === '/offline-server/download'));

        $this->actingAs($admin)
            ->get('/offline-server/download')
            ->assertOk();

        $this->post('/candidates/import')
            ->assertForbidden();
    }

    public function test_activation_issues_a_link_bound_installation_code_and_enforces_capacity(): void
    {
        Http::fake([
            'kb.test/api/v1/platform/account-links/*/activation-codes' => Http::sequence()
                ->push(['data' => [
                    'link_uuid' => '33333333-3333-4333-8333-333333333333',
                    'installation_uuid' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
                    'activation_code' => 'KB-ONE-TIME-CODE',
                    'expires_at' => now()->addMinutes(15)->toISOString(),
                ]], 201)
                ->push(['success' => false, 'error' => ['message' => 'Installation limit reached.']], 409),
        ]);

        [$code, $plain, $admin] = $this->activationFixture(2, 1);

        $payload = [
            'activation_code' => $plain,
            'admin_email' => $admin->email,
            'admin_password' => 'secret-password',
            'center_name' => 'Main',
            'installation_uuid' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
        ];

        $this->assertNotNull(app(\App\Services\Licensing\OrganizationLicenseEntitlements::class)->licenseFor($code->organization));

        $first = $this->postJson('/api/offline/activate', [...$payload, 'device_id' => 'device-one'])
            ->assertOk()
            ->assertJsonPath('kernelbridge.activation_code', 'KB-ONE-TIME-CODE')
            ->assertJsonPath('kernelbridge.installation_uuid', 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa');

        $this->assertNotEmpty($first->json('kernelbridge.activation_code'));

        $activation = OfflineServerActivation::query()->where('device_id', 'device-one')->first();
        $this->assertSame('aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', $activation->installation_uuid);
        $this->assertNull($activation->kernelbridge_grant_uuid);
        $this->assertStringNotContainsString('secret', json_encode($activation->request_payload));

        // KernelBridge refuses the next installation; the Platform surfaces it and saves nothing.
        $this->postJson('/api/offline/activate', [
            ...$payload,
            'device_id' => 'device-two',
            'installation_uuid' => 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb',
        ])
            ->assertStatus(409)
            ->assertJsonPath('message', 'Installation limit reached.');

        $this->assertDatabaseMissing('offline_server_activations', ['device_id' => 'device-two']);
    }

    public function test_deactivate_marks_the_platform_server_record_revoked(): void
    {
        Http::fake([
            'kb.test/api/v1/platform/account-links/*/activation-codes' => Http::response(['data' => [
                'link_uuid' => '33333333-3333-4333-8333-333333333333',
                'installation_uuid' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
                'activation_code' => 'KB-ONE-TIME-CODE',
                'expires_at' => now()->addMinutes(15)->toISOString(),
            ]], 201),
        ]);

        [, $plain, $admin] = $this->activationFixture(1, 1);

        $activation = $this->postJson('/api/offline/activate', [
            'activation_code' => $plain,
            'admin_email' => $admin->email,
            'admin_password' => 'secret-password',
            'device_id' => 'device-one',
            'installation_uuid' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
        ])->assertOk();

        $this->postJson('/api/offline/deactivate', [
            'license_key' => $activation->json('license_key'),
            'device_id' => 'device-one',
            'admin_email' => $admin->email,
            'admin_password' => 'secret-password',
        ])->assertOk();

        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/activation-codes'));
        $this->assertSame('revoked', OfflineServerActivation::query()->value('status'));
    }

    public function test_inactive_license_blocks_server_activation(): void
    {
        Http::fake();

        [$code, $plain, $admin] = $this->activationFixture(1, 1);
        $code->organization->kernelbridgeLicense()->first()->forceFill(['status' => 'expired'])->save();

        $this->postJson('/api/offline/activate', [
            'activation_code' => $plain,
            'admin_email' => $admin->email,
            'admin_password' => 'secret-password',
            'device_id' => 'device-one',
        ])->assertForbidden();

        Http::assertNothingSent();
    }

    public function test_webhook_requires_valid_signature_and_ignores_replays(): void
    {
        $organization = Organization::factory()->create();
        $this->license($organization, ['online_delivery' => true]);

        Http::fake([
            'kb.test/api/v1/subscriptions/status*' => Http::response(['data' => ['uuid' => self::SUBSCRIPTION, 'status' => 'active', 'plan' => ['uuid' => 'p', 'name' => 'Pro']]]),
            'kb.test/api/v1/entitlements*' => Http::response(['data' => ['subscription_uuid' => self::SUBSCRIPTION, 'entitlements' => ['online_delivery' => true, 'webcam_proctoring' => true]]]),
        ]);

        $body = json_encode(['id' => 'evt-1', 'data' => ['subscription_uuid' => self::SUBSCRIPTION]]);

        $this->call('POST', '/api/webhooks/kernelbridge', [], [], [], ['HTTP_X-KernelBridge-Signature' => 't='.time().',v1='.str_repeat('0', 64), 'CONTENT_TYPE' => 'application/json'], $body)
            ->assertStatus(401);

        $this->signedWebhook($body)->assertOk()->assertJsonPath('code', 'processed');
        $this->assertTrue($organization->kernelbridgeLicense()->first()->entitlements['webcam_proctoring']);

        $this->signedWebhook($body)->assertOk()->assertJsonPath('code', 'duplicate_event');

        Cache::flush();
        $this->signedWebhook(json_encode(['id' => 'evt-2', 'data' => ['subscription_uuid' => self::SUBSCRIPTION]], JSON_UNESCAPED_SLASHES), time() - 3600)
            ->assertStatus(401);
    }

    public function test_account_link_status_extracts_nested_plan_entitlements(): void
    {
        $organization = Organization::factory()->create();
        $license = $this->license($organization, []);
        $license->forceFill([
            'provider_metadata' => [
                ...(array) $license->provider_metadata,
                'account_link_uuid' => '33333333-3333-4333-8333-333333333333',
                'account_link_status' => 'approved',
            ],
        ])->save();

        Http::fake([
            '*platform/account-links/*' => Http::response([
                'data' => [
                    'uuid' => '33333333-3333-4333-8333-333333333333',
                    'license_uuid' => self::LICENSE,
                    'business_uuid' => $license->business_uuid,
                    'status' => 'approved',
                    'license_status' => 'active',
                    'plan' => [
                        'uuid' => 'feeactive-plan',
                        'name' => 'Feeactive',
                        'features' => [
                            ['key' => 'alignex.feature.integrations.api-integration', 'enabled' => true, 'limit' => null],
                            ['feature_key' => 'delivery_offline', 'enabled' => 'enabled', 'limit_value' => 'enabled'],
                        ],
                    ],
                    'entitlement_revision' => 7,
                    'entitlement_framework' => [
                        'schema_version' => 1,
                        'source' => 'product_platform',
                        'catalog_revision' => 2,
                        'source_revision' => 7,
                        'grants' => [
                            'alignex.feature.integrations.api-integration' => [
                                'type' => 'capability',
                                'enabled' => true,
                            ],
                        ],
                    ],
                ],
            ]),
        ]);

        app(\App\Services\Licensing\KernelBridgeLicenseService::class)
            ->refreshAccountLinkStatus($organization, '33333333-3333-4333-8333-333333333333');

        $updated = $license->refresh();
        $this->assertSame('Feeactive', data_get($updated->provider_metadata, 'plan_name'));
        $this->assertTrue($updated->entitlements['alignex.feature.integrations.api-integration']);
        $this->assertTrue($updated->entitlements['delivery_offline']);
        $this->assertSame(7, $updated->entitlement_revision);
        $this->assertSame('product_platform', $updated->entitlement_framework['source']);
    }

    public function test_refresh_reports_rejected_kernelbridge_api_credentials(): void
    {
        $organization = Organization::factory()->create();
        $user = $this->orgAdmin($organization);
        $this->license($organization, []);
        Http::fake(['*' => Http::response(['message' => 'Unauthenticated.'], 401)]);
        $message = 'KernelBridge rejected the configured API credential (HTTP 401). Verify KERNELBRIDGE_API_TOKEN is current and belongs to the configured KernelBridge environment.';

        $this->actingAs($user)
            ->post('/organization/license/refresh')
            ->assertRedirect()
            ->assertSessionHas('error', $message);

        $this->get('/offline-activation-codes')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('flash.error', $message));
    }

    public function test_refresh_owner_merges_subscription_plan_features_and_preserves_empty_existing_grants(): void
    {
        config([
            'kernelbridge.api_url' => 'https://current-kernelbridge.test/api/v1',
            'kernelbridge.api_token' => 'product-api-token',
        ]);

        $organization = Organization::factory()->create();
        $license = $this->license($organization, ['delivery_online' => 'enabled']);
        $license->forceFill([
            'provider_metadata' => [
                ...(array) $license->provider_metadata,
                'account_link_status' => 'approved',
                'account_link_uuid' => null,
            ],
        ])->save();

        Http::fake([
            'https://current-kernelbridge.test/api/v1/subscriptions/status*' => Http::response([
                'data' => [
                    'uuid' => self::SUBSCRIPTION,
                    'status' => 'active',
                    'plan' => [
                        'uuid' => 'feeactive-plan',
                        'name' => 'Feeactive',
                        'features' => [
                            'delivery_online' => 'enabled',
                            'delivery_offline' => 'enabled',
                            'max_candidates' => '2500',
                            'max_exams_per_month' => '25',
                            'max_server_installations' => '1',
                        ],
                    ],
                ],
            ]),
            'https://current-kernelbridge.test/api/v1/entitlements*' => Http::response([
                'data' => [
                    'subscription_uuid' => self::SUBSCRIPTION,
                    'entitlements' => [],
                ],
            ]),
        ]);

        app(\App\Services\Licensing\KernelBridgeLicenseService::class)->refreshOwner($organization);

        $updated = $license->refresh();
        $this->assertSame('Feeactive', data_get($updated->provider_metadata, 'plan_name'));
        $this->assertSame('enabled', $updated->entitlements['delivery_online']);
        $this->assertSame('2500', $updated->entitlements['max_candidates']);
    }

    public function test_refresh_owner_uses_configured_api_and_fetches_namespaced_api_integration_grant(): void
    {
        config([
            'kernelbridge.api_url' => 'https://current-kernelbridge.test/api/v1',
            'kernelbridge.api_token' => 'product-api-token',
        ]);

        $organization = Organization::factory()->create();
        $license = $this->license($organization, ['api_integration' => false]);
        $license->forceFill([
            'provider_metadata' => [
                ...(array) $license->provider_metadata,
                'api_base_url' => 'http://stale-kernelbridge.test/api/v1',
                'account_link_status' => 'approved',
                'account_link_uuid' => '33333333-3333-4333-8333-333333333333',
            ],
        ])->save();

        Http::fake([
            'https://current-kernelbridge.test/api/v1/platform/account-links/*' => Http::response([], 403),
            'https://current-kernelbridge.test/api/v1/subscriptions/status*' => Http::response([
                'data' => ['uuid' => self::SUBSCRIPTION, 'status' => 'active', 'plan' => ['uuid' => 'p', 'name' => 'Pro']],
            ]),
            'https://current-kernelbridge.test/api/v1/entitlements*' => Http::response([
                'data' => [
                    'subscription_uuid' => self::SUBSCRIPTION,
                    'entitlements' => [
                        ['key' => 'alignex.feature.integrations.api-integration', 'enabled' => true, 'limit' => null],
                    ],
                ],
            ]),
        ]);

        app(\App\Services\Licensing\KernelBridgeLicenseService::class)->refreshOwner($organization);

        $this->assertTrue(
            $license->refresh()->entitlements['alignex.feature.integrations.api-integration']
        );
        Http::assertSent(fn ($request): bool => str_starts_with($request->url(), 'https://current-kernelbridge.test/api/v1/subscriptions/status'));
        Http::assertNotSent(fn ($request): bool => str_starts_with($request->url(), 'http://stale-kernelbridge.test'));
    }

    public function test_reconcile_command_refreshes_licenses_and_records_failures(): void
    {
        $organization = Organization::factory()->create();
        $license = $this->license($organization, ['online_delivery' => true]);

        Http::fakeSequence('*subscriptions/status*')
            ->push(['error' => ['message' => 'down']], 500)
            ->push(['data' => ['uuid' => self::SUBSCRIPTION, 'status' => 'active', 'plan' => ['uuid' => 'p', 'name' => 'Pro']]]);

        $this->artisan('kernelbridge:reconcile-licenses')->assertFailed();
        $this->assertNotEmpty($license->refresh()->provider_metadata['last_reconcile_error']);

        Http::fake([
            '*entitlements*' => Http::response(['data' => ['subscription_uuid' => self::SUBSCRIPTION, 'entitlements' => ['online_delivery' => true]]]),
        ]);

        $exitCode = \Illuminate\Support\Facades\Artisan::call('kernelbridge:reconcile-licenses');
        $this->assertSame(0, $exitCode, json_encode($license->refresh()->provider_metadata));
        $this->assertArrayNotHasKey('last_reconcile_error', $license->refresh()->provider_metadata);
    }

    private function signedWebhook(string $body, ?int $timestamp = null)
    {
        $timestamp ??= time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$body, 'whsec');

        return $this->call('POST', '/api/webhooks/kernelbridge', [], [], [], [
            'HTTP_X-KernelBridge-Signature' => "t={$timestamp},v1={$signature}",
            'CONTENT_TYPE' => 'application/json',
        ], $body);
    }

    private function accountLinkResponse($request, array $overrides = [])
    {
        return Http::response(['data' => array_merge([
            'uuid' => '33333333-3333-4333-8333-333333333333',
            'product_code' => 'ALIGNEX',
            'license_uuid' => self::LICENSE,
            'subscription_uuid' => self::SUBSCRIPTION,
            'business_uuid' => $request['business_uuid'],
            'status' => 'pending',
            'license_status' => 'active',
            'entitlements' => [],
            'plan' => ['uuid' => 'default-plan', 'name' => 'Default Plan'],
        ], $overrides)]);
    }

    private function orgAdmin(Organization $organization): User
    {
        return User::factory()->create([
            'role' => User::ROLE_ORGANIZATION_ADMIN,
            'organization_id' => $organization->id,
        ]);
    }

    /**
     * @param  array<string, mixed>  $entitlements
     */
    private function license(Organization $organization, array $entitlements): OrganizationLicenseAssociation
    {
        return OrganizationLicenseAssociation::query()->create([
            'organization_id' => $organization->id,
            'provider' => 'kernelbridge',
            'product_code' => 'ALIGNEX',
            'license_uuid' => self::LICENSE,
            'subscription_uuid' => self::SUBSCRIPTION,
            'status' => 'active',
            'entitlements' => $entitlements,
            'provider_metadata' => [
                'account_link_uuid' => '33333333-3333-4333-8333-333333333333',
                'account_link_status' => 'approved',
            ],
        ]);
    }

    private function offlineCode(Organization $organization, User $user, string $plainCode): OfflineActivationCode
    {
        return OfflineActivationCode::query()->create([
            'created_by_user_id' => $user->id,
            'organization_id' => $organization->id,
            'license_owner_type' => Organization::class,
            'license_owner_id' => $organization->id,
            'label' => 'Offline server activation',
            'code_hash' => Hash::make($plainCode),
            'code_encrypted' => Crypt::encryptString($plainCode),
            'status' => OfflineActivationCode::STATUS_ACTIVE,
            'max_activations' => 2,
            'activation_count' => 1,
            'license_expires_at' => now()->addYear(),
        ]);
    }

    /**
     * @return array{0: OfflineActivationCode, 1: string, 2: User}
     */
    private function activationFixture(int $installations, int $codeDevices): array
    {
        $organization = Organization::factory()->create();
        $this->license($organization, ['max_server_installations' => $installations]);

        $admin = User::factory()->create([
            'email' => 'admin@example.test',
            'password' => Hash::make('secret-password'),
            'role' => User::ROLE_SUPER_ADMIN,
        ]);

        $plain = 'AX-OFFLINE-KB-TEST';
        $code = OfflineActivationCode::query()->create([
            'created_by_user_id' => $admin->id,
            'organization_id' => $organization->id,
            'label' => 'Offline server activation',
            'code_hash' => Hash::make($plain),
            'code_encrypted' => Crypt::encryptString($plain),
            'status' => OfflineActivationCode::STATUS_ACTIVE,
            'max_activations' => max($installations, $codeDevices),
            'activation_count' => 0,
            'license_expires_at' => now()->addYear(),
        ]);

        return [$code->load('organization'), $plain, $admin];
    }
}

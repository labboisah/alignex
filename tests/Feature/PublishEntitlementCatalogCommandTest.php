<?php

namespace Tests\Feature;

use App\Models\OrganizationLicenseAssociation;
use App\Services\Licensing\AlignExEntitlementCatalog;
use App\Services\Licensing\KernelBridgeLicenseService;
use App\Services\Licensing\OrganizationLicenseEntitlements;
use App\Support\PlanFeatures;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use KernelBridge\LicensingClient\Services\EntitlementCatalogValidator;
use Tests\TestCase;

class PublishEntitlementCatalogCommandTest extends TestCase
{
    public function test_catalog_is_valid_and_contains_every_feature_and_requested_limit(): void
    {
        $catalog = app(AlignExEntitlementCatalog::class)->catalog();
        $validation = app(EntitlementCatalogValidator::class)->validate($catalog, 'ALIGNEX');

        $this->assertTrue($validation['valid'], $validation['error'] ?? 'Catalog validation failed.');
        $this->assertSame('ALIGNEX', $catalog['product_code']);
        $this->assertSame([], $catalog['plans']);

        $capabilities = collect($catalog['packages'])
            ->flatMap(fn (array $package) => $package['modules'])
            ->flatMap(fn (array $module) => $module['capabilities']);
        $limitKeys = $capabilities->where('type', 'limit')->pluck('key')->all();
        $this->assertEqualsCanonicalizing([
            'alignex.limit.max_server',
            'alignex.limit.max_exams',
            'alignex.limit.max_candidates',
            'alignex.limit.max_exam_candidate',
            'alignex.limit.max_banks',
            'alignex.limit.max_bank_questions',
            'alignex.limit.max_subjects',
            'alignex.limit.max_courses',
            'alignex.limit.max_department',
            'alignex.limit.max_facilitator',
            'alignex.limit.max_teachers',
        ], $limitKeys);
        $this->assertCount(count(PlanFeatures::labels()), $capabilities->filter(
            fn (array $capability): bool => str_starts_with($capability['key'], 'alignex.feature.'),
        ));
        $this->assertEqualsCanonicalizing(
            array_keys(PlanFeatures::labels()),
            array_keys(config('entitlement_framework.feature_capabilities')),
        );
        $this->assertContains(
            'alignex.feature.integrations.api-integration',
            $capabilities->pluck('key')->all(),
        );
    }

    public function test_catalog_check_only_validates_without_sending_a_request(): void
    {
        Http::fake();

        $this->artisan('kernelbridge:publish-entitlement-catalog', ['--check-only' => true])
            ->expectsOutputToContain('Validated 10 modules')
            ->assertExitCode(0);

        Http::assertNothingSent();
    }

    public function test_catalog_is_published_to_kernelbridge_with_the_configured_product_token(): void
    {
        config([
            'kernelbridge.api_url' => 'https://kernelbridge.example/api/v1',
            'kernelbridge.api_token' => 'catalog-write-token',
        ]);
        Http::fake([
            'https://kernelbridge.example/api/v1/platform/entitlement-catalogs' => Http::response([
                'data' => [
                    'product_code' => 'ALIGNEX',
                    'catalog_revision' => 2,
                    'idempotent' => false,
                ],
            ]),
        ]);

        $this->artisan('kernelbridge:publish-entitlement-catalog')
            ->expectsOutputToContain('Published AlignEx entitlement catalog revision 2.')
            ->assertExitCode(0);

        Http::assertSent(function (ClientRequest $request): bool {
            $payload = $request->data();

            return $request->url() === 'https://kernelbridge.example/api/v1/platform/entitlement-catalogs'
                && $request->hasHeader('Authorization', 'Bearer catalog-write-token')
                && ($payload['product_code'] ?? null) === 'ALIGNEX'
                && ($payload['plans'] ?? null) === [];
        });
    }

    public function test_framework_grants_override_legacy_entitlement_keys(): void
    {
        $license = new OrganizationLicenseAssociation;
        $license->forceFill([
            'status' => 'active',
            'entitlements' => [
                'delivery_online' => 'disabled',
                'alignex.limit.max_server' => 1,
            ],
            'entitlement_framework' => [
                'grants' => [
                    'alignex.feature.exam-delivery.online-delivery' => [
                        'type' => 'capability',
                        'enabled' => true,
                    ],
                    'alignex.limit.max_server' => [
                        'type' => 'limit',
                        'state' => 'finite',
                        'value' => 3,
                        'unit' => 'server_installations',
                        'scope' => 'subscription',
                    ],
                ],
            ],
        ]);

        $entitlements = app(OrganizationLicenseEntitlements::class);
        $this->assertTrue($entitlements->features($license)['online_delivery']);
        $this->assertSame(3.0, $entitlements->limit($license, 'max_server'));
    }

    public function test_namespaced_catalog_features_and_server_limit_are_read_with_legacy_fallback(): void
    {
        $license = new OrganizationLicenseAssociation;
        $license->forceFill([
            'status' => 'active',
            'entitlements' => [
                'alignex.feature.exam-delivery.online-delivery' => true,
                'alignex.limit.max_server' => 3,
            ],
        ]);
        $entitlements = app(OrganizationLicenseEntitlements::class);
        $features = $entitlements->features($license);

        $this->assertTrue($features['online_delivery']);
        $this->assertTrue($features['offline_activation']);
        $this->assertSame(3, $entitlements->installationLimit($license));

        $legacyLicense = new OrganizationLicenseAssociation;
        $legacyLicense->forceFill([
            'status' => 'active',
            'entitlements' => ['max_server_installations' => 2],
        ]);
        $this->assertSame(2, $entitlements->installationLimit($legacyLicense));
    }

    public function test_kernelbridge_grant_objects_are_normalized_and_limit_capabilities_are_resolved(): void
    {
        $normalized = app(KernelBridgeLicenseService::class)->normalizeEntitlements([
            'alignex.feature.exam-delivery.online-delivery' => ['enabled' => true, 'limit' => null],
            'alignex.limit.max_exams' => ['enabled' => true, 'limit' => 4],
            'alignex.limit.max_banks' => ['enabled' => false, 'limit' => 10],
        ]);
        $license = new OrganizationLicenseAssociation;
        $license->forceFill(['status' => 'active', 'entitlements' => $normalized]);
        $entitlements = app(OrganizationLicenseEntitlements::class);

        $this->assertTrue($entitlements->features($license)['online_delivery']);
        $this->assertSame(4, $entitlements->limit($license, 'max_exams'));
        $this->assertSame(0, $entitlements->limit($license, 'max_banks'));
    }
}

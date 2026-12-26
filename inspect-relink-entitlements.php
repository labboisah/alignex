<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$license = App\Models\OrganizationLicenseAssociation::query()
    ->latest('updated_at')
    ->first();

$base = rtrim((string) config('kernelbridge.api_url'), '/');
$token = (string) config('kernelbridge.api_token');
$linkUuid = data_get($license?->provider_metadata, 'account_link_uuid');
$link = $linkUuid
    ? Illuminate\Support\Facades\Http::acceptJson()->withToken($token)
        ->get($base.'/platform/account-links/'.rawurlencode($linkUuid))
    : null;

echo json_encode([
    'stored' => $license ? [
        'plan_name' => data_get($license->provider_metadata, 'plan_name'),
        'entitlements' => $license->entitlements,
        'entitlement_revision' => $license->entitlement_revision,
        'entitlement_framework' => $license->entitlement_framework,
        'last_verified_at' => $license->last_verified_at?->toISOString(),
    ] : null,
    'link_status' => $link?->status(),
    'link_body' => $link?->json(),
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

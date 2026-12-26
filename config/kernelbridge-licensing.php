<?php

return [
    'routes' => [
        'enabled' => false,
    ],
    'redirects' => [
        'after_platform_link' => 'dashboard',
    ],
    'deployment' => [
        'mode' => env('KERNELBRIDGE_DEPLOYMENT_MODE', 'client'),
        'strict_profile' => (bool) env('KERNELBRIDGE_STRICT_DEPLOYMENT_PROFILE', true),
    ],
    'api_url' => env('KERNELBRIDGE_API_URL', 'https://kernelbridge.test/api/v1'),
    'product_code' => env('KERNELBRIDGE_PRODUCT_CODE', 'ALIGNEX'),
    'api_token' => env('KERNELBRIDGE_API_TOKEN'),
    'entitlement_public_keys' => json_decode((string) env('KERNELBRIDGE_ENTITLEMENT_PUBLIC_KEYS', '{}'), true) ?: [],
    'unified_activation_enabled' => (bool) env('KERNELBRIDGE_UNIFIED_ACTIVATION_ENABLED', false),
    'signature_key' => env('APP_KEY'),
];

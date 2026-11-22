<?php

return [
    'api_url' => env('KERNELBRIDGE_API_URL', 'https://kernelbridge.test/api/v1'),
    'api_token' => env('KERNELBRIDGE_API_TOKEN', ''),
    'product_code' => env('KERNELBRIDGE_PRODUCT_CODE', 'ALIGNEX'),
    'webhook_secret' => env('KERNELBRIDGE_WEBHOOK_SECRET', ''),
    'webhook_tolerance_seconds' => (int) env('KERNELBRIDGE_WEBHOOK_TOLERANCE_SECONDS', 300),

    // When true, an organization without a linked KernelBridge license cannot
    // activate offline servers. Default false keeps legacy organizations working.
    'require_license' => (bool) env('KERNELBRIDGE_REQUIRE_LICENSE', false),

    // Entitlement keys the Platform understands.
    'installation_limit_key' => 'max_server_installations',
    'feature_aliases' => [
        'sms_enabled' => 'sms_notifications',
        'delivery_online' => 'online_delivery',
        'delivery_offline' => 'offline_delivery',
    ],
    'active_statuses' => ['active', 'trial', 'trialing', 'grace', 'past_due'],
];

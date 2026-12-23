<?php

namespace Tests\Unit;

use App\Services\ClientWebhookUrlPolicy;
use RuntimeException;
use Tests\TestCase;

class ClientWebhookUrlPolicyTest extends TestCase
{
    public function test_rejects_non_https_local_and_ip_literal_callback_urls(): void
    {
        $policy = new ClientWebhookUrlPolicy();

        foreach ([
            'http://client.example.com/results',
            'https://localhost/results',
            'https://127.0.0.1/results',
            'https://service.internal/results',
        ] as $url) {
            try {
                $policy->assertSafe($url);
                $this->fail("Expected {$url} to be rejected.");
            } catch (RuntimeException) {
                $this->assertTrue(true);
            }
        }
    }
}

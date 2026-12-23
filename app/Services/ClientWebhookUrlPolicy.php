<?php

namespace App\Services;

use RuntimeException;

class ClientWebhookUrlPolicy
{
    public function assertSafe(string $url): void
    {
        $parts = parse_url($url);
        $host = strtolower(trim((string) ($parts['host'] ?? ''), '[]'));

        if (! is_array($parts)
            || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
            || $host === ''
            || isset($parts['user'])
            || isset($parts['pass'])
            || (isset($parts['port']) && (int) $parts['port'] !== 443)
            || isset($parts['query'])
            || isset($parts['fragment'])
            || filter_var($host, FILTER_VALIDATE_IP)
            || str_ends_with($host, '.')
            || ! str_contains($host, '.')
            || preg_match('/(^|\.)(localhost|local|internal|test|invalid)$/', $host)) {
            throw new RuntimeException('The result webhook URL is not an allowed public HTTPS endpoint.');
        }

        $addresses = [];
        foreach (dns_get_record($host, DNS_A | DNS_AAAA) ?: [] as $record) {
            $addresses[] = $record['ip'] ?? $record['ipv6'] ?? null;
        }
        $addresses = array_filter($addresses, 'is_string');
        if ($addresses === []) {
            throw new RuntimeException('The result webhook hostname did not resolve to a public IP address.');
        }

        foreach ($addresses as $address) {
            if (! filter_var(
                $address,
                FILTER_VALIDATE_IP,
                FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE,
            )) {
                throw new RuntimeException('The result webhook hostname resolves to a private or reserved IP address.');
            }
        }
    }
}

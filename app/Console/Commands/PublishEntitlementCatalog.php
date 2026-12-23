<?php

namespace App\Console\Commands;

use App\Services\Licensing\AlignExEntitlementCatalog;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use KernelBridge\LicensingClient\Services\EntitlementCatalogValidator;

class PublishEntitlementCatalog extends Command
{
    protected $signature = 'kernelbridge:publish-entitlement-catalog {--check-only : Validate the catalog without publishing it}';

    protected $description = 'Publish the AlignEx module, capability, and usage-limit catalog to KernelBridge.';

    public function handle(AlignExEntitlementCatalog $catalogService, EntitlementCatalogValidator $validator): int
    {
        $catalog = $catalogService->catalog();
        $validation = $validator->validate($catalog, $catalog['product_code']);
        if (! ($validation['valid'] ?? false)) {
            $this->error('The AlignEx entitlement catalog is invalid: '.($validation['error'] ?? 'catalog_invalid'));

            return self::FAILURE;
        }

        $moduleCount = collect($catalog['packages'])
            ->flatMap(fn (array $package) => $package['modules'])
            ->count() - 1;
        $this->info(sprintf(
            'Validated %d modules and %d capability/limit grants for %s catalog revision %d.',
            $moduleCount,
            collect($validation['definitions'])->count(),
            $catalog['product_code'],
            $catalog['catalog_revision'],
        ));

        if ($this->option('check-only')) {
            return self::SUCCESS;
        }

        $token = trim((string) config('kernelbridge.api_token'));
        if ($token === '') {
            $this->error('KERNELBRIDGE_API_TOKEN is required to publish the catalog.');

            return self::FAILURE;
        }

        $baseUrl = rtrim(trim((string) config('kernelbridge.api_url')), '/');
        $parts = parse_url($baseUrl);
        if (! is_array($parts)) {
            $this->error('KERNELBRIDGE_API_URL must be a valid HTTPS URL.');

            return self::FAILURE;
        }

        $host = strtolower((string) ($parts['host'] ?? ''));
        $isLoopback = in_array($host, ['localhost', '127.0.0.1', '::1'], true);
        if ($host === ''
            || array_intersect(['user', 'pass', 'query', 'fragment'], array_keys($parts)) !== []
            || (($parts['scheme'] ?? null) !== 'https'
                && ! ($isLoopback && in_array(app()->environment(), ['local', 'testing'], true) && ($parts['scheme'] ?? null) === 'http'))) {
            $this->error('KERNELBRIDGE_API_URL must use HTTPS except for local loopback development.');

            return self::FAILURE;
        }

        try {
            $response = Http::acceptJson()
                ->asJson()
                ->withToken($token)
                ->withoutRedirecting()
                ->connectTimeout((int) config('kernelbridge.connect_timeout_seconds', 3))
                ->timeout((int) config('kernelbridge.timeout_seconds', 10))
                ->post($baseUrl.'/platform/entitlement-catalogs', $catalog);
        } catch (ConnectionException) {
            $this->error('KernelBridge could not be reached. Check KERNELBRIDGE_API_URL and try again.');

            return self::FAILURE;
        }

        $data = $response->json('data');
        if (! $response->successful()
            || ! is_array($data)
            || strtoupper((string) ($data['product_code'] ?? '')) !== $catalog['product_code']
            || (int) ($data['catalog_revision'] ?? 0) !== $catalog['catalog_revision']) {
            $code = $response->json('error.code');
            $this->error(sprintf(
                'KernelBridge rejected the catalog (HTTP %d%s). Confirm the product and catalog-write API scope.',
                $response->status(),
                is_string($code) ? ', '.$code : '',
            ));

            return self::FAILURE;
        }

        $this->info(sprintf(
            'Published AlignEx entitlement catalog revision %d%s.',
            $catalog['catalog_revision'],
            ($data['idempotent'] ?? false) ? ' (already current)' : '',
        ));

        return self::SUCCESS;
    }
}

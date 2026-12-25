<?php

namespace App\Services\Licensing;

use KernelBridge\LicensingClient\Platform\PlatformCredentialProvider;

final class KernelBridgePlatformCredentialProvider implements PlatformCredentialProvider
{
    public function credential(): string
    {
        return (string) config('kernelbridge.api_token', '');
    }
}

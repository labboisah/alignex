<?php

namespace App\Livewire;

use App\Models\OrganizationLicenseAssociation;
use App\Models\User;
use App\Services\Licensing\KernelBridgeLicenseService;
use App\Services\Licensing\OrganizationLicenseEntitlements;
use App\Services\PlanFeatureService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use KernelBridge\LicensingClient\Services\LicenseActivationService;
use KernelBridge\LicensingClient\Exceptions\KernelBridgeApiException;
use KernelBridge\LicensingClient\Exceptions\KernelBridgeUnavailableException;
use KernelBridge\LicensingClient\Services\DeploymentProfileException;

class OrganizationLicenseActivationPage extends Component
{
    public string $activationCode = '';

    public function activate(KernelBridgeLicenseService $licenses, LicenseActivationService $activation): void
    {
        $this->resetErrorBag();
        $owner = $this->licenseOwner();
        if (! $this->allowRequest($owner, 'activate', 10)) {
            return;
        }
        $this->validate([
            'activationCode' => ['required', 'string', 'max:255'],
        ]);

        try {
            $activationCode = trim($this->activationCode);
            $this->activationCode = '';

            $trustedPublicKeys = (array) config('kernelbridge-licensing.entitlement_public_keys', []);
            $unifiedEnabled = (bool) config('kernelbridge-licensing.unified_activation_enabled', false);
            if (! app()->environment('testing') && $unifiedEnabled && $trustedPublicKeys !== []) {
                $this->addError(
                    'activationCode',
                    'This screen accepts only a platform account-link activation code. It cannot activate this server installation directly. Relink the account first, then enter the server installation activation code on the unified installation activation screen.',
                );
                return;
            }

            $license = $licenses->redeemActivationCodeForOwner($owner, $activationCode);
            if ($this->redirectIfAccountLinkApproved($license)) {
                return;
            }
            session()->flash('status', 'KernelBridge account-link status updated.');
        } catch (ValidationException $exception) {
            $this->addValidationErrors($exception);
        } catch (ConnectionException $exception) {
            $this->reportConnectionFailure($exception);
        } catch (KernelBridgeApiException|KernelBridgeUnavailableException|DeploymentProfileException|\LogicException $exception) {
            $this->addError(
                'activationCode',
                $exception instanceof \LogicException
                    ? ($exception->getMessage() ?: 'The KernelBridge deployment profile or signing-key configuration is incomplete.')
                    : $exception->getMessage(),
            );
        }
    }

    public function refreshAccountLinkStatus(KernelBridgeLicenseService $licenses): void
    {
        $this->resetErrorBag();
        $owner = $this->licenseOwner();
        if (! $this->allowRequest($owner, 'status', 30)) {
            return;
        }
        $linkUuid = data_get(
            app(OrganizationLicenseEntitlements::class)->licenseFor($owner)?->provider_metadata,
            'account_link_uuid',
        );

        if (! is_string($linkUuid) || $linkUuid === '') {
            abort(404);
        }

        try {
            $licenses->refreshAccountLinkStatus($owner, $linkUuid);
            $license = app(OrganizationLicenseEntitlements::class)->licenseFor($owner);

            if ($license && $this->redirectIfAccountLinkApproved($license)) {
                return;
            }

            session()->flash('status', 'KernelBridge account-link status refreshed.');
        } catch (ValidationException $exception) {
            $this->addValidationErrors($exception);
        } catch (ConnectionException $exception) {
            $this->reportConnectionFailure($exception);
        }
    }

    public function requestAccountLinkAgain(KernelBridgeLicenseService $licenses): void
    {
        $this->resetErrorBag();
        $owner = $this->licenseOwner();
        if (! $this->allowRequest($owner, 'retry', 10)) {
            return;
        }
        try {
            $license = $licenses->requestAccountLinkForOwner($owner);

            if ($this->redirectIfAccountLinkApproved($license)) {
                return;
            }

            session()->flash('status', 'A new KernelBridge account-link request was sent.');
        } catch (ValidationException $exception) {
            $this->addValidationErrors($exception);
        } catch (ConnectionException $exception) {
            $this->reportConnectionFailure($exception);
        }
    }

    public function unlinkAccount(KernelBridgeLicenseService $licenses): void
    {
        $this->resetErrorBag();
        $owner = $this->licenseOwner();
        if (! $this->allowRequest($owner, 'unlink', 10)) {
            return;
        }
        try {
            $licenses->unlinkAccountForOwner($owner);
            session()->flash('status', 'KernelBridge account unlinked. You can now connect a different license.');
        } catch (ValidationException $exception) {
            $this->addValidationErrors($exception);
        } catch (ConnectionException $exception) {
            $this->reportConnectionFailure($exception);
        }
    }

    public function render()
    {
        $user = Auth::user();
        $owner = $user instanceof User ? app(PlanFeatureService::class)->licenseOwnerForUser($user) : null;
        $canManageLicense = $user instanceof User && $owner !== null && $user->canManageOrganizationLicense();

        if (! $canManageLicense) {
            return view('platform.license-activation-unavailable', [
                'activationMessage' => $user?->isSuperAdmin()
                    ? 'Select an organization context before managing its activation.'
                    : 'Your organization account activation is required. Please contact your administrator.',
            ])->layout('kernelbridge-licensing::layouts.installation');
        }

        $license = app(OrganizationLicenseEntitlements::class)->licenseFor($owner);
        $productName = match (strtoupper((string) config('kernelbridge.product_code', 'ALIGNEX'))) {
            'ALIGNEX' => 'AlignEx',
            default => strtoupper((string) config('kernelbridge.product_code', 'Product')),
        };

        return view('kernelbridge-licensing::installation', [
            'businessName' => $owner->name,
            'license' => $license,
            'licenseActive' => $license?->isActive(),
            'productName' => $productName,
        ])->layout('kernelbridge-licensing::layouts.installation');
    }

    private function licenseOwner(): Model
    {
        $user = Auth::user();
        $owner = $user instanceof User ? app(PlanFeatureService::class)->licenseOwnerForUser($user) : null;

        abort_unless(
            $user instanceof User && $user->isActive() && $user->isPortalUser()
                && $owner !== null && $user->canManageOrganizationLicense(),
            403,
        );

        return $owner;
    }

    private function redirectIfAccountLinkApproved(OrganizationLicenseAssociation $license): bool
    {
        if (data_get($license->provider_metadata, 'account_link_status') !== 'approved' || ! $license->isActive()) {
            return false;
        }

        $route = config('kernelbridge-licensing.redirects.after_platform_link', 'dashboard');
        abort_unless(is_string($route) && Route::has($route), 500);

        $this->redirectRoute($route, navigate: true);

        return true;
    }

    private function addValidationErrors(ValidationException $exception): void
    {
        foreach ($exception->errors() as $field => $messages) {
            $this->addError($field === 'activation_code' ? 'activationCode' : 'license', $messages[0]);
        }
    }

    private function reportConnectionFailure(ConnectionException $exception): void
    {
        report($exception);
        $this->addError('license', 'KernelBridge could not be reached. Check the licensing connection and try again.');
    }

    private function allowRequest(Model $owner, string $action, int $maximum): bool
    {
        $key = 'kernelbridge-account-link:'.Auth::id().':'.$owner->getMorphClass().':'.$owner->getKey().':'.$action;

        if (RateLimiter::tooManyAttempts($key, $maximum)) {
            $this->addError('license', 'Too many requests. Wait a minute and try again.');

            return false;
        }

        RateLimiter::hit($key, 60);

        return true;
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\Organization;
use App\Services\Licensing\KernelBridgeLicenseService;
use App\Services\PlanFeatureService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class OrganizationLicenseController extends Controller
{
    public function claim(Request $request, KernelBridgeLicenseService $licenses): RedirectResponse
    {
        $owner = $this->ownerFor($request);

        $validated = $request->validate([
            'activation_code' => ['required', 'string', 'max:255'],
            'platform_url' => ['nullable', 'url', 'max:255'],
        ]);

        $licenses->redeemActivationCodeForOwner(
            $owner,
            $validated['activation_code'],
            $validated['platform_url'] ?? $licenses->platformUrl(),
        );

        return redirect()->route('license-activation.index')->with('success', 'Approval request submitted. The KernelBridge license owner must approve the link before installations can activate.');
    }

    public function refresh(Request $request, KernelBridgeLicenseService $licenses): RedirectResponse
    {
        try {
            $licenses->refreshOwner($this->ownerFor($request));

            return back()->with('success', 'License refreshed from KernelBridge.');
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors(), 'license')->with(
                'error',
                collect($exception->errors())->flatten()->first()
                    ?? 'KernelBridge entitlement refresh failed.',
            );
        }
    }

    public function relink(Request $request, KernelBridgeLicenseService $licenses): RedirectResponse
    {
        $licenses->resetStaleAccountLinkForOwner($this->ownerFor($request));

        return redirect()->route('license-activation.index')
            ->with('success', 'The stale local KernelBridge link was reset. Enter a fresh VPS activation code to relink the account.');
    }

    private function ownerFor(Request $request): Model
    {
        $user = $request->user();

        $owner = $user ? app(PlanFeatureService::class)->licenseOwnerForUser($user) : null;

        abort_unless($user && $this->canManageLicense($user, $owner), 403);

        return $owner;
    }

    private function canManageLicense(\App\Models\User $user, ?Model $owner): bool
    {
        return $owner !== null
            && $user->canManageOrganizationLicense();
    }
}

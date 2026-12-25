<?php

namespace App\Http\Controllers;

use App\Models\ClientAppIntegration;
use App\Models\Organization;
use App\Models\User;
use App\Http\Requests\StoreClientAppIntegrationRequest;
use App\Http\Requests\UpdateClientAppWebhookRequest;
use App\Services\ClientAppCredentialService;
use App\Services\ClientAppIntegrationAuditService;
use App\Services\ClientAppOwnerService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class OrganizationClientIntegrationController extends Controller
{
    public function index(Request $request, Organization $organization, ClientAppOwnerService $owners): Response
    {
        Gate::authorize('view', $organization);

        return Inertia::render('Organizations/Integrations', [
            'organization' => [
                'id' => $organization->id,
                'name' => $organization->name,
            ],
            'actionBasePath' => "/organizations/{$organization->id}/integrations",
            'integrations' => $organization->clientAppIntegrations()
                ->latest()
                ->get([
                    'id',
                    'name',
                    'platform',
                    'result_webhook_url',
                    'client_id',
                    'token_prefix',
                    'scopes',
                    'status',
                    'last_used_at',
                    'revoked_at',
                    'created_at',
                ]),
            'deliveries' => DB::table('client_app_result_deliveries as deliveries')
                ->leftJoin('client_exam_package_candidates as package_candidates', 'package_candidates.attempt_id', '=', 'deliveries.attempt_id')
                ->leftJoin('client_exam_packages as packages', 'packages.id', '=', 'package_candidates.client_exam_package_id')
                ->whereIn('deliveries.client_app_integration_id', $organization->clientAppIntegrations()->select('id'))
                ->orderByDesc('deliveries.created_at')
                ->orderByDesc('deliveries.id')
                ->paginate(50, [
                    'deliveries.id',
                    'deliveries.client_app_integration_id',
                    'deliveries.attempt_id',
                    'deliveries.event_id',
                    'deliveries.attempts',
                    'deliveries.available_at',
                    'deliveries.delivered_at',
                    'deliveries.acknowledged_at',
                    'deliveries.last_http_status',
                    'deliveries.last_error',
                    'deliveries.created_at',
                    'package_candidates.external_candidate_id',
                    'packages.package_id',
                    'packages.revision',
                    'packages.external_exam_id',
                ])
                ->withQueryString(),
            'canManage' => $this->canManage($request->user(), $organization),
            'hasApiIntegrationEntitlement' => $owners->hasClientIntegrationEntitlement($organization),
        ]);
    }

    public function store(StoreClientAppIntegrationRequest $request, Organization $organization, ClientAppCredentialService $credentials, ClientAppIntegrationAuditService $audit): RedirectResponse
    {
        $this->authorizeManagement($request->user(), $organization);
        $data = $request->validated();

        $issued = $credentials->create(
            $organization,
            $request->user(),
            $data['name'],
            $data['platform'] ?? null,
            $data['result_webhook_url'],
        );
        $audit->record($issued['integration'], 'integration.created', [
            'platform' => $issued['integration']->platform,
        ], $request->user(), $request);

        return back()
            ->with('success', 'Client app integration created. Copy its token now; it will not be shown again.')
            ->with('client_integration_credentials', $this->credentialsFlash($issued));
    }

    public function updateWebhook(UpdateClientAppWebhookRequest $request, Organization $organization, int $integration, ClientAppIntegrationAuditService $audit): RedirectResponse
    {
        $this->authorizeManagement($request->user(), $organization);
        $record = $organization->clientAppIntegrations()->findOrFail($integration);
        $record->update($request->validated());
        DB::table('client_app_result_deliveries')
            ->where('client_app_integration_id', $record->id)
            ->whereNull('acknowledged_at')
            ->update([
                'callback_url' => $record->result_webhook_url,
                'webhook_secret' => \Illuminate\Support\Facades\Crypt::encryptString($record->webhook_secret),
                'available_at' => now(),
                'updated_at' => now(),
            ]);
        $audit->record($record, 'integration.webhook_updated', [], $request->user(), $request);

        return back()->with('success', 'Result webhook URL updated. Pending results will use the new destination.');
    }

    public function retryResult(Request $request, Organization $organization, int $integration, int $delivery, ClientAppIntegrationAuditService $audit): RedirectResponse
    {
        $this->authorizeManagement($request->user(), $organization);
        $record = $organization->clientAppIntegrations()->findOrFail($integration);
        $updated = DB::table('client_app_result_deliveries')
            ->where('client_app_integration_id', $record->id)
            ->where('id', $delivery)
            ->whereNull('acknowledged_at')
            ->where(function ($query): void {
                $query->whereNull('processing_at')
                    ->orWhere('processing_at', '<', now()->subMinutes(5));
            })
            ->update([
                'available_at' => now(),
                'processing_at' => null,
                'updated_at' => now(),
            ]);
        abort_unless($updated === 1, 409, 'This result delivery is already complete or unavailable.');
        $audit->record($record, 'result.delivery_retry_requested', [
            'delivery_id' => $delivery,
        ], $request->user(), $request);

        return back()->with('success', 'Result delivery queued for retry.');
    }

    public function rotate(Request $request, Organization $organization, int $integration, ClientAppCredentialService $credentials, ClientAppIntegrationAuditService $audit): RedirectResponse
    {
        $this->authorizeManagement($request->user(), $organization);
        $record = $organization->clientAppIntegrations()->findOrFail($integration);
        $issued = $credentials->rotate($record);
        DB::table('client_app_result_deliveries')
            ->where('client_app_integration_id', $record->id)
            ->whereNull('acknowledged_at')
            ->update([
                'webhook_secret' => \Illuminate\Support\Facades\Crypt::encryptString($issued['webhook_secret']),
                'updated_at' => now(),
            ]);
        $audit->record($record, 'integration.credentials_rotated', [], $request->user(), $request);

        return back()
            ->with('success', 'Client app credentials rotated. Replace the old bearer token and webhook secret now; both have been invalidated.')
            ->with('client_integration_credentials', $this->credentialsFlash($issued));
    }

    public function destroy(Request $request, Organization $organization, int $integration, ClientAppCredentialService $credentials): RedirectResponse
    {
        $this->authorizeManagement($request->user(), $organization);
        $record = $organization->clientAppIntegrations()->findOrFail($integration);
        $credentials->delete($record, $request->user(), $request);

        return back()->with('success', 'Client app integration permanently deleted.');
    }

    public function revoke(Request $request, Organization $organization, int $integration, ClientAppCredentialService $credentials, ClientAppIntegrationAuditService $audit): RedirectResponse
    {
        $this->authorizeManagement($request->user(), $organization);
        $record = $organization->clientAppIntegrations()->findOrFail($integration);
        $credentials->revoke($record);
        $audit->record($record, 'integration.revoked', [], $request->user(), $request);

        return back()->with('success', 'Client app integration revoked.');
    }

    public function restore(Request $request, Organization $organization, int $integration, ClientAppCredentialService $credentials, ClientAppIntegrationAuditService $audit): RedirectResponse
    {
        $this->authorizeManagement($request->user(), $organization);
        $record = $organization->clientAppIntegrations()->findOrFail($integration);
        $credentials->restore($record);
        $audit->record($record, 'integration.restored', [], $request->user(), $request);

        return back()->with('success', 'Client app integration restored.');
    }

    private function authorizeManagement(User $user, Organization $organization): void
    {
        abort_unless($this->canManage($user, $organization), 403);
    }

    private function canManage(User $user, Organization $organization): bool
    {
        return ($user->isSuperAdmin() && $user->hasPermission('manageOrganizations'))
            || ($user->role === User::ROLE_ORGANIZATION_ADMIN && $user->belongsToOrganization($organization->id));
    }

    /**
     * @param  array{integration: ClientAppIntegration, token: string, webhook_secret: string}  $issued
     * @return array{name: string, base_url: string, client_id: string, token: string, webhook_secret: string}
     */
    private function credentialsFlash(array $issued): array
    {
        return [
            'name' => $issued['integration']->name,
            'base_url' => rtrim((string) config('app.url'), '/'),
            'client_id' => $issued['integration']->client_id,
            'token' => $issued['token'],
            'webhook_secret' => $issued['webhook_secret'],
        ];
    }
}

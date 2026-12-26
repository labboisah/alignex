<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreClientAppIntegrationRequest;
use App\Http\Requests\UpdateClientAppWebhookRequest;
use App\Models\ClientAppIntegration;
use App\Models\User;
use App\Services\ClientAppCredentialService;
use App\Services\ClientAppIntegrationAuditService;
use App\Services\ClientAppOwnerService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class WebsiteIntegrationController extends Controller
{
    public function index(Request $request, ClientAppOwnerService $owners): Response
    {
        $owner = $this->owner($request->user(), $owners);
        $integrations = $this->integrations($owner);

        return Inertia::render('Organizations/Integrations', [
            'owner' => [
                'id' => $owner->getKey(),
                'name' => $owner->getAttribute('name'),
                'type' => $owners->type($owner),
            ],
            'integrations' => $integrations->latest()->get([
                'id', 'name', 'platform', 'result_webhook_url', 'client_id',
                'token_prefix', 'scopes', 'status', 'last_used_at', 'revoked_at', 'created_at',
            ]),
            'deliveries' => DB::table('client_app_result_deliveries as deliveries')
                ->leftJoin('client_exam_package_candidates as package_candidates', 'package_candidates.attempt_id', '=', 'deliveries.attempt_id')
                ->leftJoin('client_exam_packages as packages', 'packages.id', '=', 'package_candidates.client_exam_package_id')
                ->whereIn('deliveries.client_app_integration_id', $this->integrations($owner)->select('id'))
                ->orderByDesc('deliveries.created_at')
                ->orderByDesc('deliveries.id')
                ->paginate(50, [
                    'deliveries.id', 'deliveries.client_app_integration_id', 'deliveries.attempt_id',
                    'deliveries.event_id', 'deliveries.attempts', 'deliveries.available_at',
                    'deliveries.delivered_at', 'deliveries.acknowledged_at', 'deliveries.last_http_status',
                    'deliveries.last_error', 'deliveries.created_at', 'package_candidates.external_candidate_id',
                    'packages.package_id', 'packages.revision', 'packages.external_exam_id',
                ])
                ->withQueryString(),
            'canManage' => true,
            'hasApiIntegrationEntitlement' => $owners->hasClientIntegrationEntitlement($owner),
            'actionBasePath' => '/website-integrations',
        ]);
    }

    public function store(
        StoreClientAppIntegrationRequest $request,
        ClientAppOwnerService $owners,
        ClientAppCredentialService $credentials,
        ClientAppIntegrationAuditService $audit,
    ): RedirectResponse {
        $owner = $this->owner($request->user(), $owners);
        $data = $request->validated();
        $issued = $credentials->create(
            $owner,
            $request->user(),
            $data['name'],
            $data['platform'] ?? null,
            $data['result_webhook_url'],
        );
        $audit->record($issued['integration'], 'integration.created', [
            'platform' => $issued['integration']->platform,
        ], $request->user(), $request);

        return back()
            ->with('success', 'Website integration credentials created. Copy them now; they will not be shown again.')
            ->with('client_integration_credentials', $this->credentialsFlash($issued));
    }

    public function updateWebhook(
        UpdateClientAppWebhookRequest $request,
        int $integration,
        ClientAppOwnerService $owners,
        ClientAppIntegrationAuditService $audit,
    ): RedirectResponse {
        $owner = $this->owner($request->user(), $owners);
        $record = $this->integrationForOwner($owner, $integration);
        $record->update($request->validated());
        DB::table('client_app_result_deliveries')
            ->where('client_app_integration_id', $record->id)
            ->whereNull('acknowledged_at')
            ->update([
                'callback_url' => $record->result_webhook_url,
                'webhook_secret' => Crypt::encryptString($record->webhook_secret),
                'available_at' => now(),
                'updated_at' => now(),
            ]);
        $audit->record($record, 'integration.webhook_updated', [], $request->user(), $request);

        return back()->with('success', 'Result webhook URL updated. Pending results will use the new destination.');
    }

    public function retryResult(
        Request $request,
        int $integration,
        int $delivery,
        ClientAppOwnerService $owners,
        ClientAppIntegrationAuditService $audit,
    ): RedirectResponse {
        $owner = $this->owner($request->user(), $owners);
        $record = $this->integrationForOwner($owner, $integration);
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
        $audit->record($record, 'result.delivery_retry_requested', ['delivery_id' => $delivery], $request->user(), $request);

        return back()->with('success', 'Result delivery queued for retry.');
    }

    public function rotate(
        Request $request,
        int $integration,
        ClientAppOwnerService $owners,
        ClientAppCredentialService $credentials,
        ClientAppIntegrationAuditService $audit,
    ): RedirectResponse {
        $owner = $this->owner($request->user(), $owners);
        $record = $this->integrationForOwner($owner, $integration);
        $issued = $credentials->rotate($record);
        DB::table('client_app_result_deliveries')
            ->where('client_app_integration_id', $record->id)
            ->whereNull('acknowledged_at')
            ->update([
                'webhook_secret' => Crypt::encryptString($issued['webhook_secret']),
                'updated_at' => now(),
            ]);
        $audit->record($record, 'integration.credentials_rotated', [], $request->user(), $request);

        return back()
            ->with('success', 'Website integration credentials rotated. Replace the old token and webhook secret now.')
            ->with('client_integration_credentials', $this->credentialsFlash($issued));
    }

    public function destroy(
        Request $request,
        int $integration,
        ClientAppOwnerService $owners,
        ClientAppCredentialService $credentials,
        ClientAppIntegrationAuditService $audit,
    ): RedirectResponse {
        $owner = $this->owner($request->user(), $owners);
        $record = $this->integrationForOwner($owner, $integration);
        $credentials->delete($record, $request->user(), $request);

        return back()->with('success', 'Website integration permanently deleted.');
    }

    public function revoke(
        Request $request,
        int $integration,
        ClientAppOwnerService $owners,
        ClientAppCredentialService $credentials,
        ClientAppIntegrationAuditService $audit,
    ): RedirectResponse {
        $owner = $this->owner($request->user(), $owners);
        $record = $this->integrationForOwner($owner, $integration);
        $credentials->revoke($record);
        $audit->record($record, 'integration.revoked', [], $request->user(), $request);

        return back()->with('success', 'Website integration credentials revoked.');
    }

    public function restore(
        Request $request,
        int $integration,
        ClientAppOwnerService $owners,
        ClientAppCredentialService $credentials,
        ClientAppIntegrationAuditService $audit,
    ): RedirectResponse {
        $owner = $this->owner($request->user(), $owners);
        $record = $this->integrationForOwner($owner, $integration);
        $credentials->restore($record);
        $audit->record($record, 'integration.restored', [], $request->user(), $request);

        return back()->with('success', 'Website integration restored.');
    }

    private function owner(User $user, ClientAppOwnerService $owners): Model
    {
        abort_unless($user->canManageOrganizationLicense(), 403);
        $owner = $owners->currentForUser($user);
        abort_unless($owner, 403, 'Select a registered entity before managing website integrations.');

        return $owner;
    }

    private function integrations(Model $owner)
    {
        return ClientAppIntegration::query()
            ->where('owner_type', $owner->getMorphClass())
            ->where('owner_id', $owner->getKey());
    }

    private function integrationForOwner(Model $owner, int $integration): ClientAppIntegration
    {
        return $this->integrations($owner)->findOrFail($integration);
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

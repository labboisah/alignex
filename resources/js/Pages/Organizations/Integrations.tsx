import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Copy, KeyRound, Plus, RotateCw, ShieldOff, Trash2, Zap } from 'lucide-react';
import { type FormEvent, useEffect, useState } from 'react';
import { AlertBanner } from '@/Components/Platform/AlertBanner';
import { PageHeader } from '@/Components/Platform/PageHeader';
import { PortalAppShell, StatusBadge } from '@/Components/Platform';
import { Button } from '@/Components/ui/button';

type Integration = {
    id: number;
    name: string;
    platform: string | null;
    result_webhook_url: string;
    client_id: string;
    token_prefix: string;
    scopes: string[];
    status: 'active' | 'revoked';
    last_used_at: string | null;
    revoked_at: string | null;
    created_at: string;
};

type Credentials = {
    name: string;
    base_url: string;
    client_id: string;
    token: string;
    webhook_secret: string;
};

type ResultDelivery = {
    id: number;
    client_app_integration_id: number;
    attempt_id: string;
    event_id: string;
    external_candidate_id: string | null;
    package_id: string | null;
    revision: number | null;
    external_exam_id: string | null;
    attempts: number;
    available_at: string;
    delivered_at: string | null;
    acknowledged_at: string | null;
    last_http_status: number | null;
    last_error: string | null;
    created_at: string;
};

type DeliveryPage = {
    data: ResultDelivery[];
    current_page: number;
    last_page: number;
    from: number | null;
    to: number | null;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

type Props = {
    organization?: { id: number; name: string };
    owner?: { id: number; name: string; type: string };
    actionBasePath?: string;
    integrations?: Integration[] | null;
    deliveries?: DeliveryPage | null;
    canManage: boolean;
    hasApiIntegrationEntitlement: boolean;
};

type SharedProps = {
    flash?: {
        client_integration_credentials?: Credentials | null;
    };
};

export default function OrganizationIntegrations({ organization, owner, actionBasePath, integrations, deliveries, canManage, hasApiIntegrationEntitlement }: Props) {
    const entity = owner ?? organization ?? { id: 0, name: 'Entity' };
    const basePath = actionBasePath ?? `/organizations/${entity.id}/integrations`;
    const safeIntegrations = Array.isArray(integrations) ? integrations : [];
    const safeDeliveries: DeliveryPage = deliveries && Array.isArray(deliveries.data)
        ? deliveries
        : {
            data: [],
            current_page: 1,
            last_page: 1,
            from: null,
            to: null,
            total: 0,
            prev_page_url: null,
            next_page_url: null,
        };
    const [registrationOpen, setRegistrationOpen] = useState(safeIntegrations.length === 0);
    const credentials = usePage<SharedProps>().props.flash?.client_integration_credentials ?? null;
    const form = useForm({ name: '', platform: '', result_webhook_url: '' });
    const [copiedConfig, setCopiedConfig] = useState<string | null>(null);
    const [copyError, setCopyError] = useState(false);
    const configText = credentials
        ? `ALIGNEX_BASE_URL=${credentials.base_url}\nALIGNEX_CLIENT_TOKEN=${credentials.token}\nALIGNEX_WEBHOOK_SECRET=${credentials.webhook_secret}`
        : '';

    useEffect(() => {
        if (safeIntegrations.length === 0) {
            setRegistrationOpen(true);
        }
    }, [safeIntegrations.length]);

    function createIntegration(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(basePath, {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                setRegistrationOpen(false);
            },
        });
    }

    async function copyConfiguration() {
        setCopyError(false);
        try {
            await copyText(configText);
            setCopiedConfig(configText);
        } catch {
            setCopiedConfig(null);
            setCopyError(true);
        }
    }

    return (
        <PortalAppShell title="Client App Integrations">
            <Head title={`Website Integrations - ${entity.name}`} />
            <section className="mx-auto max-w-5xl">
                <PageHeader
                    eyebrow={entity.name}
                    title="Website Integrations"
                    description="Generate isolated credentials for a website that publishes exams to this entity. Credentials are shown only when created or rotated."
                />

                <div className="mb-6 rounded-md border border-border bg-white p-5 shadow-sm">
                    <h2 className="text-base font-semibold text-slateDark">Integration and implementation procedures</h2>
                    <p className="mt-2 text-sm leading-6 text-slate-600">
                        Use the Laravel package for Laravel 12/13 websites, or follow the direct API procedure for another server stack. An active license with the API integration entitlement is required.
                    </p>
                    <div className="mt-3 flex flex-wrap gap-4 text-sm font-semibold">
                        <a href="/documentation/client-integration#laravel-sdk" className="text-primary hover:underline">Laravel package setup</a>
                        <a href="/documentation/client-integration#direct-api" className="text-primary hover:underline">Other server stacks</a>
                    </div>
                </div>

                {credentials && (
                    <div className="mb-6 space-y-3">
                        <AlertBanner
                            tone="warning"
                            title="Copy this token now"
                            message="The bearer token is stored as a hash and the webhook secret is encrypted. Neither will be shown again after you leave or refresh this page."
                        />
                        <div className="rounded-md border border-border bg-white p-5">
                            <p className="text-sm font-semibold text-slateDark">{credentials.name}</p>
                            <p className="mt-3 text-xs font-medium text-slate-500">Client ID</p>
                            <code className="mt-1 block break-all rounded bg-slate-50 p-2 text-sm">{credentials.client_id}</code>
                            <p className="mt-3 text-xs font-medium text-slate-500">Bearer token</p>
                            <code className="mt-1 block break-all rounded bg-slate-50 p-2 text-sm">{credentials.token}</code>
                            <p className="mt-3 text-xs font-medium text-slate-500">Result webhook signing secret</p>
                            <code className="mt-1 block break-all rounded bg-slate-50 p-2 text-sm">{credentials.webhook_secret}</code>
                            <div className="mt-5 flex flex-wrap items-center justify-between gap-3">
                                <p className="text-sm font-semibold text-slateDark">Client application environment</p>
                                <Button type="button" variant="secondary" onClick={() => void copyConfiguration()}>
                                    <Copy className="h-4 w-4" />
                                    {copiedConfig === configText ? 'Copied configuration' : 'Copy configuration'}
                                </Button>
                            </div>
                            <pre className="mt-2 overflow-x-auto rounded-md bg-slate-950 p-4 text-sm leading-6 text-slate-100">
                                <code>{configText}</code>
                            </pre>
                            <p className="mt-2 text-xs text-slate-500">
                                Add these values to your client app’s server-side environment. Do not put the token or webhook secret in browser code or commit them to source control.
                            </p>
                            {copyError && (
                                <AlertBanner
                                    tone="danger"
                                    title="Copy failed"
                                    message="Select the configuration text above and copy it manually."
                                />
                            )}
                        </div>
                    </div>
                )}

                {canManage && !hasApiIntegrationEntitlement && (
                    <AlertBanner
                        tone="warning"
                        title="API integration is not included"
                        message="An active license with the API integration entitlement is required to create or rotate website credentials."
                    />
                )}

                {canManage && hasApiIntegrationEntitlement && (
                    <div className="mb-4 flex justify-end">
                        <Button
                            type="button"
                            onClick={() => setRegistrationOpen((open) => !open)}
                        >
                            <Plus className="h-4 w-4" />
                            {registrationOpen
                                ? 'Close registration form'
                                : safeIntegrations.length === 0
                                    ? 'Register new client app'
                                    : 'Register another client app'}
                        </Button>
                    </div>
                )}

                {canManage && hasApiIntegrationEntitlement && registrationOpen && (
                    <form onSubmit={createIntegration} className="mb-6 rounded-md border border-border bg-white p-5 shadow-sm">
                        <h2 className="flex items-center gap-2 text-base font-semibold text-slateDark">
                            <Plus className="h-4 w-4 text-primary" />
                            Register a client app
                        </h2>
                        <div className="mt-4 grid gap-4 md:grid-cols-2">
                            <label className="text-sm font-medium text-slateDark">
                                App name
                                <input
                                    value={form.data.name}
                                    onChange={(event) => form.setData('name', event.target.value)}
                                    maxLength={120}
                                    required
                                    className="mt-1 h-10 w-full rounded-md border border-border px-3 font-normal"
                                    placeholder="e.g. Recruitment Portal"
                                />
                                {form.errors.name && <span className="mt-1 block text-xs text-danger">{form.errors.name}</span>}
                            </label>
                            <label className="text-sm font-medium text-slateDark">
                                Application stack
                                <select
                                    value={form.data.platform}
                                    onChange={(event) => form.setData('platform', event.target.value)}
                                    className="mt-1 h-10 w-full rounded-md border border-border bg-white px-3 font-normal"
                                >
                                    <option value="">Select a stack (optional)</option>
                                    <option value="php">PHP</option>
                                    <option value="java">Java</option>
                                    <option value="python">Python</option>
                                    <option value="go">Go</option>
                                    <option value="rust">Rust</option>
                                    <option value="other">Other</option>
                                </select>
                                {form.errors.platform && <span className="mt-1 block text-xs text-danger">{form.errors.platform}</span>}
                            </label>
                            <label className="text-sm font-medium text-slateDark md:col-span-2">
                                Result webhook URL
                                <input
                                    type="url"
                                    value={form.data.result_webhook_url}
                                    onChange={(event) => form.setData('result_webhook_url', event.target.value)}
                                    required
                                    className="mt-1 h-10 w-full rounded-md border border-border px-3 font-normal"
                                    placeholder="https://client.example.com/webhooks/alignex/results"
                                />
                                {form.errors.result_webhook_url && <span className="mt-1 block text-xs text-danger">{form.errors.result_webhook_url}</span>}
                            </label>
                        </div>
                        <Button type="submit" disabled={form.processing} className="mt-4">
                            <KeyRound className="h-4 w-4" />
                            {form.processing ? 'Creating...' : 'Create credentials'}
                        </Button>
                    </form>
                )}

                <div className="rounded-md border border-border bg-white p-5 shadow-sm">
                    <h2 className="text-base font-semibold text-slateDark">Registered apps</h2>
                    {safeIntegrations.length === 0 ? (
                        <div className="mt-4 rounded-md border border-dashed border-border p-6 text-sm text-slate-500">
                            No client apps are registered yet.
                        </div>
                    ) : (
                        <div className="mt-4 space-y-3">
                            {safeIntegrations.map((integration) => (
                                <article key={integration.id} className="rounded-md border border-border p-4">
                                    <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                                        <div>
                                            <div className="flex flex-wrap items-center gap-2">
                                                <h3 className="font-semibold text-slateDark">{integration.name}</h3>
                                                <StatusBadge
                                                    label={integration.status}
                                                    tone={integration.status === 'active' ? 'success' : 'neutral'}
                                                />
                                                {integration.platform && (
                                                    <span className="rounded bg-slate-100 px-2 py-1 text-xs text-slate-600">
                                                        {integration.platform}
                                                    </span>
                                                )}
                                            </div>
                                            <p className="mt-2 text-xs text-slate-500">Client ID</p>
                                            <code className="break-all text-sm">{integration.client_id}</code>
                                            <p className="mt-2 text-xs text-slate-500">
                                                Token prefix: {integration.token_prefix}... · Last used:{' '}
                                                {integration.last_used_at ? new Date(integration.last_used_at).toLocaleString() : 'Never'}
                                            </p>
                                            <p className="mt-1 text-xs text-slate-500">
                                                Scopes: {Array.isArray(integration.scopes) ? integration.scopes.join(', ') : '—'}
                                            </p>
                                            {canManage && <form
                                                className="mt-3 flex flex-col gap-2 sm:flex-row"
                                                onSubmit={(event) => {
                                                    event.preventDefault();
                                                    const formData = new FormData(event.currentTarget);
                                                    router.patch(
                                                        `${basePath}/${integration.id}/webhook`,
                                                        { result_webhook_url: formData.get('result_webhook_url') },
                                                        { preserveScroll: true },
                                                    );
                                                }}
                                            >
                                                <input
                                                    type="url"
                                                    name="result_webhook_url"
                                                    defaultValue={integration.result_webhook_url}
                                                    required
                                                    className="h-10 min-w-0 flex-1 rounded-md border border-border px-3 text-sm"
                                                    aria-label={`Result webhook URL for ${integration.name}`}
                                                />
                                                <Button type="submit" variant="secondary">Update webhook</Button>
                                            </form>}
                                        </div>
                                        {canManage && (
                                            <div className="flex gap-2">
                                                {integration.status === 'active' && hasApiIntegrationEntitlement && (
                                                    <Button
                                                        type="button"
                                                        variant="secondary"
                                                        onClick={() => router.post(
                                                            `${basePath}/${integration.id}/rotate`,
                                                            {},
                                                            { preserveScroll: true },
                                                        )}
                                                    >
                                                        <RotateCw className="h-4 w-4" />
                                                        Rotate credentials
                                                    </Button>
                                                )}
                                                {integration.status === 'active' && (
                                                    <Button
                                                        type="button"
                                                        variant="danger"
                                                        onClick={() => {
                                                            if (window.confirm(`Revoke access for ${integration.name}?`)) {
                                                                router.post(
                                                                    `${basePath}/${integration.id}/revoke`,
                                                                    {},
                                                                    { preserveScroll: true },
                                                                );
                                                            }
                                                        }}
                                                    >
                                                        <ShieldOff className="h-4 w-4" />
                                                        Revoke
                                                    </Button>
                                                )}
                                                {integration.status === 'revoked' && hasApiIntegrationEntitlement && (
                                                    <Button
                                                        type="button"
                                                        variant="secondary"
                                                        onClick={() => {
                                                            if (window.confirm(`Restore access for ${integration.name}?`)) {
                                                                router.post(
                                                                    `${basePath}/${integration.id}/restore`,
                                                                    {},
                                                                    { preserveScroll: true },
                                                                );
                                                            }
                                                        }}
                                                    >
                                                        <Zap className="h-4 w-4" />
                                                        Restore
                                                    </Button>
                                                )}
                                                {integration.status === 'revoked' && (
                                                    <Button
                                                        type="button"
                                                        variant="danger"
                                                        onClick={() => {
                                                            if (window.confirm(`Permanently delete ${integration.name}? This cannot be undone and is only available when there is no exam or result history.`)) {
                                                                router.delete(
                                                                    `${basePath}/${integration.id}`,
                                                                    { preserveScroll: true },
                                                                );
                                                            }
                                                        }}
                                                    >
                                                        <Trash2 className="h-4 w-4" />
                                                        Delete
                                                    </Button>
                                                )}
                                            </div>
                                        )}
                                    </div>
                                </article>
                            ))}
                        </div>
                    )}
                </div>

                <div className="mt-6 rounded-md border border-border bg-white p-5 shadow-sm">
                    <h2 className="text-base font-semibold text-slateDark">Result delivery history</h2>
                    <p className="mt-1 text-sm text-slate-500">
                        A result is confirmed only after the client app stores it and acknowledges its event ID. Unacknowledged results remain retryable.
                    </p>
                    {safeDeliveries.total === 0 ? (
                        <div className="mt-4 rounded-md border border-dashed border-border p-6 text-sm text-slate-500">
                            No exam result delivery records found.
                        </div>
                    ) : (
                        <div className="mt-4 space-y-3">
                            {safeDeliveries.data.map((delivery) => {
                                const integration = safeIntegrations.find((item) => item.id === delivery.client_app_integration_id);
                                const acknowledged = delivery.acknowledged_at !== null;
                                const awaitingAcknowledgement = !acknowledged && delivery.delivered_at !== null;
                                return (
                                    <article key={delivery.id} className="flex flex-col gap-3 rounded-md border border-border p-4 sm:flex-row sm:items-center sm:justify-between">
                                        <div>
                                            <div className="flex flex-wrap items-center gap-2">
                                                <span className="font-semibold text-slateDark">{integration?.name ?? 'Client app'}</span>
                                                <StatusBadge
                                                    label={acknowledged ? 'acknowledged' : awaitingAcknowledgement ? 'awaiting acknowledgement' : 'pending'}
                                                    tone={acknowledged ? 'success' : 'warning'}
                                                />
                                            </div>
                                            <p className="mt-1 break-all text-xs text-slate-500">
                                                Exam {delivery.external_exam_id ?? delivery.package_id ?? '—'} · Candidate {delivery.external_candidate_id ?? '—'} · Revision {delivery.revision ?? '—'}
                                            </p>
                                            <p className="mt-1 break-all text-xs text-slate-500">
                                                Event {delivery.event_id} · Attempt {delivery.attempt_id} · Sends {delivery.attempts}
                                                {delivery.last_http_status ? ` · Last HTTP ${delivery.last_http_status}` : ''}
                                            </p>
                                            {delivery.acknowledged_at && (
                                                <p className="mt-1 text-xs text-slate-500">Client acknowledged {new Date(delivery.acknowledged_at).toLocaleString()}</p>
                                            )}
                                            {delivery.last_error && (
                                                <p className="mt-2 text-sm text-danger">{delivery.last_error}</p>
                                            )}
                                        </div>
                                        {!acknowledged && canManage && integration && (
                                            <Button
                                                type="button"
                                                variant="secondary"
                                                onClick={() => router.post(
                                                    `${basePath}/${integration.id}/results/${delivery.id}/retry`,
                                                    {},
                                                    { preserveScroll: true },
                                                )}
                                            >
                                                Retry delivery
                                            </Button>
                                        )}
                                    </article>
                                );
                            })}
                            <div className="flex items-center justify-between pt-2 text-sm text-slate-500">
                                <span>
                                    Showing {safeDeliveries.from ?? 0}–{safeDeliveries.to ?? 0} of {safeDeliveries.total}
                                </span>
                                <div className="flex gap-2">
                                    <Button
                                        type="button"
                                        variant="secondary"
                                        disabled={!safeDeliveries.prev_page_url}
                                        onClick={() => router.get(basePath, { page: safeDeliveries.current_page - 1 }, { preserveScroll: true })}
                                    >
                                        Previous
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="secondary"
                                        disabled={!safeDeliveries.next_page_url}
                                        onClick={() => router.get(basePath, { page: safeDeliveries.current_page + 1 }, { preserveScroll: true })}
                                    >
                                        Next
                                    </Button>
                                </div>
                            </div>
                        </div>
                    )}
                </div>
            </section>
        </PortalAppShell>
    );
}

async function copyText(value: string): Promise<void> {
    if (navigator.clipboard?.writeText && window.isSecureContext) {
        await navigator.clipboard.writeText(value);
        return;
    }

    const textarea = document.createElement('textarea');
    textarea.value = value;
    textarea.setAttribute('readonly', 'true');
    textarea.style.position = 'fixed';
    textarea.style.left = '-9999px';
    textarea.style.top = '0';
    document.body.appendChild(textarea);
    textarea.focus();
    textarea.select();

    try {
        if (!document.execCommand('copy')) {
            throw new Error('Copy command was blocked.');
        }
    } finally {
        document.body.removeChild(textarea);
    }
}

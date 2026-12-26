import { Head, Link, router, useForm } from '@inertiajs/react';
import { CheckCircle2, Copy, KeyRound, Loader2, MonitorDown, Plus, RefreshCw, ShieldCheck } from 'lucide-react';
import { FormEvent, useState } from 'react';
import { AlertBanner, DataTable, PageHeader, PortalAppShell, StatusBadge } from '@/Components/Platform';
import { Button } from '@/Components/ui/button';

type ActivationCodeRow = {
    id: number;
    code: string;
    label: string | null;
    status: string;
    created_by: string | null;
    organization_name: string | null;
    center_name: string | null;
    activation_count: number;
    max_activations: number;
    remaining_activations: number;
    expires_at: string | null;
    license_expires_at: string | null;
    last_activated_at: string | null;
    last_device_id: string | null;
    last_admin_email: string | null;
    created_at: string | null;
};

type Props = {
    codes: ActivationCodeRow[];
    canGenerateCode: boolean;
    canManageActivationCodes: boolean;
    canManageLicense: boolean;
    generationLockedUntil: string | null;
    licenseEntitlements: {
        planName: string | null;
        status: string | null;
        expiresAt: string | null;
        lastVerifiedAt: string | null;
        features: Array<{ key: string; label: string }>;
        limits: Array<{ key: string; label: string; value: number | string | null; unit: string }>;
        raw: Record<string, unknown>;
    };
    signedEntitlementDiagnostics: {
        licensed: boolean;
        signature_verified: boolean;
        plan_name: string | null;
        features: string[];
        limits: Array<{ key: string; value: number | string }>;
        last_verified_at: string | null;
        trusted_public_keys_count: number;
        profile_ready: boolean;
    };
};

export default function OfflineActivationCodesIndex({ codes, canGenerateCode, canManageActivationCodes, canManageLicense, generationLockedUntil, licenseEntitlements, signedEntitlementDiagnostics }: Props) {
    const [copiedCodeId, setCopiedCodeId] = useState<number | null>(null);
    const [copyError, setCopyError] = useState<string | null>(null);
    const [refreshingEntitlements, setRefreshingEntitlements] = useState(false);
    const { post, processing, errors } = useForm({});
    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        post('/offline-activation-codes', {
            preserveScroll: true,
            onSuccess: () => setCopiedCodeId(null),
        });
    }

    function refreshEntitlements() {
        setRefreshingEntitlements(true);
        router.post('/organization/license/refresh', {}, {
            preserveScroll: true,
            onFinish: () => setRefreshingEntitlements(false),
        });
    }

    async function copyCode(code: ActivationCodeRow) {
        setCopyError(null);

        try {
            await copyText(code.code);
            setCopiedCodeId(code.id);
        } catch {
            setCopyError('Unable to copy automatically. Select the code text and copy it manually.');
        }
    }

    return (
        <PortalAppShell title="Offline Server Activation Codes">
            <Head title="Offline Server Activation Codes" />
            <section className="mx-auto max-w-7xl space-y-6">
                <PageHeader
                    eyebrow="Offline Delivery"
                    title="Offline Server Activation Codes"
                    description="Generate and manage codes used to activate AlignEx offline server installations."
                />

                {canManageLicense && (
                    <div className="flex flex-wrap gap-2">
                        <Button asChild type="button" variant="outline">
                            <Link href="/license-activation"><ShieldCheck className="h-4 w-4" />Manage KernelBridge License</Link>
                        </Button>
                        <Button asChild type="button" variant="outline">
                            <Link href="/registered-servers"><MonitorDown className="h-4 w-4" />Registered Servers</Link>
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            disabled={refreshingEntitlements}
                            onClick={refreshEntitlements}
                        >
                            {refreshingEntitlements
                                ? <Loader2 className="h-4 w-4 animate-spin" />
                                : <RefreshCw className="h-4 w-4" />}
                            {refreshingEntitlements ? 'Refreshing entitlements...' : 'Refresh License Entitlements'}
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => {
                                if (window.confirm('Reset the stale local KernelBridge license link and return to activation? Existing offline device activations will be revoked.')) {
                                    router.post('/organization/license/relink', {}, { preserveScroll: false });
                                }
                            }}
                        >
                            <ShieldCheck className="h-4 w-4" />
                            Reset link and relink
                        </Button>
                    </div>
                )}

                {canManageLicense && (
                    <div className="rounded-md border border-border bg-white p-5 shadow-sm">
                        <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                            <div>
                                <h2 className="font-semibold text-slateDark">Signed entitlement snapshot</h2>
                                <p className="mt-1 text-sm text-slate-500">
                                    KernelBridge signing-key state used for installation verification.
                                </p>
                            </div>
                            <div className="flex flex-wrap gap-2">
                                <StatusBadge
                                    label={signedEntitlementDiagnostics.signature_verified ? 'Signature verified' : 'Signed snapshot not activated'}
                                    tone={signedEntitlementDiagnostics.signature_verified ? 'success' : 'warning'}
                                />
                                <StatusBadge
                                    label={signedEntitlementDiagnostics.licensed ? 'Licensed' : 'Not activated'}
                                    tone={signedEntitlementDiagnostics.licensed ? 'success' : 'neutral'}
                                />
                            </div>
                        </div>
                        {signedEntitlementDiagnostics.plan_name && (
                            <p className="mt-3 text-sm font-semibold text-primaryDark">{signedEntitlementDiagnostics.plan_name}</p>
                        )}
                        {signedEntitlementDiagnostics.features.length > 0 && (
                            <div className="mt-3 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                                {signedEntitlementDiagnostics.features.map((feature) => (
                                    <div key={feature} className="rounded-md border border-green-200 bg-green-50 px-3 py-2 text-xs font-semibold text-primaryDark">
                                        {feature}
                                    </div>
                                ))}
                            </div>
                        )}
                        {signedEntitlementDiagnostics.limits.length > 0 && (
                            <div className="mt-3 divide-y divide-border rounded-md border border-border">
                                {signedEntitlementDiagnostics.limits.map((limit) => (
                                    <div key={limit.key} className="flex items-center justify-between gap-4 px-3 py-2 text-xs">
                                        <code className="break-all font-semibold text-slateDark">{limit.key}</code>
                                        <span className="font-bold text-primaryDark">{String(limit.value)}</span>
                                    </div>
                                ))}
                            </div>
                        )}
                        {signedEntitlementDiagnostics.last_verified_at && (
                            <p className="mt-3 text-xs text-slate-500">
                                Last signed verification: {formatDate(signedEntitlementDiagnostics.last_verified_at)}
                            </p>
                        )}
                        <div className="mt-3 grid gap-2 text-xs text-slate-600 sm:grid-cols-2">
                            <span>Deployment profile: {signedEntitlementDiagnostics.profile_ready ? 'Ready' : 'Needs re-provisioning'}</span>
                            <span>Trusted entitlement public keys: {signedEntitlementDiagnostics.trusted_public_keys_count}</span>
                        </div>
                    </div>
                )}

                {canManageLicense && (
                    <div className="rounded-md border border-border bg-white p-5 shadow-sm">
                        <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                            <div>
                                <h2 className="font-semibold text-slateDark">Available license entitlements</h2>
                                <p className="mt-1 text-sm text-slate-500">
                                    Features and limits currently projected from KernelBridge.
                                </p>
                            </div>
                            <div className="flex flex-wrap gap-2">
                                {licenseEntitlements.planName && (
                                    <StatusBadge label={`Plan: ${licenseEntitlements.planName}`} tone="info" />
                                )}
                                {licenseEntitlements.status && (
                                    <StatusBadge
                                        label={licenseEntitlements.status}
                                        tone={licenseEntitlements.status === 'active' ? 'success' : 'neutral'}
                                    />
                                )}
                            </div>
                        </div>

                        <div className="mt-4 grid gap-5 lg:grid-cols-2">
                            <div>
                                <h3 className="text-xs font-bold uppercase tracking-wide text-slate-500">Enabled features</h3>
                                {licenseEntitlements.features.length > 0 ? (
                                    <div className="mt-3 grid gap-2 sm:grid-cols-2">
                                        {licenseEntitlements.features.map((feature) => (
                                            <div key={feature.key} className="flex items-center gap-2 rounded-md border border-green-200 bg-green-50 px-3 py-2 text-sm font-semibold text-primaryDark">
                                                <CheckCircle2 className="h-4 w-4 shrink-0 text-success" />
                                                {feature.label}
                                            </div>
                                        ))}
                                    </div>
                                ) : (
                                    <p className="mt-3 text-sm text-slate-500">No enabled plan features were found.</p>
                                )}
                            </div>

                            <div>
                                <h3 className="text-xs font-bold uppercase tracking-wide text-slate-500">Usage limits</h3>
                                {licenseEntitlements.limits.length > 0 ? (
                                    <div className="mt-3 divide-y divide-border rounded-md border border-border">
                                        {licenseEntitlements.limits.map((limit) => (
                                            <div key={limit.key} className="flex items-start justify-between gap-4 px-3 py-2">
                                                <span className="text-xs leading-5 text-slate-600">{limit.label}</span>
                                                <span className="shrink-0 text-sm font-bold text-primaryDark">
                                                    {limit.value === 'unlimited' ? 'Unlimited' : String(limit.value)}
                                                    {limit.value !== 'unlimited' && limit.unit ? ` ${limit.unit.replaceAll('_', ' ')}` : ''}
                                                </span>
                                            </div>
                                        ))}
                                    </div>
                                ) : (
                                    <p className="mt-3 text-sm text-slate-500">No usage limits were found.</p>
                                )}
                            </div>
                        </div>

                        <div className="mt-4 flex flex-wrap gap-x-5 gap-y-1 text-xs text-slate-500">
                            {licenseEntitlements.expiresAt && <span>License expiry: {formatDate(licenseEntitlements.expiresAt)}</span>}
                            {licenseEntitlements.lastVerifiedAt && <span>Last verified: {formatDate(licenseEntitlements.lastVerifiedAt)}</span>}
                        </div>

                        {Object.keys(licenseEntitlements.raw).length > 0 ? (
                            <div className="mt-4 rounded-md border border-border">
                                <div className="border-b border-border px-3 py-2 text-xs font-bold uppercase tracking-wide text-slate-500">
                                    Raw projected grants
                                </div>
                                <div className="divide-y divide-border">
                                    {Object.entries(licenseEntitlements.raw).map(([key, value]) => (
                                        <div key={key} className="grid gap-2 px-3 py-2 text-xs sm:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
                                            <code className="break-all font-semibold text-slateDark">{key}</code>
                                            <span className="break-all text-slate-600">
                                                {typeof value === 'object'
                                                    ? JSON.stringify(value)
                                                    : String(value)}
                                            </span>
                                        </div>
                                    ))}
                                </div>
                            </div>
                        ) : (
                            <div className="mt-4 rounded-md border border-amber-200 bg-amber-50 px-3 py-3 text-xs leading-5 text-amber-900">
                                KernelBridge has not returned any raw plan grants for this subscription. Configure a product-platform API credential with the <code>licensing:account-link</code> scope, then refresh again.
                            </div>
                        )}
                    </div>
                )}

                {Object.keys(errors).length > 0 && (
                    <AlertBanner tone="danger" title="Unable to generate activation code" message={String(errors.activation_code ?? 'Please try again or contact a platform administrator.')} />
                )}

                {copyError && <AlertBanner tone="danger" title="Copy failed" message={copyError} />}

                {canManageActivationCodes && <form onSubmit={submit} className="rounded-md border border-border bg-white p-5 shadow-sm">
                    <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                        <div className="flex items-center gap-3">
                            <div className="flex h-10 w-10 items-center justify-center rounded-md bg-green-50 text-primary">
                                <KeyRound className="h-5 w-5" />
                            </div>
                            <div>
                                <h2 className="font-semibold text-slateDark">Generate Offline Server Activation Code</h2>
                                <p className="text-sm text-slate-500">
                                    {canGenerateCode
                                        ? 'An offline server activation code will be created using the expiry and installation limit in your active plan.'
                                        : `You already generated a code for this yearly period. Next generation: ${formatDate(generationLockedUntil)}.`}
                                </p>
                            </div>
                        </div>
                        <Button disabled={processing || !canGenerateCode}>
                            {processing ? <Loader2 className="h-4 w-4 animate-spin" /> : <Plus className="h-4 w-4" />}
                            Generate Offline Server Activation Code
                        </Button>
                    </div>
                </form>}

                {canManageActivationCodes && <DataTable<ActivationCodeRow>
                    rows={codes}
                    emptyTitle="No activation codes generated"
                    columns={[
                        {
                            key: 'code',
                            header: 'Activation Code',
                            render: (code) => (
                                <div className="flex min-w-72 items-center gap-2">
                                    <span className="break-all font-mono text-sm font-semibold text-slateDark">{code.code}</span>
                                    {code.code !== 'Unavailable' && (
                                        <Button type="button" size="sm" variant="outline" onClick={() => void copyCode(code)}>
                                            <Copy className="h-4 w-4" />
                                            {copiedCodeId === code.id ? 'Copied' : 'Copy'}
                                        </Button>
                                    )}
                                </div>
                            ),
                        },
                        { key: 'status', header: 'Status', render: (code) => <StatusBadge label={code.status} tone={code.status === 'active' ? 'success' : 'neutral'} /> },
                        {
                            key: 'usage',
                            header: 'Devices',
                            render: (code) => (
                                <div className="min-w-28">
                                    <div className="font-semibold text-slateDark">{code.activation_count}/{code.max_activations} used</div>
                                    <div className="text-xs text-slate-500">{code.remaining_activations} remaining</div>
                                </div>
                            ),
                        },
                        { key: 'created_by', header: 'Generated By', render: (code) => code.created_by ?? '-' },
                        { key: 'organization_name', header: 'Organization', render: (code) => code.organization_name ?? '-' },
                        { key: 'center_name', header: 'Center', render: (code) => code.center_name ?? '-' },
                        { key: 'last_device_id', header: 'Bound Device', render: (code) => code.last_device_id ? <span className="break-all font-mono text-xs">{code.last_device_id}</span> : '-' },
                        { key: 'license_expires_at', header: 'License Expiry', render: (code) => formatDate(code.license_expires_at) },
                        { key: 'expires_at', header: 'Code Expiry', render: (code) => formatDate(code.expires_at) },
                        { key: 'last_admin_email', header: 'Last Admin', render: (code) => code.last_admin_email ?? '-' },
                        { key: 'last_activated_at', header: 'Last Activated', render: (code) => formatDate(code.last_activated_at) },
                        { key: 'created_at', header: 'Generated At', render: (code) => formatDate(code.created_at) },
                    ]}
                />}
            </section>
        </PortalAppShell>
    );
}

function formatDate(value: string | null) {
    return value ? new Date(value).toLocaleString() : '-';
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
        const copied = document.execCommand('copy');

        if (!copied) {
            throw new Error('Copy command was blocked.');
        }
    } finally {
        document.body.removeChild(textarea);
    }
}

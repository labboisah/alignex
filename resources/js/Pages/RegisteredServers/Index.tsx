import { Head } from '@inertiajs/react';
import { DataTable, PageHeader, PortalAppShell, StatusBadge } from '@/Components/Platform';

type RegisteredServer = {
    id: number;
    device_id: string;
    center_name: string | null;
    admin_email: string | null;
    status: string;
    activated_at: string | null;
    expires_at: string | null;
    offline_activation_code: string;
    activation_code_status: string | null;
    activation_code_expires_at: string | null;
    activation_code_device_limit: number | null;
    active_devices: number;
};

type Props = {
    ownerName: string;
    servers: RegisteredServer[];
};

export default function RegisteredServersIndex({ ownerName, servers }: Props) {
    return (
        <PortalAppShell title="Registered Servers">
            <Head title="Registered Servers" />
            <section className="mx-auto max-w-7xl space-y-6">
                <PageHeader
                    eyebrow="Offline Delivery"
                    title="Registered Servers"
                    description={`Offline servers registered to ${ownerName}.`}
                />

                <DataTable<RegisteredServer>
                    rows={servers}
                    emptyTitle="No registered servers"
                    columns={[
                        {
                            key: 'device_id',
                            header: 'Server Device',
                            render: (server) => <span className="break-all font-mono text-xs text-slateDark">{server.device_id}</span>,
                        },
                        { key: 'center_name', header: 'Center', render: (server) => server.center_name ?? '—' },
                        { key: 'admin_email', header: 'Registered By', render: (server) => server.admin_email ?? '—' },
                        {
                            key: 'status',
                            header: 'Server Status',
                            render: (server) => <StatusBadge label={server.status} tone={server.status === 'activated' ? 'success' : 'neutral'} />,
                        },
                        {
                            key: 'offline_activation_code',
                            header: 'Offline Activation Code',
                            render: (server) => <span className="break-all font-mono text-xs text-slateDark">{server.offline_activation_code}</span>,
                        },
                        {
                            key: 'activation_code_status',
                            header: 'Code Status',
                            render: (server) => server.activation_code_status
                                ? <StatusBadge label={server.activation_code_status} tone={server.activation_code_status === 'active' ? 'success' : 'neutral'} />
                                : '—',
                        },
                        {
                            key: 'device_usage',
                            header: 'Device Usage',
                            render: (server) => `${server.active_devices}/${server.activation_code_device_limit ?? '—'}`,
                        },
                        { key: 'activated_at', header: 'Activated', render: (server) => formatDate(server.activated_at) },
                        { key: 'expires_at', header: 'Server Expiry', render: (server) => formatDate(server.expires_at) },
                        { key: 'activation_code_expires_at', header: 'Code Expiry', render: (server) => formatDate(server.activation_code_expires_at) },
                    ]}
                />
            </section>
        </PortalAppShell>
    );
}

function formatDate(value: string | null) {
    return value ? new Date(value).toLocaleString() : '—';
}

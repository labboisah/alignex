import { Head, router, useForm } from '@inertiajs/react';
import { Pencil, Trash2, X } from 'lucide-react';
import { ActionDropdown, DataTable, FormSection, PageHeader, PortalAppShell, StatusBadge } from '@/Components/Platform';
import { Button } from '@/Components/ui/button';
import { FormEvent, ReactNode, useState } from 'react';

const inputClass = 'mt-1 block w-full rounded-md border border-border bg-white px-3 py-2 text-sm text-slate-700 shadow-sm focus:border-primary focus:ring-primary';

type Benchmark = {
    id: number;
    name: string;
    cpu_model: string | null;
    cpu_cores: number | null;
    ram_gb: number | null;
    storage_gb: number | null;
    os: string | null;
    network: string | null;
    recommended_exam_minutes: number | null;
    approved_candidate_capacity: number | null;
    notes: string | null;
    is_active: boolean;
};

export default function ServerBenchmarksIndex({ benchmarks }: { benchmarks: Benchmark[] }) {
    const [showCreateForm, setShowCreateForm] = useState(false);
    const [editing, setEditing] = useState<Benchmark | null>(null);
    const { data, setData, post, patch, processing, errors, reset, clearErrors } = useForm({
        name: '',
        cpu_model: '',
        cpu_cores: '',
        ram_gb: '',
        storage_gb: '',
        os: '',
        network: '',
        recommended_exam_minutes: 120,
        approved_candidate_capacity: '',
        notes: '',
        is_active: true,
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (editing) {
            patch(`/server-benchmarks/${editing.id}`, {
                preserveScroll: true,
                onSuccess: () => cancelEdit(),
            });
            return;
        }

        post('/server-benchmarks', {
            preserveScroll: true,
            onSuccess: () => {
                setShowCreateForm(false);
                cancelEdit();
            },
        });
    };

    const editBenchmark = (benchmark: Benchmark) => {
        setEditing(benchmark);
        clearErrors();
        setData({
            name: benchmark.name ?? '',
            cpu_model: benchmark.cpu_model ?? '',
            cpu_cores: benchmark.cpu_cores ?? '',
            ram_gb: benchmark.ram_gb ?? '',
            storage_gb: benchmark.storage_gb ?? '',
            os: benchmark.os ?? '',
            network: benchmark.network ?? '',
            recommended_exam_minutes: benchmark.recommended_exam_minutes ?? 120,
            approved_candidate_capacity: benchmark.approved_candidate_capacity ?? '',
            notes: benchmark.notes ?? '',
            is_active: benchmark.is_active,
        });
    };

    const cancelEdit = () => {
        setEditing(null);
        setShowCreateForm(false);
        clearErrors();
        reset();
    };

    const openCreateForm = () => {
        setEditing(null);
        setShowCreateForm(true);
        clearErrors();
        reset();
    };

    const deleteBenchmark = (benchmark: Benchmark) => {
        if (window.confirm(`Delete the ${benchmark.name} benchmark profile?`)) {
            router.delete(`/server-benchmarks/${benchmark.id}`, { preserveScroll: true });
        }
    };

    return (
        <PortalAppShell title="Server Benchmarks">
            <Head title="Server Benchmarks" />
            <section className="mx-auto max-w-7xl space-y-6">
                <PageHeader
                    eyebrow="Super Admin"
                    title="Approved Server Benchmarks"
                    description="Reference hardware profiles and the candidate capacity each server is recommended to carry for offline exam delivery."
                />

                <div className="rounded-lg border border-border bg-white p-5 shadow-sm">
                    <p className="text-sm text-slate-600">
                        The platform compares the offline server hardware against the approved benchmark catalog before issuing an exam package. If a server is underpowered, the operator is prompted to move to a higher-capacity server or split the exam into smaller batches.
                    </p>
                </div>

                <div className="flex items-center justify-end">
                    <Button type="button" onClick={openCreateForm}>
                        Create Server Benchmark
                    </Button>
                </div>

                {showCreateForm && (
                    <form id="benchmark-form" onSubmit={submit} className="space-y-6">
                        <FormSection
                        title={editing ? 'Edit Server Benchmark' : 'Create Server Benchmark'}
                        description="Define the reference server profile and the candidate load it is approved to carry."
                        footer={
                            <div className="flex gap-2">
                                {editing && (
                                    <Button type="button" variant="secondary" onClick={cancelEdit}>
                                        <X className="h-4 w-4" />
                                        Cancel
                                    </Button>
                                )}
                                <Button disabled={processing}>{editing ? 'Update Benchmark' : 'Save Benchmark'}</Button>
                            </div>
                        }
                    >
                        <Grid>
                            <Field label="Profile name" error={errors.name}>
                                <input required className={inputClass} value={data.name} onChange={(event) => setData('name', event.target.value)} />
                            </Field>
                            <Field label="Approved capacity" error={errors.approved_candidate_capacity}>
                                <input required type="number" min="1" className={inputClass} value={data.approved_candidate_capacity} onChange={(event) => setData('approved_candidate_capacity', event.target.value)} />
                            </Field>
                            <Field label="CPU model" error={errors.cpu_model}>
                                <input className={inputClass} value={data.cpu_model} onChange={(event) => setData('cpu_model', event.target.value)} />
                            </Field>
                            <Field label="CPU cores" error={errors.cpu_cores}>
                                <input type="number" min="1" className={inputClass} value={data.cpu_cores} onChange={(event) => setData('cpu_cores', event.target.value)} />
                            </Field>
                            <Field label="RAM (GB)" error={errors.ram_gb}>
                                <input type="number" min="1" className={inputClass} value={data.ram_gb} onChange={(event) => setData('ram_gb', event.target.value)} />
                            </Field>
                            <Field label="Storage (GB)" error={errors.storage_gb}>
                                <input type="number" min="1" className={inputClass} value={data.storage_gb} onChange={(event) => setData('storage_gb', event.target.value)} />
                            </Field>
                            <Field label="Operating system" error={errors.os}>
                                <input className={inputClass} value={data.os} onChange={(event) => setData('os', event.target.value)} />
                            </Field>
                            <Field label="Network" error={errors.network}>
                                <input className={inputClass} value={data.network} onChange={(event) => setData('network', event.target.value)} />
                            </Field>
                            <Field label="Recommended duration (mins)" error={errors.recommended_exam_minutes}>
                                <input type="number" min="30" className={inputClass} value={data.recommended_exam_minutes} onChange={(event) => setData('recommended_exam_minutes', parseInt(event.target.value || '0', 10))} />
                            </Field>
                            <Field label="Status" error={errors.is_active}>
                                <select className={inputClass} value={String(data.is_active)} onChange={(event) => setData('is_active', event.target.value === 'true')}>
                                    <option value="true">Active</option>
                                    <option value="false">Inactive</option>
                                </select>
                            </Field>
                            <div className="md:col-span-2">
                                <Field label="Notes" error={errors.notes}>
                                    <textarea className={`${inputClass} min-h-24`} value={data.notes} onChange={(event) => setData('notes', event.target.value)} />
                                </Field>
                            </div>
                        </Grid>
                        </FormSection>
                    </form>
                )}

                <DataTable<Benchmark>
                    rows={benchmarks}
                    emptyTitle="No benchmark profiles configured"
                    columns={[
                        { key: 'name', header: 'Profile', render: (benchmark) => (
                            <div>
                                <div className="font-semibold text-slateDark">{benchmark.name}</div>
                                <div className="text-xs text-slate-500">{benchmark.notes ?? 'No notes'}</div>
                            </div>
                        ) },
                        { key: 'specs', header: 'Hardware', render: (benchmark) => (
                            <div className="space-y-1 text-xs text-slate-600">
                                <div>{benchmark.cpu_model ?? '—'}</div>
                                <div>{benchmark.cpu_cores ?? 0} cores · {benchmark.ram_gb ?? 0} GB RAM · {benchmark.storage_gb ?? 0} GB storage</div>
                                <div>{benchmark.os ?? '—'}</div>
                            </div>
                        ) },
                        { key: 'network', header: 'Network', render: (benchmark) => benchmark.network ?? '—' },
                        { key: 'approved_candidate_capacity', header: 'Recommended Capacity', render: (benchmark) => (
                            <div className="font-medium text-slateDark">{benchmark.approved_candidate_capacity ?? 0} candidates</div>
                        ) },
                        { key: 'recommended_exam_minutes', header: 'Recommended Duration', render: (benchmark) => (
                            <div>{benchmark.recommended_exam_minutes ?? 0} mins</div>
                        ) },
                        { key: 'is_active', header: 'Status', render: (benchmark) => (
                            <StatusBadge label={benchmark.is_active ? 'Active' : 'Inactive'} tone={benchmark.is_active ? 'success' : 'neutral'} />
                        ) },
                        {
                            key: 'actions',
                            header: 'Actions',
                            render: (benchmark) => (
                                <ActionDropdown
                                    items={[
                                        { label: 'Edit', icon: Pencil, onSelect: () => editBenchmark(benchmark) },
                                        { label: 'Delete', icon: Trash2, destructive: true, onSelect: () => deleteBenchmark(benchmark) },
                                    ]}
                                />
                            ),
                        },
                    ]}
                />
            </section>
        </PortalAppShell>
    );
}

function Grid({ children }: { children: ReactNode }) {
    return <div className="grid gap-4 md:grid-cols-2">{children}</div>;
}

function Field({ label, error, children }: { label: string; error?: string; children: ReactNode }) {
    return (
        <label className="block text-sm font-semibold text-slateDark">
            {label}
            {children}
            {error && <span className="mt-1 block text-sm text-danger">{error}</span>}
        </label>
    );
}

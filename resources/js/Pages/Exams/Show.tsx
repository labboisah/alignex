import { ReadinessChecklist, type ExamReadiness } from './ReadinessChecklist';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Award, BarChart3, BriefcaseBusiness, FileText, Monitor, Pencil, RefreshCw, Shuffle, Trash2, UserCheck, UserPlus, XCircle } from 'lucide-react';
import { useMemo } from 'react';
import { PageHeader, PortalAppShell, ProtectedAction, StatusBadge } from '@/Components/Platform';
import { Button } from '@/Components/ui/button';
import { Exam } from './types';

type Supervisor = { id: number | string; user_id: number | string; name?: string | null; email?: string | null; role: string; assigned_at?: string | null };
type SupervisorOption = { id: number | string; name: string; email: string; role: string };

export default function ShowExam({ exam, sessions = [], can, supervisors = [], supervisorOptions = [] }: { exam: { data: Exam }; sessions?: Array<{ id: string; name: string; status: string; candidate_ids: string[]; candidates: Array<{ id: string; name: string; candidate_number?: string | null }> }>; can: { update: boolean; cancel: boolean; delete?: boolean; manageSupervisors?: boolean }; supervisors?: Supervisor[]; supervisorOptions?: SupervisorOption[] }) {
    const auth = usePage().props.auth as { user?: { role?: string } };
    const isAssessmentRole = auth.user?.role === 'teacher' || auth.user?.role === 'facilitator';
    const noun = isAssessmentRole ? 'Assessment' : 'Exam';
    const record = exam.data;
    const readiness = usePage().props.readiness as ExamReadiness | undefined;
    const adaptiveNotice = usePage().props.adaptive_notice as string | null;
    const { data, setData, post, processing, reset } = useForm({ user_id: '', role: 'supervisor' });
    const sessionForm = useForm({ name: '', candidate_ids: [] as string[] });
    const assignableCandidates = useMemo(() => ((record as any).candidates ?? []) as Array<{ id: string; full_name?: string | null; name?: string | null; candidate_number?: string | null; email?: string | null; phone?: string | null }>, [record]);
    const isSecondary = record.owner_context === 'secondary_school' || record.secondary_school_id;
    const isProfessional = record.owner_context === 'professional_school' || record.professional_school_id;
    const paperLabel = isProfessional ? 'Module' : 'Subject';
    const paperLabelPlural = isProfessional ? 'Module Configuration' : 'Subject Configuration';
    return (
        <PortalAppShell title={record.title}>
            <Head title={record.title} />
            <section className="mx-auto max-w-6xl">
                <PageHeader
                    eyebrow={`${noun} Details`}
                    title={record.title}
                    description={`${record.exam_code} | ${record.exam_type_label ?? record.exam_type} | ${record.delivery_mode}`}
                    actions={
                        <>
                            <ProtectedAction allowed={can.update}><Button asChild type="button" variant="secondary"><Link href={`/exams/${record.id}/edit`}><Pencil className="h-4 w-4" />Edit</Link></Button></ProtectedAction>
                            <Button asChild type="button" variant="secondary"><Link href={`/candidates/assignments?exam_id=${record.id}`}><UserPlus className="h-4 w-4" />{isSecondary ? 'Assign Students' : 'Assign Candidates'}</Link></Button>
                            <ProtectedAction allowed={can.update}><Button type="button" variant="secondary" onClick={() => window.confirm(`Refresh ${isSecondary ? 'students' : 'candidates'} from the selected ${refreshSourceLabel(record)}?`) && router.post(`/exams/${record.id}/participants/refresh`, {}, { preserveScroll: true })}><RefreshCw className="h-4 w-4" />Refresh {isSecondary ? 'Students' : 'Candidates'}</Button></ProtectedAction>
                            {record.mode !== 'adaptive' && record.exam_mode !== 'adaptive' && <Button asChild type="button" variant="secondary"><Link href={`/exams/${record.id}/papers`}><Shuffle className="h-4 w-4" />Generate Papers</Link></Button>}
                            <Button asChild type="button" variant="secondary"><Link href={`/exams/${record.id}/monitor`}><Monitor className="h-4 w-4" />Monitor</Link></Button>
                            <Button asChild type="button" variant="secondary"><Link href={`/exams/${record.id}/monitor/incident-report`}><FileText className="h-4 w-4" />Incident Report</Link></Button>
                            <Button asChild type="button" variant="secondary"><Link href={`/results/exams/${record.id}`}><BarChart3 className="h-4 w-4" />Results</Link></Button>
                            {!isAssessmentRole && (record.exam_type === 'professional' || record.exam_type === 'secondary') && <Button asChild type="button" variant="secondary"><Link href={`/exams/${record.id}/certification`}><Award className="h-4 w-4" />Certification</Link></Button>}
                            {!isAssessmentRole && record.exam_type === 'recruitment' && <Button asChild type="button" variant="secondary"><Link href={`/exams/${record.id}/recruitment`}><BriefcaseBusiness className="h-4 w-4" />Recruitment</Link></Button>}
                            <ProtectedAction allowed={can.cancel}><Button type="button" variant="danger" onClick={() => window.confirm(`Cancel this ${noun.toLowerCase()}?`) && router.patch(`/exams/${record.id}/cancel`, {}, { preserveScroll: true })}><XCircle className="h-4 w-4" />Cancel {noun}</Button></ProtectedAction>
                            <ProtectedAction allowed={can.delete ?? false}><Button type="button" variant="danger" onClick={() => window.confirm(`Delete this ${noun.toLowerCase()}?`) && router.delete(`/exams/${record.id}`, { preserveScroll: true })}><Trash2 className="h-4 w-4" />Delete</Button></ProtectedAction>
                        </>
                    }
                />
                {(record.exam_mode ?? record.mode) === 'adaptive' && can.update && <div className="mb-4"><Button asChild variant="secondary"><Link href={'/exams/' + record.id + '/adaptive'}>Question readiness</Link></Button>{['offline','hybrid'].includes(String(record.delivery_mode)) && <Button asChild variant="secondary"><Link href={'/exams/' + record.id + '/adaptive/pilot'}>Center delivery</Link></Button>}</div>}
                {adaptiveNotice && <div role="status" className="mb-5 rounded-md border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">{adaptiveNotice}</div>}
                {readiness && <ReadinessChecklist readiness={readiness} editable={can.update} examId={String(record.id)} />}
                <div className="grid gap-4 md:grid-cols-4">
                    <Metric label="Status" value={record.status_label} badge={record.status} />
                    <Metric label="Owner Context" value={record.owner_context_label ?? 'Exam'} />
                    <Metric label="Category" value={record.exam_category ?? 'N/A'} />
                    <Metric label="Mode" value={record.exam_mode ?? record.mode} />
                    <Metric label="Total Marks" value={String(record.total_marks)} />
                    <Metric label="Pass Mark" value={String(record.pass_mark)} />
                    <Metric label="Duration" value={`${record.duration_minutes} minutes`} />
                    <Metric label="Subjects" value={String(record.subjects_count ?? record.subjects?.length ?? 0)} />
                    <Metric label="Participants" value={String(record.participants_count ?? 0)} />
                    <Metric label="Question Bank" value={record.question_bank_name ?? 'N/A'} />
                    <Metric label="Papers" value={record.paper_generation_status ?? '0 generated'} />
                    <Metric label="Submissions" value={record.submission_status ?? '0 submitted'} />
                </div>
                <div className="mt-6 rounded-md border border-border bg-white p-5 shadow-sm">
                    <h2 className="font-semibold text-slateDark">{paperLabelPlural}</h2>
                    <div className="mt-4 overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <thead className="text-xs uppercase text-slate-500"><tr><th className="py-2">{paperLabel}</th><th>Questions</th><th>Marks Each</th><th>Total</th><th>Duration</th></tr></thead>
                            <tbody className="divide-y divide-border">
                                {record.subjects?.map((subject) => <tr key={subject.subject_id}><td className="py-3 font-semibold">{subject.subject_name}</td><td>{subject.number_of_questions}</td><td>{subject.marks_per_question}</td><td>{subject.total_marks}</td><td>{subject.duration_minutes ?? 'Exam default'}</td></tr>)}
                            </tbody>
                        </table>
                    </div>
                </div>
                <div className="mt-6 rounded-md border border-border bg-white p-5 shadow-sm">
                    <h2 className="font-semibold text-slateDark">Results Summary</h2>
                    <div className="mt-4 grid gap-3 md:grid-cols-3">
                        <Metric label="Submitted" value={String(record.results_summary?.submitted ?? 0)} />
                        <Metric label="Passed" value={String(record.results_summary?.passed ?? 0)} />
                        <Metric label="Failed" value={String(record.results_summary?.failed ?? 0)} />
                    </div>
                </div>
                <div className="mt-6 rounded-md border border-border bg-white p-5 shadow-sm">
                    <div className="flex items-center gap-2">
                        <UserCheck className="h-5 w-5 text-primary" />
                        <h2 className="font-semibold text-slateDark">Shared Supervision</h2>
                    </div>
                    <div className="mt-4 grid gap-4 lg:grid-cols-[1fr_1.3fr]">
                        <div>
                            <p className="text-sm text-slate-600">Give another lecturer, facilitator, teacher, or supervisor access to monitor this {noun.toLowerCase()} and generate incident reports.</p>
                            {can.manageSupervisors && (
                                <form
                                    className="mt-4 grid gap-3"
                                    onSubmit={(event) => {
                                        event.preventDefault();
                                        if (!data.user_id) return;
                                        post(`/exams/${record.id}/supervisors`, { preserveScroll: true, onSuccess: () => reset('user_id') });
                                    }}
                                >
                                    <select className="rounded-md border-border text-sm shadow-sm focus:border-primary focus:ring-primary" value={data.user_id} onChange={(event) => setData('user_id', event.target.value)}>
                                        <option value="">Select supervisor</option>
                                        {supervisorOptions.map((option) => (
                                            <option key={option.id} value={option.id}>{option.name} ({option.email})</option>
                                        ))}
                                    </select>
                                    <select className="rounded-md border-border text-sm shadow-sm focus:border-primary focus:ring-primary" value={data.role} onChange={(event) => setData('role', event.target.value)}>
                                        <option value="supervisor">Supervisor</option>
                                        <option value="co_manager">Co-manager</option>
                                    </select>
                                    <Button type="submit" disabled={processing || !data.user_id}>Add Supervisor</Button>
                                </form>
                            )}
                        </div>
                        <div className="overflow-x-auto">
                            <table className="w-full text-left text-sm">
                                <thead className="text-xs uppercase text-slate-500"><tr><th className="py-2">Name</th><th>Email</th><th>Role</th><th>Action</th></tr></thead>
                                <tbody className="divide-y divide-border">
                                    {supervisors.length === 0 && <tr><td colSpan={4} className="py-6 text-center text-slate-500">No shared supervisors yet.</td></tr>}
                                    {supervisors.map((supervisor) => (
                                        <tr key={supervisor.id}>
                                            <td className="py-3 font-semibold">{supervisor.name}</td>
                                            <td>{supervisor.email}</td>
                                            <td>{supervisor.role.replaceAll('_', ' ')}</td>
                                            <td>
                                                <ProtectedAction allowed={can.manageSupervisors ?? false}>
                                                    <Button type="button" size="sm" variant="danger" onClick={() => window.confirm('Remove this supervisor?') && router.delete(`/exams/${record.id}/supervisors/${supervisor.id}`, { preserveScroll: true })}>Remove</Button>
                                                </ProtectedAction>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
                <div className="mt-6 rounded-md border border-border bg-white p-5 shadow-sm">
                    <div className="flex flex-col gap-4 xl:flex-row xl:items-start xl:justify-between">
                        <div>
                            <h2 className="font-semibold text-slateDark">Exam Batches</h2>
                            <p className="mt-1 text-sm text-slate-600">Create separate batches and assign candidates with checkboxes. Each candidate may belong to only one batch for this exam.</p>
                        </div>
                    </div>

                    <form
                        className="mt-5 space-y-4"
                        onSubmit={(event) => {
                            event.preventDefault();
                            if (!sessionForm.data.name.trim()) return;
                            post(`/exams/${record.id}/sessions`, {
                                preserveScroll: true,
                                onSuccess: () => {
                                    sessionForm.reset('name');
                                    sessionForm.setData('candidate_ids', []);
                                },
                            });
                        }}
                    >
                        <div className="grid gap-4 md:grid-cols-[1fr_2fr]">
                            <div>
                                <label className="mb-2 block text-sm font-medium text-slate-700">Batch name</label>
                                <input
                                    value={sessionForm.data.name}
                                    onChange={(event) => sessionForm.setData('name', event.target.value)}
                                    className="w-full rounded-md border border-border bg-slate-50 px-3 py-2 text-sm shadow-sm focus:border-primary focus:ring-primary"
                                    placeholder="Hall A / Session 1"
                                />
                            </div>
                            <div>
                                <label className="mb-2 block text-sm font-medium text-slate-700">Selected candidates</label>
                                <div className="rounded-md border border-border bg-slate-50 px-3 py-2 text-sm text-slate-600">
                                    {sessionForm.data.candidate_ids.length === 0 ? 'No candidates selected yet.' : `${sessionForm.data.candidate_ids.length} selected`}
                                </div>
                            </div>
                        </div>

                        <div className="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                            {assignableCandidates.length === 0 && <div className="rounded-md border border-dashed border-border p-4 text-sm text-slate-500 md:col-span-2 xl:col-span-3">No candidates are assigned to this exam yet.</div>}
                            {assignableCandidates.map((candidate) => {
                                const candidateId = String(candidate.id);
                                const checked = sessionForm.data.candidate_ids.includes(candidateId);
                                return (
                                    <label key={candidateId} className="flex cursor-pointer items-start gap-3 rounded-md border border-border bg-white p-3 shadow-sm hover:border-primary/50">
                                        <input
                                            type="checkbox"
                                            checked={checked}
                                            onChange={(event) => {
                                                const next = event.target.checked
                                                    ? [...sessionForm.data.candidate_ids, candidateId]
                                                    : sessionForm.data.candidate_ids.filter((id) => id !== candidateId);
                                                sessionForm.setData('candidate_ids', next);
                                            }}
                                            className="mt-1 h-4 w-4 rounded border-border text-primary focus:ring-primary"
                                        />
                                        <span>
                                            <span className="block font-medium text-slateDark">{candidate.full_name ?? candidate.name ?? candidate.candidate_number ?? 'Candidate'}</span>
                                            <span className="block text-xs text-slate-500">{candidate.candidate_number ?? candidate.email ?? candidate.phone ?? 'Candidate'}</span>
                                        </span>
                                    </label>
                                );
                            })}
                        </div>

                        <div className="flex justify-end">
                            <Button type="submit" disabled={processing || !sessionForm.data.name.trim()}>{processing ? 'Creating...' : 'Create Batch'}</Button>
                        </div>
                    </form>

                    <div className="mt-6 space-y-4">
                        {sessions.length === 0 && <div className="rounded-md border border-dashed border-border p-4 text-sm text-slate-500">No exam batches have been created yet.</div>}
                        {sessions.map((session) => (
                            <div key={session.id} className="rounded-md border border-border bg-slate-50 p-4">
                                <div className="flex flex-col gap-2 md:flex-row md:items-center md:justify-between">
                                    <div>
                                        <div className="font-semibold text-slateDark">{session.name}</div>
                                        <div className="text-xs text-slate-500">{session.candidates.length} candidate(s)</div>
                                    </div>
                                    <div className="flex gap-2">
                                        <Button type="button" variant="secondary" size="sm" onClick={() => window.confirm(`Delete batch “${session.name}”?`) && router.delete(`/exams/${record.id}/sessions/${session.id}`, { preserveScroll: true })}>Delete</Button>
                                    </div>
                                </div>
                                <div className="mt-3 flex flex-wrap gap-2">
                                    {session.candidates.length === 0 && <span className="text-sm text-slate-500">No candidates selected.</span>}
                                    {session.candidates.map((candidate) => (
                                        <span key={candidate.id} className="rounded-full border border-primary/30 bg-primary/5 px-2 py-1 text-xs font-medium text-slate-700">{candidate.name}</span>
                                    ))}
                                </div>
                            </div>
                        ))}
                    </div>
                </div>
                <div className="mt-6 rounded-md border border-border bg-white p-5 shadow-sm">
                    <h2 className="font-semibold text-slateDark">Settings</h2>
                    <div className="mt-4 grid gap-3 md:grid-cols-3">
                        {Object.entries(record.settings ?? {}).map(([key, value]) => <div key={key} className="rounded-md border border-border p-3"><div className="text-xs font-semibold uppercase text-slate-500">{key.replaceAll('_', ' ')}</div><div className="mt-1 font-semibold text-slateDark">{String(value)}</div></div>)}
                    </div>
                </div>
            </section>
        </PortalAppShell>
    );
}

function refreshSourceLabel(record: Exam): string {
    if (record.owner_context === 'secondary_school' || record.secondary_school_id) return 'student group';
    if (record.owner_context === 'professional_school' || record.professional_school_id) return 'batch';
    if ((record.candidate_group_ids?.length ?? 0) > 0 || record.candidate_group_id) return 'candidate group';
    return 'saved participant list';
}

function Metric({ label, value, badge }: { label: string; value: string; badge?: string }) {
    return <div className="rounded-md border border-border bg-white p-4 shadow-sm"><div className="text-sm font-semibold text-slate-500">{label}</div><div className="mt-2">{badge ? <StatusBadge label={value} tone={badge === 'active' ? 'success' : badge === 'cancelled' ? 'danger' : 'neutral'} /> : <span className="text-lg font-bold text-slateDark">{value}</span>}</div></div>;
}

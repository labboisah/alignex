import { Link, usePage } from '@inertiajs/react';
import { Menu, Search, X } from 'lucide-react';
import { ReactNode, useEffect, useMemo, useState } from 'react';

type DocumentationLink = {
    label: string;
    href: string;
};

type DocumentationGroup = {
    title: string;
    links: DocumentationLink[];
};

const documentationGroups: DocumentationGroup[] = [
    {
        title: 'Getting started',
        links: [
            { label: 'Platform overview', href: '/documentation' },
            { label: 'Complete exam workflow', href: '/documentation#workflow' },
            { label: 'Training videos', href: '/documentation#videos' },
            { label: 'Results and reports', href: '/documentation#results' },
        ],
    },
    {
        title: 'Role guides',
        links: [
            { label: 'Super Admin', href: '/documentation#role-super-admin' },
            { label: 'Secondary School Admin', href: '/documentation#role-secondary-school-admin' },
            { label: 'Teacher', href: '/documentation#role-teacher' },
            { label: 'Professional School Admin', href: '/documentation#role-professional-school-admin' },
            { label: 'Facilitator', href: '/documentation#role-facilitator' },
            { label: 'CBT Center Admin', href: '/documentation#role-cbt-center-admin' },
            { label: 'Exam Manager / Examiner', href: '/documentation#role-exam-manager-examiner' },
            { label: 'Supervisor / Proctor', href: '/documentation#role-supervisor-proctor' },
            { label: 'Result Reviewer', href: '/documentation#role-result-reviewer' },
            { label: 'Candidate', href: '/documentation#role-candidate' },
        ],
    },
    {
        title: 'Center operations',
        links: [
            { label: 'Autoboot readiness', href: '/autoboot-readiness' },
            { label: 'Readiness setup', href: '/autoboot-readiness#setup' },
            { label: 'Configuration', href: '/autoboot-readiness#configuration' },
            { label: 'Performance report', href: '/autoboot-readiness#report' },
            { label: 'Troubleshooting', href: '/autoboot-readiness#troubleshooting' },
        ],
    },
    {
        title: 'Developer guides',
        links: [
            { label: 'Client website integration', href: '/documentation/client-integration' },
            { label: 'Laravel package setup', href: '/documentation/client-integration#laravel-sdk' },
            { label: 'Direct API integration', href: '/documentation/client-integration#direct-api' },
            { label: 'API endpoints', href: '/documentation/client-integration#api' },
        ],
    },
];

function normalizePath(url: string) {
    return url.split('#')[0].split('?')[0] || '/';
}

export function DocumentationLayout({ title, children }: { title: string; children: ReactNode }) {
    const { url } = usePage();
    const [query, setQuery] = useState('');
    const [mobileSidebarOpen, setMobileSidebarOpen] = useState(false);
    const [currentHash, setCurrentHash] = useState(url.split('#')[1] ?? '');
    const currentPath = normalizePath(url);
    useEffect(() => {
        setCurrentHash(url.split('#')[1] ?? '');

        const syncHash = () => setCurrentHash(window.location.hash.slice(1));
        window.addEventListener('hashchange', syncHash);

        return () => window.removeEventListener('hashchange', syncHash);
    }, [url]);

    const filteredGroups = useMemo(() => {
        const search = query.trim().toLowerCase();
        if (!search) return documentationGroups;

        return documentationGroups
            .map((group) => ({
                ...group,
                links: group.links.filter((link) => link.label.toLowerCase().includes(search)),
            }))
            .filter((group) => group.links.length > 0);
    }, [query]);

    return (
        <div className="min-h-screen bg-surface text-slateDark">
            <header className="sticky top-0 z-40 border-b border-border bg-white/95 backdrop-blur">
                <div className="mx-auto flex h-16 max-w-screen-2xl items-center justify-between gap-4 px-4 sm:px-6">
                    <div className="flex min-w-0 items-center gap-3">
                        <button
                            type="button"
                            className="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-md border border-border text-slate-600 hover:bg-slate-50 lg:hidden"
                            aria-label={mobileSidebarOpen ? 'Close documentation menu' : 'Open documentation menu'}
                            aria-expanded={mobileSidebarOpen}
                            onClick={() => setMobileSidebarOpen((open) => !open)}
                        >
                            {mobileSidebarOpen ? <X className="h-5 w-5" /> : <Menu className="h-5 w-5" />}
                        </button>
                        <Link href="/" className="flex shrink-0 items-center">
                            <img src="/images/brand-logo.png" alt="AlignEx" className="h-10 w-auto max-w-[150px] object-contain" />
                        </Link>
                        <span className="hidden h-7 border-l border-border sm:block" />
                        <Link href="/documentation" className="truncate text-sm font-semibold text-primaryDark hover:text-primary">
                            Documentation
                        </Link>
                    </div>
                    <div className="flex items-center gap-2 text-sm font-semibold">
                        <Link href="/" className="hidden rounded-md px-3 py-2 text-slate-600 hover:bg-green-50 hover:text-primary sm:inline-flex">AlignEx home</Link>
                        <Link href="/login" className="hidden rounded-md px-3 py-2 text-slate-600 hover:bg-green-50 hover:text-primary md:inline-flex">Login</Link>
                        <Link href="/register-admin" className="rounded-md bg-primary px-3 py-2 text-white hover:bg-primaryDark">Get started</Link>
                    </div>
                </div>
            </header>

            <div className="mx-auto max-w-screen-2xl lg:grid lg:grid-cols-[16rem_minmax(0,1fr)]">
                <aside className={`${mobileSidebarOpen ? 'block' : 'hidden'} border-b border-border bg-white px-4 py-5 lg:sticky lg:top-16 lg:block lg:h-[calc(100vh-4rem)] lg:overflow-y-auto lg:border-b-0 lg:border-r lg:px-5`}>
                    <label className="relative block">
                        <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                        <input
                            type="search"
                            value={query}
                            onChange={(event) => setQuery(event.target.value)}
                            placeholder="Filter documentation"
                            aria-label="Filter documentation links"
                            className="h-10 w-full rounded-md border border-border bg-slate-50 pl-9 pr-3 text-sm outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/15"
                        />
                    </label>
                    <nav aria-label="Documentation sections" className="mt-6 space-y-6">
                        {filteredGroups.map((group) => (
                            <section key={group.title}>
                                <h2 className="mb-2 px-2 text-xs font-bold uppercase tracking-wider text-slate-400">{group.title}</h2>
                                <div className="space-y-1">
                                    {group.links.map((link) => {
                                        const [linkPath, linkHash] = link.href.split('#');
                                        const isActive = currentPath === linkPath && (linkHash ? currentHash === linkHash : !currentHash);
                                        const className = `block rounded-md px-2.5 py-2 text-sm transition ${isActive ? 'bg-green-50 font-semibold text-primary' : 'text-slate-600 hover:bg-slate-50 hover:text-primaryDark'}`;
                                        const onClick = () => setMobileSidebarOpen(false);

                                        return linkPath === currentPath && linkHash ? (
                                            <a key={link.href} href={`#${linkHash}`} className={className} onClick={onClick}>{link.label}</a>
                                        ) : (
                                            <Link key={link.href} href={link.href} className={className} onClick={onClick}>{link.label}</Link>
                                        );
                                    })}
                                </div>
                            </section>
                        ))}
                        {filteredGroups.length === 0 && <p className="px-2 text-sm text-slate-500">No documentation sections match that search.</p>}
                    </nav>
                    <div className="mt-8 rounded-md border border-green-200 bg-green-50 p-3 text-xs leading-5 text-slate-600">
                        <p className="font-semibold text-primaryDark">Need help getting started?</p>
                        <p className="mt-1">Browse guides by role or explore the integration steps for your website.</p>
                    </div>
                </aside>

                <main className="min-w-0 px-4 py-6 sm:px-6 lg:px-10 lg:py-8">
                    <div className="mb-6 border-b border-border pb-4">
                        <p className="text-xs font-bold uppercase tracking-wider text-primary">AlignEx docs</p>
                        <p className="mt-1 text-sm font-semibold text-primaryDark">{title}</p>
                    </div>
                    {children}
                    <footer className="mt-12 border-t border-border py-6 text-sm text-slate-500">
                        AlignEx documentation for secure examination operations.
                    </footer>
                </main>
            </div>
        </div>
    );
}

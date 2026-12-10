import { Link, usePage } from '@inertiajs/react';

const tabs = [
    { label: 'Sessions', href: '/admin/academic-sessions' },
    { label: 'Classes', href: '/admin/classes' },
    { label: 'Sections', href: '/admin/sections' },
    { label: 'Subjects', href: '/admin/subjects' },
    { label: 'Admission settings', href: '/admin/admission-settings' },
];

export function AcademicTabs() {
    const { url } = usePage();
    const pathname = new URL(
        url,
        typeof window === 'undefined'
            ? 'http://localhost'
            : window.location.origin,
    ).pathname;

    return (
        <nav
            aria-label="Academic management"
            className="mb-5 flex w-fit max-w-full flex-wrap gap-1 rounded-xl border border-border bg-card p-1 shadow-xs"
        >
            {tabs.map((tab) => {
                const active = pathname === tab.href;
                return (
                    <Link
                        key={tab.href}
                        href={tab.href}
                        aria-current={active ? 'page' : undefined}
                        className={`rounded-lg px-4 py-2 text-sm font-semibold transition-colors ${active ? 'bg-brand text-white shadow-sm' : 'text-foreground-tertiary hover:bg-subtle hover:text-foreground'}`}
                    >
                        {tab.label}
                    </Link>
                );
            })}
        </nav>
    );
}

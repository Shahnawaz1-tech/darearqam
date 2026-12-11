import { Link, usePage } from '@inertiajs/react';
import { ChevronRight, Home } from 'lucide-react';

const labels: Record<string, string> = {
    admin: 'Administration',
    dashboard: 'Overview',
    admission: 'Admissions',
    students: 'Students',
    staff: 'Teachers',
    users: 'Users',
    'user-approvals': 'User approvals',
    attendance: 'Attendance',
    fees: 'Fees',
    notices: 'Notices',
    reports: 'Reports',
    classes: 'Classes',
    sections: 'Sections',
    subjects: 'Subjects',
    'academic-sessions': 'Academic sessions',
    'admission-settings': 'Admission settings',
    documents: 'Documents',
    settings: 'Settings',
    'attendance-alerts': 'Attendance alerts',
    'id-cards': 'QR ID cards',
    scan: 'QR scanner',
    hifz: 'Hifz',
};

export function AdminBreadcrumb() {
    const { url } = usePage();
    const segments = url.split('?')[0].split('/').filter(Boolean);
    if (segments[0] !== 'admin') return null;

    const crumbs = segments.map((segment, index) => ({
        label:
            labels[segment] ?? decodeURIComponent(segment).replaceAll('-', ' '),
        href: `/${segments.slice(0, index + 1).join('/')}`,
        current: index === segments.length - 1,
    }));

    return (
        <nav
            aria-label="Breadcrumb"
            className="border-b border-border/70 bg-card px-4 py-2.5 sm:px-6"
        >
            <ol className="flex min-w-0 items-center gap-1.5 overflow-hidden text-xs">
                <li className="shrink-0">
                    <Link
                        href="/admin/dashboard"
                        aria-label="Admin overview"
                        className="rounded text-muted-foreground hover:text-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600"
                    >
                        <Home className="size-3.5" aria-hidden="true" />
                    </Link>
                </li>
                {crumbs.map((crumb) => (
                    <li
                        key={crumb.href}
                        className="flex min-w-0 items-center gap-1.5"
                    >
                        <ChevronRight
                            className="size-3 shrink-0 text-muted-foreground/60"
                            aria-hidden="true"
                        />
                        {crumb.current ? (
                            <span
                                aria-current="page"
                                className="truncate font-semibold text-foreground capitalize"
                            >
                                {crumb.label}
                            </span>
                        ) : (
                            <Link
                                href={crumb.href}
                                className="truncate text-muted-foreground capitalize hover:text-foreground"
                            >
                                {crumb.label}
                            </Link>
                        )}
                    </li>
                ))}
            </ol>
        </nav>
    );
}

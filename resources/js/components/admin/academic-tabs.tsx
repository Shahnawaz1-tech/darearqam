import { Link, usePage } from '@inertiajs/react';
import { useI18n, type TranslationKey } from '@/lib/i18n';

/** The permission is the one the page itself asks for. */
const tabs: { label: TranslationKey; href: string; requires: string }[] = [
    {
        label: 'nav.group.overview',
        href: '/admin/academics',
        requires: 'classes.view',
    },
    {
        label: 'academicTabs.sessions',
        href: '/admin/academic-sessions',
        requires: 'sessions.view',
    },
    {
        label: 'academics.departments',
        href: '/admin/departments',
        requires: 'classes.view',
    },
    {
        label: 'nav.classes',
        href: '/admin/classes',
        requires: 'classes.view',
    },
    {
        label: 'nav.sections',
        href: '/admin/sections',
        requires: 'classes.view',
    },
    {
        label: 'nav.subjects',
        href: '/admin/subjects',
        requires: 'classes.view',
    },
    {
        label: 'academics.teachers',
        href: '/admin/teacher-assignments',
        requires: 'classes.view',
    },
    {
        label: 'academics.enrollment',
        href: '/admin/enrollments',
        requires: 'classes.view',
    },
    {
        label: 'academics.promotion',
        href: '/admin/promotions',
        requires: 'classes.view',
    },
    {
        label: 'nav.reports',
        href: '/admin/academics/reports',
        requires: 'classes.view',
    },
    {
        label: 'academicTabs.admissionSettings',
        href: '/admin/admission-settings',
        requires: 'admission.manage',
    },
];

export function AcademicTabs() {
    const { t } = useI18n();
    const { url, props } = usePage();
    const can = (props.auth as { can?: Record<string, boolean> }).can ?? {};
    const pathname = new URL(
        url,
        typeof window === 'undefined'
            ? 'http://localhost'
            : window.location.origin,
    ).pathname;
    // A detail page belongs to the tab whose address it starts with; the longest one wins.
    const open = tabs
        .filter(
            ({ href }) => pathname === href || pathname.startsWith(`${href}/`),
        )
        .sort((a, b) => b.href.length - a.href.length)[0]?.href;

    return (
        <nav
            aria-label={t('common.academicManagement')}
            className="mb-5 flex w-fit max-w-full gap-1 overflow-x-auto rounded-xl border border-border bg-card p-1 shadow-xs md:flex-wrap"
        >
            {tabs
                .filter((tab) => can[tab.requires])
                .map((tab) => {
                    const active = tab.href === open;
                    return (
                        <Link
                            key={tab.href}
                            href={tab.href}
                            aria-current={active ? 'page' : undefined}
                            className={`rounded-lg px-4 py-2 text-sm font-semibold whitespace-nowrap transition-colors ${active ? 'bg-brand text-white shadow-sm' : 'text-foreground-tertiary hover:bg-subtle hover:text-foreground'}`}
                        >
                            {t(tab.label)}
                        </Link>
                    );
                })}
        </nav>
    );
}

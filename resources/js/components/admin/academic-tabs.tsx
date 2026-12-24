import { Link, usePage } from '@inertiajs/react';
import { useI18n, type TranslationKey } from '@/lib/i18n';

const tabs: { label: TranslationKey; href: string }[] = [
    { label: 'academicTabs.sessions', href: '/admin/academic-sessions' },
    { label: 'offline.classes', href: '/admin/classes' },
    { label: 'nav.sections', href: '/admin/sections' },
    { label: 'nav.subjects', href: '/admin/subjects' },
    { label: 'academicTabs.admissionSettings', href: '/admin/admission-settings' },
];

export function AcademicTabs() {
    const { t } = useI18n();
    const { url } = usePage();
    const pathname = new URL(
        url,
        typeof window === 'undefined'
            ? 'http://localhost'
            : window.location.origin,
    ).pathname;

    return (
        <nav
            aria-label={t('common.academicManagement')}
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
                        {t(tab.label)}
                    </Link>
                );
            })}
        </nav>
    );
}

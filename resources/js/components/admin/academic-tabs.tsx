import { Link, usePage } from '@inertiajs/react';
import { useEffect, useRef } from 'react';
import { useI18n, type TranslationKey } from '@/lib/i18n';

/** The permission is the one the page itself asks for. */
type Tab = { label: TranslationKey; href: string; requires: string };

/** Few groups, each in the order in which the work is done. */
const groups: { label: TranslationKey; tabs: Tab[] }[] = [
    {
        label: 'nav.group.overview',
        tabs: [
            {
                label: 'nav.group.overview',
                href: '/admin/academics',
                requires: 'classes.view',
            },
        ],
    },
    {
        label: 'academicTabs.setup',
        tabs: [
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
        ],
    },
    {
        label: 'academicTabs.teaching',
        tabs: [
            {
                label: 'nav.timetable',
                href: '/admin/timetable',
                requires: 'classes.view',
            },
            {
                label: 'nav.syllabusCoverage',
                href: '/admin/syllabus',
                requires: 'syllabus.admin',
            },
        ],
    },
    {
        label: 'nav.students',
        tabs: [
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
                label: 'academicTabs.admissionSettings',
                href: '/admin/admission-settings',
                requires: 'admission.manage',
            },
        ],
    },
    {
        label: 'nav.reports',
        tabs: [
            {
                label: 'nav.reports',
                href: '/admin/academics/reports',
                requires: 'classes.view',
            },
        ],
    },
];

/** Two short rows instead of one long one: the kind of work, then its pages. */
export function AcademicTabs() {
    const { t } = useI18n();
    const { url, props } = usePage();
    const can = (props.auth as { can?: Record<string, boolean> }).can ?? {};
    const pathname = url.split(/[?#]/)[0];
    const shown = groups
        .map((group) => ({
            ...group,
            tabs: group.tabs.filter((tab) => can[tab.requires]),
        }))
        .filter((group) => group.tabs.length > 0);
    // A detail page belongs to the tab whose address it starts with; the longest one wins.
    const open = shown
        .flatMap((group) => group.tabs)
        .filter(
            ({ href }) => pathname === href || pathname.startsWith(`${href}/`),
        )
        .sort((a, b) => b.href.length - a.href.length)[0]?.href;
    const here = shown.find((group) =>
        group.tabs.some((tab) => tab.href === open),
    );

    return (
        <nav
            aria-label={t('common.academicManagement')}
            className="rounded-2xl border border-border bg-card shadow-xs print:hidden"
        >
            <Row key={`groups-${here?.label}`}>
                {shown.map((group) => (
                    <Link
                        key={group.label}
                        href={group.tabs[0].href}
                        aria-current={
                            group === here
                                ? group.tabs.length === 1
                                    ? 'page'
                                    : 'true'
                                : undefined
                        }
                        className={`rounded-xl px-4 py-2 text-sm font-semibold whitespace-nowrap transition-colors outline-none focus-visible:ring-2 focus-visible:ring-ring ${group === here ? 'bg-brand text-white shadow-sm' : 'text-foreground-tertiary hover:bg-subtle hover:text-foreground'}`}
                    >
                        {t(group.label)}
                    </Link>
                ))}
            </Row>
            {here && here.tabs.length > 1 && (
                <Row key={`tabs-${open}`} className="border-t border-border">
                    {here.tabs.map((tab) => (
                        <Link
                            key={tab.href}
                            href={tab.href}
                            aria-current={
                                tab.href === open ? 'page' : undefined
                            }
                            className={`rounded-lg px-3 py-1.5 text-sm whitespace-nowrap transition-colors outline-none focus-visible:ring-2 focus-visible:ring-ring ${tab.href === open ? 'bg-brand/10 font-semibold text-brand-ink' : 'font-medium text-muted-foreground hover:bg-subtle hover:text-foreground'}`}
                        >
                            {t(tab.label)}
                        </Link>
                    ))}
                </Row>
            )}
        </nav>
    );
}

/** One line that scrolls on a narrow screen, with the open page in view. */
function Row({
    className = '',
    children,
}: {
    className?: string;
    children: React.ReactNode;
}) {
    const row = useRef<HTMLDivElement>(null);
    useEffect(() => {
        const open = row.current?.querySelector<HTMLElement>('[aria-current]');
        const box = row.current?.getBoundingClientRect();
        const at = open?.getBoundingClientRect();
        // Only the row moves, never the page.
        if (box && at && (at.left < box.left || at.right > box.right))
            row.current?.scrollBy({
                left: at.left + at.width / 2 - (box.left + box.width / 2),
            });
    }, []);

    return (
        <div
            ref={row}
            className={`flex [scrollbar-width:none] gap-1 overflow-x-auto p-1.5 ${className}`}
        >
            {children}
        </div>
    );
}

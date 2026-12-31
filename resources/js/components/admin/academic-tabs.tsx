import { Link, usePage } from '@inertiajs/react';
import { useEffect, useRef } from 'react';
import { useI18n, type TranslationKey } from '@/lib/i18n';

/** The permission is the one the page itself asks for. */
type Tab = { label: TranslationKey; href: string; requires: string };

/** Under Settings, in the order in which a madrasa is set up. */
const SETUP: Tab[] = [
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
        label: 'nav.teacherAssignments',
        href: '/admin/teacher-assignments',
        requires: 'classes.view',
    },
    {
        label: 'nav.classTimetable',
        href: '/admin/timetable',
        requires: 'classes.view',
    },
    {
        label: 'nav.examTimetable',
        href: '/admin/exam-timetable',
        requires: 'exams.manage',
    },
];

/** The daily work with what was set up. */
const WORK: Tab[] = [
    {
        label: 'nav.group.overview',
        href: '/admin/academics',
        requires: 'classes.view',
    },
    {
        label: 'nav.syllabusCoverage',
        href: '/admin/syllabus',
        requires: 'syllabus.admin',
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
];

/** A detail page belongs to the tab whose address it starts with; the longest one wins. */
const openTab = (tabs: Tab[], url: string) => {
    const path = url.split(/[?#]/)[0];

    return tabs
        .filter(({ href }) => path === href || path.startsWith(`${href}/`))
        .sort((a, b) => b.href.length - a.href.length)[0];
};

/** Whether a page is one of the academic pages under Settings. */
export const isAcademicSetup = (url: string) =>
    openTab(SETUP, url) !== undefined;

/** The neighbours of an academic page: the steps of the setup, or the daily work. */
export function AcademicTabs() {
    const { t } = useI18n();
    const { url, props } = usePage();
    const can = (props.auth as { can?: Record<string, boolean> }).can ?? {};
    const setup = isAcademicSetup(url);
    const setupPage = /^\/admin\/(academic-sessions|departments|classes|sections|subjects)(?:\/|$)/.exec(url.split(/[?#]/)[0]);
    const tabs = (setup ? SETUP : WORK).filter(
        (tab) => can[tab.requires] && (!setupPage || tab.href === `/admin/${setupPage[1]}`),
    );
    const open = openTab(tabs, url)?.href;
    const row = useRef<HTMLDivElement>(null);

    useEffect(() => {
        const link = row.current?.querySelector<HTMLElement>('[aria-current]');
        const box = row.current?.getBoundingClientRect();
        const at = link?.getBoundingClientRect();
        // Only the row moves, never the page.
        if (box && at && (at.left < box.left || at.right > box.right))
            row.current?.scrollBy({
                left: at.left + at.width / 2 - (box.left + box.width / 2),
            });
    }, [open]);

    return (
        <nav
            aria-label={t(
                setup ? 'academicTabs.setup' : 'common.academicManagement',
            )}
            className="rounded-2xl border border-border bg-card shadow-xs print:hidden"
        >
            <div
                ref={row}
                className="flex [scrollbar-width:none] gap-1 overflow-x-auto p-1.5"
            >
                {tabs.map((tab) => (
                    <Link
                        key={tab.href}
                        href={tab.href}
                        aria-current={tab.href === open ? 'page' : undefined}
                        className={`rounded-xl px-3.5 py-2 text-sm font-semibold whitespace-nowrap transition-colors outline-none focus-visible:ring-2 focus-visible:ring-ring ${tab.href === open ? 'bg-brand text-white shadow-sm' : 'text-foreground-tertiary hover:bg-subtle hover:text-foreground'}`}
                    >
                        {t(tab.label)}
                    </Link>
                ))}
            </div>
        </nav>
    );
}

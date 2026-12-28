import { Link, usePage } from '@inertiajs/react';
import { ChevronDown } from 'lucide-react';
import type { ReactNode } from 'react';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import { isolate } from '@/components/admissions/isolate';
import { Filters, type FilterField } from '@/components/academics/filters';
import { formatClock } from '@/components/classwork/shared';
import { Pill } from '@/components/finance/shared';
import { COLORS } from '@/components/attendance/types';
import type {
    Choices,
    FilterValues,
    Place,
    Session,
    Status,
} from '@/components/attendance/types';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useI18n, type TranslationKey } from '@/lib/i18n';

type Area = 'admin' | 'teacher';

/** The pages of the module. Leave and scanning have their own addresses. */
const PAGES: {
    label: TranslationKey;
    href: (area: Area) => string;
    needs?: 'attendance.view' | 'branding.update' | 'attendance.scan';
    /** Not for every day: it waits behind “More”. */
    extra?: boolean;
}[] = [
    {
        label: 'attendance.tab.register',
        href: (area) => `/${area}/attendance`,
    },
    {
        label: 'attendance.tab.dashboard',
        href: (area) => `/${area}/attendance/dashboard`,
    },
    {
        label: 'attendance.tab.classReport',
        href: (area) => `/${area}/attendance/class-report`,
    },
    {
        label: 'attendance.tab.parentReports',
        href: (area) => `/${area}/attendance/parent-reports`,
    },
    {
        label: 'attendance.tab.reports',
        href: (area) => `/${area}/attendance/reports`,
    },
    {
        label: 'attendance.tab.leave',
        href: (area) => `/${area}/leave-requests`,
    },
    {
        label: 'attendance.tab.scanner',
        href: () => '/attendance/scan',
        needs: 'attendance.scan',
    },
    {
        label: 'attendance.tab.settings',
        href: () => '/admin/attendance/settings',
        needs: 'attendance.view',
        extra: true,
    },
    {
        label: 'attendance.tab.alerts',
        href: () => '/admin/settings/attendance-alerts',
        needs: 'branding.update',
        extra: true,
    },
    {
        label: 'attendance.tab.corrections',
        href: (area) => `/${area}/attendance/corrections`,
        extra: true,
    },
    {
        label: 'attendance.tab.history',
        href: (area) => `/${area}/attendance/history`,
        extra: true,
    },
    {
        label: 'attendance.tab.offline',
        href: (area) => `/${area}/attendance/offline`,
        extra: true,
    },
];

export function AttendancePage({
    title,
    hint,
    actions,
    children,
}: {
    title: string;
    hint?: string;
    actions?: ReactNode;
    children: ReactNode;
}) {
    const { t } = useI18n();
    const { url, props } = usePage();
    const can = props.auth.can as Partial<Record<string, boolean>>;
    const area: Area = can['attendance.view'] ? 'admin' : 'teacher';
    const path = url.split('?')[0];
    const pages = PAGES.filter((page) => !page.needs || can[page.needs]);
    const extra = pages.filter((page) => page.extra);
    // The open page is named on the button, so nobody has to look where they are.
    const open = extra.find((page) => path === page.href(area));
    const look = (active: boolean) =>
        `rounded-lg px-3.5 py-2 text-sm font-semibold whitespace-nowrap transition-colors ${active ? 'bg-brand text-white shadow-sm' : 'text-foreground-tertiary hover:bg-subtle hover:text-foreground'}`;

    return (
        <AdminPageContent className="space-y-4">
            <nav
                aria-label={t('nav.attendance')}
                className="flex w-fit max-w-full gap-1 overflow-x-auto rounded-xl border border-border bg-card p-1 shadow-xs"
            >
                {pages
                    .filter((page) => !page.extra)
                    .map((page) => {
                        const active = path === page.href(area);

                        return (
                            <Link
                                key={page.label}
                                href={page.href(area)}
                                aria-current={active ? 'page' : undefined}
                                className={look(active)}
                            >
                                {t(page.label)}
                            </Link>
                        );
                    })}
                <DropdownMenu>
                    <DropdownMenuTrigger asChild>
                        <Button
                            type="button"
                            variant="ghost"
                            className={`h-auto gap-1 ${look(open !== undefined)}`}
                        >
                            {t(open?.label ?? 'attendance.tab.more')}
                            <ChevronDown
                                className="size-4"
                                aria-hidden="true"
                            />
                        </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end" className="min-w-48">
                        {extra.map((page) => (
                            <DropdownMenuItem key={page.label} asChild>
                                <Link
                                    href={page.href(area)}
                                    aria-current={
                                        page === open ? 'page' : undefined
                                    }
                                    className="cursor-pointer py-2 aria-[current=page]:font-semibold aria-[current=page]:text-brand-ink"
                                >
                                    {t(page.label)}
                                </Link>
                            </DropdownMenuItem>
                        ))}
                    </DropdownMenuContent>
                </DropdownMenu>
            </nav>
            <AdminPageHeader
                eyebrow={t('nav.attendance')}
                title={title}
                description={hint}
                actions={actions}
            />
            {children}
        </AdminPageContent>
    );
}

/** The words of the module that are put together from data. */
export function useAttendanceWords() {
    const { t, n, locale } = useI18n();

    return {
        status: (status: string | null): string =>
            status === null
                ? t('attendance.notMarked')
                : status === 'half_day'
                  ? t('attendance.status.halfDay')
                  : t(`attendance.status.${status}` as TranslationKey),
        /** Kept together, or the sign moves to the other side after an Urdu word. */
        percent: (value: number | null) =>
            value === null ? '—' : isolate(`${n(value)}%`),
        source: (source: string | null) =>
            source === null
                ? '—'
                : t(`attendance.source.${source}` as TranslationKey),
        times: (start: string | null, end: string | null) =>
            [
                start &&
                    t('attendance.cameAt', {
                        time: formatClock(start, locale),
                    }),
                end &&
                    t('attendance.leftAt', { time: formatClock(end, locale) }),
            ]
                .filter(Boolean)
                .join(' · '),
    };
}

export function StatusPill({ status }: { status: string | null }) {
    const words = useAttendanceWords();

    return (
        <span
            className={`inline-block rounded-md px-2 py-0.5 text-xs font-semibold whitespace-nowrap ${COLORS[status as Status] ?? 'border border-dashed border-border-strong text-muted-foreground'}`}
        >
            {words.status(status)}
        </span>
    );
}

export function PlaceState({ state }: { state: Place['state'] }) {
    const { t } = useI18n();
    const tone = {
        none: 'bad',
        partial: 'wait',
        marked: 'info',
        submitted: 'good',
    } as const;

    return <Pill tone={tone[state]}>{t(`attendance.state.${state}`)}</Pill>;
}

export const placeName = (place: {
    class: string | null;
    section: string | null;
}) => [place.class, place.section].filter(Boolean).join(' · ');

export function sessionOptions(sessions: Session[]) {
    return sessions.map((session) => ({
        value: session.key,
        label: session.name,
    }));
}

const ALL = [
    'year',
    'department',
    'branch',
    'class',
    'section',
    'session',
    'teacher',
    'staff',
] as const;
export type FilterName = (typeof ALL)[number];

/** The filters of the lists. Each offers only what fits the ones before it. */
export function AttendanceFilters({
    url,
    values,
    choices,
    sessions,
    only = [...ALL],
    day = false,
    keep,
    more = [],
    search = true,
}: {
    url: string;
    values: FilterValues & Record<string, string>;
    choices: Choices;
    sessions: Session[];
    only?: FilterName[];
    /** Only one day matters, not a period. */
    day?: boolean;
    keep?: Record<string, string>;
    more?: FilterField[];
    search?: boolean;
}) {
    const { t } = useI18n();
    const lists: Record<FilterName, Omit<FilterField, 'name'>> = {
        year: {
            label: t('academics.session'),
            options: named(choices.sessions),
            clears: ['class', 'section'],
        },
        department: {
            label: t('academics.department'),
            options: named(choices.departments),
            clears: ['class', 'section'],
        },
        branch: {
            label: t('academics.branch'),
            options: named(choices.branches),
            clears: ['class', 'section'],
        },
        class: {
            label: t('classwork.class'),
            options: named(classesFor(choices, values)),
            clears: ['section'],
        },
        section: {
            label: t('classwork.section'),
            options: named(
                choices.classes.find((item) => String(item.id) === values.class)
                    ?.sections ?? [],
            ),
        },
        session: {
            label: t('attendance.session'),
            options: [
                { value: 'all', label: t('attendance.allSessions') },
                ...sessionOptions(sessions),
            ],
            required: true,
        },
        teacher: {
            label: t('academics.teacher'),
            options: named(choices.teachers),
        },
        staff: {
            label: t('attendance.staffMember'),
            options: named(choices.staff),
        },
    };
    const fields: FilterField[] = ALL.filter(
        (name) =>
            only.includes(name) &&
            // One of a kind leaves nothing to choose.
            !(
                ['branch', 'department', 'year', 'teacher'].includes(name) &&
                lists[name].options.length < 2
            ),
    ).map((name) => ({ name, ...lists[name] }));
    if (!day)
        fields.push({
            name: 'from',
            label: t('academics.from'),
            options: [],
            date: true,
        });
    fields.push({
        name: 'to',
        label: t(day ? 'attendance.date' : 'academics.to'),
        options: [],
        date: true,
    });

    return (
        <Filters
            url={url}
            values={values}
            fields={[...fields, ...more]}
            search={search ? t('attendance.searchPeople') : undefined}
            keep={keep}
            pairs
        />
    );
}

export function classesFor(
    choices: Choices,
    values: { year: string; department: string; branch?: string },
) {
    return choices.classes.filter(
        (item) =>
            (values.department === '' ||
                item.department_id === Number(values.department)) &&
            (!values.branch ||
                item.branch_id === null ||
                item.branch_id === Number(values.branch)) &&
            (values.year === '' ||
                item.session_ids.length === 0 ||
                item.session_ids.includes(Number(values.year))),
    );
}

export function named(items: { id: number; name: string }[]) {
    return items.map((item) => ({ value: item.id, label: item.name }));
}

export function Face({
    name,
    photo,
    size = 'size-10',
}: {
    name: string;
    photo: string | null;
    size?: string;
}) {
    return photo ? (
        <img
            src={photo}
            alt=""
            loading="lazy"
            className={`${size} shrink-0 rounded-full object-cover`}
        />
    ) : (
        <span
            aria-hidden="true"
            className={`${size} flex shrink-0 items-center justify-center rounded-full bg-brand/10 text-sm font-bold text-brand-ink`}
        >
            {name.trim().slice(0, 1).toLocaleUpperCase()}
        </span>
    );
}

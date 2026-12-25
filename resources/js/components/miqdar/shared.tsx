import { Link, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { linkClass } from '@/components/academics/shared';
import { isolate } from '@/components/admissions/isolate';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import { formatDateTime } from '@/components/classwork/shared';
import { formatDate } from '@/components/exams/shared';
import { Pill } from '@/components/finance/shared';
import type {
    Change,
    Entry,
    Plan,
    Status,
    TopicRef,
} from '@/components/miqdar/types';
import { useWords } from '@/components/miqdar/words';
import { useI18n, type TranslationKey } from '@/lib/i18n';

type Area = 'admin' | 'teacher' | 'operator';

/** The pages of the module. Teachers begin with writing down a lesson. */
const PAGES: { path: string; label: TranslationKey; areas: Area[] }[] = [
    {
        path: 'dashboard',
        label: 'miqdar.tab.dashboard',
        areas: ['admin', 'operator'],
    },
    { path: 'teach', label: 'miqdar.tab.teach', areas: ['teacher', 'admin'] },
    {
        path: 'planner',
        label: 'miqdar.tab.planner',
        areas: ['admin', 'teacher', 'operator'],
    },
    {
        path: 'classes',
        label: 'miqdar.tab.classes',
        areas: ['admin', 'teacher', 'operator'],
    },
    {
        path: 'subjects',
        label: 'miqdar.tab.subjects',
        areas: ['admin', 'teacher', 'operator'],
    },
    {
        path: 'history',
        label: 'miqdar.tab.history',
        areas: ['admin', 'teacher', 'operator'],
    },
    { path: 'dashboard', label: 'miqdar.tab.dashboard', areas: ['teacher'] },
    {
        path: 'analytics',
        label: 'miqdar.tab.analytics',
        areas: ['admin', 'teacher', 'operator'],
    },
    {
        path: 'reports',
        label: 'miqdar.tab.reports',
        areas: ['admin', 'teacher', 'operator'],
    },
    { path: 'syllabi', label: 'miqdar.tab.library', areas: ['admin'] },
    { path: 'settings', label: 'miqdar.tab.settings', areas: ['admin'] },
];

export function MiqdarPage({
    base,
    title,
    hint,
    actions,
    children,
}: {
    /** /admin/miqdar, /teacher/miqdar or /operator/miqdar */
    base: string;
    title: string;
    hint?: string;
    actions?: ReactNode;
    children: ReactNode;
}) {
    const { t } = useI18n();
    const path = usePage().url.split('?')[0];
    const area = base.split('/')[1] as Area;

    return (
        <AdminPageContent className="max-w-7xl">
            <nav
                aria-label={t('miqdar.title')}
                className="mb-5 flex w-fit max-w-full gap-1 overflow-x-auto rounded-xl border border-border bg-card p-1 shadow-xs md:flex-wrap"
            >
                {PAGES.filter((page) => page.areas.includes(area)).map(
                    (page) => {
                        const href = `${base}/${page.path}`;
                        const active =
                            path === href || path.startsWith(`${href}/`);

                        return (
                            <Link
                                key={page.path}
                                href={href}
                                aria-current={active ? 'page' : undefined}
                                className={`rounded-lg px-4 py-2 text-sm font-semibold whitespace-nowrap transition-colors ${active ? 'bg-brand text-white shadow-sm' : 'text-foreground-tertiary hover:bg-subtle hover:text-foreground'}`}
                            >
                                {t(page.label)}
                            </Link>
                        );
                    },
                )}
            </nav>
            <AdminPageHeader
                eyebrow={t('miqdar.title')}
                title={title}
                description={hint}
                actions={actions}
            />
            {children}
        </AdminPageContent>
    );
}

export function StatusPill({ status }: { status: Status }) {
    const { t } = useI18n();
    const tone = {
        behind: 'bad',
        on_track: 'good',
        ahead: 'info',
        completed: 'good',
        not_started: 'quiet',
        no_dates: 'quiet',
        not_ready: 'wait',
    } as const;

    return <Pill tone={tone[status]}>{t(`miqdar.status.${status}`)}</Pill>;
}

/**
 * How much is done, with a mark where the plan expects it. The numbers stand
 * beside the bar, so nothing depends on seeing its length or colour.
 */
export function Meter({
    percent,
    planned = null,
    wide = false,
}: {
    percent: number | null;
    planned?: number | null;
    wide?: boolean;
}) {
    const { t } = useI18n();
    const words = useWords();
    if (percent === null) return <span>—</span>;
    const text =
        planned === null
            ? null
            : t('miqdar.plannedShort', { percent: words.percent(planned) });

    return (
        <span className={`block ${wide ? '' : 'min-w-28'}`}>
            <span className="flex flex-wrap items-baseline justify-between gap-x-2">
                <bdi className="font-semibold tabular-nums">
                    {words.percent(percent)}
                </bdi>
                {text && (
                    <span className="text-xs text-muted-foreground tabular-nums">
                        {text}
                    </span>
                )}
            </span>
            <span
                aria-hidden="true"
                title={text ?? undefined}
                className={`relative mt-1 block rounded-full bg-subtle ${wide ? 'h-2.5' : 'h-1.5'}`}
            >
                <span
                    className="block h-full rounded-full bg-chart-1"
                    style={{ width: `${percent}%` }}
                />
                {planned !== null && (
                    <span
                        className="absolute -inset-y-1 w-0.5 rounded-full bg-foreground ring-1 ring-card"
                        style={{
                            insetInlineStart: `min(${planned}%, calc(100% - 2px))`,
                        }}
                    />
                )}
            </span>
        </span>
    );
}

/** "12.5 points behind the plan" in short. */
export function Difference({ value }: { value: number | null }) {
    const { n } = useI18n();
    if (value === null) return <>—</>;

    return (
        <bdi
            dir="ltr"
            className={`tabular-nums ${value < 0 ? 'text-danger-ink' : ''}`}
        >
            {value > 0 ? '+' : value < 0 ? '−' : ''}
            {n(Math.abs(value))}
        </bdi>
    );
}

export function TopicName({ topic }: { topic: TopicRef | null }) {
    const words = useWords();
    if (topic === null) return <>—</>;

    return (
        <span className="break-words">
            <bdi>{topic.title}</bdi>
            {topic.percent > 0 && topic.percent < 100 && (
                <span className="text-xs text-muted-foreground tabular-nums">
                    {' '}
                    ({words.percent(topic.percent)})
                </span>
            )}
            {topic.path.length > 0 && (
                <span className="block text-xs text-muted-foreground">
                    <bdi>{topic.path.join(' › ')}</bdi>
                </span>
            )}
        </span>
    );
}

/** Lessons that were recorded, newest first. */
export function EntryLines({
    entries,
    empty,
}: {
    entries: Entry[];
    empty: string;
}) {
    const { locale } = useI18n();
    const words = useWords();
    if (entries.length === 0)
        return <p className="text-sm text-muted-foreground">{empty}</p>;

    return (
        <ul className="divide-y divide-border text-sm">
            {entries.map((entry) => (
                <li key={entry.id} className="py-2.5 first:pt-0 last:pb-0">
                    <p className="break-words">
                        <bdi className="font-medium">{entry.topic}</bdi>
                        {' — '}
                        <bdi>{words.taught(entry)}</bdi>
                        {!entry.counts && (
                            <>
                                {' '}
                                <Pill tone="quiet">
                                    {words.kind(entry.kind)}
                                </Pill>
                            </>
                        )}
                    </p>
                    <p className="text-xs text-muted-foreground">
                        {[
                            isolate(`${entry.class} · ${entry.subject}`),
                            entry.teacher && isolate(entry.teacher),
                            formatDate(entry.taught_on, locale),
                        ]
                            .filter(Boolean)
                            .join(' · ')}
                    </p>
                </li>
            ))}
        </ul>
    );
}

/** Planned lessons, the nearest day first. */
export function PlanLines({
    plans,
    empty,
    action,
}: {
    plans: Plan[];
    empty: string;
    action?: (plan: Plan) => ReactNode;
}) {
    const { t, locale } = useI18n();
    if (plans.length === 0)
        return <p className="text-sm text-muted-foreground">{empty}</p>;

    return (
        <ul className="divide-y divide-border text-sm">
            {plans.map((plan) => (
                <li
                    key={plan.id}
                    className="flex items-center gap-2 py-2.5 first:pt-0 last:pb-0"
                >
                    <div className="min-w-0 flex-1">
                        <p className="break-words">
                            <bdi className="font-medium">{plan.topic}</bdi>
                        </p>
                        <p className="text-xs text-muted-foreground">
                            {[
                                formatDate(plan.planned_on, locale),
                                isolate(`${plan.class} · ${plan.subject}`),
                                plan.teacher && isolate(plan.teacher),
                                plan.first_planned_on &&
                                    t('miqdar.movedFrom', {
                                        date: formatDate(
                                            plan.first_planned_on,
                                            locale,
                                        ),
                                    }),
                            ]
                                .filter(Boolean)
                                .join(' · ')}
                        </p>
                    </div>
                    {action && <div className="shrink-0">{action(plan)}</div>}
                </li>
            ))}
        </ul>
    );
}

/** Fields whose values are only for the server, such as links between records. */
const FIELDS = [
    'title',
    'description',
    'objectives',
    'measure',
    'unit_label',
    'quantity',
    'first_unit',
    'planned_from',
    'planned_to',
    'periods',
    'starts_on',
    'target_on',
    'revision_counts',
    'program',
    'taught_on',
    'planned_on',
    'kind',
    'from_quantity',
    'to_quantity',
    'minutes',
    'reference',
    'quality',
    'remarks',
    'version',
    'count',
    'syllabus',
] as const;

/** What was changed, by whom and why, with the values before and after. */
export function ChangeLines({
    changes,
    empty,
}: {
    changes: Change[];
    empty: string;
}) {
    const { t, locale } = useI18n();
    const words = useWords();
    if (changes.length === 0)
        return <p className="text-sm text-muted-foreground">{empty}</p>;

    const show = (
        field: string,
        value: string | number | boolean | null | undefined,
    ): string => {
        if (value === null || value === undefined || value === '') return '—';
        if (typeof value === 'boolean')
            return t(value ? 'miqdar.yes' : 'miqdar.no');
        const text = String(value);
        if (/_(on|from|to)$/.test(field) && /^\d{4}-\d{2}-\d{2}/.test(text))
            return formatDate(text.slice(0, 10), locale);
        if (field === 'kind') return words.kind(text);
        if (field === 'quality') return words.quality(text);
        if (field === 'measure') return words.unit(text, null);
        if (field === 'program')
            return t(`miqdar.program.${text}` as TranslationKey);

        return isolate(text);
    };

    return (
        <ul className="divide-y divide-border text-sm">
            {changes.map((change) => {
                const fields = FIELDS.filter(
                    (field) =>
                        field in (change.old ?? {}) ||
                        field in (change.new ?? {}),
                );

                return (
                    <li key={change.id} className="py-2.5 first:pt-0 last:pb-0">
                        <p className="break-words">
                            <span className="text-muted-foreground">
                                {t(
                                    `miqdar.record.${change.type}` as TranslationKey,
                                )}
                            </span>{' '}
                            <bdi className="font-medium">{change.title}</bdi>
                            {' — '}
                            {t(
                                `miqdar.action.${change.action}` as TranslationKey,
                            )}
                        </p>
                        {fields.map((field) => (
                            <p key={field} className="text-xs break-words">
                                {t(`miqdar.field.${field}` as TranslationKey)}
                                {': '}
                                {change.old && field in change.old
                                    ? t('miqdar.fromTo', {
                                          from: show(field, change.old[field]),
                                          to: show(field, change.new?.[field]),
                                      })
                                    : show(field, change.new?.[field])}
                            </p>
                        ))}
                        {change.reason && (
                            <p className="text-xs break-words">
                                {t('miqdar.reason')}: <bdi>{change.reason}</bdi>
                            </p>
                        )}
                        <p className="text-xs text-muted-foreground">
                            {[
                                change.by && isolate(change.by),
                                change.at && formatDateTime(change.at, locale),
                            ]
                                .filter(Boolean)
                                .join(' · ')}
                        </p>
                    </li>
                );
            })}
        </ul>
    );
}

export function Title({ href, children }: { href: string; children: string }) {
    return (
        <Link href={href} className={linkClass}>
            <bdi>{children}</bdi>
        </Link>
    );
}

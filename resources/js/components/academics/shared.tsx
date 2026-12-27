import { Link, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import type {
    Activity,
    Assignment,
    Place,
    RecordStatus,
} from '@/components/academics/types';
import { isolate } from '@/components/admissions/isolate';
import {
    AcademicTabs,
    isAcademicSetup,
} from '@/components/admin/academic-tabs';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import { formatDateTime } from '@/components/classwork/shared';
import { cardClass, formatDate } from '@/components/exams/shared';
import { Pill } from '@/components/finance/shared';
import { formatHijri } from '@/lib/hijri';
import { useI18n, type TranslationKey } from '@/lib/i18n';

/** What a book is counted in. */
export const UNITS: [string, TranslationKey][] = [
    ['para', 'subjects.paraJuz'],
    ['page', 'subjects.page'],
    ['chapter', 'subjects.chapterBab'],
    ['lesson', 'subjects.lessonSabaq'],
    ['hadith', 'subjects.hadithNumber'],
    ['custom', 'subjects.customText'],
];

export const linkClass =
    'font-medium text-brand-ink underline-offset-4 hover:underline focus-visible:underline';

/** Every academic page: the tabs, the title and what can be done here. */
export function AcademicPage({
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
    const setup = isAcademicSetup(usePage().url);

    return (
        <AdminPageContent className="max-w-7xl">
            <AcademicTabs />
            <AdminPageHeader
                eyebrow={t(
                    setup
                        ? 'nav.group.administration'
                        : 'common.academicManagement',
                )}
                title={title}
                description={hint}
                actions={actions}
            />
            {children}
        </AdminPageContent>
    );
}

export function RecordPill({ status }: { status: RecordStatus }) {
    const { t } = useI18n();
    const tone = { active: 'good', inactive: 'wait', archived: 'quiet' };

    return (
        <Pill tone={tone[status] as 'good' | 'wait' | 'quiet'}>
            {t(`academics.status.${status}`)}
        </Pill>
    );
}

export function SessionPill({ status }: { status: string }) {
    const { t } = useI18n();
    const tones: Record<string, 'good' | 'info' | 'wait' | 'quiet'> = {
        active: 'good',
        upcoming: 'info',
        ended: 'wait',
    };

    return (
        <Pill tone={tones[status] ?? 'quiet'}>
            {t(`academics.sessionStatus.${status}` as TranslationKey)}
        </Pill>
    );
}

/** Students and seats, with a bar when there is a limit. */
export function Seats({
    students,
    capacity,
}: {
    students: number;
    capacity: number | null;
}) {
    const { t, n } = useI18n();
    if (capacity === null)
        return <span className="tabular-nums">{n(students)}</span>;
    const share = Math.min(100, Math.round((students / capacity) * 100));
    const color =
        share >= 100
            ? 'bg-danger-ink'
            : share >= 90
              ? 'bg-warning-ink'
              : 'bg-brand';

    return (
        <span className="block min-w-24">
            <bdi className="tabular-nums">
                {t('academics.ofSeats', {
                    students: n(students),
                    capacity: n(capacity),
                })}
            </bdi>
            <span
                aria-hidden="true"
                className="mt-1 block h-1.5 overflow-hidden rounded-full bg-subtle"
            >
                <span
                    className={`block h-full rounded-full ${color}`}
                    style={{ width: `${share}%` }}
                />
            </span>
        </span>
    );
}

/** Label and value pairs of a detail page. */
export function Facts({ items }: { items: [string, ReactNode][] }) {
    return (
        <dl
            className={`${cardClass} grid gap-x-6 gap-y-4 text-sm sm:grid-cols-2 lg:grid-cols-4`}
        >
            {items.map(([label, value]) => (
                <div key={label} className="min-w-0">
                    <dt className="text-xs text-muted-foreground">{label}</dt>
                    <dd className="mt-0.5 font-medium break-words">
                        {value === null || value === '' ? '—' : value}
                    </dd>
                </div>
            ))}
        </dl>
    );
}

/** Marked as one piece, or Latin names change places inside an Urdu sentence. */
export function placeText(place: Place | null): string {
    return place === null
        ? '—'
        : isolate(
              [place.session, place.class, place.section]
                  .filter(Boolean)
                  .join(' · '),
          );
}

export function KindPill({ kind }: { kind: string }) {
    const { t } = useI18n();
    const tones: Record<string, 'good' | 'info' | 'wait' | 'quiet'> = {
        enrolled: 'good',
        re_admitted: 'good',
        promoted: 'good',
        completed: 'info',
        repeated: 'wait',
        withdrawn: 'wait',
    };

    return (
        <Pill tone={tones[kind] ?? 'quiet'}>
            {t(`academics.kind.${kind}` as TranslationKey)}
        </Pill>
    );
}

export function ActivityList({ items }: { items: Activity[] }) {
    const { t, locale } = useI18n();
    if (items.length === 0)
        return (
            <p className="text-sm text-muted-foreground">
                {t('academics.noActivity')}
            </p>
        );

    return (
        <ul className="divide-y divide-border text-sm">
            {items.map((item) => (
                <li key={item.id} className="py-2.5 first:pt-0 last:pb-0">
                    <p className="break-words">
                        <span className="text-muted-foreground">
                            {t(`academics.type.${item.type}` as TranslationKey)}
                        </span>{' '}
                        <bdi className="font-medium">{item.title}</bdi>
                        {' — '}
                        {t(`academics.action.${item.action}` as TranslationKey)}
                    </p>
                    <p className="text-xs text-muted-foreground">
                        {[item.by, item.at && formatDateTime(item.at, locale)]
                            .filter(Boolean)
                            .join(' · ')}
                    </p>
                </li>
            ))}
        </ul>
    );
}

/** Two dates in words, also when only one of them is known. */
export function usePeriod() {
    const { t, locale } = useI18n();

    return (from: string | null, until: string | null): string => {
        const words = {
            from: formatDate(from, locale),
            until: formatDate(until, locale),
        };
        if (from && until) return t('academics.fromUntil', words);
        if (from) return t('academics.since', { date: words.from });
        return until ? t('academics.until', { date: words.until }) : '—';
    };
}

/** Both dates of a session in the Islamic calendar, or nothing when they are not set. */
export function useHijriPeriod(offset: number) {
    const { t, locale } = useI18n();

    return (from: string | null, until: string | null): string | null =>
        from && until
            ? t('academics.fromUntil', {
                  from: isolate(formatHijri(from, locale, offset)),
                  until: isolate(formatHijri(until, locale, offset)),
              })
            : null;
}

export function AssignmentList({ items }: { items: Assignment[] }) {
    const { t } = useI18n();
    const period = usePeriod();
    if (items.length === 0)
        return (
            <p className="text-sm text-muted-foreground">
                {t('academics.noTeachers')}
            </p>
        );

    return (
        <ul className="divide-y divide-border text-sm">
            {items.map((item) => (
                <li
                    key={item.id}
                    className={`flex flex-wrap items-baseline justify-between gap-x-4 py-2.5 first:pt-0 last:pb-0 ${item.until ? 'opacity-60' : ''}`}
                >
                    <span className="min-w-0 break-words">
                        <bdi className="font-medium">{item.teacher ?? '—'}</bdi>
                        {' · '}
                        {t(`academics.role.${item.role}` as TranslationKey)}
                        {(item.subject ?? item.section) && (
                            <bdi> ({item.subject ?? item.section})</bdi>
                        )}
                    </span>
                    <span className="text-xs text-muted-foreground">
                        {item.from || item.until
                            ? period(item.from, item.until)
                            : t('academics.sinceUnknown')}
                    </span>
                </li>
            ))}
        </ul>
    );
}

/** Names that lead somewhere, for the lists of open tasks. */
export function NameLinks({
    items,
}: {
    items: { id: number; name: string; href: string; note?: string }[];
}) {
    return (
        <ul className="flex flex-wrap gap-2 text-sm">
            {items.map((item) => (
                <li key={item.id}>
                    <Link
                        href={item.href}
                        className="inline-flex min-h-8 items-center gap-1.5 rounded-lg border border-border px-2.5 hover:bg-subtle"
                    >
                        <bdi>{item.name}</bdi>
                        {item.note && (
                            <span className="text-xs text-muted-foreground tabular-nums">
                                {item.note}
                            </span>
                        )}
                    </Link>
                </li>
            ))}
        </ul>
    );
}

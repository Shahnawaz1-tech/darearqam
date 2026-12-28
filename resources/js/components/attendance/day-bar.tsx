import { Link, router } from '@inertiajs/react';
import {
    CheckCircle2,
    ChevronLeft,
    ChevronRight,
    Settings2,
} from 'lucide-react';
import { useEffect, useRef, type ReactNode } from 'react';
import type { DaySession, Session } from '@/components/attendance/types';
import { formatClock } from '@/components/classwork/shared';
import { cardClass, inputClass } from '@/components/exams/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import { isolate } from '@/lib/utils';

/** "2026-12-25" and so many days further. */
export function shift(date: string, days: number): string {
    const day = new Date(`${date}T00:00:00Z`);
    day.setUTCDate(day.getUTCDate() + days);

    return day.toISOString().slice(0, 10);
}

/** "Friday, 25 December 2026" */
export function longDay(date: string, locale: string): string {
    return new Intl.DateTimeFormat(locale === 'en' ? 'en-PK' : `${locale}-PK`, {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        year: 'numeric',
        numberingSystem: 'latn',
        calendar: 'gregory',
    }).format(new Date(`${date}T00:00:00`));
}

/** The chosen day with a step to each side; what else narrows the page sits beside it. */
export function DayBar({
    date,
    today,
    href,
    children,
}: {
    date: string;
    today: string;
    href: (date: string) => string;
    children?: ReactNode;
}) {
    const { t, locale } = useI18n();
    const step = (days: number, label: string) => {
        const Icon = days < 0 ? ChevronLeft : ChevronRight;
        const icon = <Icon className="rtl:rotate-180" aria-hidden="true" />;

        return days > 0 && date >= today ? (
            <Button size="icon" variant="outline" disabled aria-label={label}>
                {icon}
            </Button>
        ) : (
            <Button asChild size="icon" variant="outline">
                <Link
                    href={href(shift(date, days))}
                    preserveScroll
                    aria-label={label}
                >
                    {icon}
                </Link>
            </Button>
        );
    };

    return (
        <section
            aria-label={t('attendance.date')}
            className={`${cardClass} flex flex-wrap items-center justify-between gap-3 !p-3`}
        >
            <div className="flex min-w-0 flex-wrap items-center gap-2">
                {step(-1, t('attendance.dayBefore'))}
                <label>
                    <span className="sr-only">{t('attendance.date')}</span>
                    <input
                        type="date"
                        className={`${inputClass} w-auto`}
                        // Typing a year passes through years like 0002.
                        key={date}
                        defaultValue={date}
                        min="2000-01-01"
                        max={today}
                        onChange={(event) => {
                            if (
                                event.target.value &&
                                event.target.validity.valid
                            )
                                router.get(
                                    href(event.target.value),
                                    {},
                                    { preserveScroll: true },
                                );
                        }}
                    />
                </label>
                {step(1, t('attendance.dayAfter'))}
                {date === today ? (
                    <span className="rounded-md bg-success-soft px-2 py-1 text-xs font-semibold text-success-ink">
                        {t('attendance.todayTitle')}
                    </span>
                ) : (
                    <Button asChild size="sm" variant="ghost">
                        <Link href={href(today)} preserveScroll>
                            {t('attendance.toToday')}
                        </Link>
                    </Button>
                )}
                <span className="text-sm font-medium text-muted-foreground max-sm:basis-full">
                    {longDay(date, locale)}
                </span>
            </div>
            {children}
        </section>
    );
}

/** The sessions of the day side by side, each with how far it is. */
export function SessionTabs({
    sessions,
    day,
    chosen,
    running,
    ofClass,
    setUp,
    href,
}: {
    sessions: Session[];
    day: DaySession[];
    chosen: string;
    /** The one that runs now. */
    running: string | null;
    /** One class is open, so students are counted and not registers. */
    ofClass: boolean;
    /** Whether this person decides how many sessions there are. */
    setUp: boolean;
    href: (session: string) => string;
}) {
    const { t, n, locale } = useI18n();
    const row = useRef<HTMLElement>(null);
    // On a phone the row is longer than the screen; the open one must be in view.
    useEffect(() => {
        const open = row.current?.querySelector('[aria-current]');
        if (row.current && row.current.scrollWidth > row.current.clientWidth)
            open?.scrollIntoView({ block: 'nearest', inline: 'center' });
    }, [chosen]);

    return (
        <nav
            ref={row}
            aria-label={t('attendance.sessions')}
            className="flex snap-x gap-2 overflow-x-auto pb-1"
        >
            {sessions.map((session) => {
                const active = session.key === chosen;
                const state = day.find((one) => one.key === session.key);
                const done =
                    state !== undefined && state.places > 0 && state.open === 0;

                return (
                    <Link
                        key={session.key}
                        href={href(session.key)}
                        preserveScroll
                        aria-current={active ? 'true' : undefined}
                        className={`min-w-40 flex-1 snap-start rounded-xl border p-3 transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand sm:max-w-72 ${active ? 'border-brand bg-brand text-white shadow-sm' : 'border-border bg-card hover:border-border-strong hover:bg-subtle'}`}
                    >
                        <span className="flex items-center justify-between gap-2">
                            <bdi className="truncate font-semibold">
                                {session.name}
                            </bdi>
                            {done ? (
                                <CheckCircle2
                                    aria-hidden="true"
                                    className={`size-4 shrink-0 ${active ? '' : 'text-success-ink'}`}
                                />
                            ) : (
                                running === session.key && (
                                    <span
                                        className={`shrink-0 rounded px-1.5 text-[11px] font-semibold ${active ? 'bg-white/20' : 'bg-success-soft text-success-ink'}`}
                                    >
                                        {t('attendance.running')}
                                    </span>
                                )
                            )}
                        </span>
                        <span
                            className={`mt-0.5 block text-xs ${active ? 'text-white/85' : 'text-muted-foreground'}`}
                        >
                            {session.starts && session.ends
                                ? `${isolate(formatClock(session.starts, locale))} – ${isolate(formatClock(session.ends, locale))}`
                                : t('attendance.anyHour')}
                        </span>
                        {state && state.places > 0 && (
                            <span
                                className={`mt-1 block text-xs font-medium ${active ? 'text-white' : 'text-foreground-secondary'}`}
                            >
                                {ofClass
                                    ? t('attendance.markedOfAll', {
                                          marked: n(state.marked),
                                          students: n(state.students),
                                      })
                                    : t('attendance.classesDone', {
                                          done: n(state.places - state.open),
                                          all: n(state.places),
                                      })}
                            </span>
                        )}
                    </Link>
                );
            })}
            {setUp && (
                <Link
                    href="/admin/attendance/settings"
                    className="flex min-w-36 snap-start flex-col justify-center rounded-xl border border-dashed border-border-strong p-3 text-sm font-semibold text-brand-ink hover:bg-subtle"
                >
                    <span className="flex items-center gap-1.5">
                        <Settings2 className="size-4" aria-hidden="true" />
                        {t('attendance.setSessions')}
                    </span>
                    <span className="mt-0.5 text-xs font-normal text-muted-foreground">
                        {t(
                            sessions.some((session) => !session.starts)
                                ? 'attendance.setSessionsNoTime'
                                : 'attendance.setSessionsHint',
                        )}
                    </span>
                </Link>
            )}
        </nav>
    );
}

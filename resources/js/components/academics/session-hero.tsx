import { CalendarDays, UserPlus } from 'lucide-react';
import type { ReactNode } from 'react';
import { daysIn, isDate } from '@/components/academics/session-dates';
import { useCount } from '@/components/academics/session-outlook';
import { sessionProgress } from '@/components/academics/session-year';
import { useHijriPeriod, usePeriod } from '@/components/academics/shared';
import { Arches } from '@/components/admin/arches';
import { isolate } from '@/components/admissions/isolate';
import { formatDate } from '@/components/exams/shared';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import type { AcademicSession } from '@/pages/admin/academic-sessions';

/** The session of today: its dates in both calendars, and how far it has come. */
export function SessionHero({
    session,
    today,
    offset,
    actions,
}: {
    session: AcademicSession;
    today: string;
    offset: number;
    actions?: ReactNode;
}) {
    const { t, n, locale } = useI18n();
    const period = usePeriod();
    const hijri = useHijriPeriod(offset);
    const count = useCount();
    const { starts_at: starts, ends_at: ends } = session;
    const dated = starts !== null && ends !== null && isDate(starts);
    const progress = dated ? sessionProgress(starts, ends, today) : null;
    const days = (from: string, until: string) =>
        isolate(count(daysIn(from, until) - 1, 'day'));
    const time = !dated
        ? null
        : today < starts
          ? t('academics.hero.startsIn', { time: days(today, starts) })
          : today > ends
            ? t('academics.hero.endedAgo', { time: days(ends, today) })
            : t('academics.hero.left', {
                  time: isolate(count(progress?.left ?? 0, 'day')),
              });
    const { admissions_open_at: open, admissions_close_at: close } = session;
    const day = (date: string) => isolate(formatDate(date, locale));
    const admissions =
        open && open > today
            ? t('academics.sessionForm.admission.later', { date: day(open) })
            : close && close < today
              ? t('academics.sessionForm.admission.over', { date: day(close) })
              : close
                ? t('academics.hero.admissionsUntil', { date: day(close) })
                : t('academics.sessionForm.admission.always');

    return (
        <section
            aria-label={t('academics.currentSession')}
            className="relative isolate overflow-hidden rounded-2xl bg-plum-800 p-5 text-white sm:p-6"
        >
            <Arches />
            <div className="flex flex-wrap items-start justify-between gap-4">
                <div className="min-w-0">
                    <p className="flex flex-wrap items-center gap-2 text-sm text-white/80">
                        {t('academics.currentSession')}
                        <span
                            className={`rounded-full px-2.5 py-0.5 text-xs font-semibold rtl:leading-loose ${session.operational_status === 'active' ? 'bg-spring-green-200 text-plum-900' : 'bg-white/15 text-white'}`}
                        >
                            {t(
                                `academics.sessionStatus.${session.operational_status}` as TranslationKey,
                            )}
                        </span>
                    </p>
                    <h2 className="mt-1 text-2xl font-bold tracking-tight break-words sm:text-3xl">
                        <bdi>{session.name}</bdi>
                    </h2>
                </div>
                {actions && (
                    <div className="flex flex-wrap items-center gap-2">
                        {actions}
                    </div>
                )}
            </div>
            <div className="mt-4 grid gap-x-8 gap-y-3 text-sm sm:grid-cols-2">
                <p className="flex items-start gap-2.5">
                    <CalendarDays
                        className="mt-0.5 size-4 shrink-0 text-white/70"
                        aria-hidden="true"
                    />
                    <span className="min-w-0">
                        <span className="block font-semibold">
                            {hijri(starts, ends) ??
                                t('academicSessions.notSet')}
                        </span>
                        <span className="block text-white/75">
                            {period(starts, ends)}
                        </span>
                    </span>
                </p>
                <p className="flex items-start gap-2.5">
                    <UserPlus
                        className="mt-0.5 size-4 shrink-0 text-white/70"
                        aria-hidden="true"
                    />
                    <span className="min-w-0">
                        <span className="block font-semibold">
                            {t('academics.sessionForm.admissions')}
                        </span>
                        <span className="block text-white/75">
                            {admissions}
                        </span>
                    </span>
                </p>
            </div>
            {progress && (
                <div className="mt-5">
                    <div className="mb-1.5 flex flex-wrap justify-between gap-2 text-xs text-white/80">
                        <span>{time}</span>
                        <span>
                            {t('academics.hero.done', {
                                share: n(progress.share),
                            })}
                        </span>
                    </div>
                    <div
                        aria-hidden="true"
                        className="h-2 overflow-hidden rounded-full bg-white/15"
                    >
                        <div
                            className="h-full rounded-full bg-spring-green-400"
                            style={{ width: `${progress.share}%` }}
                        />
                    </div>
                </div>
            )}
        </section>
    );
}

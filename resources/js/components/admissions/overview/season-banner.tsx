import { CalendarClock, CalendarDays, RefreshCw } from 'lucide-react';
import { Arches } from '@/components/admin/arches';
import type { Season } from '@/components/admissions/overview/types';
import { formatDate } from '@/components/exams/shared';
import { useI18n } from '@/lib/i18n';

/** Which session admission is for, how long it stays open, and how fresh the figures are. */
export function SeasonBanner({
    season,
    today,
    countedAt,
    refreshing,
    onRefresh,
}: {
    season: Season | null;
    today: string;
    countedAt: string;
    refreshing: boolean;
    onRefresh: () => void;
}) {
    const { t, locale } = useI18n();
    const time = new Intl.DateTimeFormat(
        locale === 'en' ? 'en-PK' : `${locale}-PK`,
        { timeStyle: 'short', numberingSystem: 'latn' },
    ).format(new Date(countedAt));
    const last =
        season?.opens && season.opens > today
            ? t('admissions.seasonOpens', {
                  day: formatDate(season.opens, locale),
              })
            : season?.closes
              ? t('admissions.seasonCloses', {
                    day: formatDate(season.closes, locale),
                })
              : null;

    return (
        <section className="relative isolate overflow-hidden rounded-2xl bg-plum-800 p-4 text-white sm:p-5">
            <Arches />
            <div className="flex flex-wrap items-center justify-between gap-x-6 gap-y-3">
                <div className="flex min-w-0 items-center gap-3">
                    <span className="flex size-11 shrink-0 items-center justify-center rounded-xl bg-white/10">
                        <CalendarDays className="size-5" aria-hidden="true" />
                    </span>
                    <div className="min-w-0">
                        <p className="flex flex-wrap items-center gap-x-2 gap-y-1 font-semibold">
                            <span>
                                {season
                                    ? t('admissions.season', {
                                          name: season.name,
                                      })
                                    : t('admissions.noSeason')}
                                {season?.hijri &&
                                    !season.name.includes(season.hijri) && (
                                        <span className="font-normal text-white/75">
                                            {' '}
                                            (<bdi>{season.hijri}</bdi>)
                                        </span>
                                    )}
                            </span>
                            {season && (
                                <span
                                    className={`inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs rtl:leading-loose ${season.open ? 'bg-spring-green-200 text-plum-900' : 'bg-white/15 text-white'}`}
                                >
                                    <span
                                        aria-hidden="true"
                                        className="size-1.5 rounded-full bg-current"
                                    />
                                    {t(
                                        season.open
                                            ? 'admissions.seasonOpen'
                                            : 'admissions.seasonClosed',
                                    )}
                                </span>
                            )}
                        </p>
                        {last && (
                            <p className="mt-1 flex flex-wrap items-center gap-x-1.5 text-sm text-white/80">
                                <CalendarClock
                                    className="size-4 shrink-0"
                                    aria-hidden="true"
                                />
                                <span>{last}</span>
                                {season?.days_left != null && (
                                    <span>
                                        ·{' '}
                                        {season.days_left === 0
                                            ? t('admissions.lastDayToday')
                                            : t('admissions.daysLeft', {
                                                  days: season.days_left,
                                              })}
                                    </span>
                                )}
                            </p>
                        )}
                    </div>
                </div>
                <button
                    type="button"
                    onClick={onRefresh}
                    disabled={refreshing}
                    className="inline-flex min-h-9 items-center gap-2 rounded-lg bg-white/10 px-3 text-sm transition-colors outline-none hover:bg-white/20 focus-visible:ring-2 focus-visible:ring-white"
                >
                    <RefreshCw
                        className={`size-4 ${refreshing ? 'animate-spin motion-reduce:animate-none' : ''}`}
                        aria-hidden="true"
                    />
                    <span className="sr-only">{t('admissions.refresh')}. </span>
                    {t('admissions.counted', { time })}
                </button>
            </div>
        </section>
    );
}

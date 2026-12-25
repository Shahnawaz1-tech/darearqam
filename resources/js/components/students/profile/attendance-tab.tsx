import { router } from '@inertiajs/react';
import {
    CalendarCheck,
    ChevronLeft,
    ChevronRight,
    History,
    ListChecks,
} from 'lucide-react';
import { useState } from 'react';
import { Change } from '@/components/attendance/change';
import { RateChart } from '@/components/attendance/rate-chart';
import { StatusPill, useAttendanceWords } from '@/components/attendance/shared';
import { COLORS, STATUSES, type Status } from '@/components/attendance/types';
import { WEEK, weekdayName } from '@/components/classwork/shared';
import { formatDate, inputClass } from '@/components/exams/shared';
import { monthName, Stat, Stats } from '@/components/finance/shared';
import { Nothing, Section } from '@/components/students/profile/shared';
import type {
    Attendance,
    AttendanceRecord,
} from '@/components/students/profile/types';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import { cn } from '@/lib/utils';

/** "2026-12" and a number of months, as "2026-11". */
export function monthBeside(month: string, step: number): string {
    const [year, number] = month.split('-').map(Number);

    return new Date(Date.UTC(year, number - 1 + step, 1))
        .toISOString()
        .slice(0, 7);
}

export function AttendanceTab({
    studentId,
    attendance,
}: {
    studentId: number;
    attendance: Attendance;
}) {
    const { t, n, locale } = useI18n();
    const words = useAttendanceWords();
    const [isLoading, setIsLoading] = useState(false);
    const { month, today, total, months, summary, records, changes } =
        attendance;
    const thisMonth = today.slice(0, 7);
    const open = (next: string) =>
        router.get(
            `/admin/students/${studentId}`,
            { tab: 'attendance', month: next },
            {
                only: ['attendance'],
                preserveState: true,
                preserveScroll: true,
                replace: true,
                onStart: () => setIsLoading(true),
                onFinish: () => setIsLoading(false),
            },
        );

    return (
        <div className="grid gap-5">
            <Stats>
                <Stat
                    label={t('attendance.rate')}
                    value={words.percent(total.percentage)}
                    hint={
                        total.since
                            ? t('academics.since', {
                                  date: monthName(total.since, locale),
                              })
                            : t('studentProfile.noAttendance')
                    }
                />
                <Stat
                    label={words.status('present')}
                    value={n(total.present + total.half_day)}
                    hint={t('studentProfile.ofMarked', {
                        count: n(total.marked),
                    })}
                    tone={total.present > 0 ? 'good' : 'plain'}
                />
                <Stat
                    label={words.status('absent')}
                    value={n(total.absent)}
                    hint={`${words.status('leave')}: ${n(total.leave + total.excused)}`}
                    tone={total.absent > 0 ? 'bad' : 'plain'}
                />
                <Stat label={words.status('late')} value={n(total.late)} />
            </Stats>

            <Section
                title={monthName(month, locale)}
                icon={CalendarCheck}
                hint={
                    summary.marked === 0
                        ? undefined
                        : t('attendance.monthSummary', {
                              percent: words.percent(summary.percentage),
                              absent: n(summary.absent),
                              late: n(summary.late),
                              leave: n(summary.leave + summary.excused),
                          })
                }
                actions={
                    <>
                        <Button
                            type="button"
                            size="icon"
                            variant="outline"
                            aria-label={t('studentProfile.monthBefore')}
                            title={t('studentProfile.monthBefore')}
                            onClick={() => open(monthBeside(month, -1))}
                        >
                            <ChevronLeft
                                aria-hidden="true"
                                className="rtl:rotate-180"
                            />
                        </Button>
                        <input
                            type="month"
                            aria-label={t('attendance.month')}
                            max={thisMonth}
                            value={month}
                            onChange={(event) =>
                                /^\d{4}-\d{2}$/.test(event.target.value) &&
                                open(event.target.value)
                            }
                            className={cn(inputClass, 'h-9 w-40')}
                        />
                        <Button
                            type="button"
                            size="icon"
                            variant="outline"
                            disabled={month >= thisMonth}
                            aria-label={t('studentProfile.monthAfter')}
                            title={t('studentProfile.monthAfter')}
                            onClick={() => open(monthBeside(month, 1))}
                        >
                            <ChevronRight
                                aria-hidden="true"
                                className="rtl:rotate-180"
                            />
                        </Button>
                    </>
                }
            >
                <div
                    aria-busy={isLoading}
                    className={cn(
                        'grid items-start gap-6 transition-opacity lg:grid-cols-2',
                        isLoading && 'pointer-events-none opacity-60',
                    )}
                >
                    <MonthCalendar
                        month={month}
                        today={today}
                        records={records}
                    />
                    <div className="min-w-0">
                        <h3 className="mb-2 flex items-center gap-2 text-sm font-semibold">
                            <ListChecks aria-hidden="true" className="size-4" />
                            {t('studentProfile.dayByDay')}
                        </h3>
                        {records.length === 0 ? (
                            <Nothing
                                icon={CalendarCheck}
                                title={t('attendance.noRecords')}
                            />
                        ) : (
                            <ul className="max-h-104 divide-y divide-border overflow-y-auto pe-1 text-sm">
                                {records.map((record) => (
                                    <li
                                        key={record.id}
                                        className="flex flex-wrap items-center justify-between gap-2 py-2.5"
                                    >
                                        <div className="min-w-0">
                                            <p className="font-medium">
                                                {formatDate(
                                                    record.date,
                                                    locale,
                                                )}{' '}
                                                · <bdi>{record.session}</bdi>
                                            </p>
                                            <p className="text-xs break-words text-muted-foreground empty:hidden">
                                                {[
                                                    words.times(
                                                        record.check_in,
                                                        record.check_out,
                                                    ),
                                                    record.note,
                                                    record.by,
                                                ]
                                                    .filter(Boolean)
                                                    .join(' · ')}
                                            </p>
                                        </div>
                                        <StatusPill status={record.status} />
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>
                </div>
            </Section>

            <div className="grid items-start gap-5 xl:grid-cols-2">
                <Section
                    title={t('attendance.months')}
                    hint={t('attendance.monthsHint')}
                    icon={CalendarCheck}
                >
                    <RateChart
                        points={months}
                        label={t('attendance.months')}
                        name={(period) => monthName(period, locale)}
                        empty={t('studentProfile.noAttendance')}
                    />
                </Section>
                <Section
                    title={t('studentProfile.corrections')}
                    hint={t('studentProfile.correctionsHint')}
                    icon={History}
                >
                    {changes.length === 0 ? (
                        <Nothing
                            icon={History}
                            title={t('studentProfile.noCorrections')}
                        />
                    ) : (
                        <ul className="max-h-96 divide-y divide-border overflow-y-auto pe-1 text-sm">
                            {changes.map((change) => (
                                <li key={change.id} className="grid gap-1 py-3">
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <span className="font-medium">
                                            {formatDate(change.date, locale)} ·{' '}
                                            <bdi>{change.session}</bdi>
                                        </span>
                                        <Change
                                            from={change.from}
                                            to={change.to}
                                        />
                                    </div>
                                    <p className="text-xs break-words text-muted-foreground">
                                        <bdi>
                                            {[
                                                change.reason ??
                                                    t(
                                                        'studentProfile.attendanceUpdated',
                                                    ),
                                                change.by,
                                            ]
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </bdi>
                                    </p>
                                </li>
                            ))}
                        </ul>
                    )}
                </Section>
            </div>
        </div>
    );
}

/** The month as a calendar. Every mark of a day has its colour, and its word for a screen reader. */
function MonthCalendar({
    month,
    today,
    records,
}: {
    month: string;
    today: string;
    records: AttendanceRecord[];
}) {
    const { t, n, locale } = useI18n();
    const words = useAttendanceWords();
    const [year, number] = month.split('-').map(Number);
    const first = new Date(Date.UTC(year, number - 1, 1)).getUTCDay();
    const length = new Date(Date.UTC(year, number, 0)).getUTCDate();
    const used = STATUSES.filter((status) =>
        records.some((record) => record.status === status),
    );
    const short = new Intl.DateTimeFormat(
        locale === 'en' ? 'en-PK' : `${locale}-PK`,
        { weekday: 'short', timeZone: 'UTC' },
    );

    return (
        <div className="@container min-w-0">
            <div
                aria-hidden="true"
                className="mb-1 grid grid-cols-7 gap-1 text-center text-[11px] font-medium text-muted-foreground sm:text-xs"
            >
                {WEEK.map((day) => (
                    <span
                        key={day}
                        title={weekdayName(day, locale)}
                        className="truncate"
                    >
                        {short.format(new Date(Date.UTC(2024, 0, 7 + day)))}
                    </span>
                ))}
            </div>
            <ol
                aria-label={monthName(month, locale)}
                className="grid grid-cols-7 gap-1"
            >
                {Array.from({ length }, (_, index) => {
                    const date = `${month}-${String(index + 1).padStart(2, '0')}`;
                    const marks = records.filter(
                        (record) => record.date === date,
                    );

                    return (
                        <li
                            key={date}
                            aria-current={date === today ? 'date' : undefined}
                            style={
                                index === 0
                                    ? {
                                          gridColumnStart:
                                              WEEK.indexOf(first) + 1,
                                      }
                                    : undefined
                            }
                            title={marks
                                .map(
                                    (mark) =>
                                        `${mark.session}: ${words.status(mark.status)}`,
                                )
                                .join('\n')}
                            className={cn(
                                'flex min-h-13 min-w-0 flex-col gap-1 rounded-lg border p-1 @md:min-h-16',
                                date === today
                                    ? 'border-brand ring-1 ring-brand'
                                    : 'border-border',
                                marks.length === 0 && 'bg-muted/40',
                            )}
                        >
                            <span
                                className={cn(
                                    'text-center text-xs tabular-nums',
                                    marks.length > 0 || date === today
                                        ? 'font-semibold text-foreground'
                                        : 'text-foreground-faint',
                                )}
                            >
                                {n(index + 1)}
                            </span>
                            {marks.map((mark) => (
                                <span
                                    key={mark.id}
                                    className={cn(
                                        'block h-2.5 truncate rounded-sm text-center text-[10px] leading-4 font-semibold @md:h-4 @md:px-0.5',
                                        COLORS[mark.status as Status],
                                    )}
                                >
                                    <span className="sr-only">
                                        {mark.session}:{' '}
                                    </span>
                                    <span className="sr-only @md:not-sr-only">
                                        {words.status(mark.status)}
                                    </span>
                                </span>
                            ))}
                        </li>
                    );
                })}
            </ol>
            {used.length > 0 && (
                <ul
                    aria-label={t('studentProfile.colours')}
                    className="mt-3 flex flex-wrap gap-2"
                >
                    {used.map((status) => (
                        <li key={status}>
                            <StatusPill status={status} />
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}

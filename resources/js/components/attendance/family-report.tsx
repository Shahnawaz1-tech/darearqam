import { CountBar, Tiles } from '@/components/attendance/figures';
import {
    PeriodPicker,
    type Period,
} from '@/components/attendance/period-picker';
import {
    CountTable,
    ReportButtons,
    type Counted,
} from '@/components/attendance/report-parts';
import { StatusPill, useAttendanceWords } from '@/components/attendance/shared';
import type { Status } from '@/components/attendance/types';
import { formatClock } from '@/components/classwork/shared';
import { formatDate } from '@/components/exams/shared';
import { monthName, Panel } from '@/components/finance/shared';
import { useI18n } from '@/lib/i18n';

type Step = { kind: string; from: string; to: string };
export type FamilyAttendance = Counted & {
    period: Period & { before: Step; after: Step | null };
    today: string;
    layout: 'calendar' | 'days' | 'months';
    working: number;
    /** Of the time before, to compare. */
    rateBefore: number | null;
    sessions: (Counted & { name: string })[];
    months: (Counted & { month: string })[];
    days: {
        date: string;
        /** Why there is no attendance; empty for the weekly day off. */
        off: string | null;
        marks: { session: string; status: Status; time: string | null }[];
    }[];
    share: string | null;
    print: string;
    pdf: string;
};

/** The attendance of one student over a week, month, year or own dates. */
export function FamilyReport({
    report,
    url,
    keep,
}: {
    report: FamilyAttendance;
    url: string;
    keep?: Record<string, string>;
}) {
    const { t, n, locale } = useI18n();
    const words = useAttendanceWords();
    const count = (...statuses: Status[]) =>
        statuses.reduce((sum, one) => sum + (report.counts[one] ?? 0), 0);
    const change =
        report.rate === null || report.rateBefore === null
            ? null
            : Math.round((report.rate - report.rateBefore) * 10) / 10;

    return (
        <>
            <PeriodPicker
                period={report.period}
                before={report.period.before}
                after={report.period.after}
                today={report.today}
                url={url}
                keep={keep}
                only={['report']}
            />
            <Panel
                title={t('attendance.reportOf')}
                actions={
                    report.marked > 0 && (
                        <ReportButtons
                            print={report.print}
                            pdf={report.pdf}
                            share={report.share}
                        />
                    )
                }
            >
                {report.marked === 0 ? (
                    <p className="py-3 text-sm text-muted-foreground">
                        {t('attendance.noRecords')}
                    </p>
                ) : (
                    <div className="grid gap-4">
                        <Tiles
                            tiles={[
                                [
                                    t('attendance.rate'),
                                    words.percent(report.rate),
                                ],
                                [
                                    t('attendance.workingDays'),
                                    n(report.working),
                                ],
                                [
                                    words.status('present'),
                                    n(count('present', 'half_day')),
                                ],
                                [words.status('absent'), n(count('absent'))],
                                [words.status('late'), n(count('late'))],
                                [
                                    words.status('leave'),
                                    n(count('leave', 'excused')),
                                ],
                            ]}
                        />
                        <CountBar
                            people={report.marked}
                            counts={report.counts}
                        />
                        {change !== null && (
                            <p className="text-sm text-muted-foreground">
                                {t(
                                    change === 0
                                        ? 'attendance.sameAsBefore'
                                        : change > 0
                                          ? 'attendance.betterThanBefore'
                                          : 'attendance.worseThanBefore',
                                    {
                                        change: words.percent(Math.abs(change)),
                                        before: words.percent(
                                            report.rateBefore,
                                        ),
                                    },
                                )}
                            </p>
                        )}
                        {report.sessions.length > 1 && (
                            <CountTable
                                label={t('attendance.report.sessions')}
                                first={t('attendance.session')}
                                rows={report.sessions}
                            />
                        )}
                    </div>
                )}
            </Panel>
            {report.months.length > 0 && (
                <Panel title={t('attendance.months')}>
                    <CountTable
                        label={t('attendance.months')}
                        first={t('attendance.month')}
                        rows={report.months.map((month) => ({
                            ...month,
                            name: monthName(month.month, locale),
                        }))}
                    />
                </Panel>
            )}
            {report.days.some((day) => day.marks.length > 0) && (
                <Panel title={t('studentHome.dayByDay')}>
                    <ul className="divide-y divide-border text-sm">
                        {[...report.days].reverse().map((day) => (
                            <li
                                key={day.date}
                                className={`flex flex-wrap items-start justify-between gap-x-4 gap-y-1.5 py-2.5 first:pt-0 ${day.marks.length === 0 ? 'text-muted-foreground' : ''}`}
                            >
                                <p className="font-medium">
                                    {formatDate(day.date, locale)}
                                </p>
                                {day.marks.length === 0 ? (
                                    <span className="text-xs">
                                        {day.off === null
                                            ? words.status(null)
                                            : day.off === ''
                                              ? t('attendance.dayOff')
                                              : day.off}
                                    </span>
                                ) : (
                                    <ul className="grid gap-1.5">
                                        {day.marks.map((mark) => (
                                            <li
                                                key={mark.session}
                                                className="flex flex-wrap items-center justify-end gap-2 text-xs"
                                            >
                                                <span className="text-muted-foreground">
                                                    <bdi>{mark.session}</bdi>
                                                    {mark.time && (
                                                        <>
                                                            {' · '}
                                                            <bdi>
                                                                {formatClock(
                                                                    mark.time,
                                                                    locale,
                                                                )}
                                                            </bdi>
                                                        </>
                                                    )}
                                                </span>
                                                <StatusPill
                                                    status={mark.status}
                                                />
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </li>
                        ))}
                    </ul>
                </Panel>
            )}
        </>
    );
}

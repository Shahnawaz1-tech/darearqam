import { Head } from '@inertiajs/react';
import { useState } from 'react';
import { Filters } from '@/components/academics/filters';
import { Figures } from '@/components/attendance/figures';
import {
    PeriodPicker,
    type Period,
} from '@/components/attendance/period-picker';
import {
    CountTable,
    ReportButtons,
    type Counted,
} from '@/components/attendance/report-parts';
import {
    AttendancePage,
    named,
    placeName,
    useAttendanceWords,
} from '@/components/attendance/shared';
import type { Choices } from '@/components/attendance/types';
import { EmptyCard } from '@/components/classwork/shared';
import { cardClass, formatDate, inputClass } from '@/components/exams/shared';
import { monthName, Panel, Pill, Table } from '@/components/finance/shared';
import { address } from '@/components/miqdar/words';
import { useI18n } from '@/lib/i18n';

type Step = { kind: string; from: string; to: string };
type Row = Counted & {
    id: number;
    name: string;
    roll_number: string | null;
    number: string | null;
    section: string | null;
    /** Below the limit the madrasa has set. */
    is_low: boolean;
};
type Report = {
    class: string;
    section: string | null;
    until: string;
    working: number;
    limit: number | null;
    total: Counted;
    rows: Row[];
    best: number | null;
    lowest: number | null;
    sessions: (Counted & { name: string })[];
    sections: (Counted & { name: string })[];
    by_month: boolean;
    trend: (Counted & { period: string })[];
    absences: {
        date: string;
        session: string;
        name: string;
        roll_number: string | null;
    }[];
    absences_left: number;
};
const SORTS = ['roll', 'best', 'lowest', 'absent'] as const;

/** One class over a week, month, year or own dates: its students side by side. */
export default function ClassReport({
    period,
    today,
    report,
    share,
    filters,
    choices,
    base,
}: {
    period: Period & { before: Step; after: Step | null };
    today: string;
    report: Report | null;
    share: string | null;
    filters: { class: string; section: string };
    choices: Choices;
    base: string;
}) {
    const { t, n, locale } = useI18n();
    const words = useAttendanceWords();
    const [sort, setSort] = useState<(typeof SORTS)[number]>('roll');
    const url = `${base}/class-report`;
    const asked = {
        ...filters,
        kind: period.kind,
        from: period.from,
        to: period.kind === 'custom' ? period.to : '',
    };
    const rows = [...(report?.rows ?? [])].sort((a, b) =>
        sort === 'roll'
            ? 0
            : sort === 'absent'
              ? (b.counts.absent ?? 0) - (a.counts.absent ?? 0)
              : // Without marks nobody is the best or the lowest.
                a.rate === null || b.rate === null
                ? Number(a.rate === null) - Number(b.rate === null)
                : sort === 'best'
                  ? b.rate - a.rate
                  : a.rate - b.rate,
    );

    return (
        <AttendancePage
            title={t('classReport.title')}
            hint={t('classReport.hint')}
            actions={
                report &&
                report.total.marked > 0 && (
                    <ReportButtons
                        pdf={address(`${url}/pdf`, asked)}
                        share={share}
                    />
                )
            }
        >
            <Head title={t('classReport.title')} />
            <PeriodPicker
                period={period}
                before={period.before}
                after={period.after}
                today={today}
                url={url}
                keep={filters}
            />
            <Filters
                url={url}
                values={filters}
                keep={{
                    kind: asked.kind,
                    from: asked.from,
                    ...(asked.to === '' ? {} : { to: asked.to }),
                }}
                fields={[
                    {
                        name: 'class',
                        label: t('classwork.class'),
                        empty: t('classwork.choose'),
                        options: named(
                            choices.classes.filter(
                                (item) =>
                                    item.is_active ||
                                    String(item.id) === filters.class,
                            ),
                        ),
                        clears: ['section'],
                    },
                    {
                        name: 'section',
                        label: t('classwork.section'),
                        options: named(
                            choices.classes.find(
                                (item) => String(item.id) === filters.class,
                            )?.sections ?? [],
                        ),
                    },
                ]}
            />
            {report === null ? (
                <EmptyCard>{t('classReport.choose')}</EmptyCard>
            ) : report.rows.length === 0 ? (
                <EmptyCard>{t('attendance.nobodyHere')}</EmptyCard>
            ) : report.total.marked === 0 ? (
                <EmptyCard>{t('attendance.noRecords')}</EmptyCard>
            ) : (
                <>
                    <Figures
                        label={t('attendance.view.students')}
                        people={report.rows.length}
                        counts={report.total.counts}
                        percentage={report.total.rate}
                        overTime
                    />
                    <p className="text-sm text-muted-foreground">
                        <bdi className="font-medium text-foreground">
                            {placeName(report)}
                        </bdi>{' '}
                        ·{' '}
                        {t('classReport.summary', {
                            days: n(report.working),
                            best: words.percent(report.best),
                            lowest: words.percent(report.lowest),
                        })}
                    </p>
                    <Panel
                        title={t('classReport.students')}
                        actions={
                            <label className="flex items-center gap-2 text-sm">
                                <span className="whitespace-nowrap text-muted-foreground">
                                    {t('classReport.sort')}
                                </span>
                                <select
                                    className={`${inputClass} w-auto`}
                                    value={sort}
                                    onChange={(event) =>
                                        setSort(
                                            event.target
                                                .value as (typeof SORTS)[number],
                                        )
                                    }
                                >
                                    {SORTS.map((one) => (
                                        <option key={one} value={one}>
                                            {t(`classReport.sortBy.${one}`)}
                                        </option>
                                    ))}
                                </select>
                            </label>
                        }
                    >
                        <Table
                            label={t('classReport.students')}
                            rows={rows}
                            columns={[
                                {
                                    label: t('attendance.studentName'),
                                    main: true,
                                    cell: (row) => (
                                        <span>
                                            <bdi className="font-semibold">
                                                {row.name}
                                            </bdi>
                                            <span className="block text-xs font-normal text-muted-foreground">
                                                <bdi>
                                                    {[
                                                        !report.section &&
                                                            row.section,
                                                        row.number,
                                                    ]
                                                        .filter(Boolean)
                                                        .join(' · ')}
                                                </bdi>
                                            </span>
                                        </span>
                                    ),
                                },
                                {
                                    label: t('attendance.rollNumber'),
                                    cell: (row) => (
                                        <bdi className="tabular-nums">
                                            {row.roll_number ?? '—'}
                                        </bdi>
                                    ),
                                },
                                ...(
                                    [
                                        'present',
                                        'late',
                                        'half_day',
                                        'absent',
                                        'leave',
                                        'excused',
                                    ] as const
                                )
                                    .filter(
                                        (status) =>
                                            !['half_day', 'excused'].includes(
                                                status,
                                            ) ||
                                            (report.total.counts[status] ?? 0) >
                                                0,
                                    )
                                    .map((status) => ({
                                        label: words.status(status),
                                        amount: true,
                                        cell: (row: Row) => (
                                            <span className="tabular-nums">
                                                {n(row.counts[status] ?? 0)}
                                            </span>
                                        ),
                                    })),
                                {
                                    label: t('nav.attendance'),
                                    amount: true,
                                    cell: (row) => (
                                        <span className="inline-flex items-center gap-2 font-bold tabular-nums">
                                            {row.is_low && (
                                                <Pill tone="bad">
                                                    {t('attendance.low')}
                                                </Pill>
                                            )}
                                            {words.percent(row.rate)}
                                        </span>
                                    ),
                                },
                            ]}
                        />
                    </Panel>
                    <div className="grid items-start gap-4 *:min-w-0 xl:grid-cols-2">
                        {report.sections.length > 1 && (
                            <Panel title={t('attendance.bySection')}>
                                <CountTable
                                    label={t('attendance.bySection')}
                                    first={t('classwork.section')}
                                    rows={report.sections}
                                />
                            </Panel>
                        )}
                        {report.sessions.length > 1 && (
                            <Panel title={t('attendance.report.sessions')}>
                                <CountTable
                                    label={t('attendance.report.sessions')}
                                    first={t('attendance.session')}
                                    rows={report.sessions}
                                />
                            </Panel>
                        )}
                        {report.trend.length > 1 && (
                            <Panel
                                title={t(
                                    report.by_month
                                        ? 'attendance.months'
                                        : 'attendance.trend',
                                )}
                            >
                                <ul className="grid gap-2">
                                    {report.trend.map((one) => (
                                        <li
                                            key={one.period}
                                            className="grid grid-cols-[7.5rem_1fr_3.5rem] items-center gap-3 text-sm"
                                        >
                                            <span>
                                                {report.by_month
                                                    ? monthName(
                                                          one.period,
                                                          locale,
                                                      )
                                                    : formatDate(
                                                          one.period,
                                                          locale,
                                                      )}
                                            </span>
                                            <span
                                                aria-hidden="true"
                                                className="h-2.5 overflow-hidden rounded-full bg-muted"
                                            >
                                                <span
                                                    className="block h-full rounded-full bg-brand"
                                                    style={{
                                                        width: `${one.rate ?? 0}%`,
                                                    }}
                                                />
                                            </span>
                                            <span className="text-end font-semibold tabular-nums">
                                                {words.percent(one.rate)}
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            </Panel>
                        )}
                        <Panel title={t('classReport.absences')}>
                            {report.absences.length === 0 ? (
                                <p className="py-3 text-sm text-muted-foreground">
                                    {t('attendance.nobody')}
                                </p>
                            ) : (
                                <>
                                    <ul className="max-h-96 divide-y divide-border overflow-y-auto text-sm">
                                        {report.absences.map((one, index) => (
                                            <li
                                                key={index}
                                                className="flex flex-wrap items-baseline justify-between gap-x-3 py-2"
                                            >
                                                <bdi className="font-medium">
                                                    {one.name}
                                                </bdi>
                                                <span className="text-xs text-muted-foreground">
                                                    {formatDate(
                                                        one.date,
                                                        locale,
                                                    )}{' '}
                                                    · <bdi>{one.session}</bdi>
                                                </span>
                                            </li>
                                        ))}
                                    </ul>
                                    {report.absences_left > 0 && (
                                        <p
                                            className={`${cardClass} mt-2 !p-3 text-sm`}
                                        >
                                            {t('classReport.more', {
                                                count: n(report.absences_left),
                                            })}
                                        </p>
                                    )}
                                </>
                            )}
                        </Panel>
                    </div>
                </>
            )}
        </AttendancePage>
    );
}

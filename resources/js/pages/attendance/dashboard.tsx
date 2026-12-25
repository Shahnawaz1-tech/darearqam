import { Head, Link, usePage } from '@inertiajs/react';
import {
    CalendarOff,
    CircleHelp,
    Clock3,
    GraduationCap,
    Percent,
    UserCheck,
    UserMinus,
    Users,
    UserX,
} from 'lucide-react';
import type { ReactNode } from 'react';
import { StatCard } from '@/components/admin/stat-card';
import { Change } from '@/components/attendance/change';
import {
    RateBars,
    RateChart,
    type Point,
} from '@/components/attendance/rate-chart';
import {
    AttendanceFilters,
    AttendancePage,
    PlaceState,
    placeName,
    useAttendanceWords,
} from '@/components/attendance/shared';
import type {
    Choices,
    Counts,
    FilterValues,
    Place,
    Session,
} from '@/components/attendance/types';
import { formatDateTime } from '@/components/classwork/shared';
import { formatDate } from '@/components/exams/shared';
import { Panel, Pill, Table, monthName } from '@/components/finance/shared';
import { address } from '@/components/miqdar/words';
import { Button } from '@/components/ui/button';
import { useRefresh } from '@/hooks/use-refresh';
import { useI18n } from '@/lib/i18n';

type Named = { id: number; name: string; place: string; value: number };
type Props = {
    day: {
        students: Counts;
        classes: (Counts & { id: number; name: string })[];
        sections: (Counts & {
            id: number;
            class_id: number;
            name: string;
            class: string | null;
        })[];
    };
    staffDay: { teachers: Counts; staff: Counts } | null;
    monthRate: number | null;
    periodRate: number | null;
    registers: {
        session: string;
        places: Place[];
        teachers: {
            id: number;
            name: string;
            registers: number;
            missing: number;
            students: number;
            marked: number;
        }[];
        missing: number;
    };
    trend: Point[];
    months: Point[];
    attention: {
        days: number;
        limits: {
            absent: number;
            late: number;
            consecutive: number;
            low: number | null;
        };
        absent: Named[];
        late: Named[];
        consecutive: Named[];
        low: Named[];
    };
    recent: {
        key: string;
        kind: 'student' | 'staff';
        name: string | null;
        date: string;
        session: string;
        from: string | null;
        to: string;
        source: string | null;
        by: string | null;
        at: string | null;
    }[];
    waiting: { leave: number; staff_leave: number | null; corrections: number };
    dayOff: string | null;
    today: string;
    now: string;
    sessions: Session[];
    filters: FilterValues;
    choices: Choices;
    isOffice: boolean;
    base: string;
};

export default function AttendanceDashboard({
    day,
    staffDay,
    monthRate,
    periodRate,
    registers,
    trend,
    months,
    attention,
    recent,
    waiting,
    dayOff,
    today,
    now,
    sessions,
    filters,
    choices,
    isOffice,
    base,
}: Props) {
    const { t, n, locale } = useI18n();
    const words = useAttendanceWords();
    const can = usePage().props.auth.can as Partial<Record<string, boolean>>;
    // Scans, saved registers, synced phones and answers show up without a reload.
    useRefresh(60000, [
        'day',
        'staffDay',
        'monthRate',
        'registers',
        'recent',
        'waiting',
        'attention',
        'now',
    ]);
    const { students } = day;
    const shortDay = (date: string) =>
        new Intl.DateTimeFormat(locale === 'en' ? 'en-PK' : `${locale}-PK`, {
            day: 'numeric',
            month: 'short',
            numberingSystem: 'latn',
            calendar: 'gregory',
        }).format(new Date(`${date}T00:00:00`));
    const session = sessions.find((one) => one.key === registers.session);
    const missing = registers.places.filter(
        (place) => place.state === 'none' || place.state === 'partial',
    );
    const report = (name: string) =>
        address(`${base}/reports`, {
            report: name,
            from: filters.from,
            to: filters.to,
            class: filters.class,
            section: filters.section,
            department: filters.department,
            branch: filters.branch,
            year: filters.year,
        });
    const leaveUrl = isOffice
        ? '/admin/leave-requests'
        : '/teacher/leave-requests';

    return (
        <AttendancePage
            title={t('attendance.dashboard')}
            hint={t('attendance.dashboardHint', {
                time: formatDateTime(now, locale),
            })}
            actions={
                <Button asChild>
                    <Link href={base}>{t('attendance.markNow')}</Link>
                </Button>
            }
        >
            <Head title={t('attendance.dashboard')} />
            <AttendanceFilters
                url={`${base}/dashboard`}
                values={filters}
                choices={choices}
                sessions={sessions}
            />
            {dayOff !== null && (
                <p
                    role="status"
                    className="rounded-2xl border border-info-border bg-info-soft p-3 text-sm text-info-ink"
                >
                    {dayOff === ''
                        ? t('attendance.weeklyOff', {
                              date: formatDate(filters.to, locale),
                          })
                        : t('attendance.holiday', {
                              date: formatDate(filters.to, locale),
                              name: dayOff,
                          })}
                </p>
            )}

            <section aria-labelledby="attendance-day" className="grid gap-3">
                <h2 id="attendance-day" className="text-lg font-semibold">
                    {filters.to === today
                        ? t('attendance.todayTitle')
                        : formatDate(filters.to, locale)}
                </h2>
                <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                    <StatCard
                        label={t('attendance.activeStudents')}
                        value={n(students.people)}
                        icon={GraduationCap}
                    />
                    <StatCard
                        label={words.status('present')}
                        value={n(students.present)}
                        icon={UserCheck}
                        tone="success"
                    />
                    <StatCard
                        label={words.status('absent')}
                        value={n(students.absent)}
                        icon={UserX}
                        tone="danger"
                    />
                    <StatCard
                        label={words.status('late')}
                        value={n(students.late)}
                        icon={Clock3}
                        tone="warning"
                    />
                    <StatCard
                        label={words.status('half_day')}
                        value={n(students.half_day)}
                        icon={UserMinus}
                        tone="info"
                    />
                    <StatCard
                        label={t('attendance.leaveExcused')}
                        value={n(students.leave + students.excused)}
                        icon={CalendarOff}
                        tone="iris"
                    />
                    <StatCard
                        label={t('attendance.notMarked')}
                        value={n(students.unmarked)}
                        icon={CircleHelp}
                        tone={students.unmarked > 0 ? 'warning' : 'success'}
                        hint={t('attendance.ofExpected', {
                            count: n(students.expected),
                        })}
                    />
                    <StatCard
                        label={t('attendance.rateDay')}
                        value={words.percent(students.percentage)}
                        icon={Percent}
                        progress={students.percentage}
                        hint={t('attendance.rateMonth', {
                            percent: words.percent(monthRate),
                        })}
                    />
                </div>
                <p className="text-xs text-muted-foreground">
                    {t('attendance.countsHint')}
                </p>
            </section>

            {staffDay && (
                <div className="grid gap-4 lg:grid-cols-2">
                    <StaffPanel
                        title={t('attendance.view.teachers')}
                        counts={staffDay.teachers}
                        href={address(base, {
                            view: 'teachers',
                            date: filters.to,
                        })}
                    />
                    <StaffPanel
                        title={t('attendance.view.staff')}
                        counts={staffDay.staff}
                        href={address(base, {
                            view: 'staff',
                            date: filters.to,
                        })}
                    />
                </div>
            )}

            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <Waiting
                    href={address(leaveUrl, { status: 'pending' })}
                    label={t('attendance.waitingLeave')}
                    count={waiting.leave}
                />
                {waiting.staff_leave !== null && (
                    <Waiting
                        href={address(leaveUrl, {
                            status: 'pending',
                            people: 'staff',
                        })}
                        label={t('attendance.waitingStaffLeave')}
                        count={waiting.staff_leave}
                    />
                )}
                <Waiting
                    href={`${base}/corrections`}
                    label={t('attendance.waitingCorrections')}
                    count={waiting.corrections}
                />
                <Waiting
                    href={address(base, {
                        date: filters.to,
                        session: registers.session,
                    })}
                    label={t('attendance.missingRegisters', {
                        session: session?.name ?? '',
                    })}
                    count={registers.missing}
                />
            </div>

            <div className="grid items-start gap-4 lg:grid-cols-2">
                <Panel
                    title={t('attendance.trend')}
                    hint={t('attendance.trendHint', {
                        percent: words.percent(periodRate),
                    })}
                >
                    <RateChart
                        points={trend}
                        label={t('attendance.trend')}
                        name={shortDay}
                        empty={t('attendance.noRecords')}
                    />
                </Panel>
                <Panel
                    title={t('attendance.months')}
                    hint={t('attendance.monthsHint')}
                >
                    <RateChart
                        points={months}
                        label={t('attendance.months')}
                        name={(month) => monthName(month, locale)}
                        empty={t('attendance.noRecords')}
                    />
                </Panel>
                <Panel
                    title={t('attendance.byClass')}
                    actions={<More href={report('classes')} />}
                >
                    <RateBars
                        rows={day.classes}
                        empty={t('attendance.noClasses')}
                    />
                </Panel>
                <Panel
                    title={t('attendance.bySection')}
                    actions={<More href={report('sections')} />}
                >
                    <RateBars
                        rows={day.sections.map((section) => ({
                            ...section,
                            name: section.class ?? '',
                            note: section.name,
                        }))}
                        empty={t('attendance.noSections')}
                    />
                </Panel>
            </div>

            <div className="grid items-start gap-4 lg:grid-cols-2">
                <Panel
                    title={t('attendance.missingTitle', {
                        session: session?.name ?? '',
                    })}
                    hint={t('attendance.missingHint')}
                >
                    {missing.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            {t('attendance.boardDone')}
                        </p>
                    ) : (
                        <ul className="max-h-96 divide-y divide-border overflow-y-auto text-sm">
                            {missing.map((place) => (
                                <li
                                    key={`${place.class_id}-${place.section_id}`}
                                    className="flex flex-wrap items-center justify-between gap-2 py-2"
                                >
                                    <Link
                                        href={address(base, {
                                            date: filters.to,
                                            session: registers.session,
                                            class_id: String(place.class_id),
                                            section_id: String(
                                                place.section_id ?? '',
                                            ),
                                        })}
                                        className="min-w-0 font-medium break-words underline-offset-4 hover:underline"
                                    >
                                        <bdi>{placeName(place)}</bdi>
                                    </Link>
                                    <span className="flex items-center gap-2 text-muted-foreground">
                                        <bdi className="tabular-nums">
                                            {n(place.marked)} /{' '}
                                            {n(place.students)}
                                        </bdi>
                                        <PlaceState state={place.state} />
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                </Panel>
                <Panel
                    title={t('attendance.byTeacher')}
                    hint={t('attendance.byTeacherHint')}
                >
                    {registers.teachers.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            {t('attendance.noTeachers')}
                        </p>
                    ) : (
                        <Table
                            label={t('attendance.byTeacher')}
                            rows={registers.teachers}
                            columns={[
                                {
                                    label: t('academics.teacher'),
                                    main: true,
                                    cell: (row) => <bdi>{row.name}</bdi>,
                                },
                                {
                                    label: t('attendance.registers'),
                                    amount: true,
                                    cell: (row) => n(row.registers),
                                },
                                {
                                    label: t('attendance.markedOf'),
                                    amount: true,
                                    cell: (row) => (
                                        <bdi>
                                            {n(row.marked)} / {n(row.students)}
                                        </bdi>
                                    ),
                                },
                                {
                                    label: t('attendance.stateOf'),
                                    cell: (row) =>
                                        row.missing === 0 ? (
                                            <Pill tone="good">
                                                {t('attendance.complete')}
                                            </Pill>
                                        ) : (
                                            <Pill tone="wait">
                                                {t('attendance.missingCount', {
                                                    count: n(row.missing),
                                                })}
                                            </Pill>
                                        ),
                                },
                            ]}
                        />
                    )}
                </Panel>
            </div>

            <div className="grid items-start gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <Attention
                    title={t('attendance.oftenAbsent')}
                    hint={t('attendance.atLeast', {
                        count: n(attention.limits.absent),
                        days: n(attention.days),
                    })}
                    rows={attention.absent}
                    show={(value) => n(value)}
                    href={report('absence')}
                />
                <Attention
                    title={t('attendance.oftenLate')}
                    hint={t('attendance.atLeast', {
                        count: n(attention.limits.late),
                        days: n(attention.days),
                    })}
                    rows={attention.late}
                    show={(value) => n(value)}
                    href={report('late')}
                />
                <Attention
                    title={t('attendance.inARow')}
                    hint={t('attendance.inARowHint', {
                        count: n(attention.limits.consecutive),
                    })}
                    rows={attention.consecutive}
                    show={(value) => n(value)}
                    href={report('consecutive')}
                />
                <Attention
                    title={t('attendance.low')}
                    hint={
                        attention.limits.low === null
                            ? t('attendance.lowNotSet')
                            : t('attendance.lowHint', {
                                  percent: words.percent(attention.limits.low),
                              })
                    }
                    rows={attention.low}
                    show={(value) => words.percent(value)}
                    href={report('percentage')}
                    extra={
                        attention.limits.low === null &&
                        can['branding.update'] && (
                            <Link
                                href="/admin/settings/attendance-alerts"
                                className="text-sm font-medium text-brand-ink underline-offset-4 hover:underline"
                            >
                                {t('attendance.setLimit')}
                            </Link>
                        )
                    }
                />
            </div>

            <Panel
                title={t('attendance.recent')}
                actions={<More href={`${base}/history`} />}
            >
                {recent.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        {t('attendance.noRecords')}
                    </p>
                ) : (
                    <ul className="divide-y divide-border text-sm">
                        {recent.map((change) => (
                            <li
                                key={change.key}
                                className="flex flex-wrap items-center justify-between gap-2 py-2"
                            >
                                <div className="min-w-0">
                                    <p className="font-medium break-words">
                                        <bdi>{change.name ?? '—'}</bdi>{' '}
                                        {change.kind === 'staff' && (
                                            <Pill tone="quiet">
                                                {t('attendance.staffMember')}
                                            </Pill>
                                        )}
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        {formatDate(change.date, locale)} ·{' '}
                                        <bdi>{change.session}</bdi> ·{' '}
                                        {words.source(change.source)} ·{' '}
                                        <bdi>{change.by ?? '—'}</bdi>
                                        {change.at &&
                                            ` · ${formatDateTime(change.at, locale)}`}
                                    </p>
                                </div>
                                <Change from={change.from} to={change.to} />
                            </li>
                        ))}
                    </ul>
                )}
            </Panel>
        </AttendancePage>
    );
}

function More({ href }: { href: string }) {
    const { t } = useI18n();

    return (
        <Button asChild size="sm" variant="ghost">
            <Link href={href}>{t('attendance.more')}</Link>
        </Button>
    );
}

function Waiting({
    href,
    label,
    count,
}: {
    href: string;
    label: string;
    count: number;
}) {
    const { n } = useI18n();

    return (
        <Link
            href={href}
            className="flex min-h-14 items-center justify-between gap-3 rounded-2xl border border-border bg-card px-4 py-3 text-sm font-medium hover:border-brand/30 focus-visible:outline-2 focus-visible:outline-brand"
        >
            <span className="min-w-0 break-words">{label}</span>
            <span
                className={`text-xl font-bold tabular-nums ${count > 0 ? 'text-warning-ink' : 'text-muted-foreground'}`}
            >
                {n(count)}
            </span>
        </Link>
    );
}

function StaffPanel({
    title,
    counts,
    href,
}: {
    title: string;
    counts: Counts;
    href: string;
}) {
    const { t, n } = useI18n();
    const words = useAttendanceWords();
    const cells: [string, ReactNode][] = [
        [t('attendance.active'), n(counts.people)],
        [words.status('present'), n(counts.present)],
        [words.status('absent'), n(counts.absent)],
        [words.status('late'), n(counts.late)],
        [words.status('half_day'), n(counts.half_day)],
        [t('attendance.leaveExcused'), n(counts.leave + counts.excused)],
        [t('attendance.notMarked'), n(counts.unmarked)],
        [t('attendance.rate'), words.percent(counts.percentage)],
    ];

    return (
        <Panel
            title={title}
            actions={
                <Button asChild size="sm" variant="ghost">
                    <Link href={href}>
                        <Users className="size-4" aria-hidden="true" />
                        {t('attendance.openRegister')}
                    </Link>
                </Button>
            }
        >
            <dl className="grid grid-cols-2 gap-x-4 gap-y-2 text-sm sm:grid-cols-4">
                {cells.map(([label, value]) => (
                    <div key={label}>
                        <dt className="text-xs text-muted-foreground">
                            {label}
                        </dt>
                        <dd className="text-lg font-bold tabular-nums">
                            {value}
                        </dd>
                    </div>
                ))}
            </dl>
        </Panel>
    );
}

function Attention({
    title,
    hint,
    rows,
    show,
    href,
    extra,
}: {
    title: string;
    hint: string;
    rows: Named[];
    show: (value: number) => string;
    href: string;
    extra?: ReactNode;
}) {
    const { t } = useI18n();

    return (
        <Panel title={title} hint={hint}>
            {rows.length === 0 ? (
                extra || (
                    <p className="text-sm text-muted-foreground">
                        {t('attendance.nobody')}
                    </p>
                )
            ) : (
                <>
                    <ul className="divide-y divide-border text-sm">
                        {rows.map((row) => (
                            <li
                                key={row.id}
                                className="flex items-baseline justify-between gap-3 py-2"
                            >
                                <span className="min-w-0 break-words">
                                    <bdi className="font-medium">
                                        {row.name}
                                    </bdi>
                                    <bdi className="block text-xs text-muted-foreground">
                                        {row.place}
                                    </bdi>
                                </span>
                                <span className="font-bold tabular-nums">
                                    {show(row.value)}
                                </span>
                            </li>
                        ))}
                    </ul>
                    <Link
                        href={href}
                        className="text-sm font-medium text-brand-ink underline-offset-4 hover:underline"
                    >
                        {t('attendance.more')}
                    </Link>
                </>
            )}
        </Panel>
    );
}

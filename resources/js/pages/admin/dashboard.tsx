import { Head, Link, router, usePage } from '@inertiajs/react';
import { CalendarCheck, UserPlus, Wallet } from 'lucide-react';
import { ViewTabs } from '@/components/academics/view-tabs';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import {
    SetupChecklist,
    type SetupStep,
} from '@/components/admin/setup-checklist';
import { RateChart, type Point } from '@/components/attendance/rate-chart';
import type { Option } from '@/components/classwork/shared';
import {
    Lines,
    Nothing,
    Open,
    Panels,
    ToDoPanel,
} from '@/components/dashboard/parts';
import { formatDate, inputClass } from '@/components/exams/shared';
import {
    Money,
    Panel,
    Pill,
    Stat,
    Stats,
    useMoney,
} from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { useRefresh } from '@/hooks/use-refresh';
import { useNavigation } from '@/hooks/use-navigation';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import { dashboard } from '@/routes/admin';
import { dashboard as attendanceOverview } from '@/routes/admin/attendance';
import { show as showClass } from '@/routes/admin/classes';
import { show as showExam } from '@/routes/admin/exams';
import { show as showStudent } from '@/routes/admin/students';
import type { Permission } from '@/types';

type Props = {
    tenantName: string;
    userName: string;
    todayDate: string;
    /** First steps of a new madrasa; null once done or hidden. */
    setup: SetupStep[] | null;
    hasDemo: boolean;
    academicSessions: Option[];
    branches: Option[];
    filters: {
        academic_session_id: string;
        branch_id: string;
        attendance_period: 'week' | 'month';
    };
    stats: {
        totalStudents: number;
        activeStudents: number;
        admittedThisMonth: number;
        hifzStudents: number;
        nazraStudents: number;
        totalClasses: number;
        totalSections: number;
        totalBranches: number;
        totalTeachers: number;
        /** Null until somebody is marked. */
        staffPresentToday: number | null;
        presentToday: number;
        absentToday: number;
        lateToday: number;
        attendanceRate: number | null;
        /** Only for who may see fees. */
        feeTotal?: number;
        feeCollected?: number;
        feeOutstanding?: number;
        overdueCount?: number;
        overdueAmount?: number;
    };
    tasks: { key: string; count: number; href: string }[];
    attendanceTrend: Point[];
    classes: (Option & { student_count: number })[];
    students: {
        id: number;
        name: string;
        class_name: string | null;
        number: string | null;
        admitted_on: string | null;
        status: string;
    }[];
    upcomingExams: {
        id: number;
        title: string;
        class_name: string | null;
        date: string | null;
    }[];
    notices: { id: number; title: string; date: string | null }[];
    recentPayments:
        | {
              id: number;
              student: string | null;
              class_name: string | null;
              amount: number;
              date: string | null;
          }[]
        | null;
};

export default function AdminDashboard(props: Props) {
    const { t, n, locale } = useI18n();
    const can = usePage().props.auth.can as Partial<
        Record<Permission, boolean>
    >;
    useRefresh(60000, ['stats', 'tasks', 'attendanceTrend']);

    return (
        <>
            <Head title={t('dash.title')} />
            <AdminPageContent>
                <AdminPageHeader
                    title={t('teacherHome.welcome', { name: props.userName })}
                    description={`\u2068${props.tenantName}\u2069 · \u2068${formatDate(props.todayDate, locale)}\u2069`}
                    actions={
                        <>
                            {can['fees.view'] && (
                                <Button asChild variant="outline">
                                    <Link href="/admin/fees">
                                        <Wallet aria-hidden="true" />
                                        {t('nav.fees')}
                                    </Link>
                                </Button>
                            )}
                            {can['attendance.view'] && (
                                <Button asChild variant="outline">
                                    <Link href="/admin/attendance">
                                        <CalendarCheck aria-hidden="true" />
                                        {t('teacherHome.markAttendance')}
                                    </Link>
                                </Button>
                            )}
                            {can['admission.manage'] && (
                                <Button asChild>
                                    <Link href="/admin/admission">
                                        <UserPlus aria-hidden="true" />
                                        {t('dash.addStudent')}
                                    </Link>
                                </Button>
                            )}
                        </>
                    }
                />
                {props.hasDemo && (
                    <p className="rounded-xl bg-warning-soft px-4 py-3 text-sm text-warning-ink">
                        <strong>{t('dashboard.demoDataActive')}</strong>{' '}
                        {t('dashboard.theseRecordsAreSampleData')}{' '}
                        <Link
                            href="/admin/settings/demo-data"
                            className="font-medium underline underline-offset-4"
                        >
                            {t('dashboard.removeFromSettingsDemoData')}
                        </Link>
                    </p>
                )}
                {props.setup && <SetupChecklist steps={props.setup} />}
                <Filters {...props} />
                <Figures stats={props.stats} />
                <QuickAccess />

                <Panels>
                    <ToDoPanel
                        tasks={props.tasks.map((task) => ({
                            key: task.key,
                            label: t(
                                `adminHome.do.${task.key}` as TranslationKey,
                                { count: n(task.count) },
                            ),
                            href: task.href,
                        }))}
                    />
                    <Attendance {...props} />
                    <Classes classes={props.classes} />
                    <Panel
                        title={t('dash.recentAdmissions')}
                        actions={<Open href="/admin/students" />}
                    >
                        <Lines
                            items={props.students}
                            empty={t('dash.noStudents')}
                            href={(student) => showStudent.url(student.id)}
                            title={(student) => student.name}
                            text={(student) => (
                                <Facts
                                    items={[
                                        student.class_name ??
                                            t('parent.noClass'),
                                        student.number,
                                        formatDate(student.admitted_on, locale),
                                    ]}
                                />
                            )}
                            end={(student) =>
                                student.status === 'pending_admission' && (
                                    <Pill tone="wait">
                                        {t('applications.status.pending')}
                                    </Pill>
                                )
                            }
                        />
                    </Panel>
                    {props.recentPayments && (
                        <Panel
                            title={t('dash.recentPayments')}
                            actions={<Open href="/admin/fees" />}
                        >
                            <Lines
                                items={props.recentPayments}
                                empty={t('dash.noPayments')}
                                title={(payment) => payment.student ?? '—'}
                                text={(payment) => (
                                    <Facts
                                        items={[
                                            payment.class_name,
                                            formatDate(payment.date, locale),
                                        ]}
                                    />
                                )}
                                end={(payment) => (
                                    <Money
                                        value={payment.amount}
                                        className="font-semibold"
                                    />
                                )}
                            />
                        </Panel>
                    )}
                    <Panel
                        title={t('parent.nextExams')}
                        actions={<Open href="/admin/exams" />}
                    >
                        <Lines
                            items={props.upcomingExams}
                            empty={t('exams.noneAhead')}
                            href={(exam) => showExam.url(exam.id)}
                            title={(exam) => exam.title}
                            text={(exam) => (
                                <Facts
                                    items={[
                                        exam.class_name,
                                        formatDate(exam.date, locale),
                                    ]}
                                />
                            )}
                        />
                    </Panel>
                    <Panel
                        title={t('nav.notices')}
                        actions={<Open href="/admin/notices" />}
                    >
                        <Lines
                            items={props.notices}
                            empty={t('teacherHome.noNotices')}
                            title={(notice) => notice.title}
                            text={(notice) => formatDate(notice.date, locale)}
                        />
                    </Panel>
                </Panels>
            </AdminPageContent>
        </>
    );
}

/** Shortcuts use the same available pages as the administration sidebar. */
function QuickAccess() {
    const { t } = useI18n();
    const { groups } = useNavigation();
    const shortcuts = groups
        .filter((group) => ['admissions', 'academics', 'students', 'attendance', 'exams', 'finance'].includes(group.key))
        .filter((group) => group.items.length > 0);

    if (!shortcuts.length) return null;

    return (
        <section aria-labelledby="admin-quick-access" className="space-y-3">
            <h2 id="admin-quick-access" className="text-lg font-semibold tracking-tight">
                {t('dashboard.quickAccess')}
            </h2>
            <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-6">
                {shortcuts.map((group) => (
                    <Link
                        key={group.key}
                        href={group.items[0].href}
                        className="flex min-h-24 flex-col items-start justify-center gap-2 rounded-xl border bg-card p-3 text-sm font-semibold shadow-sm transition-colors hover:border-brand hover:bg-subtle focus-visible:outline-2 focus-visible:outline-brand"
                    >
                        <span className="flex size-9 items-center justify-center rounded-lg bg-(--brand-soft) text-brand-ink">
                            <group.icon aria-hidden className="size-5" />
                        </span>
                        <span>{t(group.label)}</span>
                    </Link>
                ))}
            </div>
        </section>
    );
}

function Facts({ items }: { items: (string | null)[] }) {
    return items
        .filter((item) => item !== null && item !== '')
        .map((item, index) => (
            <span key={index}>
                {index > 0 && ' · '}
                <bdi>{item}</bdi>
            </span>
        ));
}

/** Which branch and year the whole page is about. Hidden while there is no choice. */
function Filters({
    academicSessions,
    branches,
    filters,
}: Pick<Props, 'academicSessions' | 'branches' | 'filters'>) {
    const { t } = useI18n();
    const choose = (changed: Partial<Props['filters']>) =>
        router.get(
            dashboard.url(),
            { ...filters, ...changed },
            { preserveScroll: true, preserveState: true, replace: true },
        );
    if (branches.length < 2 && academicSessions.length < 2) return null;

    return (
        <div className="grid gap-3 sm:flex sm:flex-wrap">
            {branches.length > 1 && (
                <label className="text-sm font-medium sm:w-56">
                    <span className="mb-1 block">{t('academics.branch')}</span>
                    <select
                        className={inputClass}
                        value={filters.branch_id}
                        onChange={(event) =>
                            choose({ branch_id: event.target.value })
                        }
                    >
                        <option value="">{t('dash.allBranches')}</option>
                        {branches.map((branch) => (
                            <option key={branch.id} value={branch.id}>
                                {branch.name}
                            </option>
                        ))}
                    </select>
                </label>
            )}
            {academicSessions.length > 1 && (
                <label className="text-sm font-medium sm:w-56">
                    <span className="mb-1 block">
                        {t('academics.session')}
                    </span>
                    <select
                        className={inputClass}
                        value={filters.academic_session_id}
                        onChange={(event) =>
                            choose({ academic_session_id: event.target.value })
                        }
                    >
                        {academicSessions.map((session) => (
                            <option key={session.id} value={session.id}>
                                {session.name}
                            </option>
                        ))}
                    </select>
                </label>
            )}
        </div>
    );
}

function Figures({ stats }: Pick<Props, 'stats'>) {
    const { t, n } = useI18n();
    const money = useMoney();
    const { attendanceRate, feeCollected, feeTotal, overdueAmount } = stats;

    return (
        <Stats>
            <Stat
                label={t('dash.activeStudents')}
                value={n(stats.activeStudents)}
                hint={
                    stats.admittedThisMonth > 0
                        ? t('dash.newThisMonth', {
                              n: n(stats.admittedThisMonth),
                          })
                        : t('adminHome.ofAll', { n: n(stats.totalStudents) })
                }
                href="/admin/students"
            />
            <Stat
                label={t('teacherHome.attendanceToday')}
                value={
                    attendanceRate === null ? '—' : `${n(attendanceRate)}%`
                }
                hint={
                    attendanceRate === null
                        ? t('dash.notMarked')
                        : t('adminHome.absentLate', {
                              absent: n(stats.absentToday),
                              late: n(stats.lateToday),
                          })
                }
                href={attendanceOverview.url()}
            />
            <Stat
                label={t('adminHome.staff')}
                value={n(stats.totalTeachers)}
                hint={
                    stats.staffPresentToday === null
                        ? t('dash.notMarked')
                        : t('dash.staffPresent', {
                              n: n(stats.staffPresentToday),
                          })
                }
                href="/admin/staff"
            />
            <Stat
                label={t('dash.classes')}
                value={n(stats.totalClasses)}
                hint={[
                    t('dash.sections', { n: n(stats.totalSections) }),
                    ...(stats.totalBranches > 1
                        ? [t('dash.branches', { n: n(stats.totalBranches) })]
                        : []),
                ].join(' · ')}
                href="/admin/classes"
            />
            <Stat
                label={t('dash.hifzStudents')}
                value={n(stats.hifzStudents)}
                href="/admin/hifz"
            />
            <Stat
                label={t('dash.nazraStudents')}
                value={n(stats.nazraStudents)}
                href="/admin/hifz"
            />
            {feeCollected !== undefined && feeTotal !== undefined && (
                <Stat
                    label={t('adminHome.feesThisMonth')}
                    value={<Money value={feeCollected} />}
                    hint={
                        feeTotal > 0
                            ? t('dash.ofDue', { n: money(feeTotal) })
                            : t('adminHome.noBills')
                    }
                    bar={
                        feeTotal > 0
                            ? Math.min(100, (feeCollected / feeTotal) * 100)
                            : undefined
                    }
                    href="/admin/fees"
                />
            )}
            {overdueAmount !== undefined && (
                <Stat
                    label={t('dash.overdueFees')}
                    value={<Money value={overdueAmount} />}
                    tone={overdueAmount > 0 ? 'bad' : 'plain'}
                    hint={t('adminHome.overdueOf', {
                        n: n(stats.overdueCount ?? 0),
                        amount: money(stats.feeOutstanding ?? 0),
                    })}
                    href="/admin/fees?status=overdue"
                />
            )}
        </Stats>
    );
}

function Attendance({
    attendanceTrend,
    filters,
}: Pick<Props, 'attendanceTrend' | 'filters'>) {
    const { t, locale } = useI18n();
    const period = (key: 'week' | 'month', label: TranslationKey) => ({
        key,
        label: t(label),
        href: dashboard.url({ query: { ...filters, attendance_period: key } }),
        active: filters.attendance_period === key,
    });

    return (
        <Panel
            title={t('nav.attendance')}
            actions={<Open href={attendanceOverview.url()} />}
        >
            <ViewTabs
                label={t('dash.attendancePeriod')}
                items={[
                    period('week', 'adminHome.sevenDays'),
                    period('month', 'dash.thisMonth'),
                ]}
            />
            <RateChart
                points={attendanceTrend}
                label={t('nav.attendance')}
                name={(day) => formatDate(day, locale)}
                empty={t('adminHome.noAttendance')}
            />
        </Panel>
    );
}

/** The largest classes, all on the same scale. */
function Classes({ classes }: Pick<Props, 'classes'>) {
    const { t, n } = useI18n();
    const shown = classes
        .filter((item) => item.student_count > 0)
        .slice(0, 8);
    const most = Math.max(1, ...shown.map((item) => item.student_count));

    return (
        <Panel
            title={t('dash.classDistribution')}
            actions={<Open href="/admin/classes" />}
        >
            {shown.length === 0 ? (
                <Nothing>{t('adminHome.noClasses')}</Nothing>
            ) : (
                <ul className="grid gap-3 text-sm">
                    {shown.map((item) => (
                        <li key={item.id}>
                            <div className="mb-1 flex items-baseline justify-between gap-3">
                                <Link
                                    href={showClass.url(item.id)}
                                    className="min-w-0 font-medium break-words underline-offset-4 hover:text-brand-ink hover:underline"
                                >
                                    <bdi>{item.name}</bdi>
                                </Link>
                                <span className="font-semibold tabular-nums">
                                    {n(item.student_count)}
                                </span>
                            </div>
                            <span
                                aria-hidden="true"
                                className="block h-2 rounded-sm bg-subtle"
                            >
                                <span
                                    className="block h-2 rounded-e-sm bg-chart-1"
                                    style={{
                                        width: `${(item.student_count / most) * 100}%`,
                                    }}
                                />
                            </span>
                        </li>
                    ))}
                </ul>
            )}
        </Panel>
    );
}

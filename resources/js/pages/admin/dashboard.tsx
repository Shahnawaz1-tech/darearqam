import { useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowRight,
    BarChart3,
    Bell,
    BookOpen,
    BookMarked,
    CalendarCheck,
    CalendarX,
    Download,
    Filter,
    GraduationCap,
    MoreHorizontal,
    Plus,
    Search,
    Settings,
    UserCheck,
    UserPlus,
    UserRound,
    Users,
    Wallet,
    Zap,
} from 'lucide-react';
import type { SetupStep } from '@/components/admin/setup-checklist';
import { SetupChecklist } from '@/components/admin/setup-checklist';
import { StatCard } from '@/components/admin/stat-card';
import { MobileAdminDashboard } from '@/components/mobile/screens/MobileAdminDashboard';
import { useIsMobile } from '@/hooks/use-mobile';
import { useI18n } from '@/lib/i18n';
import type { Permission } from '@/types';

/* ─── Types ─────────────────────────────────────────────────────── */
interface StudentRow {
    id: number;
    name: string;
    admission_number: string | null;
    section_name: string | null;
    father_name: string;
    class_name: string;
    roll_number: string;
    admission_date: string;
    status: string;
}
interface ActivityItem {
    id: number | string;
    title: string;
    description: string;
    time: string;
    type: 'student' | 'attendance' | 'fee' | 'notice' | 'hifz';
    color: string;
}
interface Stats {
    totalStudents: number;
    activeStudents: number;
    inactiveStudents: number;
    pendingStudents?: number;
    totalClasses: number;
    totalTeachers: number;
    hifzStudents: number;
    nazraStudents: number;
    /** Teachers & staff marked present/late today; null when none marked yet. */
    staffPresentToday: number | null;
    totalSections: number;
    totalBranches: number;
    admittedThisMonth: number;
    admittedLastMonth: number;
    /** % change in admissions vs last month; null when last month had none. */
    studentGrowth: number | null;
    presentToday: number;
    absentToday: number;
    lateToday: number;
    feeTotal: number;
    feeCollected: number;
    feePending: number;
    feeOutstanding: number;
    overdueCount: number;
    overdueAmount: number;
}
interface Props extends Record<string, unknown> {
    /** First steps of a new madrasa; null once done or hidden. */
    setup: SetupStep[] | null;
    tenantName: string;
    userName: string;
    hasDemo: boolean;
    stats: Stats;
    students: StudentRow[];
    activities: ActivityItem[];
    attendanceTrend: {
        day: string;
        date: string;
        total: number;
        rate: number;
    }[];
    classes: { id: number; name: string; student_count?: number }[];
    academicSessions: {
        id: number;
        name: string;
        code: string;
        isCurrent: boolean;
    }[];
    currentAcademicSession: { id: number; name: string; code: string } | null;
    branches: { id: number; name: string }[];
    todayLabel: string;
    recentPayments: {
        id: number;
        student: string | null;
        class: string | null;
        amount: number;
        paid_at: string | null;
        receipt: string | null;
    }[];
    upcomingExams: { id: number; title: string; date: string | null }[];
    notices: {
        id: number;
        title: string;
        type: string;
        published_at: string | null;
    }[];
    filters: {
        academic_session_id?: string;
        branch_id?: string;
        class_id?: string;
        attendance_period?: string;
        attendance_session?: string;
        attendance_from?: string;
        attendance_to?: string;
    };
}

/* ─── Helpers ───────────────────────────────────────────────────── */
function StatusBadge({ status }: { status: string }) {
    const { t } = useI18n();
    const s = status.toLowerCase();
    if (s === 'active')
        return (
            <span className="inline-flex items-center gap-1.5 rounded-full bg-success-soft px-2.5 py-0.5 text-[11px] font-bold text-success-ink ring-1 ring-success-border">
                <span className="size-1.5 rounded-full bg-spring-green-600" />
                {t('mobile.active')}
            </span>
        );
    if (s === 'inactive')
        return (
            <span className="inline-flex items-center gap-1.5 rounded-full bg-danger-soft px-2.5 py-0.5 text-[11px] font-bold text-danger-ink ring-1 ring-danger-border">
                <span className="size-1.5 rounded-full bg-rose-500" />
                {t('mobile.inactive')}
            </span>
        );
    return (
        <span className="inline-flex items-center gap-1.5 rounded-full bg-warning-soft px-2.5 py-0.5 text-[11px] font-bold text-warning-ink ring-1 ring-warning-border">
            <span className="size-1.5 rounded-full bg-amber-500" />
            {t('applications.status.pending')}
        </span>
    );
}

/* ─── Main Component ─────────────────────────────────────────────── */
function AdminDashboardDesktop({
    tenantName,
    userName,
    hasDemo,
    stats,
    students = [],
    activities = [],
    attendanceTrend = [],
    classes = [],
    filters = {},
    academicSessions = [],
    branches = [],
    currentAcademicSession = null,
    todayLabel,
    recentPayments = [],
    upcomingExams = [],
    notices = [],
}: Props) {
    const [searchStudent, setSearchStudent] = useState('');
    const [selectedClass, setSelectedClass] = useState('all');
    const [selectedStatus, setSelectedStatus] = useState('all');
    const [academicSessionId, setAcademicSessionId] = useState(
        filters.academic_session_id ?? '',
    );
    const [branchId, setBranchId] = useState(filters.branch_id ?? '');
    const [dashboardClass, setDashboardClass] = useState(
        filters.class_id || 'all',
    );
    const [attendancePeriod, setAttendancePeriod] = useState(
        filters.attendance_period ?? 'week',
    );
    const [attendanceSession, setAttendanceSession] = useState(
        filters.attendance_session ?? 'all',
    );
    const [attendanceFrom, setAttendanceFrom] = useState(
        filters.attendance_from ?? '',
    );
    const [attendanceTo, setAttendanceTo] = useState(
        filters.attendance_to ?? '',
    );
    const page = usePage<{
        auth: { can: Partial<Record<Permission, boolean>> };
    }>();
    const can = page.props.auth?.can ?? {};
    const selectedSession = academicSessions.find(
        (session) => String(session.id) === academicSessionId,
    );
    const shownSessionName =
        selectedSession?.name ?? currentAcademicSession?.name;
    const { t, n, locale } = useI18n();

    const filteredStudents = students.filter((s) => {
        const q = searchStudent.toLowerCase();
        const matchesQuery =
            s.name.toLowerCase().includes(q) ||
            s.father_name.toLowerCase().includes(q) ||
            s.roll_number.toLowerCase().includes(q);
        const selectedClassName = classes.find(
            (c) => String(c.id) === dashboardClass,
        )?.name;
        const matchesClass =
            selectedClass === 'all' ||
            (selectedClassName ? s.class_name === selectedClassName : true);
        const matchesStatus =
            selectedStatus === 'all' ||
            s.status.toLowerCase() === selectedStatus.toLowerCase();
        return matchesQuery && matchesClass && matchesStatus;
    });

    function applyDashboardFilters() {
        visitDashboard();
    }

    function visitDashboard(
        overrides: Record<string, string | undefined> = {},
    ) {
        router.get(
            '/admin/dashboard',
            {
                ...(academicSessionId
                    ? { academic_session_id: academicSessionId }
                    : {}),
                ...(branchId ? { branch_id: branchId } : {}),
                ...(dashboardClass && dashboardClass !== 'all'
                    ? { class_id: dashboardClass }
                    : {}),
                attendance_period: attendancePeriod,
                attendance_session: attendanceSession,
                ...(attendancePeriod === 'custom'
                    ? {
                          attendance_from: attendanceFrom,
                          attendance_to: attendanceTo,
                      }
                    : {}),
                ...overrides,
            },
            { preserveScroll: true, replace: true },
        );
    }

    /* Attendance chart: real records only. Days with no attendance marked are
       shown as gaps, not as 0%, so the line never invents a value. */
    const trendData = attendanceTrend;
    const recordedDays = trendData.filter((d) => d.total > 0);
    const hasTrend = recordedDays.length > 0;
    const peak = recordedDays.reduce(
        (h, p) => (p.rate > h.rate ? p : h),
        recordedDays[0] ?? { day: '—', date: '', total: 0, rate: 0 },
    );

    const W = 300;
    const H = 110;
    const stepX = trendData.length > 1 ? (W - 20) / (trendData.length - 1) : 0;
    const svgPts = trendData
        .map((pt, i) => ({
            ...pt,
            x: trendData.length > 1 ? i * stepX + 10 : W / 2,
            y: H - (pt.rate / 100) * (H - 10) - 5,
        }))
        .filter((p) => p.total > 0);
    const linePath = svgPts
        .map((p, i) => `${i === 0 ? 'M' : 'L'}${p.x},${p.y}`)
        .join(' ');
    const areaPath =
        svgPts.length > 1
            ? `${linePath} L${svgPts[svgPts.length - 1].x},${H} L${svgPts[0].x},${H} Z`
            : '';
    const peakPt = svgPts.find((p) => p.date === peak.date);
    const dayLabel = (date: string, fallback: string) =>
        date
            ? new Intl.DateTimeFormat(locale === 'en' ? 'en-US' : `${locale}-PK`, {
                  weekday: 'short',
              }).format(new Date(`${date}T00:00:00`))
            : fallback;

    /* KPI figures (all from the server) */
    const markedToday =
        stats.presentToday + stats.absentToday + stats.lateToday;
    const attendanceRate =
        markedToday > 0
            ? Math.round(
                  ((stats.presentToday + stats.lateToday) / markedToday) * 100,
              )
            : null;
    const feeProgress =
        stats.feeTotal > 0
            ? Math.round((stats.feeCollected / stats.feeTotal) * 100)
            : null;
    const growth = stats.studentGrowth;

    /* Donut */
    const C = 238.76;
    const activePct =
        stats.totalStudents > 0
            ? Math.round((stats.activeStudents / stats.totalStudents) * 100)
            : 0;
    const inactivePct = 100 - activePct;
    const activeDash = (activePct / 100) * C;
    const inactiveDash = (inactivePct / 100) * C;

    return (
        <>
            <Head title={t('dash.title')} />

            {/* ═══════════════════════════════════════════════════════
                PAGE WRAPPER
            ════════════════════════════════════════════════════════ */}
            <div className="min-h-screen space-y-5 bg-page p-3 sm:p-5 lg:p-6">
                <section className="relative isolate flex flex-col gap-5 overflow-hidden rounded-2xl bg-gradient-to-br from-[#111b2e] via-[#142c3c] to-[#17634c] p-5 text-white shadow-md sm:p-6 md:flex-row md:items-center md:justify-between">
                    <div
                        aria-hidden="true"
                        className="pointer-events-none absolute -end-10 -top-20 -z-10 size-64 rounded-full border-[36px] border-white/5"
                    />
                    <div className="min-w-0">
                        <p className="text-sm font-medium text-white/75">
                            {t('dash.welcome')}, {userName}
                        </p>
                        <h1 className="mt-1 text-xl font-bold tracking-tight text-white md:text-2xl">
                            {tenantName || t('brand.name')}
                        </h1>
                        <div className="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-white/70">
                            <span>{todayLabel}</span>
                            <span>
                                {shownSessionName ??
                                    t('dash.noAcademicSession')}
                            </span>
                        </div>
                    </div>
                    <div className="hidden flex-wrap gap-2 md:flex">
                        {can['admission.manage'] && (
                            <Link
                                href="/admin/admission"
                                className="inline-flex h-10 items-center gap-2 rounded-xl bg-primary px-4 text-sm font-semibold text-primary-foreground"
                            >
                                <Plus className="size-4" />
                                {t('dash.addStudent')}
                            </Link>
                        )}
                        {can['staff.view'] && (
                            <Link
                                href="/admin/staff"
                                className="inline-flex h-10 items-center gap-2 rounded-xl bg-primary px-4 text-sm font-semibold text-primary-foreground"
                            >
                                <UserPlus className="size-4" />
                                {t('dash.addTeacher')}
                            </Link>
                        )}
                        {can['attendance.view'] && (
                            <Link
                                href="/admin/attendance"
                                className="inline-flex h-10 items-center gap-2 rounded-xl bg-primary px-4 text-sm font-semibold text-primary-foreground"
                            >
                                <CalendarCheck className="size-4" />
                                {t('nav.attendance')}
                            </Link>
                        )}
                        {can['fees.view'] && (
                            <Link
                                href="/admin/fees"
                                className="inline-flex h-10 items-center gap-2 rounded-xl bg-primary px-4 text-sm font-semibold text-primary-foreground"
                            >
                                <Wallet className="size-4" />
                                {t('nav.fees')}
                            </Link>
                        )}
                    </div>
                </section>

                {/* Demo data banner */}
                {hasDemo && (
                    <div
                        role="alert"
                        className="flex items-start gap-3 rounded-2xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-800 dark:border-amber-700 dark:bg-amber-950/40 dark:text-amber-300"
                    >
                        <AlertTriangle className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                        <p className="leading-6">
                            <strong>{t('dashboard.demoDataActive')}</strong> {' '}{t('dashboard.theseRecordsAreSampleData')}
                            <Link href="/admin/settings/demo-data" className="underline underline-offset-2 hover:no-underline">
                                {t('dashboard.removeFromSettingsDemoData')}
                            </Link>.
                        </p>
                    </div>
                )}

                {/* ════════════════════════════════════════════════════
                    KPI CARDS — every figure comes from DashboardStatsController
                ════════════════════════════════════════════════════ */}
                <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 sm:gap-4 2xl:grid-cols-5">
                    <StatCard
                        label={t('dash.totalStudents')}
                        value={n(stats.totalStudents)}
                        icon={Users}
                        tone="info"
                        href="/admin/students"
                        hint={
                            <>
                                {t('dash.newThisMonth', {
                                    n: n(stats.admittedThisMonth),
                                })}
                                {growth !== null && (
                                    <span
                                        className={
                                            growth >= 0
                                                ? 'text-success-ink'
                                                : 'text-danger-ink'
                                        }
                                    >
                                        {' · '}
                                        {t('dash.vsLastMonth', {
                                            sign: growth >= 0 ? '+' : '−',
                                            n: Math.abs(growth),
                                        })}
                                    </span>
                                )}
                            </>
                        }
                    />
                    <StatCard
                        label={t('dash.activeStudents')}
                        value={n(stats.activeStudents)}
                        icon={UserCheck}
                        tone="success"
                        progress={
                            stats.totalStudents > 0
                                ? (stats.activeStudents / stats.totalStudents) *
                                  100
                                : null
                        }
                        hint={
                            stats.pendingStudents
                                ? t('dash.pending', {
                                      n: n(stats.pendingStudents),
                                  })
                                : t('dash.ofTotal', {
                                      n:
                                          stats.totalStudents > 0
                                              ? Math.round(
                                                    (stats.activeStudents /
                                                        stats.totalStudents) *
                                                        100,
                                                )
                                              : 0,
                                  })
                        }
                        href={
                            stats.pendingStudents
                                ? '/admin/students?status=pending_admission'
                                : '/admin/students?status=active'
                        }
                    />
                    <StatCard
                        label={t('dash.teachers')}
                        value={n(stats.totalTeachers)}
                        icon={GraduationCap}
                        tone="iris"
                        href={
                            stats.staffPresentToday === null
                                ? '/admin/staff'
                                : '/admin/attendance?view=staff'
                        }
                        progress={
                            stats.staffPresentToday !== null &&
                            stats.totalTeachers > 0
                                ? (stats.staffPresentToday /
                                      stats.totalTeachers) *
                                  100
                                : null
                        }
                        hint={
                            stats.staffPresentToday !== null
                                ? t('dash.staffPresent', {
                                      n: n(stats.staffPresentToday),
                                  })
                                : stats.totalBranches > 1
                                  ? t('dash.branches', {
                                        n: n(stats.totalBranches),
                                    })
                                  : t('dash.notMarked')
                        }
                    />
                    <StatCard
                        label={t('dash.hifzStudents')}
                        value={n(stats.hifzStudents)}
                        icon={BookMarked}
                        tone="success"
                        href="/admin/hifz"
                        hint={t('dash.activeStudents')}
                    />
                    <StatCard
                        label={t('dash.nazraStudents')}
                        value={n(stats.nazraStudents)}
                        icon={BookOpen}
                        tone="info"
                        href="/admin/hifz"
                        hint={t('dash.activeStudents')}
                    />
                    <StatCard
                        label={t('dash.classes')}
                        value={n(stats.totalClasses)}
                        icon={BookOpen}
                        tone="brand"
                        href="/admin/classes"
                        hint={
                            stats.totalSections > 0
                                ? t('dash.sections', {
                                      n: n(stats.totalSections),
                                  })
                                : undefined
                        }
                    />
                    <StatCard
                        label={t('dash.presentToday')}
                        value={n(stats.presentToday)}
                        icon={CalendarCheck}
                        tone="success"
                        href="/admin/attendance"
                        progress={attendanceRate}
                        hint={
                            attendanceRate === null
                                ? t('dash.notMarked')
                                : `${t('dash.attendanceRate', { n: attendanceRate })}${stats.lateToday ? ` · ${t('dash.lateToday', { n: n(stats.lateToday) })}` : ''}`
                        }
                    />
                    <StatCard
                        label={t('dash.absentToday')}
                        value={n(stats.absentToday)}
                        icon={CalendarX}
                        tone="danger"
                        href="/admin/attendance"
                        hint={
                            attendanceRate === null
                                ? t('dash.notMarked')
                                : undefined
                        }
                    />
                    {can['fees.view'] && (
                        <StatCard
                            label={t('dash.feesCollected')}
                            value={`Rs ${n(stats.feeCollected)}`}
                            icon={Wallet}
                            tone="warning"
                            href="/admin/fees"
                            progress={feeProgress}
                            hint={
                                stats.feeTotal > 0
                                    ? t('dash.ofDue', {
                                          n: `Rs ${n(stats.feeTotal)}`,
                                      })
                                    : undefined
                            }
                        />
                    )}
                    {can['fees.view'] && (
                        <StatCard
                            label={t('dash.outstandingFees')}
                            value={`Rs ${n(stats.feeOutstanding)}`}
                            icon={AlertTriangle}
                            tone="danger"
                            href="/admin/fees"
                            hint={t('dash.overdueCount', {
                                n: n(stats.overdueCount),
                            })}
                        />
                    )}
                </div>

                {/* ════════════════════════════════════════════════════
                    ANALYTICS ROW (3-cols)
                ════════════════════════════════════════════════════ */}
                <div className="grid grid-cols-1 gap-5 lg:grid-cols-12">
                    {/* ── Col 1: Students Overview donut ── */}
                    <div className="flex flex-col rounded-2xl border border-border/80 bg-card p-5 shadow-xs lg:col-span-4">
                        <div className="flex items-center justify-between">
                            <div className="flex items-center gap-2">
                                <BarChart3 className="size-4.5 text-iris-ink" />
                                <h3 className="text-sm font-bold text-foreground">
                                    {t('dash.studentsOverview')}
                                </h3>
                            </div>
                        </div>

                        <div className="my-5 flex flex-col items-center justify-around gap-6 sm:flex-row">
                            {/* Donut */}
                            <div className="relative flex size-36 shrink-0 items-center justify-center">
                                <svg
                                    viewBox="0 0 100 100"
                                    className="size-full -rotate-90 drop-shadow-sm"
                                >
                                    {/* track */}
                                    <circle
                                        cx="50"
                                        cy="50"
                                        r="38"
                                        stroke="var(--color-subtle)"
                                        strokeWidth="12"
                                        fill="transparent"
                                    />
                                    {/* active arc – blue like image */}
                                    <circle
                                        cx="50"
                                        cy="50"
                                        r="38"
                                        stroke="#527840"
                                        strokeWidth="12"
                                        strokeDasharray={`${activeDash} ${C}`}
                                        strokeDashoffset="0"
                                        fill="transparent"
                                        strokeLinecap="round"
                                    />
                                    <circle
                                        cx="50"
                                        cy="50"
                                        r="38"
                                        stroke="#a978a9"
                                        strokeWidth="12"
                                        strokeDasharray={`${inactiveDash} ${C}`}
                                        strokeDashoffset={`-${activeDash}`}
                                        fill="transparent"
                                        strokeLinecap="round"
                                    />
                                </svg>
                                <div className="absolute inset-0 flex flex-col items-center justify-center text-center">
                                    <span className="text-2xl leading-none font-black text-foreground">
                                        {stats.totalStudents}
                                    </span>
                                    <span className="mt-0.5 text-[11px] font-semibold text-foreground-faint">
                                        {t('dash.total')}
                                    </span>
                                </div>
                            </div>

                            {/* Legend */}
                            <div className="w-full space-y-3 sm:w-auto">
                                <div className="flex items-center justify-between gap-4 sm:justify-start">
                                    <div className="flex items-center gap-2">
                                        <span className="size-2.5 rounded-full bg-[#3b82f6]" />
                                        <span className="text-xs font-semibold text-foreground-secondary">
                                            {t('dash.active')}
                                        </span>
                                    </div>
                                    <span className="text-xs font-bold text-foreground">
                                        {stats.activeStudents}
                                    </span>
                                    <span className="text-xs font-medium text-foreground-faint">
                                        {activePct}%
                                    </span>
                                </div>
                                <div className="flex items-center justify-between gap-4 sm:justify-start">
                                    <div className="flex items-center gap-2">
                                        <span className="size-2.5 rounded-full bg-[#a855f7]" />
                                        <span className="text-xs font-semibold text-foreground-secondary">
                                            {t('dash.inactive')}
                                        </span>
                                    </div>
                                    <span className="text-xs font-bold text-foreground">
                                        {stats.inactiveStudents}
                                    </span>
                                    <span className="text-xs font-medium text-foreground-faint">
                                        {inactivePct}%
                                    </span>
                                </div>
                            </div>
                            {classes.length > 0 && (
                                <div className="mt-4 border-t border-border-subtle pt-3">
                                    <p className="mb-2 text-xs font-semibold text-muted-foreground">
                                        {t('dash.classDistribution')}
                                    </p>
                                    <div className="space-y-2">
                                        {classes
                                            .slice(0, 4)
                                            .map((schoolClass) => (
                                                <div
                                                    key={schoolClass.id}
                                                    className="flex items-center gap-2 text-xs"
                                                >
                                                    <span className="min-w-0 flex-1 truncate text-foreground-secondary">
                                                        {schoolClass.name}
                                                    </span>
                                                    <span className="font-semibold text-foreground">
                                                        {n(
                                                            schoolClass.student_count ??
                                                                0,
                                                        )}
                                                    </span>
                                                </div>
                                            ))}
                                    </div>
                                </div>
                            )}
                        </div>
                    </div>

                    {/* ── Col 2: Attendance Rate line chart ── */}
                    <div className="flex flex-col rounded-2xl border border-border/80 bg-card p-5 shadow-xs lg:col-span-4">
                        <div className="mb-3 flex flex-wrap gap-2">
                            <select
                                aria-label={t('dash.attendancePeriod')}
                                value={attendancePeriod}
                                onChange={(event) => {
                                    setAttendancePeriod(event.target.value);
                                    visitDashboard({
                                        attendance_period: event.target.value,
                                    });
                                }}
                                className="h-8 rounded-lg border border-border bg-muted/70 px-2 text-xs"
                            >
                                <option value="today">{t('dash.today')}</option>
                                <option value="week">
                                    {t('dash.thisWeek')}
                                </option>
                                <option value="month">
                                    {t('dash.thisMonth')}
                                </option>
                                <option value="custom">
                                    {t('dash.customRange')}
                                </option>
                            </select>
                            <select
                                aria-label={t('dash.attendanceSession')}
                                value={attendanceSession}
                                onChange={(event) => {
                                    setAttendanceSession(event.target.value);
                                    visitDashboard({
                                        attendance_session: event.target.value,
                                    });
                                }}
                                className="h-8 rounded-lg border border-border bg-muted/70 px-2 text-xs"
                            >
                                <option value="all">
                                    {t('dash.allSessions')}
                                </option>
                                <option value="morning">
                                    {t('dash.morning')}
                                </option>
                                <option value="evening">
                                    {t('dash.evening')}
                                </option>
                                <option value="daily">{t('dash.daily')}</option>
                            </select>
                            {attendancePeriod === 'custom' && (
                                <>
                                    <input
                                        aria-label={t('dash.fromDate')}
                                        type="date"
                                        value={attendanceFrom}
                                        onChange={(event) =>
                                            setAttendanceFrom(
                                                event.target.value,
                                            )
                                        }
                                        className="h-8 rounded-lg border border-border bg-muted/70 px-2 text-xs"
                                    />
                                    <input
                                        aria-label={t('dash.toDate')}
                                        type="date"
                                        value={attendanceTo}
                                        onChange={(event) =>
                                            setAttendanceTo(event.target.value)
                                        }
                                        className="h-8 rounded-lg border border-border bg-muted/70 px-2 text-xs"
                                    />
                                    <button
                                        type="button"
                                        onClick={() =>
                                            visitDashboard({
                                                attendance_period: 'custom',
                                                attendance_from: attendanceFrom,
                                                attendance_to: attendanceTo,
                                            })
                                        }
                                        className="h-8 rounded-lg bg-primary px-3 text-xs font-semibold text-primary-foreground"
                                    >
                                        {t('dash.applyFilters')}
                                    </button>
                                </>
                            )}
                        </div>
                        <div className="mb-1 flex items-center justify-between">
                            <div className="flex items-center gap-2">
                                <CalendarCheck className="size-4.5 text-iris-ink" />
                                <h3 className="text-sm font-bold text-foreground">
                                    {t('dash.attendanceTrend')}
                                </h3>
                            </div>
                            {hasTrend && (
                                <span className="text-[11px] font-medium text-foreground-faint">
                                    {t('dash.recorded', {
                                        n: n(
                                            recordedDays.reduce(
                                                (sum, d) => sum + d.total,
                                                0,
                                            ),
                                        ),
                                    })}
                                </span>
                            )}
                        </div>

                        {!hasTrend ? (
                            <div className="my-3 flex h-48 flex-col items-center justify-center gap-2 rounded-xl border border-dashed border-border text-center">
                                <CalendarCheck className="size-6 text-foreground-faint" />
                                <p className="max-w-52 text-xs text-muted-foreground">
                                    {t('dash.noAttendance')}
                                </p>
                            </div>
                        ) : (
                            <>
                                {/* Chart */}
                                <div
                                    dir="ltr"
                                    className="relative my-3 h-48 w-full pt-4"
                                >
                                    {/* Peak tooltip */}
                                    {peakPt && (
                                        <div
                                            className="absolute z-10 -translate-x-1/2"
                                            style={{
                                                left: `calc(2.5rem + ${((peakPt.x - 10) / (W - 20)) * 100}%)`,
                                                top: '4px',
                                            }}
                                        >
                                            <span className="rounded-md bg-plum-800 px-2 py-0.5 text-[11px] font-bold text-white shadow-md">
                                                {peak.rate.toFixed(0)}%
                                            </span>
                                        </div>
                                    )}

                                    {/* Y-axis + grid */}
                                    <div className="absolute inset-0 flex flex-col justify-between text-[10px] text-foreground-faint">
                                        {[
                                            '100%',
                                            '75%',
                                            '50%',
                                            '25%',
                                            '0%',
                                        ].map((v) => (
                                            <div
                                                key={v}
                                                className="flex items-center gap-2"
                                            >
                                                <span className="w-8 text-right">
                                                    {v}
                                                </span>
                                                <div className="h-px flex-1 bg-subtle" />
                                            </div>
                                        ))}
                                    </div>

                                    {/* SVG line */}
                                    <div className="absolute inset-y-0 right-2 left-10">
                                        <svg
                                            viewBox={`0 0 ${W} ${H}`}
                                            className="h-full w-full overflow-visible"
                                            preserveAspectRatio="none"
                                        >
                                            <defs>
                                                <linearGradient
                                                    id="attArea"
                                                    x1="0"
                                                    y1="0"
                                                    x2="0"
                                                    y2="1"
                                                >
                                                    <stop
                                                        offset="0%"
                                                        stopColor="#673b67"
                                                        stopOpacity="0.25"
                                                    />
                                                    <stop
                                                        offset="100%"
                                                        stopColor="#673b67"
                                                        stopOpacity="0"
                                                    />
                                                </linearGradient>
                                            </defs>
                                            {areaPath && (
                                                <path
                                                    d={areaPath}
                                                    fill="url(#attArea)"
                                                />
                                            )}
                                            <path
                                                d={linePath}
                                                fill="none"
                                                stroke="#3b82f6"
                                                strokeWidth="2.5"
                                                strokeLinecap="round"
                                                strokeLinejoin="round"
                                            />
                                            {svgPts.map((pt, i) => (
                                                <circle
                                                    key={i}
                                                    cx={pt.x}
                                                    cy={pt.y}
                                                    r={
                                                        pt.date === peak.date
                                                            ? 5
                                                            : 4
                                                    }
                                                    fill={
                                                        pt.date === peak.date
                                                            ? '#181a48'
                                                            : '#3b82f6'
                                                    }
                                                    stroke="white"
                                                    strokeWidth="2"
                                                />
                                            ))}
                                        </svg>
                                    </div>
                                </div>

                                {/* X-axis labels (forced LTR so the time axis reads left→right in Urdu too) */}
                                <div
                                    dir="ltr"
                                    className="flex justify-between pt-1 pr-2 pl-10 text-[11px] font-semibold text-muted-foreground"
                                >
                                    {trendData.map((pt) => (
                                        <span
                                            key={pt.date || pt.day}
                                            className={
                                                pt.total > 0 ? '' : 'opacity-50'
                                            }
                                            title={
                                                pt.total > 0
                                                    ? `${pt.rate}%`
                                                    : t('dash.notMarked')
                                            }
                                        >
                                            {dayLabel(pt.date, pt.day)}
                                        </span>
                                    ))}
                                </div>
                            </>
                        )}
                    </div>

                    {/* ── Col 3: Recent Activities ── */}
                    <div className="flex flex-col rounded-2xl border border-border/80 bg-card p-5 shadow-xs lg:col-span-4">
                        <div className="mb-3 flex items-center justify-between border-b border-border-subtle pb-3">
                            <div className="flex items-center gap-2">
                                <BarChart3 className="size-4 text-iris-ink" />
                                <h3 className="text-sm font-bold text-foreground">
                                    {t('dash.recentAdmissions')}
                                </h3>
                            </div>
                            <Link
                                href="/admin/admission"
                                className="flex items-center gap-1 text-xs font-bold text-iris-ink transition-colors hover:text-iris-ink"
                            >
                                {t('dash.viewAll')}
                                <ArrowRight className="size-3.5 rtl:rotate-180" />
                            </Link>
                        </div>

                        <div className="flex-1 divide-y divide-border-subtle">
                            {activities.length === 0 && (
                                <p className="py-6 text-center text-xs text-foreground-faint">
                                    {t('dash.noActivity')}
                                </p>
                            )}
                            {activities.map((act) => (
                                <div
                                    key={act.id}
                                    className="flex items-center justify-between py-2.5"
                                >
                                    <div className="flex items-center gap-3">
                                        {act.type === 'student' && (
                                            <div className="flex size-8 shrink-0 items-center justify-center rounded-full bg-success-soft text-success-ink">
                                                <UserCheck className="size-4" />
                                            </div>
                                        )}
                                        {act.type === 'attendance' && (
                                            <div className="flex size-8 shrink-0 items-center justify-center rounded-full bg-info-soft text-info-ink">
                                                <CalendarCheck className="size-4" />
                                            </div>
                                        )}
                                        {act.type === 'hifz' && (
                                            <div className="flex size-8 shrink-0 items-center justify-center rounded-full bg-success-soft text-success-ink">
                                                <BookMarked className="size-4" />
                                            </div>
                                        )}
                                        {act.type === 'fee' && (
                                            <div className="flex size-8 shrink-0 items-center justify-center rounded-full bg-warning-soft text-xs font-bold text-warning-ink">
                                                {t('dashboard.rs')}
                                            </div>
                                        )}
                                        {act.type === 'notice' && (
                                            <div className="flex size-8 shrink-0 items-center justify-center rounded-full bg-iris-soft text-iris-ink">
                                                <Bell className="size-4" />
                                            </div>
                                        )}
                                        <div className="min-w-0">
                                            <p className="truncate text-xs font-bold text-foreground">
                                                {act.title}
                                            </p>
                                            <p className="truncate text-[11px] text-muted-foreground">
                                                {act.description}
                                            </p>
                                        </div>
                                    </div>
                                    <span className="shrink-0 text-[11px] font-medium text-foreground-faint">
                                        {act.time}
                                    </span>
                                </div>
                            ))}
                        </div>
                    </div>
                </div>

                {/* ════════════════════════════════════════════════════
                    BOTTOM ROW — Students Table + Right Cards
                ════════════════════════════════════════════════════ */}
                <div className="grid grid-cols-1 gap-5 lg:grid-cols-12">
                    {/* ── Students List Table ── */}
                    <div className="flex flex-col rounded-2xl border border-border/80 bg-card p-5 shadow-xs lg:col-span-9">
                        {/* Table header */}
                        <div className="flex flex-col gap-3 border-b border-border-subtle pb-4 sm:flex-row sm:items-center sm:justify-between">
                            <div className="flex items-center gap-2.5">
                                <div className="flex size-8 items-center justify-center rounded-lg bg-iris-soft text-iris-ink">
                                    <Users className="size-4.5" />
                                </div>
                                <h3 className="text-base font-bold text-foreground">
                                    {t('dash.recentAdmissions')}
                                </h3>
                                <span className="rounded-full bg-iris-soft px-2.5 py-0.5 text-xs font-bold text-iris-ink">
                                    {stats.totalStudents} {t('dash.records')}
                                </span>
                                <Link
                                    href="/admin/students"
                                    className="text-xs font-semibold text-primary"
                                >
                                    {t('dash.viewAll')}
                                </Link>
                            </div>

                            <div className="flex flex-wrap items-center gap-2">
                                {branches.length > 1 && (
                                    <select
                                        aria-label={t('dash.branchFilter')}
                                        value={branchId}
                                        onChange={(event) => {
                                            setBranchId(event.target.value);
                                            visitDashboard({
                                                branch_id:
                                                    event.target.value ||
                                                    undefined,
                                            });
                                        }}
                                        className="h-8.5 max-w-40 rounded-xl border border-border bg-muted/70 px-2.5 text-xs"
                                    >
                                        <option value="">
                                            {t('dash.allBranches')}
                                        </option>
                                        {branches.map((branch) => (
                                            <option
                                                key={branch.id}
                                                value={String(branch.id)}
                                            >
                                                {branch.name}
                                            </option>
                                        ))}
                                    </select>
                                )}
                                <select
                                    value={academicSessionId}
                                    onChange={(e) => {
                                        setAcademicSessionId(e.target.value);
                                        visitDashboard({
                                            academic_session_id:
                                                e.target.value || undefined,
                                        });
                                    }}
                                    className="h-8.5 max-w-40 rounded-xl border border-border bg-muted/70 px-2.5 text-xs"
                                >
                                    <option value="">
                                        {t('dash.currentSession')}
                                    </option>
                                    {academicSessions.map((session) => (
                                        <option
                                            key={session.id}
                                            value={String(session.id)}
                                        >
                                            {session.name}
                                        </option>
                                    ))}
                                </select>
                                <select
                                    value={dashboardClass}
                                    onChange={(e) => {
                                        setDashboardClass(e.target.value);
                                        setSelectedClass(e.target.value);
                                        visitDashboard({
                                            class_id:
                                                e.target.value &&
                                                e.target.value !== 'all'
                                                    ? e.target.value
                                                    : undefined,
                                        });
                                    }}
                                    className="h-8.5 rounded-xl border border-border bg-muted/70 px-2.5 text-xs font-medium text-foreground-secondary focus:ring-1 focus:ring-iris focus:outline-none"
                                >
                                    <option value="all">{t('common.allClasses')}</option>
                                    {classes.map((c) => (
                                        <option key={c.id} value={String(c.id)}>
                                            {c.name}
                                        </option>
                                    ))}
                                </select>
                                <select
                                    value={selectedStatus}
                                    onChange={(e) =>
                                        setSelectedStatus(e.target.value)
                                    }
                                    className="h-8.5 rounded-xl border border-border bg-muted/70 px-2.5 text-xs font-medium text-foreground-secondary focus:ring-1 focus:ring-iris focus:outline-none"
                                >
                                    <option value="all">
                                        {t('dash.allStatuses')}
                                    </option>
                                    <option value="active">{t('mobile.active')}</option>
                                    <option value="pending_admission">
                                        {t('applications.status.pending')}
                                    </option>
                                    <option value="inactive">{t('mobile.inactive')}</option>
                                </select>
                                {/* Search */}
                                <div className="relative">
                                    <Search className="absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-foreground-faint" />
                                    <input
                                        type="text"
                                        value={searchStudent}
                                        onChange={(e) =>
                                            setSearchStudent(e.target.value)
                                        }
                                        placeholder={t('dash.searchStudents')}
                                        className="h-8.5 w-36 rounded-xl border border-border bg-muted/70 pr-3 pl-8 text-xs text-foreground-secondary placeholder-foreground-faint focus:bg-card focus:ring-1 focus:ring-iris focus:outline-none sm:w-44"
                                    />
                                </div>
                                <button
                                    type="button"
                                    onClick={applyDashboardFilters}
                                    className="flex h-8.5 items-center gap-1 rounded-xl border border-border bg-muted/70 px-2.5 text-xs font-semibold text-foreground-secondary transition-colors hover:bg-subtle"
                                >
                                    <Filter className="size-3.5 text-muted-foreground" />
                                    <span className="hidden sm:inline">
                                        {t('dash.filter')}
                                    </span>
                                </button>
                                <button
                                    type="button"
                                    onClick={() => {
                                        const params = new URLSearchParams();
                                        if (searchStudent)
                                            params.set('search', searchStudent);
                                        if (
                                            dashboardClass &&
                                            dashboardClass !== 'all'
                                        )
                                            params.set(
                                                'class_id',
                                                dashboardClass,
                                            );
                                        window.location.href = `/admin/students${params.size ? `?${params.toString()}` : ''}`;
                                    }}
                                    className="flex h-8.5 items-center gap-1 rounded-xl border border-border bg-muted/70 px-2.5 text-xs font-semibold text-foreground-secondary transition-colors hover:bg-subtle"
                                >
                                    <Download className="size-3.5 text-muted-foreground" />
                                    <span className="hidden sm:inline">
                                        {t('dash.export')}
                                    </span>
                                </button>
                            </div>
                        </div>

                        {/* Table */}
                        <div className="mt-2 overflow-x-auto">
                            <table className="w-full text-left text-xs">
                                <thead>
                                    <tr className="border-b border-border-subtle bg-plum-50/70 text-[11px] font-bold tracking-wider text-plum-800 uppercase">
                                        <th className="px-3 py-3">
                                            {t('dash.studentName')}
                                        </th>
                                        <th className="px-3 py-3">
                                            {t('dash.admissionNumber')}
                                        </th>
                                        <th className="px-3 py-3">
                                            {t('dash.class')}
                                        </th>
                                        <th className="px-3 py-3">
                                            {t('dash.section')}
                                        </th>
                                        <th className="px-3 py-3">
                                            {t('dash.admissionDate')}
                                        </th>
                                        <th className="px-3 py-3">
                                            {t('dash.status')}
                                        </th>
                                        <th className="px-3 py-3 text-right">
                                            {t('dash.actions')}
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-border-subtle">
                                    {filteredStudents.length === 0 ? (
                                        <tr>
                                            <td
                                                colSpan={7}
                                                className="py-10 text-center text-sm text-foreground-faint"
                                            >
                                                {t('dash.noStudents')}
                                            </td>
                                        </tr>
                                    ) : (
                                        filteredStudents.map((st) => (
                                            <tr
                                                key={st.id}
                                                className="group transition-colors hover:bg-muted/80"
                                            >
                                                <td className="px-3 py-3.5">
                                                    <div className="flex items-center gap-2.5">
                                                        <div className="flex size-7.5 shrink-0 items-center justify-center rounded-full bg-iris-soft text-iris-ink">
                                                            <UserRound className="size-4" />
                                                        </div>
                                                        <span className="font-arabic text-xs font-bold text-foreground">
                                                            {st.name}
                                                        </span>
                                                    </div>
                                                </td>
                                                <td className="px-3 py-3.5 font-mono text-[11px] text-foreground-tertiary">
                                                    {st.admission_number ?? '—'}
                                                </td>
                                                <td className="px-3 py-3.5">
                                                    <span className="inline-flex items-center rounded-lg bg-iris-soft px-2.5 py-0.5 text-[11px] font-bold text-iris-ink">
                                                        {st.class_name}
                                                    </span>
                                                </td>
                                                <td className="px-3 py-3.5 text-foreground-secondary">
                                                    {st.section_name ?? '—'}
                                                </td>
                                                <td className="px-3 py-3.5 whitespace-nowrap text-muted-foreground">
                                                    {st.admission_date}
                                                </td>
                                                <td className="px-3 py-3.5">
                                                    <StatusBadge
                                                        status={st.status}
                                                    />
                                                </td>
                                                <td className="px-3 py-3.5 text-right">
                                                    <Link
                                                        href={`/admin/students/${st.id}`}
                                                        className="inline-flex size-7 items-center justify-center rounded-lg text-foreground-faint opacity-0 transition-colors group-hover:opacity-100 hover:bg-subtle hover:text-foreground-secondary"
                                                    >
                                                        <MoreHorizontal className="size-4" />
                                                    </Link>
                                                </td>
                                            </tr>
                                        ))
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </div>

                    {/* ── Right Column ── */}
                    <div className="flex flex-col gap-4 lg:col-span-3">
                        {can['fees.view'] && (
                            <section className="rounded-2xl border border-border/80 bg-card p-4 shadow-xs">
                                <div className="mb-3 flex items-center justify-between gap-2">
                                    <h3 className="text-sm font-bold text-foreground">
                                        {t('dash.recentPayments')}
                                    </h3>
                                    <Link
                                        href="/admin/fees"
                                        className="text-xs font-semibold text-primary"
                                    >
                                        {t('dash.viewAll')}
                                    </Link>
                                </div>
                                <div className="divide-y divide-border-subtle">
                                    {recentPayments.length === 0 ? (
                                        <p className="py-5 text-center text-xs text-muted-foreground">
                                            {t('dash.noPayments')}
                                        </p>
                                    ) : (
                                        recentPayments
                                            .slice(0, 5)
                                            .map((payment) => (
                                                <div
                                                    key={payment.id}
                                                    className="flex items-start justify-between gap-3 py-2.5 text-xs"
                                                >
                                                    <div className="min-w-0">
                                                        <p className="truncate font-semibold text-foreground">
                                                            {payment.student ??
                                                                '—'}
                                                        </p>
                                                        <p className="text-muted-foreground">
                                                            {payment.class ??
                                                                '—'}{' '}
                                                            ·{' '}
                                                            {payment.paid_at ??
                                                                '—'}
                                                        </p>
                                                        <p className="truncate text-[10px] text-muted-foreground">
                                                            {payment.receipt ??
                                                                '—'}
                                                        </p>
                                                    </div>
                                                    <span className="shrink-0 font-semibold text-foreground">
                                                        {t('finance.rupees', { amount: n(payment.amount) })}
                                                    </span>
                                                </div>
                                            ))
                                    )}
                                </div>
                            </section>
                        )}

                        <section className="rounded-2xl border border-border/80 bg-card p-4 shadow-xs">
                            <h3 className="mb-3 text-sm font-bold text-foreground">
                                {t('dash.upcoming')}
                            </h3>
                            <div className="divide-y divide-border-subtle">
                                {upcomingExams.length === 0 &&
                                notices.length === 0 ? (
                                    <p className="py-5 text-center text-xs text-muted-foreground">
                                        {t('dash.noUpcoming')}
                                    </p>
                                ) : (
                                    <>
                                        {upcomingExams
                                            .slice(0, 3)
                                            .map((exam) => (
                                                <div
                                                    key={`exam-${exam.id}`}
                                                    className="flex items-start gap-2.5 py-2.5 text-xs"
                                                >
                                                    <CalendarCheck className="mt-0.5 size-4 shrink-0 text-primary" />
                                                    <div>
                                                        <p className="font-semibold text-foreground">
                                                            {exam.title}
                                                        </p>
                                                        <p className="text-muted-foreground">
                                                            {exam.date ?? '—'}
                                                        </p>
                                                    </div>
                                                </div>
                                            ))}
                                        {notices.slice(0, 3).map((notice) => (
                                            <Link
                                                key={`notice-${notice.id}`}
                                                href="/admin/notices"
                                                className="flex items-start gap-2.5 py-2.5 text-xs"
                                            >
                                                <Bell className="mt-0.5 size-4 shrink-0 text-primary" />
                                                <div>
                                                    <p className="font-semibold text-foreground">
                                                        {notice.title}
                                                    </p>
                                                    <p className="text-muted-foreground">
                                                        {notice.published_at ??
                                                            '—'}
                                                    </p>
                                                </div>
                                            </Link>
                                        ))}
                                    </>
                                )}
                            </div>
                        </section>

                        {/* Quick links expose only routes available to this role. */}
                        <div className="rounded-2xl border border-border/80 bg-card p-4 shadow-xs">
                            <div className="mb-3.5 flex items-center gap-2">
                                <Zap className="size-4 fill-current text-amber-500" />
                                <h4 className="text-xs font-black tracking-wider text-foreground uppercase">
                                    {t('dash.quickLinks')}
                                </h4>
                            </div>
                            <div className="grid grid-cols-2 gap-2.5 sm:grid-cols-3">
                                {can['admission.manage'] && (
                                    <Link
                                        href="/admin/admission"
                                        className="group flex flex-col items-center justify-center rounded-xl bg-success-soft p-3 text-center transition-colors hover:bg-success-soft"
                                    >
                                        <UserPlus className="size-5 text-emerald-600 transition-transform group-hover:scale-110" />
                                        <span className="mt-1.5 text-[11px] font-bold text-foreground-secondary">
                                            {t('dash.addStudent')}
                                        </span>
                                    </Link>
                                )}
                                {can['admission.manage'] && (
                                    <Link
                                        href="/admin/hifz"
                                        className="group flex flex-col items-center justify-center rounded-xl bg-success-soft p-3 text-center transition-colors hover:bg-success-soft"
                                    >
                                        <BookMarked className="size-5 text-emerald-700 transition-transform group-hover:scale-110" />
                                        <span className="mt-1.5 text-[11px] font-bold text-foreground-secondary">
                                            {t('nav.hifzDashboard')}
                                        </span>
                                    </Link>
                                )}
                                {/* Attendance */}
                                {can['attendance.view'] && (
                                    <Link
                                        href="/admin/attendance"
                                        className="group flex flex-col items-center justify-center rounded-xl bg-success-soft p-3 text-center transition-all hover:bg-success-soft"
                                    >
                                        <CalendarCheck className="size-5 text-[#10b981] transition-transform group-hover:scale-110" />
                                        <span className="mt-1.5 text-[11px] font-bold text-foreground-secondary">
                                            {t('nav.attendance')}
                                        </span>
                                    </Link>
                                )}
                                {/* Fees */}
                                {can['fees.view'] && (
                                    <Link
                                        href="/admin/fees"
                                        className="group flex flex-col items-center justify-center rounded-xl bg-info-soft p-3 text-center transition-all hover:bg-info-soft"
                                    >
                                        <Wallet className="size-5 text-[#3b82f6] transition-transform group-hover:scale-110" />
                                        <span className="mt-1.5 text-[11px] font-bold text-foreground-secondary">
                                            {t('nav.fees')}
                                        </span>
                                    </Link>
                                )}
                                {/* Notices */}
                                {can['notices.manage'] && (
                                    <Link
                                        href="/admin/notices"
                                        className="group flex flex-col items-center justify-center rounded-xl bg-warning-soft p-3 text-center transition-all hover:bg-warning-soft"
                                    >
                                        <Bell className="size-5 text-[#f97316] transition-transform group-hover:scale-110" />
                                        <span className="mt-1.5 text-[11px] font-bold text-foreground-secondary">
                                            {t('nav.notices')}
                                        </span>
                                    </Link>
                                )}
                                {can['admin.dashboard'] && (
                                    <Link
                                        href="/admin/reports"
                                        className="group flex flex-col items-center justify-center rounded-xl bg-info-soft p-3 text-center transition-colors hover:bg-info-soft"
                                    >
                                        <BarChart3 className="size-5 text-sky-600 transition-transform group-hover:scale-110" />
                                        <span className="mt-1.5 text-[11px] font-bold text-foreground-secondary">
                                            {t('nav.reports')}
                                        </span>
                                    </Link>
                                )}
                                {/* Settings */}
                                <Link
                                    href="/settings/profile"
                                    className="group flex flex-col items-center justify-center rounded-xl bg-iris-soft p-3 text-center transition-all hover:bg-iris-soft"
                                >
                                    <Settings className="size-5 text-[#8b5cf6] transition-transform group-hover:scale-110" />
                                    <span className="mt-1.5 text-[11px] font-bold text-foreground-secondary">
                                        {t('nav.profile')}
                                    </span>
                                </Link>
                            </div>
                        </div>

                        {/* Enroll CTA */}
                        {can['admission.manage'] && (
                            <Link
                                href="/admin/admission"
                                className="flex items-center justify-center gap-2 rounded-2xl bg-primary py-3.5 text-sm font-bold text-primary-foreground transition-colors hover:bg-primary/90"
                            >
                                <UserPlus className="size-4.5" />
                                {t('dash.addStudent')}
                            </Link>
                        )}
                    </div>
                </div>
            </div>
        </>
    );
}

export default function AdminDashboard(props: Props) {
    const isMobile = useIsMobile();

    return (
        <>
            {props.setup && <SetupChecklist steps={props.setup} />}
            {isMobile ? (
                <MobileAdminDashboard
                    stats={props.stats}
                    activities={props.activities ?? []}
                    branches={props.branches ?? []}
                    filters={props.filters}
                />
            ) : (
                <AdminDashboardDesktop {...props} />
            )}
        </>
    );
}

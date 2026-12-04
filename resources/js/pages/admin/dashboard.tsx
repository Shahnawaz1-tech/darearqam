import { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowRight,
    BarChart3,
    Bell,
    BookOpen,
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
import { StatCard } from '@/components/admin/stat-card';
import { useI18n } from '@/lib/i18n';
import { useTranslation } from 'react-i18next';

/* ─── Types ─────────────────────────────────────────────────────── */
interface StudentRow {
    id: number;
    name: string;
    father_name: string;
    class_name: string;
    roll_number: string;
    admission_date: string;
    status: string;
}
interface ActivityItem {
    id: number;
    title: string;
    description: string;
    time: string;
    type: 'student' | 'attendance' | 'fee' | 'notice';
    color: string;
}
interface Stats {
    totalStudents: number;
    activeStudents: number;
    inactiveStudents: number;
    pendingStudents?: number;
    totalClasses: number;
    totalTeachers: number;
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
    overdueCount: number;
}
interface Props extends Record<string, unknown> {
    tenantName: string;
    userName: string;
    todayDate: string;
    todayLabel: string;
    stats: Stats;
    students: StudentRow[];
    activities: ActivityItem[];
    attendanceTrend: { day: string; date: string; total: number; rate: number }[];
    classes: { id: number; name: string }[];
    filters: { academic_year?: string; class_id?: string };
}

/* ─── Helpers ───────────────────────────────────────────────────── */
function StatusBadge({ status }: { status: string }) {
    const { t } = useTranslation();
    const s = status.toLowerCase();
    if (s === 'active')
        return (
            <span className="inline-flex items-center gap-1.5 rounded-full bg-success-soft px-2.5 py-0.5 text-[11px] font-bold text-success-ink ring-1 ring-success-border">
                <span className="size-1.5 rounded-full bg-emerald-500" />
                {t(`dashboard.${s === 'active' ? 'active' : s === 'inactive' ? 'inactive' : 'pending'}`)}
            </span>
        );
    if (s === 'inactive')
        return (
            <span className="inline-flex items-center gap-1.5 rounded-full bg-danger-soft px-2.5 py-0.5 text-[11px] font-bold text-danger-ink ring-1 ring-danger-border">
                <span className="size-1.5 rounded-full bg-rose-500" />
                {t('dashboard.inactive')}
            </span>
        );
    return (
        <span className="inline-flex items-center gap-1.5 rounded-full bg-warning-soft px-2.5 py-0.5 text-[11px] font-bold text-warning-ink ring-1 ring-warning-border">
            <span className="size-1.5 rounded-full bg-amber-500" />
            {t('dashboard.pending')}
        </span>
    );
}

/* ─── Main Component ─────────────────────────────────────────────── */
export default function AdminDashboard({
    tenantName,
    userName,
    stats,
    todayDate = '',
    todayLabel = '',
    students = [],
    activities = [],
    attendanceTrend = [],
    classes = [],
    filters = {},
}: Props) {
    const { t } = useTranslation();
    const [searchStudent, setSearchStudent] = useState('');
    const [selectedClass, setSelectedClass] = useState('all');
    const [selectedStatus, setSelectedStatus] = useState('all');
    const [academicYear, setAcademicYear] = useState(filters.academic_year ?? '');
    const [dashboardClass, setDashboardClass] = useState(filters.class_id ?? '');
    const { n, locale } = useI18n();

    const filteredStudents = students.filter((s) => {
        const q = searchStudent.toLowerCase();
        const matchesQuery =
            s.name.toLowerCase().includes(q) ||
            s.father_name.toLowerCase().includes(q) ||
            s.roll_number.toLowerCase().includes(q);
        const selectedClassName = classes.find((c) => String(c.id) === dashboardClass)?.name;
        const matchesClass =
            selectedClass === 'all' || (selectedClassName ? s.class_name === selectedClassName : true);
        const matchesStatus =
            selectedStatus === 'all' || s.status.toLowerCase() === selectedStatus.toLowerCase();
        return matchesQuery && matchesClass && matchesStatus;
    });

    function applyDashboardFilters() {
        router.get(
            '/admin/dashboard',
            {
                ...(academicYear ? { academic_year: academicYear } : {}),
                ...(dashboardClass ? { class_id: dashboardClass } : {}),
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

    const W = 300; const H = 110;
    const stepX = trendData.length > 1 ? (W - 20) / (trendData.length - 1) : 0;
    const svgPts = trendData.map((pt, i) => ({
        ...pt,
        x: trendData.length > 1 ? i * stepX + 10 : W / 2,
        y: H - (pt.rate / 100) * (H - 10) - 5,
    })).filter((p) => p.total > 0);
    const linePath = svgPts.map((p, i) => `${i === 0 ? 'M' : 'L'}${p.x},${p.y}`).join(' ');
    const areaPath = svgPts.length > 1
        ? `${linePath} L${svgPts[svgPts.length - 1].x},${H} L${svgPts[0].x},${H} Z`
        : '';
    const peakPt = svgPts.find((p) => p.date === peak.date);
    const dayLabel = (date: string, fallback: string) =>
        date
            ? new Intl.DateTimeFormat(locale === 'ur' ? 'ur-PK' : 'en-US', { weekday: 'short' }).format(new Date(`${date}T00:00:00`))
            : fallback;

    /* KPI figures (all from the server) */
    const markedToday = stats.presentToday + stats.absentToday + stats.lateToday;
    const attendanceRate = markedToday > 0 ? Math.round(((stats.presentToday + stats.lateToday) / markedToday) * 100) : null;
    const feeProgress = stats.feeTotal > 0 ? Math.round((stats.feeCollected / stats.feeTotal) * 100) : null;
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
            <div className="min-h-screen bg-page p-4 sm:p-5 lg:p-6 space-y-5">

                {/* ════════════════════════════════════════════════════
                    HERO BANNER  — matches reference image exactly
                ════════════════════════════════════════════════════ */}
                <div className="relative overflow-hidden rounded-2xl shadow-lg" style={{ minHeight: 160 }}>
                    {/* ── gradient base ── */}
                    <div className="absolute inset-0 bg-gradient-to-r from-[#e8f5e1] via-[#d6eef2] to-[#c9e8f8]" />

                    {/* ── left warm overlay ── */}
                    <div className="absolute left-0 inset-y-0 w-56 bg-gradient-to-r from-[#f0e8c8]/80 to-transparent" />

                    {/* ── Quran / book illustration (left) ── */}
                    <div className="pointer-events-none absolute hidden sm:block left-2 top-1/2 -translate-y-1/2 w-44 h-32 opacity-90">
                        <svg viewBox="0 0 180 130" className="w-full h-full">
                            {/* Book pages */}
                            <ellipse cx="90" cy="115" rx="75" ry="8" fill="#c8a96e" opacity="0.4"/>
                            {/* Left page */}
                            <path d="M20,20 Q90,30 90,110 L20,110 Z" fill="#f5e6c8" stroke="#d4a853" strokeWidth="1.5"/>
                            <path d="M25,30 Q80,38 85,100" fill="none" stroke="#b8956a" strokeWidth="0.8" opacity="0.6"/>
                            <path d="M28,40 Q78,46 83,90" fill="none" stroke="#b8956a" strokeWidth="0.8" opacity="0.5"/>
                            <path d="M31,50 Q76,56 81,80" fill="none" stroke="#b8956a" strokeWidth="0.8" opacity="0.4"/>
                            {/* Right page */}
                            <path d="M160,20 Q90,30 90,110 L160,110 Z" fill="#fdf4e0" stroke="#d4a853" strokeWidth="1.5"/>
                            <path d="M155,30 Q100,38 95,100" fill="none" stroke="#b8956a" strokeWidth="0.8" opacity="0.6"/>
                            <path d="M152,40 Q102,46 97,90" fill="none" stroke="#b8956a" strokeWidth="0.8" opacity="0.5"/>
                            {/* Spine */}
                            <rect x="87" y="18" width="6" height="94" fill="#d4a853" rx="1"/>
                            {/* Arabic text lines on pages */}
                            <line x1="35" y1="58" x2="80" y2="62" stroke="#8b6914" strokeWidth="1" opacity="0.5"/>
                            <line x1="37" y1="68" x2="78" y2="71" stroke="#8b6914" strokeWidth="1" opacity="0.4"/>
                            <line x1="100" y1="58" x2="145" y2="54" stroke="#8b6914" strokeWidth="1" opacity="0.5"/>
                            <line x1="102" y1="68" x2="143" y2="65" stroke="#8b6914" strokeWidth="1" opacity="0.4"/>
                        </svg>
                    </div>

                    {/* ── Mosque / building illustration (right) ── */}
                    <div className="pointer-events-none absolute hidden md:block right-0 inset-y-0 w-72 overflow-hidden">
                        {/* Sky gradient */}
                        <div className="absolute inset-0 bg-gradient-to-l from-[#c5dff0] to-transparent" />
                        {/* Green lawn */}
                        <div className="absolute bottom-0 right-0 w-full h-10 bg-gradient-to-t from-[#5a9e4a] to-[#7bc25e]" />
                        {/* Trees */}
                        <div className="absolute bottom-8 right-32 w-6 h-14 bg-[#3d7a2b] rounded-full opacity-80" style={{ transform: 'scaleX(0.6)' }} />
                        <div className="absolute bottom-8 right-20 w-5 h-12 bg-[#4a8f35] rounded-full opacity-80" style={{ transform: 'scaleX(0.6)' }} />
                        {/* Mosque building SVG */}
                        <svg viewBox="0 0 280 160" className="absolute bottom-8 right-0 w-72 h-36" fill="none">
                            {/* Main building body */}
                            <rect x="30" y="80" width="220" height="80" fill="#d4b483" />
                            <rect x="50" y="65" width="180" height="95" fill="#c9a56d" />
                            {/* Windows */}
                            <rect x="70" y="90" width="20" height="28" rx="10" fill="#8fa8c8" opacity="0.7"/>
                            <rect x="110" y="90" width="20" height="28" rx="10" fill="#8fa8c8" opacity="0.7"/>
                            <rect x="150" y="90" width="20" height="28" rx="10" fill="#8fa8c8" opacity="0.7"/>
                            <rect x="190" y="90" width="20" height="28" rx="10" fill="#8fa8c8" opacity="0.7"/>
                            {/* Main dome */}
                            <ellipse cx="140" cy="65" rx="45" ry="15" fill="#b8974d"/>
                            <path d="M95,65 Q95,20 140,18 Q185,20 185,65 Z" fill="#c9a56d"/>
                            <ellipse cx="140" cy="18" rx="8" ry="6" fill="#d4b483"/>
                            {/* Side domes */}
                            <path d="M55,80 Q55,55 75,53 Q95,55 95,80 Z" fill="#c0956a"/>
                            <path d="M185,80 Q185,55 205,53 Q225,55 225,80 Z" fill="#c0956a"/>
                            {/* Minarets */}
                            <rect x="22" y="35" width="16" height="65" fill="#c9a56d"/>
                            <path d="M22,35 Q30,20 38,35 Z" fill="#b8974d"/>
                            <rect x="30" y="15" width="2" height="12" fill="#d4b483"/>
                            <rect x="242" y="35" width="16" height="65" fill="#c9a56d"/>
                            <path d="M242,35 Q250,20 258,35 Z" fill="#b8974d"/>
                            <rect x="250" y="15" width="2" height="12" fill="#d4b483"/>
                            {/* Door */}
                            <path d="M125,160 L125,120 Q140,110 155,120 L155,160 Z" fill="#7a5c2e"/>
                            {/* Decorative arch row */}
                            <path d="M55,82 Q62,74 69,82" fill="none" stroke="#b8974d" strokeWidth="1.5"/>
                            <path d="M76,82 Q83,74 90,82" fill="none" stroke="#b8974d" strokeWidth="1.5"/>
                        </svg>
                    </div>

                    {/* ── Banner content ── */}
                    <div className="relative flex items-center justify-between px-6 py-5 sm:px-8">
                        {/* Left spacer for book illustration */}
                        <div className="hidden sm:block w-32 shrink-0" />

                        {/* Center text */}
                        <div className="flex-1 px-4">
                            <p className="text-sm font-bold text-slate-700 mb-0.5">{t('dash.welcome')}, {userName} 👋</p>
                            <h1 className="text-2xl sm:text-3xl font-black text-slate-900 leading-tight">
                                {tenantName || t('brand.name')}
                            </h1>
                            <p className="mt-1 text-sm font-semibold text-slate-600">
                                {t('brand.tagline')}
                            </p>
                        </div>

                        {/* Arabic text — center-right */}
                        <div className="hidden lg:flex flex-col items-center text-center px-6">
                            <p className="font-arabic text-lg font-bold text-slate-900 leading-relaxed">
                                "طَلَبُ الْعِلْمِ فَرِيضَةٌ عَلَى كُلِّ مُسْلِمٍ"
                            </p>
                            <p className="text-xs text-slate-500 mt-1 italic">
                                "Seeking knowledge is obligatory<br/>for every Muslim"
                            </p>
                        </div>

                        {/* Add Student CTA */}
                        <div className="shrink-0 flex flex-col items-center gap-1 ml-4">
                            <Link
                                href="/admin/students?action=create"
                                className="inline-flex items-center gap-2 rounded-xl bg-[#F4B400] px-5 py-3 text-sm font-black text-slate-900 shadow-lg shadow-amber-400/40 transition-all hover:bg-amber-400 hover:-translate-y-0.5"
                            >
                                <Plus className="size-4 stroke-[2.5]" />
                                {t('dash.addStudent')}
                            </Link>
                        </div>
                    </div>
                </div>

                {/* ════════════════════════════════════════════════════
                    KPI CARDS — every figure comes from DashboardStatsController
                ════════════════════════════════════════════════════ */}
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <StatCard
                        label={t('dash.totalStudents')}
                        value={n(stats.totalStudents)}
                        icon={Users}
                        tone="info"
                        href="/admin/students"
                        hint={
                            <>
                                {t('dash.newThisMonth', { n: n(stats.admittedThisMonth) })}
                                {growth !== null && (
                                    <span className={growth >= 0 ? 'text-success-ink' : 'text-danger-ink'}>
                                        {' · '}{t('dash.vsLastMonth', { sign: growth >= 0 ? '+' : '−', n: Math.abs(growth) })}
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
                        progress={stats.totalStudents > 0 ? (stats.activeStudents / stats.totalStudents) * 100 : null}
                        hint={
                            stats.pendingStudents
                                ? t('dash.pending', { n: n(stats.pendingStudents) })
                                : t('dash.ofTotal', { n: stats.totalStudents > 0 ? Math.round((stats.activeStudents / stats.totalStudents) * 100) : 0 })
                        }
                        href={stats.pendingStudents ? '/admin/students?status=pending_admission' : '/admin/students?status=active'}
                    />
                    <StatCard
                        label={t('dash.teachers')}
                        value={n(stats.totalTeachers)}
                        icon={GraduationCap}
                        tone="iris"
                        href="/admin/staff"
                        hint={stats.totalBranches > 1 ? t('dash.branches', { n: n(stats.totalBranches) }) : undefined}
                    />
                    <StatCard
                        label={t('dash.classes')}
                        value={n(stats.totalClasses)}
                        icon={BookOpen}
                        tone="brand"
                        href="/admin/classes"
                        hint={stats.totalSections > 0 ? t('dash.sections', { n: n(stats.totalSections) }) : undefined}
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
                        hint={attendanceRate === null ? t('dash.notMarked') : undefined}
                    />
                    <StatCard
                        label={t('dash.feesCollected')}
                        value={`Rs ${n(stats.feeCollected)}`}
                        icon={Wallet}
                        tone="warning"
                        href="/admin/fees"
                        progress={feeProgress}
                        hint={stats.feeTotal > 0 ? t('dash.ofDue', { n: `Rs ${n(stats.feeTotal)}` }) : undefined}
                    />
                    <StatCard
                        label={t('dash.overdueFees')}
                        value={n(stats.overdueCount)}
                        icon={AlertTriangle}
                        tone="danger"
                        href="/admin/fees"
                        hint={t('dash.overdueHint')}
                    />
                </div>

                {/* ════════════════════════════════════════════════════
                    ATTENDANCE KPI ROW — 4 cards (new)
                ════════════════════════════════════════════════════ */}
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    {/* Card A — Students Present Today */}
                    <Link
                        href={`/admin/attendance?date=${todayDate}&view=students`}
                        className="relative overflow-hidden rounded-2xl border border-border/80 bg-card p-5 shadow-xs transition-all hover:shadow-md hover:-translate-y-0.5 block"
                    >
                        <div className="flex items-center gap-3.5">
                            <div className="flex size-12 shrink-0 items-center justify-center rounded-2xl bg-success-soft text-[#10b981]">
                                <UserCheck className="size-6" />
                            </div>
                            <div>
                                <p className="text-xs font-semibold text-muted-foreground">{t('dashboard.presentToday')}</p>
                                <h3 className="text-2xl font-black text-foreground mt-0.5">{stats.presentToday}</h3>
                                <p className="mt-0.5 text-xs font-medium text-success-ink">Today · {todayLabel?.split(',')[0]}</p>
                            </div>
                        </div>
                        <div className="absolute bottom-0 left-0 h-1 w-full bg-gradient-to-r from-emerald-400 to-emerald-600 opacity-60" />
                    </Link>

                    {/* Card B — Students Absent Today */}
                    <Link
                        href={`/admin/attendance?date=${todayDate}&view=students`}
                        className="relative overflow-hidden rounded-2xl border border-border/80 bg-card p-5 shadow-xs transition-all hover:shadow-md hover:-translate-y-0.5 block"
                    >
                        <div className="flex items-center gap-3.5">
                            <div className="flex size-12 shrink-0 items-center justify-center rounded-2xl bg-danger-soft text-[#f43f5e]">
                                <CalendarX className="size-6" />
                            </div>
                            <div>
                                <p className="text-xs font-semibold text-muted-foreground">{t('dashboard.absentToday')}</p>
                                <h3 className="text-2xl font-black text-foreground mt-0.5">{stats.absentToday}</h3>
                                <p className="mt-0.5 text-xs font-medium text-danger-ink">Today · {todayLabel?.split(',')[0]}</p>
                            </div>
                        </div>
                        <div className="absolute bottom-0 left-0 h-1 w-full bg-gradient-to-r from-rose-400 to-rose-600 opacity-60" />
                    </Link>

                    {/* Card C — Teachers Present Today */}
                    <Link
                        href={`/admin/attendance?date=${todayDate}&view=staff&role=staff`}
                        className="relative overflow-hidden rounded-2xl border border-border/80 bg-card p-5 shadow-xs transition-all hover:shadow-md hover:-translate-y-0.5 block"
                    >
                        <div className="flex items-center gap-3.5">
                            <div className="flex size-12 shrink-0 items-center justify-center rounded-2xl bg-iris-soft text-[#8b5cf6]">
                                <Users className="size-6" />
                            </div>
                            <div>
                                <p className="text-xs font-semibold text-muted-foreground">{t('dashboard.teachers')}</p>
                                <h3 className="text-2xl font-black text-foreground mt-0.5">{stats.totalTeachers}</h3>
                                <p className="mt-0.5 text-xs font-medium text-iris-ink">{t('dashboard.total')}</p>
                            </div>
                        </div>
                        <div className="absolute bottom-0 left-0 h-1 w-full bg-gradient-to-r from-violet-400 to-violet-600 opacity-60" />
                    </Link>

                    {/* Card D — Overall Attendance % */}
                    <Link
                        href={`/admin/attendance?date=${todayDate}`}
                        className="relative overflow-hidden rounded-2xl border border-border/80 bg-card p-5 shadow-xs transition-all hover:shadow-md hover:-translate-y-0.5 block"
                    >
                        <div className="flex items-center gap-3.5">
                            <div className="flex size-12 shrink-0 items-center justify-center rounded-2xl bg-warning-soft text-[#f59e0b]">
                                <CalendarCheck className="size-6" />
                            </div>
                            <div>
                                <p className="text-xs font-semibold text-muted-foreground">{t('dashboard.overallAttendance')}</p>
                                <h3 className="text-2xl font-black text-foreground mt-0.5">{attendanceRate === null ? '—' : `${attendanceRate}%`}</h3>
                                <p className="mt-0.5 text-xs font-medium text-warning-ink">{t('dashboard.todayRate')}</p>
                            </div>
                        </div>
                        <div className="absolute bottom-0 left-0 h-1 w-full bg-gradient-to-r from-amber-400 to-amber-600 opacity-60" />
                    </Link>
                </div>

                {/* ════════════════════════════════════════════════════
                    ANALYTICS ROW (3-cols)
                ════════════════════════════════════════════════════ */}
                <div className="grid grid-cols-1 gap-5 lg:grid-cols-12">

                    {/* ── Col 1: Students Overview donut ── */}
                    <div className="rounded-2xl border border-border/80 bg-card p-5 shadow-xs lg:col-span-4 flex flex-col">
                        <div className="flex items-center justify-between">
                            <div className="flex items-center gap-2">
                                <BarChart3 className="size-4.5 text-iris-ink" />
                                <h3 className="text-sm font-bold text-foreground">{t('dash.studentsOverview')}</h3>
                            </div>
                        </div>

                        <div className="my-5 flex flex-col sm:flex-row items-center justify-around gap-6">
                            {/* Donut */}
                            <div className="relative flex size-36 shrink-0 items-center justify-center">
                                <svg viewBox="0 0 100 100" className="size-full -rotate-90 drop-shadow-sm">
                                    {/* track */}
                                    <circle cx="50" cy="50" r="38" stroke="var(--color-subtle)" strokeWidth="12" fill="transparent" />
                                    {/* active arc – blue like image */}
                                    <circle
                                        cx="50" cy="50" r="38"
                                        stroke="#3b82f6"
                                        strokeWidth="12"
                                        strokeDasharray={`${activeDash} ${C}`}
                                        strokeDashoffset="0"
                                        fill="transparent"
                                        strokeLinecap="round"
                                    />
                                    {/* inactive arc – purple like image */}
                                    <circle
                                        cx="50" cy="50" r="38"
                                        stroke="#a855f7"
                                        strokeWidth="12"
                                        strokeDasharray={`${inactiveDash} ${C}`}
                                        strokeDashoffset={`-${activeDash}`}
                                        fill="transparent"
                                        strokeLinecap="round"
                                    />
                                </svg>
                                <div className="absolute inset-0 flex flex-col items-center justify-center text-center">
                                    <span className="text-2xl font-black text-foreground leading-none">{stats.totalStudents}</span>
                                    <span className="text-[11px] font-semibold text-foreground-faint mt-0.5">{t('dash.total')}</span>
                                </div>
                            </div>

                            {/* Legend */}
                            <div className="space-y-3 w-full sm:w-auto">
                                <div className="flex items-center justify-between sm:justify-start gap-4">
                                    <div className="flex items-center gap-2">
                                        <span className="size-2.5 rounded-full bg-[#3b82f6]" />
                                        <span className="text-xs font-semibold text-foreground-secondary">{t('dash.active')}</span>
                                    </div>
                                    <span className="text-xs font-bold text-foreground">{stats.activeStudents}</span>
                                    <span className="text-xs font-medium text-foreground-faint">{activePct}%</span>
                                </div>
                                <div className="flex items-center justify-between sm:justify-start gap-4">
                                    <div className="flex items-center gap-2">
                                        <span className="size-2.5 rounded-full bg-[#a855f7]" />
                                        <span className="text-xs font-semibold text-foreground-secondary">{t('dash.inactive')}</span>
                                    </div>
                                    <span className="text-xs font-bold text-foreground">{stats.inactiveStudents}</span>
                                    <span className="text-xs font-medium text-foreground-faint">{inactivePct}%</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    {/* ── Col 2: Attendance Rate line chart ── */}
                    <div className="rounded-2xl border border-border/80 bg-card p-5 shadow-xs lg:col-span-4 flex flex-col">
                        <div className="flex items-center justify-between mb-1">
                            <div className="flex items-center gap-2">
                                <CalendarCheck className="size-4.5 text-iris-ink" />
                                <h3 className="text-sm font-bold text-foreground">{t('dash.attendanceTrend')}</h3>
                            </div>
                            {hasTrend && (
                                <span className="text-[11px] font-medium text-foreground-faint">
                                    {t('dash.recorded', { n: n(recordedDays.reduce((sum, d) => sum + d.total, 0)) })}
                                </span>
                            )}
                        </div>

                        {!hasTrend ? (
                            <div className="my-3 flex h-48 flex-col items-center justify-center gap-2 rounded-xl border border-dashed border-border text-center">
                                <CalendarCheck className="size-6 text-foreground-faint" />
                                <p className="max-w-52 text-xs text-muted-foreground">{t('dash.noAttendance')}</p>
                            </div>
                        ) : (
                        <>
                        {/* Chart */}
                        <div dir="ltr" className="my-3 relative h-48 w-full pt-4">
                            {/* Peak tooltip */}
                            {peakPt && (
                                <div
                                    className="absolute z-10 -translate-x-1/2"
                                    style={{
                                        left: `calc(2.5rem + ${((peakPt.x - 10) / (W - 20)) * (100)}%)`,
                                        top: '4px',
                                    }}
                                >
                                    <span className="rounded-md bg-[#181a48] px-2 py-0.5 text-[11px] font-bold text-white shadow-md">
                                        {peak.rate.toFixed(0)}%
                                    </span>
                                </div>
                            )}

                            {/* Y-axis + grid */}
                            <div className="absolute inset-0 flex flex-col justify-between text-[10px] text-foreground-faint">
                                {['100%', '75%', '50%', '25%', '0%'].map((v) => (
                                    <div key={v} className="flex items-center gap-2">
                                        <span className="w-8 text-right">{v}</span>
                                        <div className="h-px flex-1 bg-subtle" />
                                    </div>
                                ))}
                            </div>

                            {/* SVG line */}
                            <div className="absolute inset-y-0 left-10 right-2">
                                <svg viewBox={`0 0 ${W} ${H}`} className="w-full h-full overflow-visible" preserveAspectRatio="none">
                                    <defs>
                                        <linearGradient id="attArea" x1="0" y1="0" x2="0" y2="1">
                                            <stop offset="0%" stopColor="#3b82f6" stopOpacity="0.25" />
                                            <stop offset="100%" stopColor="#3b82f6" stopOpacity="0" />
                                        </linearGradient>
                                    </defs>
                                    {areaPath && <path d={areaPath} fill="url(#attArea)" />}
                                    <path d={linePath} fill="none" stroke="#3b82f6" strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round" />
                                    {svgPts.map((pt, i) => (
                                        <circle
                                            key={i}
                                            cx={pt.x} cy={pt.y}
                                            r={pt.date === peak.date ? 5 : 4}
                                            fill={pt.date === peak.date ? '#181a48' : '#3b82f6'}
                                            stroke="white"
                                            strokeWidth="2"
                                        />
                                    ))}
                                </svg>
                            </div>
                        </div>

                        {/* X-axis labels (forced LTR so the time axis reads left→right in Urdu too) */}
                        <div dir="ltr" className="flex justify-between pl-10 pr-2 pt-1 text-[11px] font-semibold text-muted-foreground">
                            {trendData.map((pt) => (
                                <span key={pt.date || pt.day} className={pt.total > 0 ? '' : 'opacity-50'} title={pt.total > 0 ? `${pt.rate}%` : t('dash.notMarked')}>
                                    {dayLabel(pt.date, pt.day)}
                                </span>
                            ))}
                        </div>
                        </>
                        )}
                    </div>

                    {/* ── Col 3: Recent Activities ── */}
                    <div className="rounded-2xl border border-border/80 bg-card p-5 shadow-xs lg:col-span-4 flex flex-col">
                        <div className="flex items-center justify-between border-b border-border-subtle pb-3 mb-3">
                            <div className="flex items-center gap-2">
                                <BarChart3 className="size-4 text-iris-ink" />
                                <h3 className="text-sm font-bold text-foreground">{t('dash.recentActivity')}</h3>
                            </div>
                            <Link
                                href="/admin/notices"
                                className="flex items-center gap-1 text-xs font-bold text-iris-ink hover:text-iris-ink transition-colors"
                            >
                                {t('dash.viewAll')}
                                <ArrowRight className="size-3.5 rtl:rotate-180" />
                            </Link>
                        </div>

                        <div className="divide-y divide-border-subtle flex-1">
                            {activities.length === 0 && (
                                <p className="py-6 text-center text-xs text-foreground-faint">{t('dash.noActivity')}</p>
                            )}
                            {activities.map((act) => (
                                <div key={act.id} className="flex items-center justify-between py-2.5">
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
                                        {act.type === 'fee' && (
                                            <div className="flex size-8 shrink-0 items-center justify-center rounded-full bg-warning-soft text-warning-ink font-bold text-xs">
                                                Rs
                                            </div>
                                        )}
                                        {act.type === 'notice' && (
                                            <div className="flex size-8 shrink-0 items-center justify-center rounded-full bg-iris-soft text-iris-ink">
                                                <Bell className="size-4" />
                                            </div>
                                        )}
                                        <div className="min-w-0">
                                            <p className="text-xs font-bold text-foreground truncate">{act.title}</p>
                                            <p className="text-[11px] text-muted-foreground truncate">{act.description}</p>
                                        </div>
                                    </div>
                                    <span className="shrink-0 text-[11px] font-medium text-foreground-faint">{act.time}</span>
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
                    <div className="rounded-2xl border border-border/80 bg-card p-5 shadow-xs lg:col-span-9 flex flex-col">
                        {/* Table header */}
                        <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between border-b border-border-subtle pb-4">
                            <div className="flex items-center gap-2.5">
                                <div className="flex size-8 items-center justify-center rounded-lg bg-iris-soft text-iris-ink">
                                    <Users className="size-4.5" />
                                </div>
                                <h3 className="text-base font-bold text-foreground">{t('dashboard.studentsList')}</h3>
                                <span className="rounded-full bg-iris-soft px-2.5 py-0.5 text-xs font-bold text-iris-ink">
                                    {stats.totalStudents} {t('dashboard.records')}
                                </span>
                            </div>

                            <div className="flex flex-wrap items-center gap-2">
                                <input
                                    type="text"
                                    value={academicYear}
                                    onChange={(e) => setAcademicYear(e.target.value)}
                                    onBlur={applyDashboardFilters}
                                    placeholder="Academic year"
                                    className="h-8.5 w-28 rounded-xl border border-border bg-muted/70 px-2.5 text-xs focus:outline-none focus:ring-1 focus:ring-iris"
                                />
                                <select
                                    value={dashboardClass}
                                    onChange={(e) => {
                                        setDashboardClass(e.target.value);
                                        setSelectedClass(e.target.value);
                                        router.get('/admin/dashboard', {
                                            ...(e.target.value ? { class_id: e.target.value } : {}),
                                            ...(academicYear ? { academic_year: academicYear } : {}),
                                        }, { preserveScroll: true, replace: true });
                                    }}
                                    className="h-8.5 rounded-xl border border-border bg-muted/70 px-2.5 text-xs font-medium text-foreground-secondary focus:outline-none focus:ring-1 focus:ring-iris"
                                >
                                    <option value="all">{t('dashboard.allClasses')}</option>
                                    {classes.map((c) => (
                                        <option key={c.id} value={String(c.id)}>{c.name}</option>
                                    ))}
                                </select>
                                <select
                                    value={selectedStatus}
                                    onChange={(e) => setSelectedStatus(e.target.value)}
                                    className="h-8.5 rounded-xl border border-border bg-muted/70 px-2.5 text-xs font-medium text-foreground-secondary focus:outline-none focus:ring-1 focus:ring-iris"
                                >
                                    <option value="all">{t('dashboard.allStatuses')}</option>
                                    <option value="active">{t('dashboard.active')}</option>
                                    <option value="pending_admission">{t('dashboard.pending')}</option>
                                    <option value="inactive">{t('dashboard.inactive')}</option>
                                </select>
                                {/* Search */}
                                <div className="relative">
                                    <Search className="absolute start-2.5 top-1/2 -translate-y-1/2 size-3.5 text-foreground-faint" />
                                    <input
                                        type="text"
                                        value={searchStudent}
                                        onChange={(e) => setSearchStudent(e.target.value)}
                                        placeholder={t('dashboard.searchStudents')}
                                        className="h-8.5 w-36 sm:w-44 rounded-xl border border-border bg-muted/70 pl-8 pr-3 text-xs text-foreground-secondary placeholder-foreground-faint focus:bg-card focus:outline-none focus:ring-1 focus:ring-iris"
                                    />
                                </div>
                                <button
                                    type="button"
                                    onClick={applyDashboardFilters}
                                    className="flex h-8.5 items-center gap-1 rounded-xl border border-border bg-muted/70 px-2.5 text-xs font-semibold text-foreground-secondary hover:bg-subtle transition-colors"
                                >
                                    <Filter className="size-3.5 text-muted-foreground" />
                                    <span className="hidden sm:inline">{t('dashboard.filter')}</span>
                                </button>
                                <button
                                    type="button"
                                    onClick={() => {
                                        const params = new URLSearchParams();
                                        if (searchStudent) params.set('search', searchStudent);
                                        if (dashboardClass && dashboardClass !== 'all') params.set('class_id', dashboardClass);
                                        window.location.href = `/admin/students${params.size ? `?${params.toString()}` : ''}`;
                                    }}
                                    className="flex h-8.5 items-center gap-1 rounded-xl border border-border bg-muted/70 px-2.5 text-xs font-semibold text-foreground-secondary hover:bg-subtle transition-colors"
                                >
                                    <Download className="size-3.5 text-muted-foreground" />
                                    <span className="hidden sm:inline">Export</span>
                                </button>
                            </div>
                        </div>

                        {/* Table */}
                        <div className="overflow-x-auto mt-2">
                            <table className="w-full text-left text-xs">
                                <thead>
                                    <tr className="border-b border-border-subtle text-[11px] font-bold text-foreground-faint uppercase tracking-wider">
                                        <th className="py-3 px-3">#</th>
                                        <th className="py-3 px-3">{t('dashboard.studentName')}</th>
                                        <th className="py-3 px-3">{t('dashboard.fatherName')}</th>
                                        <th className="py-3 px-3">Class</th>
                                        <th className="py-3 px-3">Roll No.</th>
                                        <th className="py-3 px-3">Admission Date</th>
                                        <th className="py-3 px-3">Status</th>
                                        <th className="py-3 px-3 text-right">Actions</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-border-subtle">
                                    {filteredStudents.length === 0 ? (
                                        <tr>
                                            <td colSpan={8} className="py-10 text-center text-sm text-foreground-faint">
                                                No students found
                                            </td>
                                        </tr>
                                    ) : (
                                        filteredStudents.map((st, idx) => (
                                            <tr key={st.id} className="hover:bg-muted/80 transition-colors group">
                                                <td className="py-3.5 px-3 text-foreground-faint font-semibold">{idx + 1}</td>
                                                <td className="py-3.5 px-3">
                                                    <div className="flex items-center gap-2.5">
                                                        <div className="flex size-7.5 shrink-0 items-center justify-center rounded-full bg-iris-soft text-iris-ink">
                                                            <UserRound className="size-4" />
                                                        </div>
                                                        <span className="font-arabic text-xs font-bold text-foreground">{st.name}</span>
                                                    </div>
                                                </td>
                                                <td className="py-3.5 px-3 font-arabic font-semibold text-foreground-secondary">{st.father_name}</td>
                                                <td className="py-3.5 px-3">
                                                    <span className="inline-flex items-center rounded-lg bg-iris-soft px-2.5 py-0.5 text-[11px] font-bold text-iris-ink">
                                                        {st.class_name}
                                                    </span>
                                                </td>
                                                <td className="py-3.5 px-3 font-mono text-foreground-tertiary text-[11px]">#{st.roll_number}</td>
                                                <td className="py-3.5 px-3 text-muted-foreground whitespace-nowrap">{st.admission_date}</td>
                                                <td className="py-3.5 px-3"><StatusBadge status={st.status} /></td>
                                                <td className="py-3.5 px-3 text-right">
                                                    <Link
                                                        href={`/admin/students/${st.id}`}
                                                        className="inline-flex items-center justify-center size-7 rounded-lg text-foreground-faint hover:bg-subtle hover:text-foreground-secondary transition-colors opacity-0 group-hover:opacity-100"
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

                        {/* Knowledge Card — dark green gradient + mosque like image */}
                        <div className="relative overflow-hidden rounded-2xl bg-gradient-to-br from-[#1a4731] via-[#1e5238] to-[#163d29] p-5 text-white shadow-md min-h-[150px]">
                            {/* Decorative mosque silhouette */}
                            <div className="pointer-events-none absolute inset-0 overflow-hidden">
                                <svg viewBox="0 0 200 90" className="absolute right-0 bottom-0 h-28 w-40 opacity-20" fill="white">
                                    <path d="M20,90 L20,50 Q38,22 56,50 L56,90 Z"/>
                                    <path d="M60,90 L60,42 Q85,8 110,42 L110,90 Z"/>
                                    <path d="M114,90 L114,50 Q132,22 150,50 L150,90 Z"/>
                                    <path d="M8,90 L8,55 L10,55 L10,40 L11,30 L12,40 L12,55 L14,55 L14,90 Z"/>
                                    <path d="M162,90 L162,55 L164,55 L164,40 L165,30 L166,40 L166,55 L168,55 L168,90 Z"/>
                                </svg>
                                <div className="absolute top-0 inset-x-0 h-0.5 bg-gradient-to-r from-transparent via-green-400/40 to-transparent" />
                            </div>
                            <div className="relative">
                                <div className="flex size-10 items-center justify-center rounded-xl bg-white/15 mb-3">
                                    <BookOpen className="size-5 text-green-300" />
                                </div>
                                <h4 className="text-base font-black text-white leading-tight">
                                    Knowledge<br />Builds a Better Future
                                </h4>
                            </div>
                            <Link
                                href="/admin/attendance"
                                className="relative mt-4 inline-flex items-center gap-1.5 rounded-xl border border-white/25 bg-white/15 px-3.5 py-2 text-xs font-bold text-white backdrop-blur-sm transition hover:bg-white/25"
                            >
                                {t('nav.attendance')}
                                <ArrowRight className="size-3 rtl:rotate-180" />
                            </Link>
                        </div>

                        {/* Quick Links — 4 tiles exactly like image */}
                        <div className="rounded-2xl border border-border/80 bg-card p-4 shadow-xs">
                            <div className="flex items-center gap-2 mb-3.5">
                                <Zap className="size-4 text-amber-500 fill-current" />
                                <h4 className="text-xs font-black text-foreground uppercase tracking-wider">
                                    {t('dash.quickLinks')}
                                </h4>
                            </div>
                            <div className="grid grid-cols-2 gap-2.5">
                                {/* Attendance */}
                                <Link
                                    href="/admin/attendance"
                                    className="flex flex-col items-center justify-center rounded-xl bg-success-soft p-3 text-center transition-all hover:bg-success-soft group"
                                >
                                    <CalendarCheck className="size-5 text-[#10b981] transition-transform group-hover:scale-110" />
                                    <span className="mt-1.5 text-[11px] font-bold text-foreground-secondary">{t('nav.attendance')}</span>
                                </Link>
                                {/* Fees */}
                                <Link
                                    href="/admin/fees"
                                    className="flex flex-col items-center justify-center rounded-xl bg-info-soft p-3 text-center transition-all hover:bg-info-soft group"
                                >
                                    <Wallet className="size-5 text-[#3b82f6] transition-transform group-hover:scale-110" />
                                    <span className="mt-1.5 text-[11px] font-bold text-foreground-secondary">{t('nav.fees')}</span>
                                </Link>
                                {/* Notices */}
                                <Link
                                    href="/admin/notices"
                                    className="flex flex-col items-center justify-center rounded-xl bg-warning-soft p-3 text-center transition-all hover:bg-warning-soft group"
                                >
                                    <Bell className="size-5 text-[#f97316] transition-transform group-hover:scale-110" />
                                    <span className="mt-1.5 text-[11px] font-bold text-foreground-secondary">{t('nav.notices')}</span>
                                </Link>
                                {/* Settings */}
                                <Link
                                    href="/settings/profile"
                                    className="flex flex-col items-center justify-center rounded-xl bg-iris-soft p-3 text-center transition-all hover:bg-iris-soft group"
                                >
                                    <Settings className="size-5 text-[#8b5cf6] transition-transform group-hover:scale-110" />
                                    <span className="mt-1.5 text-[11px] font-bold text-foreground-secondary">{t('nav.profile')}</span>
                                </Link>
                            </div>
                        </div>

                        {/* Enroll CTA */}
                        <Link
                            href="/admin/students?action=create"
                            className="flex items-center justify-center gap-2 rounded-2xl bg-gradient-to-r from-iris to-indigo-600 py-3.5 text-sm font-bold text-white shadow-md shadow-indigo-500/20 transition-all hover:-translate-y-0.5 hover:shadow-indigo-500/30"
                        >
                            <UserPlus className="size-4.5" />
                            {t('dashboard.enrollNew')}
                        </Link>
                    </div>
                </div>
            </div>
        </>
    );
}

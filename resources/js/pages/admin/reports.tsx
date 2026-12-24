import { Head, Link, usePage } from '@inertiajs/react';
import {
    BookOpenCheck,
    CalendarCheck,
    CalendarX,
    CreditCard,
    GraduationCap,
    Trophy,
    TrendingUp,
    Users,
    UserCheck,
    AlertTriangle,
    Wallet,
    Clock,
} from 'lucide-react';
import { MobilePageHeader } from '@/components/mobile/MobilePageHeader';
import { useIsMobile } from '@/hooks/use-mobile';
import { useI18n } from '@/lib/i18n';
import type { Permission } from '@/types';

interface Stats {
    totalStudents: number;
    activeStudents: number;
    presentToday: number;
    absentToday: number;
    lateToday: number;
    staffPresent: number;
    staffTotal: number;
    feeCollected: number;
    feeTotal: number;
    overdueCount: number;
}

interface Props {
    stats: Stats;
    upcomingExams: { id: number; title: string; date: string | null }[];
    recentPayments: { student: string | null; amount: number; paid_at: string | null }[];
    attendanceTrend: { day: string; date: string; rate: number; total: number }[];
    canViewFees: boolean;
    todayLabel: string;
}

function StatTile({
    label,
    value,
    sub,
    icon: Icon,
    href,
    tone = 'default',
}: {
    label: string;
    value: string | number;
    sub?: string;
    icon: React.ElementType;
    href: string;
    tone?: 'success' | 'danger' | 'warning' | 'info' | 'default';
}) {
    const toneClasses: Record<string, string> = {
        success: 'bg-emerald-50 text-emerald-700 border-emerald-100',
        danger: 'bg-rose-50 text-rose-700 border-rose-100',
        warning: 'bg-amber-50 text-amber-700 border-amber-100',
        info: 'bg-blue-50 text-blue-700 border-blue-100',
        default: 'bg-plum-50 text-plum-700 border-plum-100',
    };
    const iconTone: Record<string, string> = {
        success: 'text-emerald-500',
        danger: 'text-rose-500',
        warning: 'text-amber-500',
        info: 'text-blue-500',
        default: 'text-plum',
    };
    return (
        <Link
            href={href}
            className={`flex flex-col gap-2 rounded-2xl border p-4 shadow-sm transition hover:shadow-md ${toneClasses[tone]}`}
        >
            <div className="flex items-center justify-between">
                <span className="text-xs font-semibold opacity-70">{label}</span>
                <Icon className={`size-5 ${iconTone[tone]}`} aria-hidden />
            </div>
            <span className="text-2xl font-black">{value}</span>
            {sub && <span className="text-[11px] opacity-60">{sub}</span>}
        </Link>
    );
}

export default function Reports({
    stats,
    upcomingExams,
    recentPayments,
    attendanceTrend,
    canViewFees,
    todayLabel,
}: Props) {
    const { t, n } = useI18n();
    const isMobile = useIsMobile();
    const can = usePage().props.auth.can as Partial<Record<Permission, boolean>>;

    const markedToday = stats.presentToday + stats.absentToday + stats.lateToday;
    const attendanceRate = markedToday > 0
        ? Math.round(((stats.presentToday + stats.lateToday) / markedToday) * 100)
        : null;
    const feeProgress = stats.feeTotal > 0
        ? Math.round((stats.feeCollected / stats.feeTotal) * 100)
        : null;

    // SVG trend chart
    const W = 280; const H = 80;
    const recorded = attendanceTrend.filter((d) => d.total > 0);
    const stepX = attendanceTrend.length > 1 ? (W - 20) / (attendanceTrend.length - 1) : 0;
    const pts = attendanceTrend.map((pt, i) => ({
        ...pt,
        x: attendanceTrend.length > 1 ? i * stepX + 10 : W / 2,
        y: H - (pt.rate / 100) * (H - 10) - 5,
    })).filter((p) => p.total > 0);
    const linePath = pts.map((p, i) => `${i === 0 ? 'M' : 'L'}${p.x},${p.y}`).join(' ');

    return (
        <>
            <Head title={t('mobile.reports')} />
            {isMobile && <MobilePageHeader title={t('mobile.reports')} />}

            <div className="mx-auto max-w-5xl space-y-6 p-4 md:p-6">
                {!isMobile && (
                    <div className="flex items-center justify-between">
                        <div>
                            <h1 className="text-2xl font-bold">{t('mobile.reports')}</h1>
                            <p className="text-sm text-muted-foreground">{todayLabel}</p>
                        </div>
                    </div>
                )}

                {/* ── Live Stats Grid ── */}
                <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
                    <StatTile
                        label={t('mobile.totalStudents')}
                        value={n(stats.totalStudents)}
                        sub={t('reports.activeActiveStudents', { activeStudents: n(stats.activeStudents) })}
                        icon={Users}
                        href="/admin/students"
                        tone="info"
                    />
                    {can['attendance.view'] && (
                        <StatTile
                            label={t('mobile.present')}
                            value={attendanceRate !== null ? `${attendanceRate}%` : '—'}
                            sub={markedToday > 0 ? t('reports.markedPresentTodayMarkedToday', { presentToday: n(stats.presentToday), markedToday: n(markedToday) }) : t('reports.notMarkedYet')}
                            icon={CalendarCheck}
                            href="/admin/attendance"
                            tone="success"
                        />
                    )}
                    {can['attendance.view'] && (
                        <StatTile
                            label={t('mobile.absent')}
                            value={n(stats.absentToday)}
                            sub={stats.lateToday > 0 ? t('reports.lateLateToday', { lateToday: n(stats.lateToday) }) : undefined}
                            icon={CalendarX}
                            href="/admin/attendance"
                            tone="danger"
                        />
                    )}
                    {can['staff.view'] && (
                        <StatTile
                            label={t('mobile.teachers')}
                            value={stats.staffTotal > 0 ? `${n(stats.staffPresent)}/${n(stats.staffTotal)}` : '—'}
                            sub={t('reports.staffPresentToday')}
                            icon={UserCheck}
                            href="/admin/attendance?view=staff"
                            tone="default"
                        />
                    )}
                    {canViewFees && (
                        <StatTile
                            label={t('mobile.feeReport')}
                            value={feeProgress !== null ? `${feeProgress}%` : '—'}
                            sub={t('reports.rsCollectedFeeCollected', { feeCollected: n(stats.feeCollected) })}
                            icon={Wallet}
                            href="/admin/fees"
                            tone="warning"
                        />
                    )}
                    {canViewFees && stats.overdueCount > 0 && (
                        <StatTile
                            label={t('reports.overdueFees')}
                            value={n(stats.overdueCount)}
                            sub={t('reports.invoicesOverdue')}
                            icon={AlertTriangle}
                            href="/admin/fees"
                            tone="danger"
                        />
                    )}
                    {can['students.view'] && (
                        <StatTile
                            label={t('mobile.examResults')}
                            value={n(upcomingExams.length)}
                            sub={t('reports.upcomingExams')}
                            icon={Trophy}
                            href="/admin/students"
                            tone="info"
                        />
                    )}
                    {can['admin.dashboard'] && (
                        <StatTile
                            label={t('mobile.hifzReport')}
                            value={t('common.view')}
                            sub={t('site.feature.hifz.title')}
                            icon={BookOpenCheck}
                            href="/admin/hifz"
                            tone="success"
                        />
                    )}
                </div>

                {/* ── Attendance Trend + Upcoming Exams ── */}
                <div className="grid grid-cols-1 gap-4 md:grid-cols-2">

                    {/* Attendance trend chart */}
                    {can['attendance.view'] && (
                        <div className="rounded-2xl border border-border bg-card p-4 shadow-sm">
                            <div className="mb-3 flex items-center gap-2">
                                <TrendingUp className="size-4 text-plum" />
                                <h2 className="text-sm font-bold">{t('reports.attendanceTrend7Days')}</h2>
                            </div>
                            {recorded.length === 0 ? (
                                <p className="py-8 text-center text-xs text-muted-foreground">{t('reports.noAttendanceRecordedThisWeek')}</p>
                            ) : (
                                <>
                                    <div dir="ltr" className="relative h-24 w-full">
                                        <svg viewBox={`0 0 ${W} ${H}`} className="h-full w-full overflow-visible" preserveAspectRatio="none">
                                            <defs>
                                                <linearGradient id="rptArea" x1="0" y1="0" x2="0" y2="1">
                                                    <stop offset="0%" stopColor="#6b1f7c" stopOpacity="0.2" />
                                                    <stop offset="100%" stopColor="#6b1f7c" stopOpacity="0" />
                                                </linearGradient>
                                            </defs>
                                            {pts.length > 1 && (
                                                <path d={`${linePath} L${pts[pts.length - 1].x},${H} L${pts[0].x},${H} Z`} fill="url(#rptArea)" />
                                            )}
                                            <path d={linePath} fill="none" stroke="#6b1f7c" strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round" />
                                            {pts.map((p, i) => (
                                                <circle key={i} cx={p.x} cy={p.y} r="4" fill="#6b1f7c" stroke="white" strokeWidth="2" />
                                            ))}
                                        </svg>
                                    </div>
                                    <div dir="ltr" className="mt-1 flex justify-between text-[10px] font-semibold text-muted-foreground">
                                        {attendanceTrend.map((pt) => (
                                            <span key={pt.date} className={pt.total === 0 ? 'opacity-30' : ''} title={pt.total > 0 ? `${pt.rate}%` : t('attendance.page.noData')}>
                                                {pt.day}
                                            </span>
                                        ))}
                                    </div>
                                </>
                            )}
                        </div>
                    )}

                    {/* Upcoming Exams */}
                    {can['students.view'] && (
                        <div className="rounded-2xl border border-border bg-card p-4 shadow-sm">
                            <div className="mb-3 flex items-center gap-2">
                                <GraduationCap className="size-4 text-plum" />
                                <h2 className="text-sm font-bold">{t('mobile.examResults')}</h2>
                            </div>
                            {upcomingExams.length === 0 ? (
                                <p className="py-8 text-center text-xs text-muted-foreground">{t('reports.noUpcomingExams')}</p>
                            ) : (
                                <div className="divide-y divide-border-subtle">
                                    {upcomingExams.map((exam) => (
                                        <div key={exam.id} className="flex items-center justify-between py-2.5 text-xs">
                                            <span className="font-semibold text-foreground">{exam.title}</span>
                                            <span className="text-muted-foreground">{exam.date ?? '—'}</span>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </div>
                    )}
                </div>

                {/* ── Recent Fee Payments ── */}
                {canViewFees && (
                    <div className="rounded-2xl border border-border bg-card p-4 shadow-sm">
                        <div className="mb-3 flex items-center justify-between">
                            <div className="flex items-center gap-2">
                                <CreditCard className="size-4 text-plum" />
                                <h2 className="text-sm font-bold">{t('mobile.feeReport')} {' '}{t('reports.recentPayments')}</h2>
                            </div>
                            <Link href="/admin/fees" className="text-xs font-semibold text-plum">{t('reports.viewAll')}</Link>
                        </div>
                        {recentPayments.length === 0 ? (
                            <p className="py-6 text-center text-xs text-muted-foreground">{t('mobile.noPayments')}</p>
                        ) : (
                            <div className="divide-y divide-border-subtle">
                                {recentPayments.map((p, i) => (
                                    <div key={i} className="flex items-center justify-between py-2.5 text-xs">
                                        <div>
                                            <p className="font-semibold text-foreground">{p.student ?? '—'}</p>
                                            <p className="text-muted-foreground">{p.paid_at ?? '—'}</p>
                                        </div>
                                        <span className="font-bold text-foreground">{t('finance.rupees', { amount: p.amount.toLocaleString() })}</span>
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>
                )}

                {/* ── Module Quick Links ── */}
                <div className="grid grid-cols-2 gap-3 sm:grid-cols-3">
                    {can['attendance.view'] && (
                        <Link href="/admin/attendance" className="flex min-h-28 flex-col items-center justify-center gap-2 rounded-2xl bg-plum-100 p-4 text-center text-sm font-semibold shadow-sm transition active:scale-[0.98]">
                            <CalendarCheck className="size-8 text-plum" aria-hidden />
                            {t('mobile.attendanceReport')}
                        </Link>
                    )}
                    {canViewFees && (
                        <Link href="/admin/fees" className="flex min-h-28 flex-col items-center justify-center gap-2 rounded-2xl bg-plum-100 p-4 text-center text-sm font-semibold shadow-sm transition active:scale-[0.98]">
                            <CreditCard className="size-8 text-plum" aria-hidden />
                            {t('mobile.feeReport')}
                        </Link>
                    )}
                    {can['students.view'] && (
                        <Link href="/admin/students" className="flex min-h-28 flex-col items-center justify-center gap-2 rounded-2xl bg-plum-100 p-4 text-center text-sm font-semibold shadow-sm transition active:scale-[0.98]">
                            <Trophy className="size-8 text-plum" aria-hidden />
                            {t('mobile.examResults')}
                        </Link>
                    )}
                    {can['students.view'] && (
                        <Link href="/admin/students" className="flex min-h-28 flex-col items-center justify-center gap-2 rounded-2xl bg-plum-100 p-4 text-center text-sm font-semibold shadow-sm transition active:scale-[0.98]">
                            <TrendingUp className="size-8 text-plum" aria-hidden />
                            {t('mobile.studentProgress')}
                        </Link>
                    )}
                    {can['classes.view'] && (
                        <Link href="/admin/classes" className="flex min-h-28 flex-col items-center justify-center gap-2 rounded-2xl bg-plum-100 p-4 text-center text-sm font-semibold shadow-sm transition active:scale-[0.98]">
                            <GraduationCap className="size-8 text-plum" aria-hidden />
                            {t('mobile.classReport')}
                        </Link>
                    )}
                    {can['admin.dashboard'] && (
                        <Link href="/admin/hifz" className="flex min-h-28 flex-col items-center justify-center gap-2 rounded-2xl bg-plum-100 p-4 text-center text-sm font-semibold shadow-sm transition active:scale-[0.98]">
                            <BookOpenCheck className="size-8 text-plum" aria-hidden />
                            {t('mobile.hifzReport')}
                        </Link>
                    )}
                </div>

                {/* Today summary banner */}
                <div className="flex items-center justify-between rounded-2xl bg-plum px-5 py-4 text-white shadow">
                    <div>
                        <p className="font-bold">{t('mobile.selectReportType')}</p>
                        <p className="text-xs text-white/70">{t('mobile.selectReportHint')}</p>
                    </div>
                    <Clock className="size-6 text-white/60" aria-hidden />
                </div>
            </div>
        </>
    );
}

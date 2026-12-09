import { Head, Link, usePage } from '@inertiajs/react';
import {
    BarChart3,
    BookOpen,
    CalendarCheck,
    CalendarDays,
    CreditCard,
    GraduationCap,
    UserPlus,
    Users,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { MobileSectionHeader } from '@/components/mobile/MobileSectionHeader';
import { MobileStatCard } from '@/components/mobile/MobileStatCard';
import { useI18n } from '@/lib/i18n';
import type { TranslationKey } from '@/lib/i18n';
import type { Permission } from '@/types';

export interface MobileDashboardStats {
    totalStudents: number;
    totalTeachers: number;
    totalClasses: number;
    presentToday: number;
    absentToday: number;
    lateToday: number;
}

export interface MobileDashboardActivity {
    id: number;
    title: string;
    description: string;
    time: string;
}

type Props = {
    stats: MobileDashboardStats;
    activities: MobileDashboardActivity[];
};

const ACTIONS: { key: string; label: TranslationKey; icon: LucideIcon; href: string; requires: Permission }[] = [
    { key: 'add', label: 'mobile.addStudent', icon: UserPlus, href: '/admin/admission', requires: 'admission.manage' },
    { key: 'attendance', label: 'mobile.markAttendance', icon: CalendarCheck, href: '/admin/attendance', requires: 'attendance.view' },
    { key: 'reports', label: 'mobile.viewReports', icon: BarChart3, href: '/admin/reports', requires: 'admin.dashboard' },
    { key: 'fees', label: 'mobile.manageFees', icon: CreditCard, href: '/admin/fees', requires: 'fees.view' },
];

export function MobileAdminDashboard({ stats, activities }: Props) {
    const { t, n } = useI18n();
    const can = usePage().props.auth.can as Partial<Record<Permission, boolean>>;
    const marked = stats.presentToday + stats.absentToday + stats.lateToday;
    // Present + late count as attending, matching the desktop attendance trend.
    const rate = marked > 0 ? Math.round(((stats.presentToday + stats.lateToday) / marked) * 100) : null;

    return (
        <>
            <Head title={t('mobile.adminDashboard')} />
            <div className="space-y-1 px-4 pt-4 pb-6">
                <div className="relative overflow-hidden">
                    <p className="text-sm text-foreground-secondary">{t('mobile.greeting')}</p>
                    <h1 className="text-2xl font-extrabold text-foreground">{t('mobile.adminDashboard')}</h1>
                    <p className="text-sm text-foreground-tertiary">{t('mobile.tagline')}</p>
                </div>

                <div className="grid grid-cols-2 gap-3 pt-3">
                    <MobileStatCard icon={Users} tone="plum" value={n(stats.totalStudents)} label={t('mobile.totalStudents')} />
                    <MobileStatCard icon={GraduationCap} tone="green" value={n(stats.totalTeachers)} label={t('mobile.teachers')} />
                    <MobileStatCard icon={BookOpen} tone="green" value={n(stats.totalClasses)} label={t('mobile.classes')} />
                    <MobileStatCard icon={CalendarDays} tone="plum" value={rate === null ? '—' : `${n(rate)}%`} label={t('mobile.attendance')} />
                </div>

                <MobileSectionHeader title={t('mobile.quickActions')} />
                <div className="grid grid-cols-4 gap-2">
                    {ACTIONS.filter((action) => can[action.requires]).map(({ key, label, icon: Icon, href }) => (
                        <Link
                            key={key}
                            href={href}
                            className="flex min-h-20 flex-col items-center justify-center gap-1.5 rounded-xl bg-plum-50 px-1 py-2 text-center text-[11px] leading-tight font-medium text-foreground shadow-sm ring-1 ring-plum-100 active:bg-plum-100"
                        >
                            <Icon className="size-6 text-plum" aria-hidden />
                            {t(label)}
                        </Link>
                    ))}
                </div>

                <MobileSectionHeader
                    title={t('mobile.recentActivities')}
                    href={can['students.view'] ? '/admin/students' : undefined}
                />
                {activities.length === 0 ? (
                    <p className="rounded-xl bg-card p-4 text-center text-sm text-foreground-tertiary shadow-sm">
                        {t('mobile.noActivities')}
                    </p>
                ) : (
                    <ul className="space-y-2">
                        {activities.map((activity) => (
                            <li
                                key={activity.id}
                                className="flex items-center gap-3 rounded-xl bg-card px-3 py-3 text-sm shadow-sm"
                            >
                                <span className="size-2 shrink-0 rounded-full bg-spring-green-500" aria-hidden />
                                <span className="min-w-0 flex-1 truncate">{activity.description}</span>
                                <span className="shrink-0 text-xs text-foreground-tertiary">{activity.time}</span>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </>
    );
}

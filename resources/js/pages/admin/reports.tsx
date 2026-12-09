import { Head, Link, usePage } from '@inertiajs/react';
import {
    BookOpenCheck,
    CalendarCheck,
    ChevronRight,
    CreditCard,
    GraduationCap,
    TrendingUp,
    Trophy,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { MobilePageHeader } from '@/components/mobile/MobilePageHeader';
import { useIsMobile } from '@/hooks/use-mobile';
import { useI18n } from '@/lib/i18n';
import type { TranslationKey } from '@/lib/i18n';
import type { Permission } from '@/types';

type ReportCard = {
    key: string;
    label: TranslationKey;
    icon: LucideIcon;
    href: string;
    requires: Permission;
};

/** Each card opens an existing module; access is still enforced server-side. */
const REPORTS: ReportCard[] = [
    { key: 'attendance', label: 'mobile.attendanceReport', icon: CalendarCheck, href: '/admin/attendance', requires: 'attendance.view' },
    { key: 'fees', label: 'mobile.feeReport', icon: CreditCard, href: '/admin/fees', requires: 'fees.view' },
    { key: 'exams', label: 'mobile.examResults', icon: Trophy, href: '/admin/students', requires: 'students.view' },
    { key: 'progress', label: 'mobile.studentProgress', icon: TrendingUp, href: '/admin/students', requires: 'students.view' },
    { key: 'classes', label: 'mobile.classReport', icon: GraduationCap, href: '/admin/classes', requires: 'classes.view' },
    { key: 'hifz', label: 'mobile.hifzReport', icon: BookOpenCheck, href: '/admin/hifz', requires: 'admin.dashboard' },
];

export default function Reports() {
    const { t } = useI18n();
    const isMobile = useIsMobile();
    const can = usePage().props.auth.can as Partial<Record<Permission, boolean>>;
    const cards = REPORTS.filter((card) => can[card.requires]);

    return (
        <>
            <Head title={t('mobile.reports')} />
            {isMobile && <MobilePageHeader title={t('mobile.reports')} />}
            <div className="mx-auto max-w-3xl p-4 md:p-6">
                {!isMobile && (
                    <h1 className="mb-4 text-2xl font-bold">{t('mobile.reports')}</h1>
                )}
                <div className="grid grid-cols-2 gap-3 md:grid-cols-3">
                    {cards.map(({ key, label, icon: Icon, href }) => (
                        <Link
                            key={key}
                            href={href}
                            className="flex min-h-32 flex-col items-center justify-center gap-3 rounded-2xl bg-plum-100 p-4 text-center text-sm font-semibold shadow-sm transition active:scale-[0.98]"
                        >
                            <Icon className="size-9 text-plum" aria-hidden />
                            {t(label)}
                        </Link>
                    ))}
                </div>
                <div className="mt-5 flex items-center justify-between rounded-2xl bg-plum px-4 py-4 text-white shadow">
                    <div>
                        <p className="font-bold">{t('mobile.selectReportType')}</p>
                        <p className="text-xs text-white/80">{t('mobile.selectReportHint')}</p>
                    </div>
                    <ChevronRight className="size-5 rtl:rotate-180" aria-hidden />
                </div>
            </div>
        </>
    );
}

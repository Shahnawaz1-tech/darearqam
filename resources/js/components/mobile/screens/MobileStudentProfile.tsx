import { Head, Link, usePage } from '@inertiajs/react';
import {
    Cake,
    CalendarDays,
    IdCard,
    MapPin,
    Pencil,
    Phone,
    UserRound,
    Users,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useState } from 'react';
import { StudentLogins, type Logins } from '@/components/admin/student-logins';
import { MobileAvatar } from '@/components/mobile/MobileAvatar';
import { MobilePageHeader } from '@/components/mobile/MobilePageHeader';
import { useI18n } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type { Permission } from '@/types';

type Student = Record<string, any>;
type Guardian = Record<string, any>;

type Props = {
    student: Student;
    guardians: Guardian[];
    logins: Logins | null;
    enrollments: Record<string, any>[];
    attendancePercentage: number | null;
};

type Tab = 'details' | 'parents' | 'academic';

function Row({ icon: Icon, label, value }: { icon: LucideIcon; label: string; value: string | null | undefined }) {
    const { t } = useI18n();

    return (
        <div className="flex items-start gap-3 border-b border-border-subtle py-3 text-sm last:border-0">
            <Icon className="mt-0.5 size-4.5 shrink-0 text-plum" aria-hidden />
            <span className="w-32 shrink-0 text-foreground-secondary">{label}</span>
            <span className="min-w-0 flex-1 font-medium break-words">{value || t('mobile.noData')}</span>
        </div>
    );
}

export function MobileStudentProfile({ student, guardians, logins, enrollments, attendancePercentage }: Props) {
    const { t } = useI18n();
    const [tab, setTab] = useState<Tab>('details');
    const can = usePage().props.auth.can as Partial<Record<Permission, boolean>>;
    const active = String(student.status).toLowerCase() === 'active';
    const tabs: { key: Tab; label: string }[] = [
        { key: 'details', label: t('mobile.details') },
        { key: 'parents', label: t('mobile.parents') },
        { key: 'academic', label: t('mobile.academic') },
    ];

    return (
        <>
            <Head title={student.name} />
            <MobilePageHeader
                title={t('mobile.studentProfile')}
                leading="/admin/students"
                action={
                    can['admission.manage'] ? (
                        <Link
                            href={`/admin/students/${student.id}/edit`}
                            aria-label={t('admission.form.edit')}
                            className="flex size-10 items-center justify-center rounded-xl hover:bg-white/10"
                        >
                            <Pencil className="size-5" aria-hidden />
                        </Link>
                    ) : undefined
                }
            />
            <div className="px-4 pt-6 pb-4">
                <div className="flex flex-col items-center text-center">
                    <MobileAvatar
                        name={student.name}
                        src={student.photo}
                        className="size-28 text-3xl ring-4 ring-butter-cream-300"
                    />
                    <h2 className="mt-3 text-xl font-extrabold">{student.name}</h2>
                    <p className="text-sm text-foreground-secondary">
                        {[
                            student.class?.name && `${t('mobile.class')} ${student.class.name}`,
                            student.roll_number && `${t('mobile.rollNo')}: ${student.roll_number}`,
                        ]
                            .filter(Boolean)
                            .join('  |  ')}
                    </p>
                    <span
                        className={cn(
                            'mt-2 rounded-lg px-3 py-1 text-xs font-semibold',
                            active ? 'bg-spring-green-100 text-spring-green-600' : 'bg-danger-soft text-danger-ink',
                        )}
                    >
                        {active ? t('mobile.active') : t('mobile.inactive')}
                    </span>
                </div>

                <div className="mt-5 flex gap-2" role="tablist">
                    {tabs.map((item) => (
                        <button
                            key={item.key}
                            type="button"
                            role="tab"
                            aria-selected={tab === item.key}
                            onClick={() => setTab(item.key)}
                            className={cn(
                                'flex-1 rounded-xl px-3 py-2 text-sm font-semibold',
                                tab === item.key
                                    ? 'bg-plum text-white'
                                    : 'border border-border bg-card text-foreground-secondary',
                            )}
                        >
                            {item.label}
                        </button>
                    ))}
                </div>

                <section className="mt-3 rounded-2xl bg-card px-4 py-1 shadow-sm">
                    {tab === 'details' && (
                        <>
                            <Row icon={IdCard} label={t('mobile.admissionNo')} value={student.admission_number} />
                            <Row icon={CalendarDays} label={t('mobile.admissionDate')} value={student.admission_date} />
                            <Row icon={Cake} label={t('mobile.dob')} value={student.date_of_birth} />
                            <Row icon={UserRound} label={t('mobile.gender')} value={student.gender} />
                            <Row icon={Phone} label={t('mobile.phone')} value={student.phone} />
                            <Row icon={MapPin} label={t('mobile.address')} value={student.address} />
                        </>
                    )}
                    {tab === 'parents' && (
                        <>
                            {student.father_name && <Row icon={Users} label={t('admission.form.father')} value={student.father_name} />}
                            {student.mother_name && <Row icon={Users} label={t('mobileStudentProfile.mother')} value={student.mother_name} />}
                            {guardians.length === 0 && !student.father_name && !student.mother_name && (
                                <p className="py-6 text-center text-sm text-foreground-tertiary">{t('mobile.noData')}</p>
                            )}
                            {guardians.map((guardian, index) => (
                                <div key={guardian.id ?? index} className="border-b border-border-subtle py-3 text-sm last:border-0">
                                    <p className="font-semibold">
                                        {guardian.name}
                                        {guardian.relationship && (
                                            <span className="ms-2 text-xs font-normal text-foreground-tertiary">
                                                {guardian.relationship}
                                            </span>
                                        )}
                                    </p>
                                    {guardian.phone && (
                                        <a href={`tel:${guardian.phone}`} className="mt-1 flex items-center gap-2 text-plum" dir="ltr">
                                            <Phone className="size-4" aria-hidden />
                                            {guardian.phone}
                                        </a>
                                    )}
                                </div>
                            ))}
                        </>
                    )}
                    {tab === 'academic' && (
                        <>
                            <Row icon={IdCard} label={t('mobile.class')} value={student.class?.name} />
                            <Row icon={IdCard} label={t('dash.section')} value={student.section?.name} />
                            <Row icon={CalendarDays} label={t('offline.session')} value={student.academic_year ?? student.session} />
                            <Row
                                icon={CalendarDays}
                                label={t('mobile.attendance')}
                                value={attendancePercentage === null ? null : `${attendancePercentage}%`}
                            />
                            {enrollments.map((enrollment) => (
                                <Row
                                    key={enrollment.id}
                                    icon={CalendarDays}
                                    label={enrollment.academic_year ?? enrollment.started_at ?? '—'}
                                    value={[enrollment.class?.name, enrollment.section?.name, enrollment.status]
                                        .filter(Boolean)
                                        .join(' · ')}
                                />
                            ))}
                        </>
                    )}
                </section>

                {tab === 'parents' && logins && (
                    <div className="mt-4">
                        <StudentLogins studentId={student.id} logins={logins} />
                    </div>
                )}

                <button
                    type="button"
                    onClick={() => {
                        setTab('academic');
                        window.scrollTo({ top: 0, behavior: 'smooth' });
                    }}
                    className="mt-5 h-12 w-full rounded-xl bg-plum font-semibold text-white shadow active:bg-plum-700"
                >
                    {t('mobile.viewProgress')}
                </button>
            </div>
        </>
    );
}

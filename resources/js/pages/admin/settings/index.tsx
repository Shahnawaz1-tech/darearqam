import { Head, Link } from '@inertiajs/react';
import {
    Bell,
    BookOpen,
    BookOpenCheck,
    Building2,
    CalendarClock,
    CalendarDays,
    ChevronRight,
    ClipboardList,
    CreditCard,
    FileClock,
    Globe,
    IdCard,
    KeyRound,
    Layers,
    MessageCircle,
    Network,
    ReceiptText,
    School,
    SunMoon,
    Trophy,
    UserCheck,
    UserRound,
    UserRoundCog,
    Users,
    type LucideIcon,
} from 'lucide-react';
import type { ReactNode } from 'react';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import { cardClass, formatDate } from '@/components/exams/shared';
import { Pill } from '@/components/finance/shared';
import {
    StateBadge,
    usePlanName,
    type MadrasaState,
} from '@/components/platform/shared';
import { useRefresh } from '@/hooks/use-refresh';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import { edit as details } from '@/routes/admin/settings';

type Missing = 'logo' | 'phone' | 'address' | 'city' | 'prayer';

type Props = {
    missing: Missing[];
    now: {
        city: string | null;
        branches: number;
        plan: {
            name: string | null;
            state: MadrasaState;
            trial: boolean;
            ends_on: string | null;
        };
        website: boolean;
        users: number;
        waiting: number;
        session: string | null;
        departments: number;
        classes: number;
        sections: number;
        subjects: number;
        teachers: number;
        lessons: number;
        papers: number;
        admissions: boolean;
        grades: number;
        times: number;
        alerts: number;
        whatsapp: boolean;
        working_days: number;
        fees: number;
        accounts: number;
        due_day: number;
    };
};

type Item = {
    href: string;
    icon: LucideIcon;
    title: TranslationKey;
    hint: TranslationKey;
    /** How it stands now, from the records of the madrasa. */
    now?: ReactNode;
};

/** The section of the details page where each missing thing is filled in. */
const PLACE: Record<Missing, string> = {
    logo: 'name',
    phone: 'contact',
    address: 'contact',
    city: 'contact',
    prayer: 'prayer',
};

export default function SettingsHome({ missing, now }: Props) {
    const { t, n, locale } = useI18n();
    const planName = usePlanName();
    useRefresh(60000, ['missing', 'now']);

    /** A setting that still has to be made stands out, a made one does not. */
    const count = (
        value: number,
        some: TranslationKey,
        none: TranslationKey,
    ) =>
        value === 0 ? (
            <Pill tone="wait">{t(none)}</Pill>
        ) : (
            t(some, { count: n(value) })
        );
    const open = (value: boolean, yes: TranslationKey, no: TranslationKey) => (
        <Pill tone={value ? 'good' : 'quiet'}>{t(value ? yes : no)}</Pill>
    );

    const groups: { title: TranslationKey; items: Item[] }[] = [
        {
            title: 'settingsHome.madrasa',
            items: [
                {
                    href: details.url(),
                    icon: School,
                    title: 'nav.settings',
                    hint: 'settingsHome.profileHint',
                    now: now.city && <bdi>{now.city}</bdi>,
                },
                {
                    href: '/admin/branches',
                    icon: Building2,
                    title: 'nav.branches',
                    hint: 'settingsHome.branchesHint',
                    now: count(
                        now.branches,
                        'settingsHome.branchesOpen',
                        'settingsHome.none',
                    ),
                },
                {
                    href: '/admin/homepage',
                    icon: Globe,
                    title: 'nav.homepage',
                    hint: 'settingsHome.websiteHint',
                    now: open(
                        now.website,
                        'settingsHome.websiteOpen',
                        'settingsHome.websiteClosed',
                    ),
                },
                {
                    href: '/admin/plan',
                    icon: CreditCard,
                    title: 'myPlan.title',
                    hint: 'settingsHome.planHint',
                    now: (
                        <>
                            <bdi>
                                {planName({
                                    plan: now.plan.name,
                                    trial: now.plan.trial,
                                })}
                            </bdi>
                            {now.plan.ends_on && (
                                <span>
                                    {t('settingsHome.until', {
                                        date: formatDate(
                                            now.plan.ends_on,
                                            locale,
                                        ),
                                    })}
                                </span>
                            )}
                            <StateBadge state={now.plan.state} />
                        </>
                    ),
                },
            ],
        },
        {
            title: 'settingsHome.people',
            items: [
                {
                    href: '/admin/users',
                    icon: Users,
                    title: 'nav.users',
                    hint: 'settingsHome.usersHint',
                    now: t('settingsHome.usersCount', { count: n(now.users) }),
                },
                {
                    href: '/admin/user-approvals',
                    icon: UserCheck,
                    title: 'nav.pendingApprovals',
                    hint: 'settingsHome.approvalsHint',
                    now:
                        now.waiting > 0 ? (
                            <Pill tone="wait">
                                {t('settingsHome.waiting', {
                                    count: n(now.waiting),
                                })}
                            </Pill>
                        ) : (
                            t('settingsHome.nobodyWaiting')
                        ),
                },
            ],
        },
        {
            // In the order a new madrasa sets them up.
            title: 'academicTabs.setup',
            items: [
                {
                    href: '/admin/academic-sessions',
                    icon: CalendarDays,
                    title: 'nav.academicSessions',
                    hint: 'settingsHome.sessionsHint',
                    now: now.session ? (
                        <bdi>{now.session}</bdi>
                    ) : (
                        <Pill tone="wait">{t('settingsHome.noSession')}</Pill>
                    ),
                },
                {
                    href: '/admin/departments',
                    icon: Network,
                    title: 'academics.departments',
                    hint: 'settingsHome.departmentsHint',
                    now: t('settingsHome.inUse', { count: n(now.departments) }),
                },
                {
                    href: '/admin/classes',
                    icon: School,
                    title: 'nav.classes',
                    hint: 'settingsHome.classesHint',
                    now: count(
                        now.classes,
                        'settingsHome.inUse',
                        'settingsHome.none',
                    ),
                },
                {
                    href: '/admin/sections',
                    icon: Layers,
                    title: 'nav.sections',
                    hint: 'settingsHome.sectionsHint',
                    now: t('settingsHome.inUse', { count: n(now.sections) }),
                },
                {
                    href: '/admin/subjects',
                    icon: BookOpen,
                    title: 'nav.subjects',
                    hint: 'settingsHome.subjectsHint',
                    now: count(
                        now.subjects,
                        'settingsHome.inUse',
                        'settingsHome.none',
                    ),
                },
                {
                    href: '/admin/teacher-assignments',
                    icon: UserRoundCog,
                    title: 'nav.teacherAssignments',
                    hint: 'settingsHome.assignmentsHint',
                    now: count(
                        now.teachers,
                        'settingsHome.teachersWithWork',
                        'settingsHome.none',
                    ),
                },
                {
                    href: '/admin/timetable',
                    icon: CalendarClock,
                    title: 'nav.classTimetable',
                    hint: 'settingsHome.timetableHint',
                    now: count(
                        now.lessons,
                        'settingsHome.lessonsAWeek',
                        'settingsHome.none',
                    ),
                },
                {
                    href: '/admin/exam-timetable',
                    icon: FileClock,
                    title: 'nav.examTimetable',
                    hint: 'settingsHome.examTimetableHint',
                    now: t('settingsHome.papersAhead', {
                        count: n(now.papers),
                    }),
                },
            ],
        },
        {
            title: 'nav.attendance',
            items: [
                {
                    href: '/admin/attendance/settings',
                    icon: CalendarClock,
                    title: 'attendance.settings',
                    hint: 'settingsHome.attendanceHint',
                    now: count(
                        now.times,
                        'settingsHome.timesADay',
                        'settingsHome.none',
                    ),
                },
                {
                    href: '/admin/settings/attendance-alerts',
                    icon: Bell,
                    title: 'nav.attendanceAlerts',
                    hint: 'settingsHome.alertsHint',
                    now: open(
                        now.alerts > 0,
                        'settingsHome.on',
                        'settingsHome.off',
                    ),
                },
                {
                    href: '/admin/settings/whatsapp',
                    icon: MessageCircle,
                    title: 'whatsappSettings.title',
                    hint: 'settingsHome.whatsappHint',
                    now: open(
                        now.whatsapp,
                        'settingsHome.whatsappReady',
                        'settingsHome.whatsappMissing',
                    ),
                },
                {
                    href: '/admin/attendance/id-cards',
                    icon: IdCard,
                    title: 'nav.documents.idCards',
                    hint: 'settingsHome.idCardsHint',
                },
            ],
        },
        {
            title: 'settingsHome.teaching',
            items: [
                {
                    href: '/admin/admission-settings',
                    icon: ClipboardList,
                    title: 'academicTabs.admissionSettings',
                    hint: 'settingsHome.admissionsHint',
                    now: open(
                        now.admissions,
                        'settingsHome.admissionsOpen',
                        'settingsHome.admissionsClosed',
                    ),
                },
                {
                    href: '/admin/exams/rules',
                    icon: Trophy,
                    title: 'exams.rules',
                    hint: 'settingsHome.examRulesHint',
                    now: count(
                        now.grades,
                        'settingsHome.grades',
                        'settingsHome.none',
                    ),
                },
                {
                    href: '/admin/miqdar/settings',
                    icon: BookOpen,
                    title: 'nav.miqdar',
                    hint: 'settingsHome.miqdarHint',
                    now: count(
                        now.working_days,
                        'settingsHome.workingDays',
                        'settingsHome.none',
                    ),
                },
                {
                    href: '/admin/hifz',
                    icon: BookOpenCheck,
                    title: 'settingsHome.hifz',
                    hint: 'settingsHome.hifzHint',
                },
            ],
        },
        {
            title: 'nav.fees',
            items: [
                {
                    href: '/admin/fees/setup',
                    icon: ReceiptText,
                    title: 'finance.setup.title',
                    hint: 'settingsHome.feesHint',
                    now: (
                        <>
                            {count(
                                now.fees,
                                'settingsHome.feeKinds',
                                'settingsHome.noFees',
                            )}
                            {count(
                                now.accounts,
                                'settingsHome.accounts',
                                'settingsHome.noAccounts',
                            )}
                            <span>
                                {t('settingsHome.dueDay', {
                                    day: n(now.due_day),
                                })}
                            </span>
                        </>
                    ),
                },
            ],
        },
        {
            title: 'settingsHome.account',
            items: [
                {
                    href: '/settings/profile',
                    icon: UserRound,
                    title: 'settings.tab.profile',
                    hint: 'settingsHome.myProfileHint',
                },
                {
                    href: '/settings/security',
                    icon: KeyRound,
                    title: 'settings.tab.security',
                    hint: 'settingsHome.securityHint',
                },
                {
                    href: '/settings/appearance',
                    icon: SunMoon,
                    title: 'settings.tab.appearance',
                    hint: 'settings.appearance.description',
                },
            ],
        },
    ];

    return (
        <>
            <Head title={t('nav.group.administration')} />
            <AdminPageContent>
                <AdminPageHeader
                    title={t('nav.group.administration')}
                    description={t('settingsHome.description')}
                />
                {missing.length > 0 && (
                    <section className={cardClass}>
                        <h2 className="font-semibold">
                            {t('settingsHome.toFinish')}
                        </h2>
                        <p className="mt-0.5 text-sm text-muted-foreground">
                            {t('settingsHome.toFinishHint')}
                        </p>
                        <ul className="mt-3 flex flex-wrap gap-2">
                            {missing.map((what) => (
                                <li key={what}>
                                    <Link
                                        href={`${details.url()}#${PLACE[what]}`}
                                        className="inline-flex min-h-10 items-center gap-1.5 rounded-lg border border-border px-3 text-sm font-medium text-brand-ink hover:border-brand focus-visible:outline-2 focus-visible:outline-brand"
                                    >
                                        {t(`settingsHome.missing.${what}`)}
                                        <ChevronRight
                                            className="size-4 rtl:rotate-180"
                                            aria-hidden="true"
                                        />
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
                {groups.map((group) => (
                    <section key={group.title}>
                        <h2 className="mb-2 text-sm font-semibold text-muted-foreground">
                            {t(group.title)}
                        </h2>
                        <ul className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                            {group.items.map((item) => (
                                <li key={item.href}>
                                    <SettingCard item={item} />
                                </li>
                            ))}
                        </ul>
                    </section>
                ))}
            </AdminPageContent>
        </>
    );
}

function SettingCard({ item }: { item: Item }) {
    const { t } = useI18n();

    return (
        <Link
            href={item.href}
            className={`${cardClass} flex h-full items-start gap-3 transition hover:border-brand focus-visible:outline-2 focus-visible:outline-brand`}
        >
            <span className="flex size-10 shrink-0 items-center justify-center rounded-lg bg-brand/10 text-brand-ink">
                <item.icon className="size-5" aria-hidden="true" />
            </span>
            <span className="min-w-0 flex-1">
                <span className="block font-semibold">{t(item.title)}</span>
                <span className="mt-0.5 block text-sm text-muted-foreground">
                    {t(item.hint)}
                </span>
                {item.now && (
                    <span className="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm font-medium">
                        {item.now}
                    </span>
                )}
            </span>
            <ChevronRight
                className="mt-2.5 size-4 shrink-0 text-muted-foreground rtl:rotate-180"
                aria-hidden="true"
            />
        </Link>
    );
}

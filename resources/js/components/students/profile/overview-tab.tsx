import { Link } from '@inertiajs/react';
import {
    Activity,
    BookOpen,
    CalendarCheck,
    ChevronRight,
    ClipboardList,
    IdCard,
    TriangleAlert,
    Users,
    Wallet,
    type LucideIcon,
} from 'lucide-react';
import type { ReactNode } from 'react';
import { RateChart } from '@/components/attendance/rate-chart';
import { useAttendanceWords } from '@/components/attendance/shared';
import { formatDate } from '@/components/exams/shared';
import { monthName, useMoney } from '@/components/finance/shared';
import { GuardianCard } from '@/components/students/profile/guardian-card';
import {
    Facts,
    MoreLink,
    Nothing,
    PhoneLink,
    Section,
    tabUrl,
    Timeline,
} from '@/components/students/profile/shared';
import type {
    Attention,
    Can,
    Guardian,
    Overview,
    Student,
    Tab,
} from '@/components/students/profile/types';
import { useI18n } from '@/lib/i18n';
import { useStatusWords } from '@/lib/status-words';
import { cn } from '@/lib/utils';

export function OverviewTab({
    student,
    guardians,
    overview,
    can,
}: {
    student: Student;
    guardians: Guardian[];
    overview: Overview;
    can: Can;
}) {
    const { t, n, locale } = useI18n();
    const word = useStatusWords();
    const money = useMoney();
    const words = useAttendanceWords();
    const { attendance, months, fees, exam, hifz, attention, recent } =
        overview;
    const learns = hifz.hifz || hifz.nazra || hifz.paras > 0;

    return (
        <div className="grid gap-5">
            <ul className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                <Tile
                    studentId={student.id}
                    tab="attendance"
                    icon={CalendarCheck}
                    label={t('studentProfile.attendance')}
                    value={words.percent(attendance.percentage)}
                    hint={
                        attendance.marked === 0
                            ? t('studentProfile.noAttendance')
                            : t('studentProfile.sinceMonth', {
                                  month: monthName(attendance.since, locale),
                                  absent: n(attendance.absent),
                              })
                    }
                    share={attendance.percentage}
                />
                <Tile
                    studentId={student.id}
                    tab="fees"
                    icon={Wallet}
                    label={t('finance.left')}
                    value={money(fees.owed)}
                    hint={
                        fees.late > 0
                            ? t('finance.lateBills', { count: n(fees.late) })
                            : fees.next
                              ? t('studentProfile.nextDue', {
                                    date: formatDate(fees.next.due, locale),
                                })
                              : t(
                                    fees.billed === 0
                                        ? 'studentProfile.noBills'
                                        : 'studentProfile.allPaid',
                                )
                    }
                    tone={
                        fees.late > 0
                            ? 'bad'
                            : fees.owed === 0 && fees.billed > 0
                              ? 'good'
                              : 'plain'
                    }
                />
                <Tile
                    studentId={student.id}
                    tab="results"
                    icon={ClipboardList}
                    label={t('studentProfile.latestResult')}
                    value={
                        exam === null
                            ? '—'
                            : exam.incomplete
                              ? t('exams.incompleteResult')
                              : [words.percent(exam.percentage), exam.grade]
                                    .filter(Boolean)
                                    .join(' · ')
                    }
                    hint={
                        exam === null ? (
                            t('studentProfile.noResultYet')
                        ) : (
                            <bdi>{exam.title}</bdi>
                        )
                    }
                    tone={
                        exam !== null && !exam.passed && !exam.incomplete
                            ? 'bad'
                            : 'plain'
                    }
                    share={exam?.incomplete ? undefined : exam?.percentage}
                />
                <Tile
                    studentId={student.id}
                    tab="hifz"
                    icon={BookOpen}
                    label={t('studentProfile.quranProgress')}
                    value={
                        learns
                            ? t('studentProfile.ofParas', {
                                  count: n(hifz.paras),
                              })
                            : t('studentProfile.notEnrolled')
                    }
                    hint={
                        hifz.completed_on
                            ? t('studentProfile.hifzCompletedOn', {
                                  date: formatDate(hifz.completed_on, locale),
                              })
                            : learns
                              ? [
                                    hifz.hifz && t('academics.study.hifz'),
                                    hifz.nazra && t('academics.study.nazra'),
                                ]
                                    .filter(Boolean)
                                    .join(' · ')
                              : t('studentProfile.noHifzYet')
                    }
                    share={learns ? (hifz.paras / 30) * 100 : undefined}
                    small={!learns}
                />
            </ul>

            <div className="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_22rem]">
                <div className="grid min-w-0 gap-5">
                    {attention.length > 0 && (
                        <NeedsAttention
                            student={student}
                            items={attention}
                            mayEdit={can.update}
                        />
                    )}
                    <Section
                        title={t('attendance.months')}
                        icon={CalendarCheck}
                        actions={
                            <MoreLink studentId={student.id} tab="attendance">
                                {t('studentProfile.seeAll')}
                            </MoreLink>
                        }
                    >
                        <RateChart
                            points={months}
                            label={t('attendance.months')}
                            name={(month) => monthName(month, locale)}
                            empty={t('studentProfile.noAttendance')}
                        />
                    </Section>
                    <Section
                        title={t('studentProfile.recentActivity')}
                        icon={Activity}
                        actions={
                            recent.length > 0 && (
                                <MoreLink studentId={student.id} tab="activity">
                                    {t('studentProfile.seeAll')}
                                </MoreLink>
                            )
                        }
                    >
                        {recent.length === 0 ? (
                            <Nothing
                                icon={Activity}
                                title={t('studentProfile.noActivityHistory')}
                            />
                        ) : (
                            <Timeline items={recent} />
                        )}
                    </Section>
                </div>
                <div className="grid min-w-0 gap-5">
                    <Section
                        title={t('studentProfile.keyFacts')}
                        icon={IdCard}
                        actions={
                            <MoreLink studentId={student.id} tab="details">
                                {t('mobile.details')}
                            </MoreLink>
                        }
                    >
                        <Facts
                            className="grid-cols-2 xl:grid-cols-2"
                            items={[
                                [
                                    t('studentProfile.dateOfBirth'),
                                    student.date_of_birth &&
                                        formatDate(
                                            student.date_of_birth,
                                            locale,
                                        ),
                                ],
                                [
                                    t('admission.form.copy.age'),
                                    student.age === null
                                        ? null
                                        : n(student.age),
                                ],
                                [
                                    t('studentProfile.gender'),
                                    word(student.gender),
                                ],
                                [t('studentProfile.city'), student.city],
                                [
                                    t('studentProfile.phone'),
                                    student.phone && (
                                        <PhoneLink number={student.phone} />
                                    ),
                                    true,
                                ],
                                [
                                    t('admission.form.teacher'),
                                    student.teacher,
                                    true,
                                ],
                            ]}
                        />
                    </Section>
                    <Section
                        title={t('myProfile.guardians')}
                        icon={Users}
                        actions={
                            guardians.length > 0 && (
                                <MoreLink studentId={student.id} tab="details">
                                    {t('mobile.details')}
                                </MoreLink>
                            )
                        }
                    >
                        {guardians.length === 0 ? (
                            <Nothing
                                icon={Users}
                                title={t('studentProfile.noGuardian')}
                            />
                        ) : (
                            <div className="grid gap-4 divide-y divide-border [&>*:not(:first-child)]:pt-4">
                                {guardians.map((guardian, index) => (
                                    <GuardianCard
                                        key={guardian.id ?? index}
                                        guardian={guardian}
                                        student={student}
                                    />
                                ))}
                            </div>
                        )}
                    </Section>
                </div>
            </div>
        </div>
    );
}

/** One number that says how it goes. It opens the part that explains it. */
function Tile({
    studentId,
    tab,
    icon: Icon,
    label,
    value,
    hint,
    tone = 'plain',
    share,
    small = false,
}: {
    studentId: number;
    tab: Tab;
    icon: LucideIcon;
    label: string;
    value: ReactNode;
    hint: ReactNode;
    tone?: 'plain' | 'good' | 'bad';
    /** Drawn as a bar, from 0 to 100. */
    share?: number | null;
    small?: boolean;
}) {
    return (
        <li className="min-w-0">
            <Link
                href={tabUrl(studentId, tab)}
                preserveScroll
                className="group flex h-full gap-3 rounded-2xl border border-border bg-card p-4 shadow-sm transition hover:border-iris-border hover:shadow-md focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
            >
                <span className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-iris-soft text-iris-ink">
                    <Icon aria-hidden="true" className="size-5" />
                </span>
                <span className="flex min-w-0 flex-1 flex-col">
                    <span className="flex items-center justify-between gap-2 text-sm font-medium text-muted-foreground">
                        {label}
                        <ChevronRight
                            aria-hidden="true"
                            className="size-4 shrink-0 opacity-40 transition group-hover:opacity-100 rtl:rotate-180"
                        />
                    </span>
                    <span
                        className={cn(
                            'mt-0.5 font-bold break-words tabular-nums',
                            small ? 'text-base' : 'text-xl',
                            {
                                plain: 'text-foreground',
                                good: 'text-success-ink',
                                bad: 'text-danger-ink',
                            }[tone],
                        )}
                    >
                        {value}
                    </span>
                    <span
                        className={cn(
                            'mt-0.5 text-xs break-words',
                            tone === 'bad'
                                ? 'font-medium text-danger-ink'
                                : 'text-muted-foreground',
                        )}
                    >
                        {hint}
                    </span>
                    {typeof share === 'number' && (
                        <span
                            aria-hidden="true"
                            className="mt-2.5 block h-1.5 overflow-hidden rounded-full bg-subtle"
                        >
                            <span
                                className="block h-full rounded-full bg-chart-1"
                                style={{ width: `${Math.min(100, share)}%` }}
                            />
                        </span>
                    )}
                </span>
            </Link>
        </li>
    );
}

function NeedsAttention({
    student,
    items,
    mayEdit,
}: {
    student: Student;
    items: Attention[];
    mayEdit: boolean;
}) {
    const { t, n } = useI18n();

    return (
        <section
            aria-labelledby="needs-attention"
            className="rounded-2xl border border-warning-border bg-warning-soft p-4 sm:p-5"
        >
            <h2
                id="needs-attention"
                className="flex items-center gap-2 text-base font-semibold text-warning-ink"
            >
                <TriangleAlert aria-hidden="true" className="size-4.5" />
                {t('studentProfile.needsAttention')}
            </h2>
            <ul className="mt-2 divide-y divide-warning-border">
                {items.map((item) => {
                    const text = t(`studentProfile.attention.${item.key}`, {
                        count: n(item.count),
                    });
                    const href =
                        item.tab === null
                            ? mayEdit && `/admin/students/${student.id}/edit`
                            : tabUrl(student.id, item.tab);

                    return (
                        <li key={item.key} className="text-sm font-medium">
                            {href ? (
                                <Link
                                    href={href}
                                    preserveScroll={item.tab !== null}
                                    className="flex min-h-10 items-center justify-between gap-3 rounded text-foreground hover:underline focus-visible:outline-2 focus-visible:outline-ring"
                                >
                                    {text}
                                    <ChevronRight
                                        aria-hidden="true"
                                        className="size-4 shrink-0 text-warning-ink rtl:rotate-180"
                                    />
                                </Link>
                            ) : (
                                <p className="flex min-h-10 items-center text-foreground">
                                    {text}
                                </p>
                            )}
                        </li>
                    );
                })}
            </ul>
        </section>
    );
}

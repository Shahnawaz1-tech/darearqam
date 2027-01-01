import { Head, Link } from '@inertiajs/react';
import { FileText, IdCard, MessageCircle } from 'lucide-react';
import type { ReactNode } from 'react';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import type { FamilyAttendance } from '@/components/attendance/family-report';
import type { AttendanceDay } from '@/components/attendance/day-list';
import type { DiaryEntry } from '@/components/classwork/diary-list';
import {
    HifzLessons,
    type HifzLesson,
} from '@/components/classwork/hifz-lessons';
import type { Leave } from '@/components/classwork/leave-panel';
import { NoticeList, type NoticeItem } from '@/components/classwork/notice-list';
import { RemarkList, type Remark } from '@/components/classwork/remark-list';
import { formatClock } from '@/components/classwork/shared';
import { TodayLessons } from '@/components/classwork/today-lessons';
import type { Period } from '@/components/classwork/week-timetable';
import { Panels } from '@/components/dashboard/parts';
import { Bar, formatDate } from '@/components/exams/shared';
import type {
    StudentResult,
    WifaqResult,
} from '@/components/exams/family-results';
import type { PayAccount } from '@/components/finance/how-to-pay';
import { Money, Panel, Stat } from '@/components/finance/shared';
import {
    ExamDates,
    HoursChart,
    PrayerStrip,
    ResultCard,
    type Prayer,
    type StudentExam,
    type StudentSubject,
    type StudyDay,
} from '@/components/student/dashboard-widgets';
import {
    HomeworkList,
    type StudentHomework,
} from '@/components/student/homework-list';
import { Button } from '@/components/ui/button';
import { useRefresh } from '@/hooks/use-refresh';
import { useI18n } from '@/lib/i18n';
import {
    attendance,
    fees,
    homework,
    idCard,
    notices,
    remarks,
    results,
    timetable,
} from '@/routes/student';

export type Props = {
    homeworkPagination?: import('@/components/student/homework-history-controls').HomeworkPagination;
    homeworkFilters?: import('@/components/student/homework-history-controls').HomeworkFilters;
    historyPagination?: import('@/components/student/homework-history-controls').HomeworkPagination | null;
    historySearch?: string;
    student: {
        id: number;
        name: string;
        class: string;
        roll: string;
        admissionNumber: string | null;
        academicYear: string | null;
        photo: string | null;
    };
    kpis: {
        /** Of the latest result; none before it or while marks are missing. */
        average: number | null;
        grade: string | null;
        /** Against the exam before; none after the first exam. */
        trend: number | null;
        todayClasses: number;
        dueHomework: number;
        overdueHomework: number;
    };
    currentDarja: {
        id: number;
        name: string;
        academicYear: string | null;
    } | null;
    subjects: StudentSubject[];
    upcoming: (Period & {
        isPast: boolean;
        isCurrent: boolean;
        minutesUntil: number;
    })[];
    timetable: Period[];
    homework: StudentHomework[];
    studyHours: { thisWeek: number; lastWeek: number; days: StudyDay[] };
    attendance: {
        percent: number | null;
        present: number;
        absent: number;
        /** Half days, leave and excused. */
        other: number;
        total: number;
        /** Only on the attendance page. */
        days: AttendanceDay[];
        /** Only when the madrasa has set a limit. */
        trend: 'steady' | 'dropping' | null;
    };
    /** Only on the attendance page, and only for an account with a student. */
    report?: FamilyAttendance | null;
    threads: {
        id: number;
        title: string;
        author: string;
        messages: { id: number; author: string; body: string }[];
    }[];
    fees: {
        amount: number;
        paid: number;
        balance: number;
        dueDate: string | null;
        overdue: boolean;
        history: {
            id: number;
            title: string;
            amount: number;
            paid: number;
            balance: number;
            late: boolean;
            dueDate: string | null;
            receipts: { number: string; amount: number; paidOn: string }[];
        }[];
    };
    latestResult: StudentResult | null;
    resultsHistory: StudentResult[];
    wifaqResults: WifaqResult[];
    howToPay: PayAccount | null;
    upcomingExams: StudentExam[];
    hifz: {
        enrolled: boolean;
        parasDone: number;
        today: HifzLesson[];
        recent: HifzLesson[];
        pagination: import('@/components/student/homework-history-controls').HomeworkPagination | null;
    };
    remarks: Remark[];
    leave: Leave[];
    diary: DiaryEntry[];
    notices: NoticeItem[];
    prayer: Prayer;
};

export default function StudentDashboard(props: Props) {
    const { student, kpis, currentDarja, upcoming, hifz } = props;
    const { t, n, locale } = useI18n();
    useRefresh(
        60000,
        [
            'student',
            'kpis',
            'upcoming',
            'homework',
            'studyHours',
            'attendance',
            'threads',
            'fees',
            'latestResult',
            'upcomingExams',
            'hifz',
            'remarks',
            'notices',
            'prayer',
        ],
        { background: 'pause' },
    );
    const next = upcoming.find((lesson) => lesson.minutesUntil > 0);
    const waiting = props.homework.filter((work) => work.status === 'pending');
    const className = currentDarja?.name || student.class;

    return (
        <>
            <Head title={t('studentHome.title')} />
            <AdminPageContent className="min-w-0 break-words">
                <AdminPageHeader
                    title={t('teacherHome.welcome', { name: student.name })}
                    description={
                        [
                            className,
                            currentDarja?.academicYear ?? student.academicYear,
                            student.roll &&
                                t('studentHome.roll', { roll: student.roll }),
                        ]
                            .filter(Boolean)
                            .join(' · ') || t('studentHome.noClass')
                    }
                    actions={
                        <div className="flex flex-wrap gap-2">
                            <Button asChild variant="outline">
                                <Link href={idCard.url()}>
                                    <IdCard aria-hidden="true" />
                                    {t('nav.myIdCard')}
                                </Link>
                            </Button>
                            <Button asChild variant="outline">
                                <Link href="/student/leave-requests">
                                    <FileText aria-hidden="true" />
                                    {t('studentHome.askLeave')}
                                </Link>
                            </Button>
                            <Button asChild>
                                <Link href="/student/discussions">
                                    <MessageCircle aria-hidden="true" />
                                    {t('messages.classes')}
                                </Link>
                            </Button>
                        </div>
                    }
                />
                {!className && (
                    <p className="rounded-xl bg-warning-soft px-4 py-3 text-sm text-warning-ink">
                        {t('studentHome.noClassHint')}
                    </p>
                )}
                <PrayerStrip prayer={props.prayer} />
                <dl className="grid grid-cols-1 gap-3 min-[400px]:grid-cols-2 xl:grid-cols-4">
                    <Stat
                        label={t('teacherHome.lessonsToday')}
                        value={n(kpis.todayClasses)}
                        href={timetable.url()}
                        hint={
                            next &&
                            t('studentHome.nextLesson', {
                                time: formatClock(next.startsAt, locale),
                            })
                        }
                    />
                    <Stat
                        label={t('parent.homeworkLeft')}
                        value={n(kpis.dueHomework)}
                        href={homework.url()}
                        tone={kpis.overdueHomework > 0 ? 'bad' : 'plain'}
                        hint={
                            kpis.overdueHomework > 0
                                ? t('parent.homeworkLate', {
                                      count: n(kpis.overdueHomework),
                                  })
                                : undefined
                        }
                    />
                    <Stat
                        label={t('nav.attendance')}
                        href={attendance.url()}
                        value={
                            props.attendance.percent === null ? (
                                '—'
                            ) : (
                                <bdi>{n(props.attendance.percent)}%</bdi>
                            )
                        }
                        tone={
                            props.attendance.trend === 'dropping'
                                ? 'bad'
                                : 'plain'
                        }
                        hint={
                            props.attendance.trend === 'dropping'
                                ? t('studentHome.attendanceLow')
                                : props.attendance.total > 0
                                  ? t('studentHome.presentAbsent', {
                                        present: n(props.attendance.present),
                                        absent: n(props.attendance.absent),
                                    })
                                  : t('parent.noAttendance')
                        }
                    />
                    <Stat
                        label={t('studentHome.latestResult')}
                        href={results.url()}
                        value={
                            props.latestResult ? (
                                kpis.average === null ? (
                                    t('exams.incompleteResult')
                                ) : (
                                    <bdi>
                                        {[`${n(kpis.average)}%`, kpis.grade]
                                            .filter(Boolean)
                                            .join(' · ')}
                                    </bdi>
                                )
                            ) : (
                                '—'
                            )
                        }
                        hint={
                            kpis.trend === null ? undefined : (
                                <>
                                    <bdi dir="ltr">
                                        {kpis.trend > 0 ? '+' : ''}
                                        {n(kpis.trend)}%
                                    </bdi>{' '}
                                    {t('studentHome.sinceLastExam')}
                                </>
                            )
                        }
                    />
                </dl>

                <Panels>
                    <Panel
                        title={t('teacherHome.today')}
                        actions={<More href={timetable.url()} />}
                    >
                        <TodayLessons
                            empty={t('studentHome.noLessons')}
                            lessons={upcoming.map((lesson) => ({
                                ...lesson,
                                title: lesson.subject ?? '',
                                details: [lesson.teacher, lesson.room],
                            }))}
                        />
                    </Panel>
                    <Panel
                        title={t('homework.title')}
                        actions={<More href={homework.url()} />}
                    >
                        <HomeworkList
                            items={waiting.slice(0, 4)}
                            empty={t('parent.homeworkDone')}
                        />
                    </Panel>
                    {hifz.enrolled && (
                        <Panel title={t('studentHome.hifz')} actions={<More href="/student/hifz" />}>
                            <div>
                                <p className="mb-1.5 text-sm">
                                    {t('studentHome.parasDone', {
                                        count: n(hifz.parasDone),
                                    })}
                                </p>
                                <Bar
                                    value={(hifz.parasDone / 30) * 100}
                                    tone="good"
                                />
                            </div>
                            <HifzLessons
                                lessons={
                                    hifz.today.length > 0
                                        ? hifz.today
                                        : hifz.recent.slice(0, 4)
                                }
                            />
                        </Panel>
                    )}
                    <Panel
                        title={t('nav.notices')}
                        actions={<More href={notices.url()} />}
                    >
                        <NoticeList short notices={props.notices.slice(0, 4)} />
                    </Panel>
                    <Panel
                        title={t('parent.nextExams')}
                        actions={<More href={results.url()} />}
                    >
                        <ExamDates exams={props.upcomingExams.slice(0, 5)} />
                    </Panel>
                    {props.latestResult && (
                        <Panel title={t('studentHome.latestResult')}>
                            <ResultCard result={props.latestResult} />
                        </Panel>
                    )}
                    {props.fees.amount > 0 && (
                        <Panel
                            title={t('nav.fees')}
                            actions={<More href={fees.url()} />}
                        >
                            <p className="text-sm">
                                {t('finance.left')}:{' '}
                                <Money
                                    value={props.fees.balance}
                                    className="text-lg font-bold"
                                />
                            </p>
                            {props.fees.balance > 0 && props.fees.dueDate && (
                                <p
                                    className={`text-sm ${props.fees.overdue ? 'font-medium text-danger-ink' : 'text-muted-foreground'}`}
                                >
                                    {t(
                                        props.fees.overdue
                                            ? 'homework.wasDue'
                                            : 'homework.due',
                                        {
                                            date: formatDate(
                                                props.fees.dueDate,
                                                locale,
                                            ),
                                        },
                                    )}
                                </p>
                            )}
                        </Panel>
                    )}
                    {props.remarks.length > 0 && (
                        <Panel
                            title={t('remarks.title')}
                            actions={<More href={remarks.url()} />}
                        >
                            <RemarkList remarks={props.remarks} />
                        </Panel>
                    )}
                    {props.threads.length > 0 && (
                        <Panel
                            title={t('messages.classes')}
                            actions={<More href="/student/discussions" />}
                        >
                            <Discussions threads={props.threads} />
                        </Panel>
                    )}
                    <Panel
                        title={t('studentHome.hours')}
                        hint={t('studentHome.hoursHint')}
                        actions={<More href={attendance.url()} />}
                    >
                        <HoursChart {...props.studyHours} />
                    </Panel>
                </Panels>
            </AdminPageContent>
        </>
    );
}

function Discussions({ threads }: Pick<Props, 'threads'>) {
    return (
        <ul className="divide-y divide-border text-sm">
            {threads.map((thread) => (
                <li key={thread.id} className="py-2.5 first:pt-0">
                    <Link
                        href={`/student/discussions/${thread.id}`}
                        className="font-medium break-words text-brand-ink underline-offset-4 hover:underline"
                    >
                        <bdi>{thread.title}</bdi>
                    </Link>
                    {thread.messages[0] && (
                        <p className="mt-0.5 line-clamp-2 text-xs break-words text-muted-foreground">
                            <bdi>{thread.messages[0].author}</bdi>
                            {': '}
                            <bdi>{thread.messages[0].body}</bdi>
                        </p>
                    )}
                </li>
            ))}
        </ul>
    );
}

function More({ href }: { href: string }): ReactNode {
    const { t } = useI18n();

    return (
        <Button asChild size="sm" variant="outline">
            <Link href={href}>{t('studentProfile.seeAll')}</Link>
        </Button>
    );
}

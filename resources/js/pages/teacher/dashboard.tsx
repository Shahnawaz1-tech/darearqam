import { Head, Link, usePage } from '@inertiajs/react';
import { CalendarCheck, IdCard, QrCode } from 'lucide-react';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import { NoticeList, type NoticeItem } from '@/components/classwork/notice-list';
import { formatDateTime } from '@/components/classwork/shared';
import { TodayLessons } from '@/components/classwork/today-lessons';
import {
    Lines,
    Open,
    Panels,
    ToDoPanel,
} from '@/components/dashboard/parts';
import { formatDate, typeKey } from '@/components/exams/shared';
import { Panel, Pill, Stat } from '@/components/finance/shared';
import {
    Measures,
    registerUrl,
    type ClassToday,
} from '@/components/teacher/parts';
import { Button } from '@/components/ui/button';
import { useRefresh } from '@/hooks/use-refresh';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import { notices } from '@/routes/teacher';
import { index as myClasses } from '@/routes/teacher/classes';
import { index as hifz } from '@/routes/teacher/hifz';

type Props = {
    kpis: {
        totalStudents: number;
        classesToday: number;
        pendingHomework: number;
        attendanceToday: number | null;
    };
    announcements: NoticeItem[];
    upcoming: {
        id: number;
        subject: string;
        className: string;
        startsAt: string;
        endsAt: string;
        room: string;
        topic: string;
        liveUrl: string | null;
        isPast: boolean;
        isCurrent: boolean;
    }[];
    homeworkStatus: {
        id: number;
        title: string;
        className: string;
        submitted: number;
        total: number;
        dueAt: string | null;
    }[];
    exams: {
        id: number;
        title: string;
        type: string;
        className: string | null;
        date: string | null;
        held: boolean;
    }[];
    classes: ClassToday[];
    /** The register that is due now. */
    attendanceSession: string | null;
    attendanceDate: string;
    /** Why there are no lessons today; empty when it is the weekly day off. */
    dayOff: string | null;
    parentMessages: {
        id: number;
        guardian: string;
        student: string | null;
        subject: string;
        body: string;
        date: string | null;
        isNew: boolean;
    }[];
    notifications: {
        id: string;
        title: string;
        detail: string;
        date: string | null;
    }[];
    hifzPending: { id: number; name: string }[];
    leavePending: { id: number; studentName: string }[];
    atRisk: { id: number; name: string; percent: number }[];
};

export default function TeacherDashboard(props: Props) {
    const { t, n, locale } = useI18n();
    const { auth } = usePage<{ auth: { user: { name: string } | null } }>()
        .props;
    useRefresh(60000, [
        'kpis',
        'announcements',
        'upcoming',
        'homeworkStatus',
        'exams',
        'classes',
        'attendanceSession',
        'parentMessages',
        'notifications',
        'hifzPending',
        'leavePending',
        'atRisk',
    ]);
    const { kpis } = props;
    return (
        <>
            <Head title={t('teacherHome.title')} />
            <AdminPageContent className="min-w-0 break-words">
                <AdminPageHeader
                    title={t('teacherHome.welcome', {
                        name: auth.user?.name ?? '',
                    })}
                    description={formatDate(props.attendanceDate, locale)}
                    actions={
                        <div className="flex flex-wrap gap-2">
                            <Button asChild variant="outline">
                                <Link href="/staff/id-card">
                                    <IdCard aria-hidden="true" />
                                    {t('nav.myIdCard')}
                                </Link>
                            </Button>
                            <Button asChild variant="outline">
                                <Link href="/attendance/scan">
                                    <QrCode aria-hidden="true" />
                                    {t('nav.attendanceScan')}
                                </Link>
                            </Button>
                            <Button asChild>
                                <Link href="/teacher/attendance">
                                    <CalendarCheck aria-hidden="true" />
                                    {t('teacherHome.markAttendance')}
                                </Link>
                            </Button>
                        </div>
                    }
                />
                <dl className="grid grid-cols-1 gap-3 min-[400px]:grid-cols-2 xl:grid-cols-4">
                    <Stat
                        label={t('teacherHome.students')}
                        value={n(kpis.totalStudents)}
                        href={myClasses.url()}
                    />
                    <Stat
                        label={t('teacherHome.lessonsToday')}
                        value={n(kpis.classesToday)}
                        href="/teacher/timetable"
                    />
                    <Stat
                        label={t('teacherHome.toGrade')}
                        value={n(kpis.pendingHomework)}
                        href="/teacher/homework"
                    />
                    <Stat
                        label={t('teacherHome.attendanceToday')}
                        href="/teacher/attendance"
                        value={
                            kpis.attendanceToday === null
                                ? '—'
                                : `${n(kpis.attendanceToday)}%`
                        }
                    />
                </dl>

                <Panels>
                    <Lessons {...props} />
                    <ToDo {...props} />
                    <Panel
                        title={t('exams.title')}
                        actions={<Open href="/teacher/exams" />}
                    >
                        <Lines
                            items={props.exams.slice(0, 5)}
                            empty={t('exams.noneAhead')}
                            href={(exam) => `/teacher/exams/${exam.id}`}
                            title={(exam) => exam.title}
                            text={(exam) => (
                                <>
                                    <bdi>{exam.className}</bdi>
                                    {' · '}
                                    {t(typeKey(exam.type))}
                                    {' · '}
                                    <bdi>{formatDate(exam.date, locale)}</bdi>
                                </>
                            )}
                            end={(exam) =>
                                exam.held && (
                                    <Pill tone="wait">
                                        {t('exams.waitingResults')}
                                    </Pill>
                                )
                            }
                        />
                    </Panel>
                    <Panel
                        title={t('teacherHome.homework')}
                        actions={<Open href="/teacher/homework" />}
                    >
                        <Lines
                            items={props.homeworkStatus}
                            empty={t('teacherHome.noHomework')}
                            title={(item) => item.title}
                            text={(item) => (
                                <>
                                    <bdi>{item.className}</bdi>
                                    {item.dueAt && (
                                        <>
                                            {' · '}
                                            {t('homework.due', {
                                                date: formatDate(
                                                    item.dueAt,
                                                    locale,
                                                ),
                                            })}
                                        </>
                                    )}
                                </>
                            )}
                            end={(item) => (
                                <span className="text-xs whitespace-nowrap text-muted-foreground">
                                    {t('teacherHome.handedIn', {
                                        done: n(item.submitted),
                                        total: n(item.total),
                                    })}
                                </span>
                            )}
                        />
                    </Panel>
                    <Panel
                        title={t('messages.title')}
                        actions={<Open href="/teacher/messages" />}
                    >
                        <Lines
                            items={props.parentMessages}
                            empty={t('teacherHome.noMessages')}
                            title={(item) => item.subject || item.guardian}
                            text={(item) => (
                                <>
                                    <bdi>{item.guardian}</bdi>
                                    {item.student && (
                                        <>
                                            {' · '}
                                            <bdi>{item.student}</bdi>
                                        </>
                                    )}
                                    <span className="mt-0.5 line-clamp-2 text-foreground">
                                        <bdi>{item.body}</bdi>
                                    </span>
                                </>
                            )}
                            end={(item) =>
                                item.isNew && (
                                    <Pill tone="info">{t('parent.new')}</Pill>
                                )
                            }
                        />
                    </Panel>
                    <Panel
                        title={t('nav.announcements')}
                        actions={<Open href={notices.url()} />}
                    >
                        <NoticeList short notices={props.announcements} />
                    </Panel>
                    {props.notifications.length > 0 && (
                        <Panel title={t('teacherHome.notifications')}>
                            <Lines
                                items={props.notifications}
                                empty=""
                                title={(item) => item.title}
                                text={(item) => (
                                    <>
                                        {item.date &&
                                            formatDateTime(item.date, locale)}
                                        {item.detail && (
                                            <span className="mt-0.5 block text-foreground">
                                                <bdi>{item.detail}</bdi>
                                            </span>
                                        )}
                                    </>
                                )}
                            />
                        </Panel>
                    )}
                    {props.atRisk.length > 0 && (
                        <Panel title={t('teacherHome.lowAttendance')}>
                            <Measures items={props.atRisk} tone="bad" />
                        </Panel>
                    )}
                </Panels>
            </AdminPageContent>
        </>
    );
}

/** The periods of today, with the one that is on now. */
function Lessons({ upcoming, dayOff }: Pick<Props, 'upcoming' | 'dayOff'>) {
    const { t } = useI18n();

    return (
        <Panel
            title={t('teacherHome.today')}
            actions={<Open href="/teacher/timetable" />}
        >
            {dayOff !== null && (
                <p className="mb-2 text-sm font-medium">
                    {dayOff === '' ? (
                        t('teacherHome.weeklyDayOff')
                    ) : (
                        <bdi>{dayOff}</bdi>
                    )}
                </p>
            )}
            <TodayLessons
                empty={t('teacherHome.noLessons')}
                lessons={upcoming.map((lesson) => ({
                    ...lesson,
                    title: lesson.subject || lesson.className,
                    details: [
                        // A lesson without a subject already has the class as its title.
                        lesson.subject ? lesson.className : null,
                        lesson.room,
                        lesson.topic,
                    ],
                    startsAt: lesson.startsAt.slice(11, 16),
                    endsAt: lesson.endsAt.slice(11, 16),
                }))}
            />
        </Panel>
    );
}

/** What waits for this teacher. Each line leads to where it is done. */
function ToDo({
    classes,
    attendanceSession,
    attendanceDate,
    kpis,
    exams,
    hifzPending,
    leavePending,
}: Props) {
    const { t, n } = useI18n();
    const counted = (
        key: TranslationKey,
        count: number,
        href: string,
    ): { key: string; label: string; href: string }[] =>
        count === 0 ? [] : [{ key, label: t(key, { count: n(count) }), href }];
    const tasks = [
        ...classes.flatMap((item) => {
            const due = item.today.find(
                (session) => session.key === attendanceSession,
            );

            return due && item.studentCount > 0 && due.marked === 0
                ? [
                      {
                          key: `attendance-${item.id}`,
                          label: t('teacherHome.do.attendance', {
                              class: item.name,
                              session: due.name,
                          }),
                          href: registerUrl(item.id, attendanceDate, due.key),
                      },
                  ]
                : [];
        }),
        ...counted('teacherHome.do.hifz', hifzPending.length, hifz.url()),
        ...counted(
            'teacherHome.do.homework',
            kpis.pendingHomework,
            '/teacher/homework',
        ),
        ...counted(
            'teacherHome.do.marks',
            exams.filter((exam) => exam.held).length,
            '/teacher/exams',
        ),
        ...counted(
            'teacherHome.do.leave',
            leavePending.length,
            '/teacher/leave-requests',
        ),
    ];

    return <ToDoPanel tasks={tasks} />;
}

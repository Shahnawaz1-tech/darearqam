import { Head, Link, usePage } from '@inertiajs/react';
import {
    CalendarCheck,
    ChevronRight,
    IdCard,
    QrCode,
} from 'lucide-react';
import type { ReactNode } from 'react';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import { RemarkCategory } from '@/components/classwork/remark-list';
import { formatDateTime } from '@/components/classwork/shared';
import { TodayLessons } from '@/components/classwork/today-lessons';
import { Bar, formatDate, typeKey } from '@/components/exams/shared';
import { Panel, Pill, Stat, Stats } from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { useRefresh } from '@/hooks/use-refresh';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import { index as hifz } from '@/routes/teacher/hifz';

type ClassRow = {
    id: number;
    name: string;
    studentCount: number;
    /** The registers of today, with how many students are marked. */
    today: { key: string; name: string; marked: number }[];
};

type Props = {
    kpis: {
        totalStudents: number;
        classesToday: number;
        pendingHomework: number;
        attendanceToday: number | null;
    };
    performance: { name: string; value: number }[];
    announcements: {
        id: number;
        title: string;
        detail: string;
        date: string | null;
        isNew: boolean;
    }[];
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
    attendanceWeek: {
        classes: ClassRow[];
        rows: { day: string; percent: number | null }[];
    };
    /** The register that is due now. */
    attendanceSession: string | null;
    attendanceDate: string;
    /** Why there are no lessons today; empty when it is the weekly day off. */
    dayOff: string | null;
    topStudents: { id: number; name: string; percent: number }[];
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
    studentRemarks: {
        id: number;
        studentName: string;
        category: string;
        body: string;
        date: string;
    }[];
    atRisk: { id: number; name: string; percent: number }[];
};

export default function TeacherDashboard(props: Props) {
    const { t, n, locale } = useI18n();
    const { auth } = usePage<{ auth: { user: { name: string } | null } }>()
        .props;
    useRefresh(30000, [
        'kpis',
        'performance',
        'announcements',
        'upcoming',
        'homeworkStatus',
        'exams',
        'attendanceWeek',
        'attendanceSession',
        'topStudents',
        'parentMessages',
        'notifications',
        'hifzPending',
        'leavePending',
        'studentRemarks',
        'atRisk',
    ]);
    const { kpis, attendanceWeek } = props;
    const classes = attendanceWeek.classes;
    const register = (classId: number, session: string) =>
        `/teacher/attendance?class_id=${classId}&date=${props.attendanceDate}&session=${session}`;

    return (
        <>
            <Head title={t('teacherHome.title')} />
            <AdminPageContent>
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
                <Stats>
                    <Stat
                        label={t('teacherHome.students')}
                        value={n(kpis.totalStudents)}
                    />
                    <Stat
                        label={t('teacherHome.lessonsToday')}
                        value={n(kpis.classesToday)}
                    />
                    <Stat
                        label={t('teacherHome.toGrade')}
                        value={n(kpis.pendingHomework)}
                    />
                    <Stat
                        label={t('teacherHome.attendanceToday')}
                        value={
                            kpis.attendanceToday === null
                                ? '—'
                                : `${n(kpis.attendanceToday)}%`
                        }
                    />
                </Stats>

                <div className="grid items-start gap-4 lg:grid-cols-2">
                    <Lessons {...props} />
                    <ToDo {...props} register={register} />
                </div>

                <Panel title={t('teacherHome.myClasses')}>
                    {classes.length === 0 ? (
                        <Nothing>{t('teacherHome.noClasses')}</Nothing>
                    ) : (
                        <ul className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                            {classes.map((item) => (
                                <li
                                    key={item.id}
                                    className="min-w-0 rounded-xl border border-border p-3"
                                >
                                    <p className="font-semibold break-words">
                                        <bdi>{item.name}</bdi>
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        {t('teacherHome.studentCount', {
                                            count: n(item.studentCount),
                                        })}
                                    </p>
                                    {item.studentCount > 0 && (
                                        <ul className="mt-2 flex flex-wrap gap-2">
                                            {item.today.map((session) => (
                                                <li key={session.key}>
                                                    <Link
                                                        href={register(
                                                            item.id,
                                                            session.key,
                                                        )}
                                                        className="inline-flex min-h-9 items-center gap-2 rounded-lg border border-border px-2.5 text-xs font-medium hover:border-brand focus-visible:outline-2 focus-visible:outline-brand"
                                                    >
                                                        <bdi>
                                                            {session.name}
                                                        </bdi>
                                                        <Pill
                                                            tone={
                                                                session.marked ===
                                                                0
                                                                    ? 'quiet'
                                                                    : session.marked <
                                                                        item.studentCount
                                                                      ? 'wait'
                                                                      : 'good'
                                                            }
                                                        >
                                                            {`${n(session.marked)}/${n(item.studentCount)}`}
                                                        </Pill>
                                                    </Link>
                                                </li>
                                            ))}
                                        </ul>
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                </Panel>

                <div className="grid items-start gap-4 lg:grid-cols-2">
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
                    <Panel title={t('nav.notices')}>
                        <Lines
                            items={props.announcements}
                            empty={t('teacherHome.noNotices')}
                            title={(item) => item.title}
                            text={(item) => (
                                <>
                                    {formatDate(
                                        item.date?.slice(0, 10) ?? null,
                                        locale,
                                    )}
                                    {item.detail && (
                                        <span className="mt-0.5 line-clamp-3 whitespace-pre-line text-foreground">
                                            <bdi>{item.detail}</bdi>
                                        </span>
                                    )}
                                </>
                            )}
                            end={(item) =>
                                item.isNew && (
                                    <Pill tone="info">{t('parent.new')}</Pill>
                                )
                            }
                        />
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
                    {attendanceWeek.rows.length > 0 && (
                        <Panel title={t('teacherHome.attendanceWeek')}>
                            <Measures
                                items={attendanceWeek.rows.flatMap((row) =>
                                    row.percent === null
                                        ? []
                                        : [
                                              {
                                                  id: row.day,
                                                  name: formatDate(
                                                      row.day,
                                                      locale,
                                                  ),
                                                  percent: row.percent,
                                              },
                                          ],
                                )}
                            />
                        </Panel>
                    )}
                    {props.performance.length > 0 && (
                        <Panel
                            title={t('teacherHome.subjects')}
                            hint={t('teacherHome.published')}
                        >
                            <Measures
                                items={props.performance.map((item) => ({
                                    id: item.name,
                                    name: item.name,
                                    percent: item.value,
                                }))}
                            />
                        </Panel>
                    )}
                    {props.topStudents.length > 0 && (
                        <Panel
                            title={t('dashboardWidgets.topPerformingStudents')}
                            hint={t('teacherHome.published')}
                        >
                            <Measures items={props.topStudents} tone="good" />
                        </Panel>
                    )}
                    {props.studentRemarks.length > 0 && (
                        <Panel
                            title={t('teacherHome.remarks')}
                            actions={<Open href="/teacher/remarks" />}
                        >
                            <Lines
                                items={props.studentRemarks}
                                empty=""
                                title={(item) => item.studentName}
                                text={(item) => (
                                    <span className="line-clamp-2 text-foreground">
                                        <bdi>{item.body}</bdi>
                                    </span>
                                )}
                                end={(item) => (
                                    <Pill tone="quiet">
                                        <RemarkCategory value={item.category} />
                                    </Pill>
                                )}
                            />
                        </Panel>
                    )}
                </div>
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
    attendanceWeek,
    attendanceSession,
    kpis,
    exams,
    hifzPending,
    leavePending,
    register,
}: Props & { register: (classId: number, session: string) => string }) {
    const { t, n } = useI18n();
    const counted = (
        key: TranslationKey,
        count: number,
        href: string,
    ): { key: string; label: ReactNode; href: string }[] =>
        count === 0 ? [] : [{ key, label: t(key, { count: n(count) }), href }];
    const tasks = [
        ...attendanceWeek.classes.flatMap((item) => {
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
                          href: register(item.id, due.key),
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

    return (
        <Panel title={t('teacherHome.toDo')}>
            {tasks.length === 0 ? (
                <Nothing>{t('teacherHome.allDone')}</Nothing>
            ) : (
                <ul className="divide-y divide-border text-sm">
                    {tasks.map((task) => (
                        <li key={task.key}>
                            <Link
                                href={task.href}
                                className="flex min-h-11 items-center justify-between gap-3 py-2 font-medium hover:text-brand-ink focus-visible:outline-2 focus-visible:outline-brand"
                            >
                                <span className="min-w-0 break-words">
                                    {task.label}
                                </span>
                                <ChevronRight
                                    className="size-4 shrink-0 text-muted-foreground rtl:rotate-180"
                                    aria-hidden="true"
                                />
                            </Link>
                        </li>
                    ))}
                </ul>
            )}
        </Panel>
    );
}

function Open({ href }: { href: string }) {
    const { t } = useI18n();

    return (
        <Button asChild size="sm" variant="outline">
            <Link href={href}>{t('classwork.openPage')}</Link>
        </Button>
    );
}

function Nothing({ children }: { children: ReactNode }) {
    return <p className="py-2 text-sm text-muted-foreground">{children}</p>;
}

function Lines<Item extends { id: number | string }>({
    items,
    empty,
    href,
    title,
    text,
    end,
}: {
    items: Item[];
    empty: string;
    href?: (item: Item) => string;
    title: (item: Item) => string;
    text: (item: Item) => ReactNode;
    end?: (item: Item) => ReactNode;
}) {
    if (items.length === 0) return <Nothing>{empty}</Nothing>;

    return (
        <ul className="divide-y divide-border text-sm">
            {items.map((item) => (
                <li
                    key={item.id}
                    className="flex items-start justify-between gap-3 py-2.5"
                >
                    <div className="min-w-0">
                        <p className="font-medium break-words">
                            {href ? (
                                <Link
                                    href={href(item)}
                                    className="text-brand-ink underline-offset-4 hover:underline"
                                >
                                    <bdi>{title(item)}</bdi>
                                </Link>
                            ) : (
                                <bdi>{title(item)}</bdi>
                            )}
                        </p>
                        <div className="mt-0.5 text-xs break-words text-muted-foreground">
                            {text(item)}
                        </div>
                    </div>
                    {end && <div className="shrink-0">{end(item)}</div>}
                </li>
            ))}
        </ul>
    );
}

/** Names with a percentage, longest list first as the server sorted it. */
function Measures({
    items,
    tone,
}: {
    items: { id: number | string; name: string; percent: number }[];
    tone?: 'good' | 'bad';
}) {
    const { n } = useI18n();

    return (
        <ul className="grid gap-3 text-sm">
            {items.map((item) => (
                <li key={item.id}>
                    <p className="mb-1 flex justify-between gap-3">
                        <bdi className="min-w-0 break-words">{item.name}</bdi>
                        <bdi className="shrink-0 font-medium">
                            {n(item.percent)}%
                        </bdi>
                    </p>
                    <Bar value={item.percent} tone={tone} />
                </li>
            ))}
        </ul>
    );
}

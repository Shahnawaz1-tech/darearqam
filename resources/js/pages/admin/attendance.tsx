import { Head, Link } from '@inertiajs/react';
import { Filters } from '@/components/academics/filters';
import { ViewTabs } from '@/components/academics/view-tabs';
import {
    Register,
    type Person,
    type RegisterRules,
} from '@/components/attendance/register';
import {
    AttendancePage,
    PlaceState,
    classesFor,
    named,
    placeName,
    sessionOptions,
} from '@/components/attendance/shared';
import { TellParents } from '@/components/attendance/tell-parents';
import type { Choices, Place, Session } from '@/components/attendance/types';
import { formatDateTime } from '@/components/classwork/shared';
import { cardClass, formatDate } from '@/components/exams/shared';
import { Panel, Pill, Table } from '@/components/finance/shared';
import { address } from '@/components/miqdar/words';
import { Button } from '@/components/ui/button';
import { useRefresh } from '@/hooks/use-refresh';
import { useI18n } from '@/lib/i18n';
import { isolate } from '@/lib/utils';

type Student = Omit<Person, 'about' | 'words' | 'photo'> & {
    father_name: string | null;
    roll_number: string | null;
    admission_number: string | null;
    class_id: number;
    class_name: string | null;
    section_id: number | null;
    section_name: string | null;
    photo_url: string | null;
    whatsapp: string | null;
};
type Colleague = Omit<Person, 'about' | 'words' | 'photo'> & {
    email: string;
    role: 'staff' | 'member';
    avatar_url: string | null;
};
type View = 'students' | 'teachers' | 'staff';
type Values = {
    date: string;
    session: string;
    view: View;
    role: string;
    search: string;
    class_id: string;
    section_id: string;
    year: string;
    department: string;
};

/** The register of a class for one session, and those of teachers and staff. */
export default function AttendanceRegister({
    view,
    students,
    limited,
    staff,
    board,
    submission,
    date,
    today,
    sessions,
    choices,
    rules,
    filters,
    base,
}: {
    view: View;
    students: Student[];
    limited: boolean;
    staff: Colleague[];
    board: Place[];
    submission: {
        by: string | null;
        at: string;
        is_late: boolean;
        students: number;
        marked: number;
    } | null;
    date: string;
    today: string;
    sessions: Session[];
    choices: Choices;
    rules: RegisterRules & { day_off: string | null; overdue: boolean };
    filters: Values;
    base: string;
}) {
    const { t, n, locale } = useI18n();
    const isOffice = base.startsWith('/admin');
    // Scans, synced phones and other people's marks come in without a reload.
    useRefresh(60000, ['students', 'staff', 'board', 'submission', 'rules']);
    const classes = classesFor(choices, filters).filter(
        (item) => item.is_active || String(item.id) === filters.class_id,
    );
    const chosen = choices.classes.find(
        (item) => String(item.id) === filters.class_id,
    );
    const section = chosen?.sections.find(
        (item) => String(item.id) === filters.section_id,
    );
    const day = formatDate(date, locale);
    const session = sessions.find((item) => item.key === filters.session);
    const people: Person[] =
        view === 'students'
            ? students.map((student) => ({
                  ...student,
                  photo: student.photo_url,
                  about: [
                      student.roll_number &&
                          t('attendance.roll', { number: student.roll_number }),
                      student.admission_number,
                      student.father_name,
                      !chosen && student.class_name,
                      !section && student.section_name,
                  ]
                      .filter(Boolean)
                      .join(' · '),
                  words: `${student.roll_number ?? ''} ${student.admission_number ?? ''}`,
              }))
            : staff.map((person) => ({
                  ...person,
                  photo: person.avatar_url,
                  about: person.email,
                  words: person.email,
              }));
    const open = board.filter(
        (place) => place.state === 'none' || place.state === 'partial',
    ).length;

    return (
        <AttendancePage
            title={t('attendance.register')}
            hint={t('attendance.registerHint')}
            actions={
                view === 'students' && (
                    <TellParents
                        students={students}
                        date={date}
                        session={session?.name ?? filters.session}
                        className="h-9"
                    />
                )
            }
        >
            <Head title={t('attendance.register')} />
            {isOffice && (
                <ViewTabs
                    label={t('attendance.whose')}
                    items={(['students', 'teachers', 'staff'] as const).map(
                        (item) => ({
                            key: item,
                            label: t(`attendance.view.${item}`),
                            href: address(base, {
                                view: item,
                                date,
                                session: filters.session,
                            }),
                            active: view === item,
                        }),
                    )}
                />
            )}
            <Filters
                key={`${view}-${filters.class_id}`}
                url={base}
                values={filters}
                pairs
                search={t('attendance.searchPeople')}
                keep={{ view }}
                fields={[
                    {
                        name: 'date',
                        label: t('attendance.date'),
                        options: [],
                        date: true,
                    },
                    {
                        name: 'session',
                        label: t('attendance.session'),
                        options: sessionOptions(sessions),
                        required: true,
                    },
                    ...(view === 'students'
                        ? [
                              {
                                  name: 'year',
                                  label: t('academics.session'),
                                  options:
                                      choices.sessions.length > 1
                                          ? named(choices.sessions)
                                          : [],
                                  clears: ['class_id', 'section_id'],
                              },
                              {
                                  name: 'department',
                                  label: t('academics.department'),
                                  options:
                                      choices.departments.length > 1
                                          ? named(choices.departments)
                                          : [],
                                  clears: ['class_id', 'section_id'],
                              },
                              {
                                  name: 'class_id',
                                  label: t('classwork.class'),
                                  options: named(classes),
                                  clears: ['section_id'],
                              },
                              {
                                  name: 'section_id',
                                  label: t('classwork.section'),
                                  options: named(chosen?.sections ?? []),
                              },
                          ]
                        : []),
                ]}
            />

            {(rules.closed || rules.locked) && (
                <Notice tone="wait">
                    {rules.closed ?? t('attendance.lockedText')}
                </Notice>
            )}
            {!rules.closed && rules.day_off !== null && (
                <Notice tone="info">
                    {rules.day_off === ''
                        ? t('attendance.weeklyOff', { date: day })
                        : t('attendance.holiday', {
                              date: day,
                              name: rules.day_off,
                          })}
                </Notice>
            )}
            {submission && (
                <Notice tone="good">
                    {t('attendance.handedIn', {
                        name: isolate(submission.by ?? '—'),
                        time: formatDateTime(submission.at, locale),
                        marked: n(submission.marked),
                        students: n(submission.students),
                    })}{' '}
                    {submission.is_late && (
                        <Pill tone="wait">{t('attendance.handedInLate')}</Pill>
                    )}
                </Notice>
            )}
            {chosen && !submission && rules.overdue && !rules.closed && (
                <Notice tone="wait">{t('attendance.overdueText')}</Notice>
            )}

            {view === 'students' && !chosen && !filters.search && (
                <Panel
                    title={t('attendance.boardTitle')}
                    hint={
                        open === 0
                            ? t('attendance.boardDone')
                            : t('attendance.boardOpen', { count: n(open) })
                    }
                >
                    {board.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            {t('attendance.noClasses')}
                        </p>
                    ) : (
                        <Table
                            label={t('attendance.boardTitle')}
                            rows={board
                                .filter((place) =>
                                    classes.some(
                                        (item) => item.id === place.class_id,
                                    ),
                                )
                                .map((place) => ({
                                    ...place,
                                    id: `${place.class_id}-${place.section_id}`,
                                }))}
                            columns={[
                                {
                                    label: t('classwork.class'),
                                    main: true,
                                    cell: (place) => (
                                        <bdi>{placeName(place)}</bdi>
                                    ),
                                },
                                {
                                    label: t('attendance.markedOf'),
                                    amount: true,
                                    cell: (place) => (
                                        <bdi className="tabular-nums">
                                            {n(place.marked)} /{' '}
                                            {n(place.students)}
                                        </bdi>
                                    ),
                                },
                                {
                                    label: t('attendance.stateOf'),
                                    cell: (place) => (
                                        <PlaceState state={place.state} />
                                    ),
                                },
                                {
                                    label: t('attendance.handedInBy'),
                                    cell: (place) =>
                                        place.at ? (
                                            <>
                                                <bdi>{place.by ?? '—'}</bdi>
                                                {' · '}
                                                {formatDateTime(
                                                    place.at,
                                                    locale,
                                                )}
                                            </>
                                        ) : (
                                            '—'
                                        ),
                                },
                            ]}
                            actions={(place) => (
                                <Button
                                    asChild
                                    size="sm"
                                    variant={
                                        place.state === 'submitted'
                                            ? 'outline'
                                            : 'default'
                                    }
                                >
                                    <Link
                                        href={address(base, {
                                            date,
                                            session: filters.session,
                                            year: filters.year,
                                            department: filters.department,
                                            class_id: String(place.class_id),
                                            section_id: String(
                                                place.section_id ?? '',
                                            ),
                                        })}
                                    >
                                        {t('attendance.openRegister')}
                                    </Link>
                                </Button>
                            )}
                        />
                    )}
                </Panel>
            )}

            {limited && (
                <Notice tone="info">
                    {t('attendance.limited', { count: n(students.length) })}
                </Notice>
            )}
            {(view !== 'students' ||
                chosen ||
                filters.search ||
                !limited) &&
                (view !== 'students' || chosen || people.length > 0) && (
                    <Register
                        key={[
                            view,
                            date,
                            filters.session,
                            filters.class_id,
                            filters.section_id,
                        ].join('|')}
                        kind={view === 'students' ? 'student' : 'staff'}
                        people={people}
                        date={date}
                        session={filters.session}
                        sessions={sessions}
                        rules={rules}
                        base={base}
                        saveUrl={
                            view !== 'students'
                                ? `${base}/staff`
                                : isOffice
                                  ? base
                                  : `${base}/register`
                        }
                        place={
                            chosen && !filters.search && date <= today
                                ? {
                                      class_id: chosen.id,
                                      section_id: section?.id ?? null,
                                      name: [chosen.name, section?.name]
                                          .filter(Boolean)
                                          .join(' · '),
                                  }
                                : null
                        }
                        canRemove={isOffice}
                    />
                )}
        </AttendancePage>
    );
}

function Notice({
    tone,
    children,
}: {
    tone: 'good' | 'wait' | 'info';
    children: React.ReactNode;
}) {
    const color = {
        good: 'border-success-border bg-success-soft text-success-ink',
        wait: 'border-warning-border bg-warning-soft text-warning-ink',
        info: 'border-info-border bg-info-soft text-info-ink',
    }[tone];

    return (
        <p role="status" className={`${cardClass} !p-3 text-sm ${color}`}>
            {children}
        </p>
    );
}

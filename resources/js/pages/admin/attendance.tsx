import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, BellRing, Search } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { useQuestion } from '@/components/academics/form';
import { ViewTabs } from '@/components/academics/view-tabs';
import {
    ClassBoard,
    EmptyBoard,
    type BoardPlace,
} from '@/components/attendance/class-board';
import { DayBar, SessionTabs } from '@/components/attendance/day-bar';
import { Figures } from '@/components/attendance/figures';
import {
    Register,
    type Person,
    type RegisterRules,
} from '@/components/attendance/register';
import {
    AttendancePage,
    classesFor,
    named,
    placeName,
} from '@/components/attendance/shared';
import { TellParents } from '@/components/attendance/tell-parents';
import {
    takesPart,
    type Choices,
    type DaySession,
    type Session,
} from '@/components/attendance/types';
import {
    EmptyCard,
    formatDateTime,
    useSave,
} from '@/components/classwork/shared';
import { cardClass, formatDate, inputClass } from '@/components/exams/shared';
import { Pill } from '@/components/finance/shared';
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

/**
 * Attendance of one day. First the sessions of the day and a card for each
 * class; a class opens its register. The office also marks teachers and staff.
 */
export default function AttendanceRegister({
    view,
    students,
    limited,
    staff,
    board,
    day,
    submission,
    date,
    today,
    sessions,
    running,
    canSetUp,
    choices,
    rules,
    filters,
    base,
}: {
    view: View;
    students: Student[];
    limited: boolean;
    staff: Colleague[];
    board: BoardPlace[];
    day: DaySession[];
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
    /** The session that runs now. */
    running: string | null;
    canSetUp: boolean;
    choices: Choices;
    rules: RegisterRules & {
        day_off: string | null;
        overdue: boolean;
        /** Whether this person may remind the teachers. */
        remind: boolean;
    };
    filters: Values;
    base: string;
}) {
    const { t, n, locale } = useI18n();
    const { ask, dialog } = useQuestion();
    const { processing, options } = useSave();
    const isOffice = base.startsWith('/admin');
    // Scans, synced phones and other people's marks come in without a reload.
    useRefresh(60000, [
        'students',
        'staff',
        'board',
        'day',
        'submission',
        'rules',
        'running',
    ]);
    const classes = classesFor(choices, filters).filter(
        (item) => item.is_active || String(item.id) === filters.class_id,
    );
    const chosen = choices.classes.find(
        (item) => String(item.id) === filters.class_id,
    );
    const section = chosen?.sections.find(
        (item) => String(item.id) === filters.section_id,
    );
    const session = sessions.find((item) => item.key === filters.session);
    const sessionName = session?.name ?? filters.session;
    const place = chosen
        ? placeName({ class: chosen.name, section: section?.name ?? null })
        : '';
    const title =
        place ||
        t(
            view === 'students'
                ? 'attendance.landingTitle'
                : view === 'teachers'
                  ? 'attendance.teachersTitle'
                  : 'attendance.staffTitle',
        );
    // Every way on this page keeps the day, the session and what is open.
    const go = (change: Partial<Record<keyof Values, string>>) =>
        address(base, {
            view: view === 'students' ? '' : view,
            date,
            session: filters.session,
            year: filters.year,
            department: filters.department,
            class_id: filters.class_id,
            section_id: filters.section_id,
            ...change,
        });
    const people: Person[] =
        view === 'students'
            ? students.map((student) => ({
                  ...student,
                  photo: student.photo_url,
                  about: [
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
    const onBoard = view === 'students' && !chosen && !filters.search;
    const places = board.filter((one) =>
        classes.some((item) => item.id === one.class_id),
    );
    const figures = day.find((one) => one.key === filters.session);
    const open = places.filter(
        (one) => one.state === 'none' || one.state === 'partial',
    ).length;

    return (
        <AttendancePage
            title={title}
            hint={
                place
                    ? t('attendance.markHint')
                    : t(
                          view === 'students'
                              ? 'attendance.landingHint'
                              : 'attendance.staffHint',
                      )
            }
            actions={
                <>
                    {(chosen || filters.search) && view === 'students' && (
                        <Button asChild variant="outline">
                            <Link href={go({ class_id: '', section_id: '' })}>
                                <ArrowLeft
                                    className="rtl:rotate-180"
                                    aria-hidden="true"
                                />
                                {t('attendance.backToClasses')}
                            </Link>
                        </Button>
                    )}
                    {view === 'students' && (
                        <TellParents
                            students={students}
                            date={date}
                            session={sessionName}
                            className="h-9"
                        />
                    )}
                </>
            }
        >
            <Head title={title} />
            <DayBar
                date={date}
                today={today}
                href={(value) => go({ date: value })}
            >
                {chosen ? (
                    <div className="flex min-w-0 flex-wrap gap-2 max-sm:w-full">
                        <Choose
                            label={t('classwork.class')}
                            value={filters.class_id}
                            options={named(classes)}
                            href={(class_id) =>
                                go({ class_id, section_id: '' })
                            }
                        />
                        {chosen.sections.length > 0 && (
                            <Choose
                                label={t('classwork.section')}
                                value={filters.section_id}
                                options={named(chosen.sections)}
                                all={t('attendance.allSections')}
                                href={(section_id) => go({ section_id })}
                            />
                        )}
                    </div>
                ) : (
                    isOffice && (
                        <ViewTabs
                            label={t('attendance.whose')}
                            items={(
                                ['students', 'teachers', 'staff'] as const
                            ).map((item) => ({
                                key: item,
                                label: t(`attendance.view.${item}`),
                                href: go({
                                    view: item === 'students' ? '' : item,
                                }),
                                active: view === item,
                            }))}
                        />
                    )
                )}
            </DayBar>
            <SessionTabs
                sessions={sessions.filter(
                    (item) =>
                        !chosen ||
                        item.key === filters.session ||
                        takesPart(item, chosen.id, section?.id ?? null),
                )}
                day={day}
                chosen={filters.session}
                running={date === today ? running : null}
                ofClass={chosen !== undefined}
                setUp={canSetUp}
                href={(value) => go({ session: value })}
            />

            {(rules.closed || rules.locked) && (
                <Notice tone="wait">
                    {rules.closed ?? t('attendance.lockedText')}
                </Notice>
            )}
            {!rules.closed && rules.day_off !== null && (
                <Notice tone="info">
                    {rules.day_off === ''
                        ? t('attendance.weeklyOff', {
                              date: formatDate(date, locale),
                          })
                        : t('attendance.holiday', {
                              date: formatDate(date, locale),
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

            {onBoard && board.length === 0 && (
                <EmptyBoard hasClasses={choices.classes.length > 0} />
            )}
            {onBoard && board.length > 0 && (
                <>
                    {figures && (
                        <Figures
                            label={t('attendance.view.students')}
                            people={figures.students}
                            counts={figures.counts}
                            percentage={figures.percentage}
                        />
                    )}
                    <section
                        aria-labelledby="attendance-classes"
                        className="grid gap-3"
                    >
                        <div className="flex flex-wrap items-end justify-between gap-3">
                            <div>
                                <h2
                                    id="attendance-classes"
                                    className="text-lg font-semibold"
                                >
                                    {t('attendance.classesOf', {
                                        session: sessionName,
                                    })}
                                </h2>
                                <p className="text-sm text-muted-foreground">
                                    {open === 0
                                        ? t('attendance.boardDone')
                                        : t('attendance.boardOpen', {
                                              count: n(open),
                                          })}
                                </p>
                            </div>
                            <div className="flex min-w-0 flex-wrap gap-2 max-sm:w-full">
                                {choices.sessions.length > 1 && (
                                    <Choose
                                        label={t('academics.session')}
                                        value={filters.year}
                                        options={named(choices.sessions)}
                                        all={t('attendance.allYears')}
                                        href={(year) => go({ year })}
                                    />
                                )}
                                {choices.departments.length > 1 && (
                                    <Choose
                                        label={t('academics.department')}
                                        value={filters.department}
                                        options={named(choices.departments)}
                                        all={t('attendance.allDepartments')}
                                        href={(department) =>
                                            go({ department })
                                        }
                                    />
                                )}
                                <Find href={(search) => go({ search })} />
                                {rules.remind && open > 0 && (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() =>
                                            ask({
                                                title: t(
                                                    'attendance.remindAll',
                                                ),
                                                text: t(
                                                    'attendance.remindAllText',
                                                    {
                                                        session: sessionName,
                                                        count: n(open),
                                                    },
                                                ),
                                                action: t('attendance.remind'),
                                                url: '/admin/attendance/remind',
                                                data: {
                                                    session: filters.session,
                                                },
                                            })
                                        }
                                    >
                                        <BellRing aria-hidden="true" />
                                        {t('attendance.remindAll')}
                                    </Button>
                                )}
                            </div>
                        </div>
                        {places.length === 0 ? (
                            <EmptyCard>{t('classwork.noMatches')}</EmptyCard>
                        ) : (
                            <ClassBoard
                                places={places}
                                sessions={sessions}
                                session={filters.session}
                                remind={
                                    rules.remind && !processing
                                        ? (one) =>
                                              router.post(
                                                  '/admin/attendance/remind',
                                                  {
                                                      session: filters.session,
                                                      class_id: one.class_id,
                                                  },
                                                  options(),
                                              )
                                        : undefined
                                }
                                href={(one, key) =>
                                    go({
                                        session: key,
                                        class_id: String(one.class_id),
                                        section_id: String(
                                            one.section_id ?? '',
                                        ),
                                    })
                                }
                            />
                        )}
                    </section>
                </>
            )}

            {view === 'students' && !chosen && filters.search && (
                <>
                    <Find
                        key={filters.search}
                        words={filters.search}
                        href={(search) => go({ search })}
                    />
                    {limited && (
                        <Notice tone="info">
                            {t('attendance.limited', {
                                count: n(students.length),
                            })}
                        </Notice>
                    )}
                </>
            )}
            {!onBoard && (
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
                                  name: place,
                              }
                            : null
                    }
                    canRemove={isOffice}
                />
            )}
            {dialog}
        </AttendancePage>
    );
}

/** Looks for one student in all classes. */
function Find({
    words = '',
    href,
}: {
    words?: string;
    href: (words: string) => string;
}) {
    const { t } = useI18n();
    const [value, setValue] = useState(words);

    return (
        <form
            role="search"
            className="relative min-w-0 max-sm:basis-full sm:w-64"
            onSubmit={(event) => {
                event.preventDefault();
                router.get(href(value.trim()), {}, { preserveScroll: true });
            }}
        >
            <Search
                aria-hidden="true"
                className="pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"
            />
            <input
                type="search"
                maxLength={100}
                className={`${inputClass} ps-9`}
                aria-label={t('attendance.findStudent')}
                placeholder={t('attendance.findStudent')}
                value={value}
                onChange={(event) => setValue(event.target.value)}
            />
        </form>
    );
}

/** Changes to another class or section without going back first. */
function Choose({
    label,
    value,
    options,
    all,
    href,
}: {
    label: string;
    value: string;
    options: { value: number; label: string }[];
    /** The choice of everything, where there is one. */
    all?: string;
    href: (value: string) => string;
}) {
    return (
        <label className="min-w-0 max-sm:flex-1">
            <span className="sr-only">{label}</span>
            <select
                className={`${inputClass} sm:w-auto sm:max-w-60`}
                value={value}
                onChange={(event) =>
                    router.get(
                        href(event.target.value),
                        {},
                        { preserveScroll: true },
                    )
                }
            >
                {all !== undefined && <option value="">{all}</option>}
                {options.map((option) => (
                    <option key={option.value} value={option.value}>
                        {option.label}
                    </option>
                ))}
            </select>
        </label>
    );
}

function Notice({
    tone,
    children,
}: {
    tone: 'good' | 'wait' | 'info';
    children: ReactNode;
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

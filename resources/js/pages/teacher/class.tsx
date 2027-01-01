import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, CalendarCheck, CalendarDays } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { ViewTabs } from '@/components/academics/view-tabs';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import { MonthDialog } from '@/components/attendance/person-dialogs';
import { EmptyCard, Field, Pager, type Paginated } from '@/components/classwork/shared';
import {
    WeekTimetable,
    type Period,
} from '@/components/classwork/week-timetable';
import {
    cardClass,
    formatDate,
    inputClass,
    typeKey,
} from '@/components/exams/shared';
import { Panel, Pill, Stat, Stats, Table } from '@/components/finance/shared';
import { RegisterLinks, type ClassToday } from '@/components/teacher/parts';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import { index as attendance } from '@/routes/teacher/attendance';
import { index as classes, show } from '@/routes/teacher/classes';
import { index as allExams, show as exam } from '@/routes/teacher/exams';
import { index as allHomework, show as work } from '@/routes/teacher/homework';

const VIEWS = [
    { key: 'students', label: 'nav.students' },
    { key: 'timetable', label: 'nav.timetable' },
    { key: 'homework', label: 'nav.homework' },
    { key: 'exams', label: 'nav.exams' },
] as const;

type StudentRow = {
    id: number;
    name: string;
    number: string | null;
    section: string | null;
    /** Of the last 30 days; none when nothing was marked. */
    attendance: number | null;
    absent: number;
};
type HomeworkRow = {
    id: number;
    title: string;
    subject: string | null;
    section: string | null;
    dueAt: string | null;
    isPast: boolean;
    waiting: number;
    handedIn: number;
};
type ExamRow = {
    id: number;
    title: string;
    type: string;
    date: string | null;
    state: 'coming' | 'waiting' | 'published';
};
type Props = {
    view: (typeof VIEWS)[number]['key'];
    class: ClassToday & {
        isClassTeacher: boolean;
        attendance: number | null;
        weekLessons: number;
        toCheck: number;
    };
    /** Today where the madrasa is. */
    date: string;
    /** Only the open view has its list. */
    students: StudentRow[] | null;
    studentPages: Paginated<unknown>['links'] | null;
    studentFilters: { search: string; section: string; sections: { id: number; name: string }[] };
    timetable: Period[] | null;
    homework: HomeworkRow[] | null;
    exams: ExamRow[] | null;
};

export default function TeacherClass({
    view,
    class: darja,
    date,
    students,
    studentPages,
    studentFilters,
    timetable,
    homework,
    exams,
}: Props) {
    const { t, n } = useI18n();
    const ofClass = { query: { class_id: darja.id } };

    return (
        <>
            <Head title={darja.name} />
            <AdminPageContent>
                <AdminPageHeader
                    title={darja.name}
                    description={
                        darja.isClassTeacher
                            ? t('teacherClasses.youAreClassTeacher')
                            : undefined
                    }
                    actions={
                        <>
                            <Button asChild variant="outline">
                                <Link href={classes.url()}>
                                    <ArrowLeft
                                        className="rtl:rotate-180"
                                        aria-hidden="true"
                                    />
                                    {t('nav.myClasses')}
                                </Link>
                            </Button>
                            <Button asChild>
                                <Link href={attendance.url(ofClass)}>
                                    <CalendarCheck aria-hidden="true" />
                                    {t('teacherHome.markAttendance')}
                                </Link>
                            </Button>
                        </>
                    }
                />
                <Stats>
                    <Stat
                        label={t('nav.students')}
                        value={n(darja.studentCount)}
                    />
                    <Stat
                        label={t('parent.attendance30')}
                        value={
                            darja.attendance === null ? (
                                '—'
                            ) : (
                                <bdi>{n(darja.attendance)}%</bdi>
                            )
                        }
                    />
                    <Stat
                        label={t('teacherClasses.myLessons')}
                        value={n(darja.weekLessons)}
                    />
                    <Stat
                        label={t('teacherHome.toGrade')}
                        value={n(darja.toCheck)}
                    />
                </Stats>
                {darja.studentCount > 0 && darja.today.length > 0 && (
                    <section
                        aria-labelledby="registers-today"
                        className={`${cardClass} flex flex-wrap items-center gap-3`}
                    >
                        <h2
                            id="registers-today"
                            className="text-sm font-semibold"
                        >
                            {t('teacherHome.attendanceToday')}
                        </h2>
                        <RegisterLinks item={darja} date={date} />
                    </section>
                )}
                <ViewTabs
                    label={darja.name}
                    items={VIEWS.map(({ key, label }) => ({
                        key,
                        label: t(label),
                        href: show.url(darja.id, { query: { view: key } }),
                        active: view === key,
                    }))}
                />
                {students && (
                    <Students key={JSON.stringify(studentFilters)} students={students} month={date.slice(0, 7)}
                        classId={darja.id} filters={studentFilters} pages={studentPages} />
                )}
                {timetable && (
                    <Panel title={t('nav.timetable')}>
                        <WeekTimetable sections periods={timetable} />
                    </Panel>
                )}
                {homework && (
                    <Panel
                        title={t('nav.homework')}
                        actions={<All href={allHomework.url(ofClass)} />}
                    >
                        <HomeworkRows items={homework} />
                    </Panel>
                )}
                {exams && (
                    <Panel
                        title={t('nav.exams')}
                        actions={<All href={allExams.url(ofClass)} />}
                    >
                        <ExamRows items={exams} />
                    </Panel>
                )}
            </AdminPageContent>
        </>
    );
}

/** Search and browse the class roster across all pages. */
function Students({
    students,
    month,
    classId,
    filters,
    pages,
}: {
    students: StudentRow[];
    month: string;
    classId: number;
    filters: Props['studentFilters'];
    pages: Props['studentPages'];
}) {
    const { t, n } = useI18n();
    const [search, setSearch] = useState(filters.search);
    const [section, setSection] = useState(filters.section);
    const [chosen, setChosen] = useState<StudentRow | null>(null);
    function apply(nextSection: string) {
        router.get(show.url(classId), { view: 'students', student_search: search.trim(), section_id: nextSection }, { preserveScroll: true });
    }

    return (
        <>
            <form className={`${cardClass} grid min-w-0 gap-3 sm:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_auto] sm:items-end`}
                onSubmit={(event) => { event.preventDefault(); apply(section); }}>
                <Field label={t('dash.searchStudents')}>
                    <input
                        type="search"
                        className={inputClass}
                        value={search}
                        onChange={(event) => setSearch(event.target.value)}
                    />
                </Field>
                {filters.sections.length > 1 && (
                    <Field label={t('classwork.section')}>
                        <select
                            className={inputClass}
                            value={section}
                            onChange={(event) => { setSection(event.target.value); apply(event.target.value); }}
                        >
                            <option value="">
                                {t('classwork.wholeClass')}
                            </option>
                            {filters.sections.map((item) => (
                                <option key={item.id} value={item.id}>{item.name}</option>
                            ))}
                        </select>
                    </Field>
                )}
                <Button type="submit">{t('finance.search')}</Button>
            </form>
            {students.length === 0 ? (
                <EmptyCard>{t('classwork.noMatches')}</EmptyCard>
            ) : (
                <Table
                    label={t('nav.students')}
                    rows={students}
                    columns={[
                        {
                            label: t('classwork.student'),
                            main: true,
                            cell: (student) => <bdi>{student.name}</bdi>,
                        },
                        {
                            label: t('teacherClasses.rollNumber'),
                            cell: (student) => (
                                <bdi>{student.number || '—'}</bdi>
                            ),
                        },
                        {
                            label: t('classwork.section'),
                            cell: (student) => (
                                <bdi>{student.section ?? '—'}</bdi>
                            ),
                        },
                        {
                            label: t('parent.attendance30'),
                            cell: (student) =>
                                student.attendance === null ? (
                                    '—'
                                ) : (
                                    <bdi>{n(student.attendance)}%</bdi>
                                ),
                        },
                        {
                            label: t('teacherClasses.timesAbsent'),
                            cell: (student) =>
                                student.absent > 0 ? (
                                    <Pill tone="bad">{n(student.absent)}</Pill>
                                ) : (
                                    n(0)
                                ),
                        },
                    ]}
                    actions={(student) => (
                        <Button
                            size="sm"
                            variant="outline"
                            onClick={() => setChosen(student)}
                        >
                            <CalendarDays aria-hidden="true" />
                            {t('teacherClasses.dayByDay')}
                            <span className="sr-only">: {student.name}</span>
                        </Button>
                    )}
                />
            )}
            {pages && <Pager links={pages} />}
            {chosen && (
                <MonthDialog
                    base={attendance.url()}
                    person={chosen}
                    month={month}
                    onClose={() => setChosen(null)}
                />
            )}
        </>
    );
}

function HomeworkRows({ items }: { items: HomeworkRow[] }) {
    const { t, n, locale } = useI18n();
    if (items.length === 0)
        return <Nothing>{t('teacherHome.noHomework')}</Nothing>;

    return (
        <Rows>
            {items.map((item) => (
                <Row
                    key={item.id}
                    href={work.url(item.id)}
                    title={item.title}
                    details={[
                        item.subject,
                        item.section,
                        item.dueAt &&
                            t(
                                item.isPast
                                    ? 'homework.wasDue'
                                    : 'homework.due',
                                { date: formatDate(item.dueAt, locale) },
                            ),
                        t('teacherClasses.handedIn', {
                            count: n(item.handedIn),
                        }),
                    ]}
                >
                    {item.waiting > 0 && (
                        <Pill tone="wait">
                            {t('homework.waiting', { count: n(item.waiting) })}
                        </Pill>
                    )}
                </Row>
            ))}
        </Rows>
    );
}

function ExamRows({ items }: { items: ExamRow[] }) {
    const { t, locale } = useI18n();
    if (items.length === 0)
        return <Nothing>{t('teacherClasses.noExams')}</Nothing>;

    return (
        <Rows>
            {items.map((item) => (
                <Row
                    key={item.id}
                    href={exam.url(item.id)}
                    title={item.title}
                    details={[
                        t(typeKey(item.type)),
                        item.date && formatDate(item.date, locale),
                    ]}
                >
                    {item.state === 'published' ? (
                        <Pill tone="good">{t('exams.stage.published')}</Pill>
                    ) : item.state === 'waiting' ? (
                        <Pill tone="wait">{t('exams.waitingResults')}</Pill>
                    ) : (
                        <Pill tone="info">{t('teacherClasses.coming')}</Pill>
                    )}
                </Row>
            ))}
        </Rows>
    );
}

function Rows({ children }: { children: ReactNode }) {
    return <ul className="divide-y divide-border text-sm">{children}</ul>;
}

function Row({
    href,
    title,
    details,
    children,
}: {
    href: string;
    title: string;
    details: (string | null)[];
    children: ReactNode;
}) {
    return (
        <li className="flex items-start justify-between gap-3 py-3">
            <div className="min-w-0">
                <Link
                    href={href}
                    className="font-medium break-words text-brand-ink underline-offset-4 hover:underline"
                >
                    <bdi>{title}</bdi>
                </Link>
                <p className="mt-0.5 text-xs break-words text-muted-foreground">
                    {details.filter(Boolean).map((text, index) => (
                        <span key={index}>
                            {index > 0 && ' · '}
                            <bdi>{text}</bdi>
                        </span>
                    ))}
                </p>
            </div>
            <div className="shrink-0">{children}</div>
        </li>
    );
}

function Nothing({ children }: { children: ReactNode }) {
    return <p className="py-2 text-sm text-muted-foreground">{children}</p>;
}

function All({ href }: { href: string }) {
    const { t } = useI18n();

    return (
        <Button asChild size="sm" variant="outline">
            <Link href={href}>{t('studentProfile.seeAll')}</Link>
        </Button>
    );
}

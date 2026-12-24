import { isolate } from '@/components/admissions/isolate';
import { Head, Link } from '@inertiajs/react';
import {
    BookOpen,
    CalendarDays,
    Clock,
    Layers,
    LayoutGrid,
    School,
    UserPlus,
    Users,
} from 'lucide-react';
import type { ReactNode } from 'react';
import { StudentBars } from '@/components/academics/bars';
import { Filters } from '@/components/academics/filters';
import {
    AcademicPage,
    ActivityList,
    NameLinks,
    SessionPill,
    linkClass,
    usePeriod,
} from '@/components/academics/shared';
import type { Activity, SessionOption } from '@/components/academics/types';
import { StatCard } from '@/components/admin/stat-card';
import type { Option } from '@/components/classwork/shared';
import { Panel, Pill, Table } from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import {
    create as addSession,
    index as sessionsIndex,
    show as showSession,
} from '@/routes/admin/academic-sessions';
import { index as dashboard, reports } from '@/routes/admin/academics';
import {
    create as addClass,
    index as classesIndex,
    show as showClass,
} from '@/routes/admin/classes';
import { index as departmentsIndex } from '@/routes/admin/departments';
import { index as enrollments } from '@/routes/admin/enrollments';
import {
    index as sectionsIndex,
    show as showSection,
} from '@/routes/admin/sections';
import { index as subjectsIndex } from '@/routes/admin/subjects';
import { index as teachersIndex } from '@/routes/admin/teacher-assignments';

type Section = {
    id: number;
    name: string;
    class: string;
    students: number;
    capacity: number | null;
};
type Figures = {
    totals: {
        sessions: number;
        current_session: string | null;
        departments: number;
        classes: number;
        sections: number;
        subjects: number;
        students: number;
        pending: number;
        unplaced: number;
    };
    attention: {
        classes_without_teacher: Option[];
        sections_without_teacher: Option[];
        sections_nearly_full: Section[];
        subjects_without_teacher: number;
        classes_without_subjects: Option[];
    };
    classes: {
        id: number;
        name: string;
        department: string | null;
        students: number;
        capacity: number | null;
        sections: number;
    }[];
    sections: Section[];
    departments: {
        id: number;
        name: string;
        classes: number;
        students: number;
    }[];
    sessions: {
        id: number;
        name: string;
        status: string;
        is_current: boolean;
        starts_at: string | null;
        ends_at: string | null;
        classes: number;
        students: number;
    }[];
    activities: Activity[];
};

export default function AcademicsPage({
    figures,
    filters,
    academicSessions,
    departments,
    branches,
    canManage,
}: {
    figures: Figures;
    filters: {
        academic_session_id: string;
        department_id: string;
        branch_id: string;
    };
    academicSessions: SessionOption[];
    departments: Option[];
    branches: Option[];
    canManage: boolean;
}) {
    const { t, n } = useI18n();
    const period = usePeriod();
    const { totals, attention } = figures;
    const options = (items: Option[]) =>
        items.map((item) => ({ value: item.id, label: item.name }));
    const session = { academic_session_id: filters.academic_session_id };
    const tasks: [string, ReactNode][] = [];
    if (totals.pending > 0)
        tasks.push([
            t('academics.todo.pending', { count: n(totals.pending) }),
            <Link
                key="pending"
                href={enrollments.url({ query: { view: 'pending' } })}
                className={linkClass}
            >
                {t('classwork.show')}
            </Link>,
        ]);
    if (totals.unplaced > 0)
        tasks.push([
            t('academics.todo.unplaced', { count: n(totals.unplaced) }),
            <Link
                key="unplaced"
                href={enrollments.url({ query: { view: 'unplaced' } })}
                className={linkClass}
            >
                {t('classwork.show')}
            </Link>,
        ]);
    if (attention.sections_nearly_full.length > 0)
        tasks.push([
            t('academics.todo.nearlyFull'),
            <NameLinks
                key="full"
                items={attention.sections_nearly_full
                    .slice(0, 8)
                    .map((item) => ({
                        id: item.id,
                        name: `${item.class} · ${item.name}`,
                        href: showSection.url(item.id),
                        note: `${n(item.students)}/${n(item.capacity ?? 0)}`,
                    }))}
            />,
        ]);
    if (attention.classes_without_teacher.length > 0)
        tasks.push([
            t('academics.todo.classTeacher', {
                count: n(attention.classes_without_teacher.length),
            }),
            <NameLinks
                key="teacher"
                items={attention.classes_without_teacher
                    .slice(0, 8)
                    .map((item) => ({ ...item, href: showClass.url(item.id) }))}
            />,
        ]);
    if (attention.sections_without_teacher.length > 0)
        tasks.push([
            t('academics.todo.sectionTeacher', {
                count: n(attention.sections_without_teacher.length),
            }),
            <NameLinks
                key="section"
                items={attention.sections_without_teacher
                    .slice(0, 8)
                    .map((item) => ({
                        ...item,
                        href: showSection.url(item.id),
                    }))}
            />,
        ]);
    if (attention.classes_without_subjects.length > 0)
        tasks.push([
            t('academics.todo.noSubjects', {
                count: n(attention.classes_without_subjects.length),
            }),
            <NameLinks
                key="subjects"
                items={attention.classes_without_subjects
                    .slice(0, 8)
                    .map((item) => ({ ...item, href: showClass.url(item.id) }))}
            />,
        ]);
    if (attention.subjects_without_teacher > 0)
        tasks.push([
            t('academics.todo.subjectTeacher', {
                count: n(attention.subjects_without_teacher),
            }),
            <Link
                key="teachers"
                href={teachersIndex.url()}
                className={linkClass}
            >
                {t('classwork.show')}
            </Link>,
        ]);

    return (
        <AcademicPage
            title={t('academics.overview')}
            hint={t('academics.overviewHint')}
            actions={
                <>
                    <Button asChild variant="outline">
                        <Link href={reports.url()}>{t('nav.reports')}</Link>
                    </Button>
                    {canManage &&
                        (academicSessions.length === 0 ? (
                            <Button asChild>
                                <Link href={addSession.url()}>
                                    {t('academicSessions.addSession')}
                                </Link>
                            </Button>
                        ) : (
                            <Button asChild>
                                <Link href={addClass.url()}>
                                    {t('classes.addClass')}
                                </Link>
                            </Button>
                        ))}
                </>
            }
        >
            <Head title={t('academics.overview')} />
            <Filters
                url={dashboard.url()}
                values={filters}
                fields={[
                    {
                        name: 'academic_session_id',
                        label: t('academics.session'),
                        options: options(academicSessions),
                    },
                    {
                        name: 'department_id',
                        label: t('academics.department'),
                        options: options(departments),
                    },
                    {
                        name: 'branch_id',
                        label: t('academics.branch'),
                        options: options(branches),
                    },
                ]}
            />
            <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                <StatCard
                    label={t('academics.enrolledStudents')}
                    value={n(totals.students)}
                    icon={Users}
                    href={enrollments.url({ query: session })}
                />
                <StatCard
                    label={t('nav.classes')}
                    value={n(totals.classes)}
                    icon={School}
                    tone="info"
                    href={classesIndex.url({ query: session })}
                />
                <StatCard
                    label={t('nav.sections')}
                    value={n(totals.sections)}
                    icon={LayoutGrid}
                    tone="iris"
                    href={sectionsIndex.url({ query: session })}
                />
                <StatCard
                    label={t('nav.subjects')}
                    value={n(totals.subjects)}
                    icon={BookOpen}
                    tone="success"
                    href={subjectsIndex.url({ query: session })}
                />
                <StatCard
                    label={t('academicTabs.sessions')}
                    value={n(totals.sessions)}
                    icon={CalendarDays}
                    hint={t('academics.currentIs', {
                        name: isolate(totals.current_session ?? '—'),
                    })}
                    href={canManage ? sessionsIndex.url() : undefined}
                />
                <StatCard
                    label={t('academics.departments')}
                    value={n(totals.departments)}
                    icon={Layers}
                    tone="info"
                    href={departmentsIndex.url()}
                />
                <StatCard
                    label={t('academics.view.pending')}
                    value={n(totals.pending)}
                    icon={UserPlus}
                    tone="warning"
                    href={enrollments.url({ query: { view: 'pending' } })}
                />
                <StatCard
                    label={t('academics.view.unplaced')}
                    value={n(totals.unplaced)}
                    icon={Clock}
                    tone="warning"
                    href={enrollments.url({ query: { view: 'unplaced' } })}
                />
            </div>
            <Panel
                title={t('academics.attention')}
                hint={
                    tasks.length === 0
                        ? t(
                              totals.classes === 0
                                  ? 'academics.noClasses'
                                  : 'academics.allDone',
                          )
                        : undefined
                }
            >
                {tasks.length > 0 && (
                    <ul className="divide-y divide-border text-sm">
                        {tasks.map(([label, content]) => (
                            <li
                                key={label}
                                className="grid gap-1.5 py-3 first:pt-0 last:pb-0"
                            >
                                <span className="font-medium">{label}</span>
                                <span>{content}</span>
                            </li>
                        ))}
                    </ul>
                )}
            </Panel>
            <div className="grid items-start gap-6 lg:grid-cols-2">
                <Panel title={t('academics.studentsByClass')}>
                    <StudentBars
                        rows={figures.classes.map((row) => ({
                            ...row,
                            note: row.department,
                            href: showClass.url(row.id),
                        }))}
                        empty={t('academics.noClasses')}
                    />
                </Panel>
                <Panel title={t('academics.studentsBySection')}>
                    <StudentBars
                        rows={figures.sections.map((row) => ({
                            ...row,
                            note: row.class,
                            href: showSection.url(row.id),
                        }))}
                        empty={t('academics.noSections')}
                    />
                </Panel>
                <Panel title={t('academics.studentsByDepartment')}>
                    <StudentBars
                        rows={figures.departments.map((row) => ({
                            ...row,
                            note: t('academics.classCount', {
                                count: n(row.classes),
                            }),
                            href: classesIndex.url({
                                query: { ...session, department_id: row.id },
                            }),
                        }))}
                        empty={t('academics.noDepartments')}
                    />
                </Panel>
                <Panel title={t('academics.recent')}>
                    <ActivityList items={figures.activities} />
                </Panel>
            </div>
            {figures.sessions.length > 0 && (
                <section className="grid gap-3">
                    <h2 className="text-lg font-semibold">
                        {t('academics.sessionOverview')}
                    </h2>
                    <Table
                        label={t('academics.sessionOverview')}
                        rows={figures.sessions}
                        columns={[
                            {
                                label: t('academics.session'),
                                main: true,
                                cell: (row) => (
                                    <Link
                                        href={showSession.url(row.id)}
                                        className={linkClass}
                                    >
                                        <bdi>{row.name}</bdi>
                                    </Link>
                                ),
                            },
                            {
                                label: t('academics.statusLabel'),
                                cell: (row) => (
                                    <span className="inline-flex flex-wrap gap-1">
                                        <SessionPill status={row.status} />
                                        {row.is_current && (
                                            <Pill tone="info">
                                                {t('academics.current')}
                                            </Pill>
                                        )}
                                    </span>
                                ),
                            },
                            {
                                label: t('academics.period'),
                                cell: (row) =>
                                    period(row.starts_at, row.ends_at),
                            },
                            {
                                label: t('nav.classes'),
                                amount: true,
                                cell: (row) => n(row.classes),
                            },
                            {
                                label: t('academics.studentsNow'),
                                amount: true,
                                cell: (row) => n(row.students),
                            },
                        ]}
                    />
                </section>
            )}
        </AcademicPage>
    );
}

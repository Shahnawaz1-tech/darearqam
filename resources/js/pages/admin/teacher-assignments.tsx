import { isolate } from '@/components/admissions/isolate';
import { Head } from '@inertiajs/react';
import { UserPlus } from 'lucide-react';
import { useState } from 'react';
import { AssignTeacher } from '@/components/academics/assign-teacher';
import { Filters } from '@/components/academics/filters';
import { AcademicPage } from '@/components/academics/shared';
import {
    TeacherBoard,
    type BoardClass,
} from '@/components/academics/teacher-board';
import type {
    Assignment,
    ClassOption,
    SessionOption,
    TeacherOption,
} from '@/components/academics/types';
import { ViewTabs } from '@/components/academics/view-tabs';
import {
    EmptyCard,
    Pager,
    type Option,
    type Paginated,
} from '@/components/classwork/shared';
import { formatDate } from '@/components/exams/shared';
import { Table } from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import { index } from '@/routes/admin/teacher-assignments';

type Work = {
    id: number;
    name: string;
    class_teacher_of: string[];
    sections: string[];
    subjects: string[];
    classes: number;
    planned: number;
    timetable: number;
};

const ROLES = [
    'class_teacher',
    'section_teacher',
    'assistant_teacher',
    'subject_teacher',
    // The right to open a class, without a role in it.
    'teacher',
];

/** Next year's classes carry the same names, so theirs come with the session. */
const className = (item: ClassOption) =>
    item.other_session ? `${item.name} (${item.other_session})` : item.name;

export default function TeacherAssignmentsPage({
    view,
    filters,
    workload,
    board,
    history,
    classes,
    academicSessions,
    departments,
    staffUsers,
    canManage,
}: {
    view: 'classes' | 'workload' | 'history';
    filters: Record<string, string>;
    workload: Work[] | null;
    board: BoardClass[] | null;
    history: Paginated<Assignment> | null;
    classes: ClassOption[];
    academicSessions: SessionOption[];
    departments: Option[];
    staffUsers: TeacherOption[];
    canManage: boolean;
}) {
    const { t, n, locale } = useI18n();
    const labels = new Map(classes.map((item) => [item.id, className(item)]));
    const [assigning, setAssigning] = useState(false);
    const names = (list: string[]) => list.join(', ') || '—';

    return (
        <AcademicPage
            title={t('academics.teachers')}
            hint={t('academics.teachersHint')}
        >
            <Head title={t('academics.teachers')} />
            <ViewTabs
                label={t('academics.teachers')}
                items={(['classes', 'workload', 'history'] as const).map(
                    (key) => ({
                        key,
                        label: t(`academics.view.${key}`),
                        href: index.url({ query: { view: key } }),
                        active: view === key,
                    }),
                )}
            />
            {board && workload && (
                <>
                    {canManage && (
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <p className="min-w-0 flex-1 basis-60 text-sm text-muted-foreground">
                                {t('academics.board.hint')}
                            </p>
                            <Button onClick={() => setAssigning(true)}>
                                <UserPlus className="size-4" />
                                {t('academics.assign.title')}
                            </Button>
                        </div>
                    )}
                    {assigning && (
                        <AssignTeacher
                            classes={board}
                            start={filters.class_id}
                            academicSessions={academicSessions}
                            teachers={staffUsers}
                            onClose={() => setAssigning(false)}
                        />
                    )}
                    <TeacherBoard
                        classes={board}
                        start={filters.class_id}
                        academicSessions={academicSessions}
                        departments={departments}
                        teachers={staffUsers}
                        loads={
                            new Map(
                                workload
                                    .filter((work) => work.classes > 0)
                                    .map((work) => [
                                        work.id,
                                        t('academics.board.load', {
                                            name: isolate(work.name),
                                            classes: n(work.classes),
                                            periods: n(work.planned),
                                        }),
                                    ]),
                            )
                        }
                        canManage={canManage}
                    />
                </>
            )}
            {view === 'workload' &&
                workload &&
                (workload.length === 0 ? (
                    <EmptyCard>{t('academics.noStaff')}</EmptyCard>
                ) : (
                    <>
                        <p className="text-sm text-muted-foreground">
                            {t('academics.workloadHint')}
                        </p>
                        <Table
                            label={t('academics.view.workload')}
                            rows={workload}
                            columns={[
                                {
                                    label: t('academics.teacher'),
                                    main: true,
                                    cell: (row) => (
                                        <bdi className="font-medium">
                                            {row.name}
                                        </bdi>
                                    ),
                                },
                                {
                                    label: t('academics.role.class_teacher'),
                                    cell: (row) => names(row.class_teacher_of),
                                },
                                {
                                    label: t('nav.sections'),
                                    cell: (row) => names(row.sections),
                                },
                                {
                                    label: t('nav.subjects'),
                                    cell: (row) => names(row.subjects),
                                },
                                {
                                    label: t('nav.classes'),
                                    amount: true,
                                    cell: (row) => n(row.classes),
                                },
                                {
                                    label: t('academics.periodsPlanned'),
                                    amount: true,
                                    cell: (row) => n(row.planned),
                                },
                                {
                                    label: t('academics.periodsTimetable'),
                                    amount: true,
                                    cell: (row) => n(row.timetable),
                                },
                            ]}
                        />
                    </>
                ))}
            {history && (
                <>
                    <Filters
                        url={index.url()}
                        values={filters}
                        keep={{ view }}
                        fields={[
                            {
                                name: 'teacher_id',
                                label: t('academics.teacher'),
                                options: staffUsers.map((item) => ({
                                    value: item.id,
                                    label: item.name,
                                })),
                            },
                            {
                                name: 'class_id',
                                label: t('classwork.class'),
                                options: classes.map((item) => ({
                                    value: item.id,
                                    label: className(item),
                                })),
                            },
                            {
                                name: 'role',
                                label: t('academics.roleLabel'),
                                options: ROLES.map((role) => ({
                                    value: role,
                                    label: t(
                                        `academics.role.${role}` as TranslationKey,
                                    ),
                                })),
                            },
                        ]}
                    />
                    {history.data.length === 0 ? (
                        <EmptyCard>{t('academics.noTeachers')}</EmptyCard>
                    ) : (
                        <Table
                            label={t('academics.view.history')}
                            rows={history.data}
                            faded={(row) => row.until !== null}
                            columns={[
                                {
                                    label: t('academics.teacher'),
                                    main: true,
                                    cell: (row) => (
                                        <bdi className="font-medium">
                                            {row.teacher ?? '—'}
                                        </bdi>
                                    ),
                                },
                                {
                                    label: t('academics.roleLabel'),
                                    cell: (row) =>
                                        t(
                                            `academics.role.${row.role}` as TranslationKey,
                                        ),
                                },
                                {
                                    label: t('classwork.class'),
                                    cell: (row) =>
                                        isolate(
                                            [
                                                labels.get(row.class_id) ??
                                                    row.class,
                                                row.section,
                                                row.subject,
                                            ]
                                                .filter(Boolean)
                                                .join(' · '),
                                        ),
                                },
                                {
                                    label: t('academics.sinceDate'),
                                    cell: (row) => formatDate(row.from, locale),
                                },
                                {
                                    label: t('academics.untilDate'),
                                    cell: (row) =>
                                        row.until
                                            ? formatDate(row.until, locale)
                                            : t('academics.untilNow'),
                                },
                            ]}
                        />
                    )}
                    <Pager links={history.links} />
                </>
            )}
        </AcademicPage>
    );
}

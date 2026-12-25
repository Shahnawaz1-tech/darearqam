import { isolate } from '@/components/admissions/isolate';
import { Head, Link } from '@inertiajs/react';
import { Filters } from '@/components/academics/filters';
import { useQuestion } from '@/components/academics/form';
import {
    AcademicPage,
    ActivityList,
    AssignmentList,
    Facts,
    RecordPill,
    Seats,
    linkClass,
} from '@/components/academics/shared';
import {
    StudentTable,
    type StudentRow,
} from '@/components/academics/student-table';
import type {
    Activity,
    Assignment,
    RecordStatus,
} from '@/components/academics/types';
import {
    EmptyCard,
    Pager,
    type Paginated,
} from '@/components/classwork/shared';
import { Panel, Pill, Table } from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import type { ClassRow } from '@/pages/admin/classes';
import { reports } from '@/routes/admin/academics';
import { archive, edit, restore, show } from '@/routes/admin/classes';
import { index as enrollments } from '@/routes/admin/enrollments';
import { index as promotions } from '@/routes/admin/promotions';
import {
    create as addSection,
    show as showSection,
} from '@/routes/admin/sections';
import {
    create as addSubject,
    edit as editSubject,
} from '@/routes/admin/subjects';
import { index as teachersIndex } from '@/routes/admin/teacher-assignments';

type Section = {
    id: number;
    name: string;
    code: string | null;
    room: string | null;
    teacher: string | null;
    assistant: string | null;
    capacity: number | null;
    students: number;
    status: RecordStatus;
};
type Subject = {
    id: number;
    name: string;
    code: string | null;
    teacher: string | null;
    periods: number | null;
    compulsory: boolean;
    shared: boolean;
};
type Student = StudentRow & { section: string | null };

export default function ClassPage({
    class: record,
    sections,
    withoutSection,
    subjects,
    teachers,
    students,
    filters,
    activities,
    can,
}: {
    class: ClassRow;
    sections: Section[];
    withoutSection: number;
    subjects: Subject[];
    teachers: Assignment[];
    students: Paginated<Student>;
    filters: { search: string; section_id: string };
    activities: Activity[];
    can: { manage: boolean; subjects: boolean };
}) {
    const { t, n } = useI18n();
    const { ask, dialog } = useQuestion();
    const archived = record.status === 'archived';

    return (
        <AcademicPage
            title={record.name}
            hint={record.description ?? undefined}
            actions={
                <>
                    <Button asChild variant="outline">
                        <Link
                            href={reports.url({
                                query: {
                                    report: 'students',
                                    class_id: record.id,
                                    academic_session_id:
                                        record.academic_session_id ?? '',
                                },
                            })}
                        >
                            {t('academics.classList')}
                        </Link>
                    </Button>
                    {can.manage && (
                        <>
                            <Button
                                variant="outline"
                                onClick={() =>
                                    ask(
                                        archived
                                            ? {
                                                  title: t('academics.restore'),
                                                  text: t(
                                                      'academics.restoreText',
                                                      {
                                                          name: isolate(
                                                              record.name,
                                                          ),
                                                      },
                                                  ),
                                                  action: t(
                                                      'academics.restore',
                                                  ),
                                                  url: restore.url(record.id),
                                              }
                                            : {
                                                  title: t('academics.archive'),
                                                  text: t(
                                                      'academics.archiveClassText',
                                                      {
                                                          name: isolate(
                                                              record.name,
                                                          ),
                                                      },
                                                  ),
                                                  action: t(
                                                      'academics.archive',
                                                  ),
                                                  url: archive.url(record.id),
                                                  destructive: true,
                                              },
                                    )
                                }
                            >
                                {t(
                                    archived
                                        ? 'academics.restore'
                                        : 'academics.archive',
                                )}
                            </Button>
                            <Button asChild>
                                <Link href={edit.url(record.id)}>
                                    {t('classwork.edit')}
                                </Link>
                            </Button>
                        </>
                    )}
                </>
            }
        >
            <Head title={record.name} />
            <Facts
                items={[
                    [
                        t('academics.statusLabel'),
                        <RecordPill key="status" status={record.status} />,
                    ],
                    [t('academics.session'), record.session],
                    [t('academics.department'), record.department_name],
                    [t('academics.branch'), record.branch_name],
                    [
                        t('academics.role.class_teacher'),
                        record.class_teacher_name,
                    ],
                    [
                        t('nav.students'),
                        <Seats
                            key="seats"
                            students={record.student_count}
                            capacity={record.capacity}
                        />,
                    ],
                    [
                        t('academics.studyType'),
                        t(`academics.study.${record.type}` as TranslationKey),
                    ],
                    [t('academics.code'), record.code],
                ]}
            />
            <section className="grid gap-3">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <h2 className="text-lg font-semibold">
                        {t('nav.sections')}
                    </h2>
                    {can.manage && record.is_active && (
                        <Button asChild size="sm" variant="outline">
                            <Link
                                href={addSection.url({
                                    query: { class_id: record.id },
                                })}
                            >
                                {t('sections.addSection')}
                            </Link>
                        </Button>
                    )}
                </div>
                {withoutSection > 0 && sections.length > 0 && (
                    <p className="rounded-lg bg-warning-soft p-3 text-sm text-warning-ink">
                        {t('academics.withoutSection', {
                            count: n(withoutSection),
                        })}
                    </p>
                )}
                {sections.length === 0 ? (
                    <EmptyCard>{t('academics.noSections')}</EmptyCard>
                ) : (
                    <Table
                        label={t('nav.sections')}
                        rows={sections}
                        faded={(row) => row.status !== 'active'}
                        columns={[
                            {
                                label: t('classwork.section'),
                                main: true,
                                cell: (row) => (
                                    <Link
                                        href={showSection.url(row.id)}
                                        className={linkClass}
                                    >
                                        <bdi>{row.name}</bdi>
                                    </Link>
                                ),
                            },
                            {
                                label: t('academics.role.section_teacher'),
                                cell: (row) => row.teacher ?? '—',
                            },
                            {
                                label: t('academics.role.assistant_teacher'),
                                cell: (row) => row.assistant ?? '—',
                            },
                            {
                                label: t('academics.room'),
                                cell: (row) => row.room ?? '—',
                            },
                            {
                                label: t('nav.students'),
                                cell: (row) => (
                                    <Seats
                                        students={row.students}
                                        capacity={row.capacity}
                                    />
                                ),
                            },
                            {
                                label: t('academics.statusLabel'),
                                cell: (row) => (
                                    <RecordPill status={row.status} />
                                ),
                            },
                        ]}
                    />
                )}
            </section>
            <section className="grid gap-3">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <h2 className="text-lg font-semibold">
                        {t('nav.subjects')}
                    </h2>
                    {can.subjects && record.is_active && (
                        <div className="flex flex-wrap gap-2">
                            <Button asChild size="sm" variant="outline">
                                <Link
                                    href={teachersIndex.url({
                                        query: { class_id: record.id },
                                    })}
                                >
                                    {t('academics.board.assign')}
                                </Link>
                            </Button>
                            <Button asChild size="sm" variant="outline">
                                <Link
                                    href={addSubject.url({
                                        query: { class_id: record.id },
                                    })}
                                >
                                    {t('subjects.addSubject')}
                                </Link>
                            </Button>
                        </div>
                    )}
                </div>
                {subjects.length === 0 ? (
                    <EmptyCard>{t('academics.noSubjectsYet')}</EmptyCard>
                ) : (
                    <Table
                        label={t('nav.subjects')}
                        rows={subjects}
                        columns={[
                            {
                                label: t('classwork.subject'),
                                main: true,
                                cell: (row) =>
                                    can.subjects ? (
                                        <Link
                                            href={editSubject.url(row.id)}
                                            className={linkClass}
                                        >
                                            <bdi>{row.name}</bdi>
                                        </Link>
                                    ) : (
                                        <bdi>{row.name}</bdi>
                                    ),
                            },
                            {
                                label: t('academics.code'),
                                cell: (row) => row.code ?? '—',
                            },
                            {
                                label: t('academics.teacher'),
                                cell: (row) => row.teacher ?? '—',
                            },
                            {
                                label: t('subjects.weeklyPeriods'),
                                amount: true,
                                cell: (row) =>
                                    row.periods === null ? '—' : n(row.periods),
                            },
                            {
                                label: t('academics.kindOfSubject'),
                                cell: (row) => (
                                    <span className="inline-flex flex-wrap gap-1">
                                        <Pill
                                            tone={
                                                row.compulsory
                                                    ? 'info'
                                                    : 'quiet'
                                            }
                                        >
                                            {t(
                                                row.compulsory
                                                    ? 'academics.compulsory'
                                                    : 'academics.optionalSubject',
                                            )}
                                        </Pill>
                                        {row.shared && (
                                            <Pill tone="quiet">
                                                {t('academics.shared')}
                                            </Pill>
                                        )}
                                    </span>
                                ),
                            },
                        ]}
                    />
                )}
            </section>
            <section className="grid gap-3">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <h2 className="text-lg font-semibold">
                        {t('nav.students')}
                    </h2>
                    <div className="flex flex-wrap gap-2">
                        <Button asChild size="sm" variant="outline">
                            <Link
                                href={enrollments.url({
                                    query: {
                                        class_id: record.id,
                                        academic_session_id:
                                            record.academic_session_id ?? '',
                                    },
                                })}
                            >
                                {t('academics.enrollment')}
                            </Link>
                        </Button>
                        {record.student_count > 0 &&
                            record.academic_session_id && (
                                <Button asChild size="sm" variant="outline">
                                    <Link
                                        href={promotions.url({
                                            query: {
                                                from_session_id:
                                                    record.academic_session_id,
                                                from_class_id: record.id,
                                            },
                                        })}
                                    >
                                        {t('academics.promotion')}
                                    </Link>
                                </Button>
                            )}
                    </div>
                </div>
                {record.student_count > 0 && (
                    <Filters
                        url={show.url(record.id)}
                        values={filters}
                        search={t('classwork.searchStudents')}
                        fields={[
                            {
                                name: 'section_id',
                                label: t('classwork.section'),
                                options: sections.map((item) => ({
                                    value: item.id,
                                    label: item.name,
                                })),
                            },
                        ]}
                    />
                )}
                {students.data.length === 0 ? (
                    <EmptyCard>
                        {t(
                            record.student_count > 0
                                ? 'classwork.noMatches'
                                : 'academics.noStudentsHere',
                        )}
                    </EmptyCard>
                ) : (
                    <StudentTable
                        rows={students.data}
                        extra={[
                            {
                                label: t('classwork.section'),
                                cell: (row) => row.section ?? '—',
                            },
                        ]}
                    />
                )}
                <Pager links={students.links} />
            </section>
            <div className="grid gap-6 lg:grid-cols-2">
                <Panel title={t('academics.teachers')}>
                    <AssignmentList items={teachers} />
                </Panel>
                <Panel title={t('academics.recent')}>
                    <ActivityList items={activities} />
                </Panel>
            </div>
            {dialog}
        </AcademicPage>
    );
}

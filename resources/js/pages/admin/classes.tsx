import { isolate } from '@/components/admissions/isolate';
import { Head, Link } from '@inertiajs/react';
import {
    Archive,
    ArchiveRestore,
    CalendarPlus,
    Eye,
    Pencil,
    Plus,
    School,
    Trash2,
} from 'lucide-react';
import { Empty } from '@/components/academics/empty';
import { Filters, tableSorting } from '@/components/academics/filters';
import { useQuestion } from '@/components/academics/form';
import { RowMenu } from '@/components/academics/row-menu';
import {
    AcademicPage,
    RecordPill,
    Seats,
    linkClass,
} from '@/components/academics/shared';
import type {
    RecordStatus,
    SessionOption,
    TeacherOption,
} from '@/components/academics/types';
import {
    EmptyCard,
    Pager,
    type Option,
    type Paginated,
} from '@/components/classwork/shared';
import { formatDate } from '@/components/exams/shared';
import { Table } from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import { create as addSession } from '@/routes/admin/academic-sessions';
import {
    archive,
    create,
    destroy,
    edit,
    index,
    restore,
    show,
} from '@/routes/admin/classes';

export type ClassRow = {
    id: number;
    name: string;
    code: string | null;
    description: string | null;
    capacity: number | null;
    type: string;
    department_id: number | null;
    department_name: string | null;
    branch_id: number | null;
    branch_name: string | null;
    session: string | null;
    academic_session_id: number | null;
    class_teacher_id: number | null;
    class_teacher_name: string | null;
    sort_order: number;
    is_active: boolean;
    status: RecordStatus;
    created_at: string | null;
    student_count: number;
    sections_count: number;
};
type Listed = ClassRow & { subject_ids: number[]; teacher_ids: number[] };

export default function ClassesPage({
    classes,
    filters,
    academicSessions,
    departments,
    branches,
    staffUsers,
    canManage,
}: {
    classes: Paginated<Listed>;
    filters: Record<string, string>;
    academicSessions: SessionOption[];
    departments: Option[];
    branches: Option[];
    staffUsers: TeacherOption[];
    canManage: boolean;
}) {
    const { t, n, locale } = useI18n();
    const { ask, dialog } = useQuestion();
    const options = (items: Option[]) =>
        items.map((item) => ({ value: item.id, label: item.name }));
    const filtered = Object.entries(filters).some(
        ([key, value]) =>
            Boolean(value) && key !== 'sort' && key !== 'direction',
    );
    const actions = (row: Listed) => {
        const name = isolate(row.name);

        return [
            { label: t('classwork.show'), icon: Eye, href: show.url(row.id) },
            {
                label: t('admission.form.edit'),
                icon: Pencil,
                href: edit.url(row.id),
            },
            row.status === 'archived'
                ? {
                      label: t('academics.restore'),
                      icon: ArchiveRestore,
                      onSelect: () =>
                          ask({
                              title: t('academics.restore'),
                              text: t('academics.restoreText', { name }),
                              action: t('academics.restore'),
                              url: restore.url(row.id),
                          }),
                  }
                : {
                      label: t('academics.archive'),
                      icon: Archive,
                      destructive: true,
                      onSelect: () =>
                          ask({
                              title: t('academics.archive'),
                              text: t('academics.archiveClassText', { name }),
                              action: t('academics.archive'),
                              url: archive.url(row.id),
                              destructive: true,
                          }),
                  },
            // Only an empty class can go for good.
            row.student_count === 0 &&
                row.sections_count === 0 &&
                row.subject_ids.length === 0 && {
                    label: t('classwork.delete'),
                    icon: Trash2,
                    destructive: true,
                    onSelect: () =>
                        ask({
                            title: t('classwork.delete'),
                            text: t('academics.deleteText', { name }),
                            action: t('classwork.delete'),
                            url: destroy.url(row.id),
                            method: 'delete' as const,
                            destructive: true,
                        }),
                },
        ];
    };

    return (
        <AcademicPage
            title={t('nav.classes')}
            hint={t('academics.classesHint')}
            actions={
                canManage && (
                    <Button asChild>
                        <Link
                            href={create.url({
                                query: {
                                    academic_session_id:
                                        filters.academic_session_id ||
                                        undefined,
                                    department_id:
                                        filters.department_id || undefined,
                                },
                            })}
                        >
                            <Plus className="size-4" aria-hidden="true" />
                            {t('classes.addClass')}
                        </Link>
                    </Button>
                )
            }
        >
            <Head title={t('nav.classes')} />
            <Filters
                url={index.url()}
                values={filters}
                search={t('academics.searchNameCode')}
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
                        extra: true,
                        label: t('academics.branch'),
                        options: options(branches),
                    },
                    {
                        name: 'teacher_id',
                        extra: true,
                        label: t('academics.teacher'),
                        options: options(staffUsers),
                    },
                    {
                        name: 'status',
                        extra: true,
                        label: t('academics.statusLabel'),
                        options: (
                            ['active', 'inactive', 'archived'] as const
                        ).map((value) => ({
                            value,
                            label: t(`academics.status.${value}`),
                        })),
                    },
                ]}
            />
            {classes.data.length === 0 ? (
                filtered ? (
                    <EmptyCard>
                        {t('classes.noClassesMatchYourFilters')}
                    </EmptyCard>
                ) : (
                    <Empty
                        icon={School}
                        title={t('academics.empty.classes')}
                        text={t(
                            academicSessions.length === 0
                                ? 'academics.empty.sessionFirst'
                                : 'academics.empty.classesText',
                        )}
                    >
                        {canManage && (
                            <Button asChild>
                                {academicSessions.length === 0 ? (
                                    <Link href={addSession.url()}>
                                        <CalendarPlus aria-hidden="true" />
                                        {t('academicSessions.addSession')}
                                    </Link>
                                ) : (
                                    <Link href={create.url()}>
                                        <Plus aria-hidden="true" />
                                        {t('classes.addClass')}
                                    </Link>
                                )}
                            </Button>
                        )}
                    </Empty>
                )
            ) : (
                <>
                    <p className="text-sm text-muted-foreground">
                        {t('academics.found', { count: n(classes.total) })}
                    </p>
                    <Table
                        label={t('nav.classes')}
                        rows={classes.data}
                        faded={(row) => row.status !== 'active'}
                        tableOnly
                        sorting={tableSorting(
                            index.url(),
                            filters,
                            'sort_order',
                        )}
                        columns={[
                            {
                                label: t('academics.id'),
                                sort: 'id',
                                cell: (row) => (
                                    <bdi dir="ltr">#{n(row.id)}</bdi>
                                ),
                            },
                            {
                                label: t('classwork.class'),
                                main: true,
                                sort: 'name',
                                cell: (row) => (
                                    <>
                                        <Link
                                            href={show.url(row.id)}
                                            className={linkClass}
                                        >
                                            <bdi>{row.name}</bdi>
                                        </Link>
                                    </>
                                ),
                            },
                            {
                                label: t('academics.code'),
                                sort: 'code',
                                cell: (row) =>
                                    row.code ? (
                                        <bdi
                                            dir="ltr"
                                            className="font-mono text-xs"
                                        >
                                            {row.code}
                                        </bdi>
                                    ) : (
                                        '—'
                                    ),
                            },
                            {
                                label: t('academics.description'),
                                cell: (row) => (
                                    <span className="line-clamp-2">
                                        {row.description ?? '—'}
                                    </span>
                                ),
                            },
                            {
                                label: t('academics.session'),
                                sort: 'session',
                                cell: (row) => row.session ?? '—',
                            },
                            {
                                label: t('academics.department'),
                                cell: (row) => row.department_name ?? '—',
                            },
                            ...(branches.length > 0
                                ? [
                                      {
                                          label: t('academics.branch'),
                                          cell: (row: Listed) =>
                                              row.branch_name ?? '—',
                                      },
                                  ]
                                : []),
                            {
                                label: t('academics.role.class_teacher'),
                                cell: (row) => row.class_teacher_name ?? '—',
                            },
                            {
                                label: t('academics.sectionsAndSubjects'),
                                amount: true,
                                cell: (row) =>
                                    t('academics.sectionsSubjects', {
                                        sections: n(row.sections_count),
                                        subjects: n(row.subject_ids.length),
                                    }),
                            },
                            {
                                label: t('nav.students'),
                                cell: (row) => (
                                    <Seats
                                        students={row.student_count}
                                        capacity={row.capacity}
                                    />
                                ),
                            },
                            {
                                label: t('academics.statusLabel'),
                                sort: 'status',
                                cell: (row) => (
                                    <RecordPill status={row.status} />
                                ),
                            },
                            {
                                label: t('academics.createdAt'),
                                sort: 'created_at',
                                cell: (row) =>
                                    formatDate(row.created_at, locale),
                            },
                        ]}
                        actions={
                            canManage
                                ? (row) => (
                                      <RowMenu
                                          name={row.name}
                                          items={actions(row)}
                                      />
                                  )
                                : undefined
                        }
                    />
                    <Pager links={classes.links} />
                </>
            )}
            {dialog}
        </AcademicPage>
    );
}

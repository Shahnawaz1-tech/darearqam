import { isolate } from '@/components/admissions/isolate';
import { Head, Link } from '@inertiajs/react';
import {
    Archive,
    ArchiveRestore,
    BookOpen,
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
import { AcademicPage, RecordPill } from '@/components/academics/shared';
import type {
    ClassOption,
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
import { Pill, Table } from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { formatDate } from '@/components/exams/shared';
import { useI18n } from '@/lib/i18n';
import { reports } from '@/routes/admin/academics';
import { create as addClass } from '@/routes/admin/classes';
import {
    archive,
    create,
    destroy,
    edit,
    index,
    restore,
    show,
} from '@/routes/admin/subjects';

export type SubjectRow = {
    id: number;
    name: string;
    created_at: string | null;
    code: string | null;
    description: string | null;
    category: string | null;
    weekly_periods: number | null;
    class_id: number;
    class_ids: number[];
    classes: Option[];
    class_name: string | null;
    class_session: string | null;
    teacher_id: number | null;
    teacher_name: string | null;
    /** Null: all sections of its classes. */
    only_sections: string[] | null;
    other_teachers: { section: string; teacher: string | null }[];
    is_compulsory: boolean;
    sort_order: number;
    is_active: boolean;
    status: RecordStatus;
    total_marks: number;
    passing_marks: number;
    unit_type: string;
    total_units: number | null;
};

export default function SubjectsPage({
    subjects,
    classes,
    academicSessions,
    departments,
    staffUsers,
    filters,
    canManage,
}: {
    subjects: Paginated<SubjectRow>;
    classes: ClassOption[];
    academicSessions: SessionOption[];
    departments: Option[];
    staffUsers: TeacherOption[];
    filters: Record<string, string>;
    canManage: boolean;
}) {
    const { t, n, locale } = useI18n();
    const { ask, dialog } = useQuestion();
    const filtered = Object.entries(filters).some(
        ([key, value]) =>
            Boolean(value) && key !== 'sort' && key !== 'direction',
    );
    const options = (items: Option[]) =>
        items.map((item) => ({ value: item.id, label: item.name }));
    const actions = (row: SubjectRow) => {
        const name = isolate(row.name);

        return [
            {
                label: t('classwork.show'),
                icon: Eye,
                href: show.url(row.id),
            },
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
                              text: t('academics.archiveSubjectText', { name }),
                              action: t('academics.archive'),
                              url: archive.url(row.id),
                              destructive: true,
                          }),
                  },
            {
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
    const offered = classes.filter(
        (item) =>
            (!filters.academic_session_id ||
                item.session_ids.includes(
                    Number(filters.academic_session_id),
                )) &&
            (!filters.department_id ||
                item.department_id === Number(filters.department_id)),
    );

    return (
        <AcademicPage
            title={t('nav.subjects')}
            hint={t('academics.subjectsHint')}
            actions={
                <>
                    <Button asChild variant="outline">
                        <Link
                            href={reports.url({
                                query: { report: 'subjects' },
                            })}
                        >
                            {t('academics.allocation')}
                        </Link>
                    </Button>
                    {canManage && (
                        <Button asChild>
                            <Link
                                href={create.url({
                                    query: {
                                        class_id: filters.class_id || undefined,
                                    },
                                })}
                            >
                                <Plus className="size-4" aria-hidden="true" />
                                {t('subjects.addSubject')}
                            </Link>
                        </Button>
                    )}
                </>
            }
        >
            <Head title={t('nav.subjects')} />
            <Filters
                url={index.url()}
                values={filters}
                search={t('academics.searchNameCodeCategory')}
                fields={[
                    {
                        name: 'academic_session_id',
                        label: t('academics.session'),
                        options: options(academicSessions),
                        clears: ['class_id'],
                    },
                    {
                        name: 'department_id',
                        extra: true,
                        label: t('academics.department'),
                        options: options(departments),
                        clears: ['class_id'],
                    },
                    {
                        name: 'class_id',
                        label: t('classwork.class'),
                        options: options(offered),
                    },
                    {
                        name: 'teacher_id',
                        extra: true,
                        label: t('academics.teacher'),
                        options: options(staffUsers),
                    },
                    {
                        name: 'kind',
                        extra: true,
                        label: t('academics.kindOfSubject'),
                        options: [
                            {
                                value: 'compulsory',
                                label: t('academics.compulsory'),
                            },
                            {
                                value: 'optional',
                                label: t('academics.optionalSubject'),
                            },
                        ],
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
            {subjects.data.length === 0 ? (
                filtered ? (
                    <EmptyCard>{t('classwork.noMatches')}</EmptyCard>
                ) : (
                    <Empty
                        icon={BookOpen}
                        title={t('academics.empty.subjects')}
                        text={t(
                            classes.length === 0
                                ? 'academics.empty.classFirst'
                                : 'academics.empty.subjectsText',
                        )}
                    >
                        {canManage && (
                            <Button asChild>
                                {classes.length === 0 ? (
                                    <Link href={addClass.url()}>
                                        <School aria-hidden="true" />
                                        {t('classes.addClass')}
                                    </Link>
                                ) : (
                                    <Link href={create.url()}>
                                        <Plus aria-hidden="true" />
                                        {t('subjects.addSubject')}
                                    </Link>
                                )}
                            </Button>
                        )}
                    </Empty>
                )
            ) : (
                <>
                    <p className="text-sm text-muted-foreground">
                        {t('academics.found', { count: n(subjects.total) })}
                    </p>
                    <Table
                        label={t('nav.subjects')}
                        rows={subjects.data}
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
                                label: t('classwork.subject'),
                                main: true,
                                sort: 'name',
                                cell: (row) => (
                                    <Link
                                        href={show.url(row.id)}
                                        className="font-medium text-brand-ink underline-offset-4 hover:underline focus-visible:underline"
                                    >
                                        {row.name}
                                    </Link>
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
                                label: t('nav.classes'),
                                sort: 'class',
                                cell: (row) => (
                                    <>
                                        {row.classes
                                            .map((item) => item.name)
                                            .join(', ')}
                                        {row.only_sections && (
                                            <span className="block text-xs text-muted-foreground">
                                                {t('subjects.onlySections', {
                                                    names: row.only_sections
                                                        .map(isolate)
                                                        .join(', '),
                                                })}
                                            </span>
                                        )}
                                        {row.class_session && (
                                            <span className="block text-xs text-muted-foreground">
                                                {row.class_session}
                                            </span>
                                        )}
                                    </>
                                ),
                            },
                            {
                                label: t('academics.teacher'),
                                cell: (row) => (
                                    <>
                                        {row.teacher_name ?? '—'}
                                        {row.other_teachers.map((item) => (
                                            <span
                                                key={item.section}
                                                className="block text-xs text-muted-foreground"
                                            >
                                                {`${isolate(item.section)}: ${isolate(item.teacher ?? '—')}`}
                                            </span>
                                        ))}
                                    </>
                                ),
                            },
                            {
                                label: t('subjects.weeklyPeriods'),
                                amount: true,
                                cell: (row) =>
                                    row.weekly_periods === null
                                        ? '—'
                                        : n(row.weekly_periods),
                            },
                            {
                                label: t('academics.kindOfSubject'),
                                cell: (row) => (
                                    <Pill
                                        tone={
                                            row.is_compulsory ? 'info' : 'quiet'
                                        }
                                    >
                                        {t(
                                            row.is_compulsory
                                                ? 'academics.compulsory'
                                                : 'academics.optionalSubject',
                                        )}
                                    </Pill>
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
                    <Pager links={subjects.links} />
                </>
            )}
            {dialog}
        </AcademicPage>
    );
}

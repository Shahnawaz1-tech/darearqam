import { isolate } from '@/components/admissions/isolate';
import { Head, Link } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { Filters } from '@/components/academics/filters';
import { useQuestion } from '@/components/academics/form';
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
import { useI18n } from '@/lib/i18n';
import { reports } from '@/routes/admin/academics';
import {
    archive,
    create,
    destroy,
    edit,
    index,
    restore,
} from '@/routes/admin/subjects';

export type SubjectRow = {
    id: number;
    name: string;
    code: string | null;
    description: string | null;
    category: string | null;
    weekly_periods: number | null;
    class_id: number;
    class_ids: number[];
    classes: Option[];
    class_name: string;
    class_session: string | null;
    teacher_id: number | null;
    teacher_name: string | null;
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
    const { t, n } = useI18n();
    const { ask, dialog } = useQuestion();
    const options = (items: Option[]) =>
        items.map((item) => ({ value: item.id, label: item.name }));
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
                        label: t('academics.teacher'),
                        options: options(staffUsers),
                    },
                    {
                        name: 'kind',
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
                <EmptyCard>
                    {t(
                        Object.values(filters).some(Boolean)
                            ? 'classwork.noMatches'
                            : 'academics.noSubjectsYet',
                    )}
                </EmptyCard>
            ) : (
                <>
                    <p className="text-sm text-muted-foreground">
                        {t('academics.found', { count: n(subjects.total) })}
                    </p>
                    <Table
                        label={t('nav.subjects')}
                        rows={subjects.data}
                        faded={(row) => row.status !== 'active'}
                        columns={[
                            {
                                label: t('classwork.subject'),
                                main: true,
                                cell: (row) => (
                                    <>
                                        <bdi className="font-medium">
                                            {row.name}
                                        </bdi>
                                        <span className="block text-xs text-muted-foreground">
                                            {[row.code, row.category]
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </span>
                                    </>
                                ),
                            },
                            {
                                label: t('nav.classes'),
                                cell: (row) => (
                                    <>
                                        {row.classes
                                            .map((item) => item.name)
                                            .join(', ')}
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
                                cell: (row) => row.teacher_name ?? '—',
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
                                cell: (row) => (
                                    <RecordPill status={row.status} />
                                ),
                            },
                        ]}
                        actions={
                            canManage
                                ? (row) => (
                                      <>
                                          <Button
                                              asChild
                                              size="sm"
                                              variant="outline"
                                          >
                                              <Link href={edit.url(row.id)}>
                                                  {t('classwork.edit')}
                                              </Link>
                                          </Button>
                                          <Button
                                              size="sm"
                                              variant="outline"
                                              onClick={() =>
                                                  ask(
                                                      row.status === 'archived'
                                                          ? {
                                                                title: t(
                                                                    'academics.restore',
                                                                ),
                                                                text: t(
                                                                    'academics.restoreText',
                                                                    {
                                                                        name: isolate(
                                                                            row.name,
                                                                        ),
                                                                    },
                                                                ),
                                                                action: t(
                                                                    'academics.restore',
                                                                ),
                                                                url: restore.url(
                                                                    row.id,
                                                                ),
                                                            }
                                                          : {
                                                                title: t(
                                                                    'academics.archive',
                                                                ),
                                                                text: t(
                                                                    'academics.archiveSubjectText',
                                                                    {
                                                                        name: isolate(
                                                                            row.name,
                                                                        ),
                                                                    },
                                                                ),
                                                                action: t(
                                                                    'academics.archive',
                                                                ),
                                                                url: archive.url(
                                                                    row.id,
                                                                ),
                                                                destructive: true,
                                                            },
                                                  )
                                              }
                                          >
                                              {t(
                                                  row.status === 'archived'
                                                      ? 'academics.restore'
                                                      : 'academics.archive',
                                              )}
                                          </Button>
                                          <Button
                                              size="sm"
                                              variant="outline"
                                              onClick={() =>
                                                  ask({
                                                      title: t(
                                                          'classwork.delete',
                                                      ),
                                                      text: t(
                                                          'academics.deleteText',
                                                          {
                                                              name: isolate(
                                                                  row.name,
                                                              ),
                                                          },
                                                      ),
                                                      action: t(
                                                          'classwork.delete',
                                                      ),
                                                      url: destroy.url(row.id),
                                                      method: 'delete',
                                                      destructive: true,
                                                  })
                                              }
                                          >
                                              {t('classwork.delete')}
                                          </Button>
                                      </>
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

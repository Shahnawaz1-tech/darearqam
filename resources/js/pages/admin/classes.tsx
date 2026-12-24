import { isolate } from '@/components/admissions/isolate';
import { Head, Link } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { Filters } from '@/components/academics/filters';
import { useQuestion } from '@/components/academics/form';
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
import { EmptyCard, type Option } from '@/components/classwork/shared';
import { Stat, Stats, Table } from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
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
    classes: Listed[];
    filters: Record<string, string>;
    academicSessions: SessionOption[];
    departments: Option[];
    branches: Option[];
    staffUsers: TeacherOption[];
    canManage: boolean;
}) {
    const { t, n } = useI18n();
    const { ask, dialog } = useQuestion();
    const options = (items: Option[]) =>
        items.map((item) => ({ value: item.id, label: item.name }));
    const filtered = Object.values(filters).some(Boolean);
    const students = classes.reduce((sum, row) => sum + row.student_count, 0);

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
                        label: t('academics.branch'),
                        options: options(branches),
                    },
                    {
                        name: 'teacher_id',
                        label: t('academics.teacher'),
                        options: options(staffUsers),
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
            {classes.length === 0 ? (
                <EmptyCard>
                    {t(
                        filtered
                            ? 'classes.noClassesMatchYourFilters'
                            : 'classes.createYourFirstClassTo',
                    )}
                </EmptyCard>
            ) : (
                <>
                    <Stats>
                        <Stat
                            label={t('nav.classes')}
                            value={n(classes.length)}
                        />
                        <Stat
                            label={t('classes.activeStudents')}
                            value={n(students)}
                        />
                        <Stat
                            label={t('nav.sections')}
                            value={n(
                                classes.reduce(
                                    (sum, row) => sum + row.sections_count,
                                    0,
                                ),
                            )}
                        />
                        <Stat
                            label={t('academics.withoutClassTeacher')}
                            value={n(
                                classes.filter(
                                    (row) =>
                                        row.is_active &&
                                        row.class_teacher_id === null,
                                ).length,
                            )}
                        />
                    </Stats>
                    <Table
                        label={t('nav.classes')}
                        rows={classes}
                        faded={(row) => row.status !== 'active'}
                        columns={[
                            {
                                label: t('classwork.class'),
                                main: true,
                                cell: (row) => (
                                    <>
                                        <Link
                                            href={show.url(row.id)}
                                            className={linkClass}
                                        >
                                            <bdi>{row.name}</bdi>
                                        </Link>
                                        {row.code && (
                                            <bdi
                                                dir="ltr"
                                                className="block font-mono text-xs text-muted-foreground"
                                            >
                                                {row.code}
                                            </bdi>
                                        )}
                                    </>
                                ),
                            },
                            {
                                label: t('academics.session'),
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
                                          {row.status === 'archived' ? (
                                              <Button
                                                  size="sm"
                                                  variant="outline"
                                                  onClick={() =>
                                                      ask({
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
                                                      })
                                                  }
                                              >
                                                  {t('academics.restore')}
                                              </Button>
                                          ) : (
                                              <Button
                                                  size="sm"
                                                  variant="outline"
                                                  onClick={() =>
                                                      ask({
                                                          title: t(
                                                              'academics.archive',
                                                          ),
                                                          text: t(
                                                              'academics.archiveClassText',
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
                                                      })
                                                  }
                                              >
                                                  {t('academics.archive')}
                                              </Button>
                                          )}
                                          {row.student_count === 0 &&
                                              row.sections_count === 0 &&
                                              row.subject_ids.length === 0 && (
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
                                                              url: destroy.url(
                                                                  row.id,
                                                              ),
                                                              method: 'delete',
                                                              destructive: true,
                                                          })
                                                      }
                                                  >
                                                      {t('classwork.delete')}
                                                  </Button>
                                              )}
                                      </>
                                  )
                                : undefined
                        }
                    />
                </>
            )}
            {dialog}
        </AcademicPage>
    );
}

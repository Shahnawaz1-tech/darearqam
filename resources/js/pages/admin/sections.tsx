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
    ClassOption,
    RecordStatus,
    SessionOption,
    TeacherOption,
} from '@/components/academics/types';
import { EmptyCard, type Option } from '@/components/classwork/shared';
import { Table } from '@/components/finance/shared';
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
} from '@/routes/admin/sections';

export type SectionRow = {
    id: number;
    name: string;
    code: string | null;
    class_id: number;
    class_name: string | null;
    class_session: string | null;
    department_name: string | null;
    branch_id: number | null;
    teacher_id: number | null;
    teacher_name: string | null;
    assistant_teacher_id: number | null;
    assistant_teacher_name: string | null;
    room_number: string | null;
    capacity: number | null;
    seats_left: number | null;
    description: string | null;
    sort_order: number;
    is_active: boolean;
    status: RecordStatus;
    students_count: number;
    active_students_count: number;
};

/** The words before a section goes to the archive, or comes back. */
export function useSectionQuestion() {
    const { t, n } = useI18n();
    const { ask, dialog } = useQuestion();

    return {
        dialog,
        ask,
        toggle: (section: SectionRow) =>
            section.status === 'archived'
                ? ask({
                      title: t('academics.restore'),
                      text: t('academics.restoreText', {
                          name: isolate(section.name),
                      }),
                      action: t('academics.restore'),
                      url: restore.url(section.id),
                  })
                : ask({
                      title: t('academics.archive'),
                      text:
                          section.active_students_count > 0
                              ? t('academics.archiveSectionStudents', {
                                    name: isolate(section.name),
                                    count: n(section.active_students_count),
                                })
                              : t('academics.archiveSectionText', {
                                    name: isolate(section.name),
                                }),
                      action: t('academics.archive'),
                      url: archive.url(section.id),
                      data: { confirmed: section.active_students_count > 0 },
                      destructive: true,
                  }),
    };
}

export default function SectionsPage({
    sections,
    classes,
    branches,
    departments,
    staffUsers,
    academicSessions,
    filters,
    canManage,
}: {
    sections: SectionRow[];
    classes: ClassOption[];
    branches: Option[];
    departments: Option[];
    staffUsers: TeacherOption[];
    academicSessions: SessionOption[];
    filters: Record<string, string>;
    canManage: boolean;
}) {
    const { t } = useI18n();
    const { ask, toggle, dialog } = useSectionQuestion();
    const options = (items: Option[]) =>
        items.map((item) => ({ value: item.id, label: item.name }));
    // Only classes that fit the session and department already chosen.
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
            title={t('nav.sections')}
            hint={t('academics.sectionsHint')}
            actions={
                canManage && (
                    <Button asChild>
                        <Link
                            href={create.url({
                                query: {
                                    class_id: filters.class_id || undefined,
                                },
                            })}
                        >
                            <Plus className="size-4" aria-hidden="true" />
                            {t('sections.addSection')}
                        </Link>
                    </Button>
                )
            }
        >
            <Head title={t('nav.sections')} />
            <Filters
                url={index.url()}
                values={filters}
                search={t('academics.searchNameCodeRoom')}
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
                        name: 'branch_id',
                        label: t('academics.branch'),
                        options: options(branches),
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
            {sections.length === 0 ? (
                <EmptyCard>
                    {t(
                        Object.values(filters).some(Boolean)
                            ? 'classwork.noMatches'
                            : 'sections.noSectionsYetCreateA',
                    )}
                </EmptyCard>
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
                            label: t('classwork.class'),
                            cell: (row) => (
                                <>
                                    <bdi>{row.class_name ?? '—'}</bdi>
                                    {row.class_session && (
                                        <span className="block text-xs text-muted-foreground">
                                            {row.class_session}
                                        </span>
                                    )}
                                </>
                            ),
                        },
                        {
                            label: t('academics.role.section_teacher'),
                            cell: (row) => row.teacher_name ?? '—',
                        },
                        {
                            label: t('academics.room'),
                            cell: (row) => row.room_number ?? '—',
                        },
                        {
                            label: t('nav.students'),
                            cell: (row) => (
                                <Seats
                                    students={row.active_students_count}
                                    capacity={row.capacity}
                                />
                            ),
                        },
                        {
                            label: t('academics.statusLabel'),
                            cell: (row) => <RecordPill status={row.status} />,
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
                                          onClick={() => toggle(row)}
                                      >
                                          {t(
                                              row.status === 'archived'
                                                  ? 'academics.restore'
                                                  : 'academics.archive',
                                          )}
                                      </Button>
                                      {row.students_count === 0 && (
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
                                      )}
                                  </>
                              )
                            : undefined
                    }
                />
            )}
            {dialog}
        </AcademicPage>
    );
}

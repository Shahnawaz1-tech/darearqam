import { isolate } from '@/components/admissions/isolate';
import { Head, router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import { Filters } from '@/components/academics/filters';
import { TeacherSelect } from '@/components/academics/form';
import { AcademicPage } from '@/components/academics/shared';
import type {
    Assignment,
    ClassOption,
    TeacherOption,
} from '@/components/academics/types';
import { ViewTabs } from '@/components/academics/view-tabs';
import {
    EmptyCard,
    Field,
    FormButtons,
    Pager,
    useSave,
    type Option,
    type Paginated,
} from '@/components/classwork/shared';
import { formatDate, inputClass } from '@/components/exams/shared';
import { FormDialog, useErrors } from '@/components/finance/dialogs';
import { Panel, Table } from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import { index, store } from '@/routes/admin/teacher-assignments';

type Role =
    | 'class_teacher'
    | 'section_teacher'
    | 'assistant_teacher'
    | 'subject_teacher';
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
type Vacancy = Option & { class_id: number };
type SubjectChoice = Option & {
    teacher_id: number | null;
    class_ids: number[];
};
type Start = {
    role: Role;
    class_id: string;
    section_id: string;
    subject_id: string;
};

const ROLES: Role[] = [
    'class_teacher',
    'section_teacher',
    'assistant_teacher',
    'subject_teacher',
];

/** Next year's classes carry the same names, so theirs come with the session. */
const className = (item: ClassOption) =>
    item.other_session ? `${item.name} (${item.other_session})` : item.name;

export default function TeacherAssignmentsPage({
    view,
    filters,
    workload,
    vacancies,
    history,
    classes,
    subjects,
    staffUsers,
    canManage,
}: {
    view: 'workload' | 'history';
    filters: Record<string, string>;
    workload: Work[] | null;
    vacancies: {
        classes: Option[];
        sections: Vacancy[];
        subjects: Vacancy[];
    } | null;
    history: Paginated<Assignment> | null;
    classes: ClassOption[];
    subjects: SubjectChoice[];
    staffUsers: TeacherOption[];
    canManage: boolean;
}) {
    const { t, n, locale } = useI18n();
    const [start, setStart] = useState<Start | null>(null);
    const begin = (role: Role, classId = '', id = '') =>
        setStart({
            role,
            class_id: classId,
            section_id: role === 'subject_teacher' ? '' : id,
            subject_id: role === 'subject_teacher' ? id : '',
        });
    const labels = new Map(classes.map((item) => [item.id, className(item)]));
    const names = (list: string[]) => list.join(', ') || '—';
    const open = (role: Role, items: (Option & { class_id?: number })[]) =>
        items.length > 0 && (
            <div key={role}>
                <h3 className="mb-1.5 text-sm font-medium">
                    {t(`academics.role.${role}`)}
                </h3>
                <ul className="flex flex-wrap gap-2 text-sm">
                    {items.map((item) => (
                        <li key={item.id}>
                            {canManage ? (
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() =>
                                        begin(
                                            role,
                                            String(item.class_id ?? item.id),
                                            item.class_id
                                                ? String(item.id)
                                                : '',
                                        )
                                    }
                                >
                                    <Plus
                                        className="size-3.5"
                                        aria-hidden="true"
                                    />
                                    <bdi>{item.name}</bdi>
                                </Button>
                            ) : (
                                <span className="inline-block rounded-lg border border-border px-2.5 py-1">
                                    <bdi>{item.name}</bdi>
                                </span>
                            )}
                        </li>
                    ))}
                </ul>
            </div>
        );
    const vacant =
        vacancies !== null &&
        vacancies.classes.length +
            vacancies.sections.length +
            vacancies.subjects.length >
            0;

    return (
        <AcademicPage
            title={t('academics.teachers')}
            hint={t('academics.teachersHint')}
            actions={
                canManage && (
                    <Button onClick={() => begin('class_teacher')}>
                        <Plus className="size-4" aria-hidden="true" />
                        {t('academics.assignTeacher')}
                    </Button>
                )
            }
        >
            <Head title={t('academics.teachers')} />
            <ViewTabs
                label={t('academics.teachers')}
                items={(['workload', 'history'] as const).map((key) => ({
                    key,
                    label: t(`academics.view.${key}`),
                    href: index.url({ query: { view: key } }),
                    active: view === key,
                }))}
            />
            {vacancies && (
                <Panel
                    title={t('academics.vacancies')}
                    hint={t(
                        vacant
                            ? 'academics.vacanciesHint'
                            : 'academics.noVacancies',
                    )}
                >
                    {vacant && (
                        <div className="grid gap-4">
                            {open('class_teacher', vacancies.classes)}
                            {open('section_teacher', vacancies.sections)}
                            {open('subject_teacher', vacancies.subjects)}
                        </div>
                    )}
                </Panel>
            )}
            {workload &&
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
                                options: [...ROLES, 'teacher'].map((role) => ({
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
            {start && (
                <AssignDialog
                    start={start}
                    classes={classes}
                    subjects={subjects}
                    teachers={staffUsers}
                    onClose={() => setStart(null)}
                />
            )}
        </AcademicPage>
    );
}

function AssignDialog({
    start,
    classes,
    subjects,
    teachers,
    onClose,
}: {
    start: Start;
    classes: ClassOption[];
    subjects: SubjectChoice[];
    teachers: TeacherOption[];
    onClose: () => void;
}) {
    const { t } = useI18n();
    const errors = useErrors();
    const { processing, options } = useSave();
    const [form, setForm] = useState({ ...start, user_id: '' });
    const set = (change: Partial<typeof form>) =>
        setForm((now) => ({ ...now, ...change }));
    const open = classes.filter((item) => item.is_active);
    const chosen = open.find((item) => String(item.id) === form.class_id);
    const forSubject = form.role === 'subject_teacher';
    const forSection =
        form.role === 'section_teacher' || form.role === 'assistant_teacher';
    const choices: Option[] = forSubject
        ? subjects.filter((item) =>
              item.class_ids.includes(Number(form.class_id)),
          )
        : (chosen?.sections.filter((item) => item.is_active) ?? []);
    const second = forSubject ? 'subject_id' : 'section_id';

    return (
        <FormDialog
            title={t('academics.assignTeacher')}
            text={t('academics.assignTeacherText')}
            onClose={onClose}
            onSubmit={() => router.post(store.url(), form, options(onClose))}
        >
            <Field label={t('academics.roleLabel')} error={errors.role}>
                <select
                    className={inputClass}
                    value={form.role}
                    onChange={(event) =>
                        set({
                            role: event.target.value as Role,
                            section_id: '',
                            subject_id: '',
                        })
                    }
                >
                    {ROLES.map((role) => (
                        <option key={role} value={role}>
                            {t(`academics.role.${role}`)}
                        </option>
                    ))}
                </select>
            </Field>
            <Field label={t('classwork.class')} error={errors.class_id}>
                <select
                    required
                    className={inputClass}
                    value={form.class_id}
                    onChange={(event) =>
                        set({
                            class_id: event.target.value,
                            section_id: '',
                            subject_id: '',
                            user_id: '',
                        })
                    }
                >
                    <option value="">{t('classwork.choose')}</option>
                    {open.map((item) => (
                        <option key={item.id} value={item.id}>
                            {className(item)}
                        </option>
                    ))}
                </select>
            </Field>
            {(forSection || forSubject) && (
                <Field
                    label={t(
                        forSubject ? 'classwork.subject' : 'classwork.section',
                    )}
                    error={errors[second]}
                    hint={
                        form.class_id !== '' && choices.length === 0
                            ? t(
                                  forSubject
                                      ? 'academics.noSubjectsYet'
                                      : 'academics.noSections',
                              )
                            : undefined
                    }
                >
                    <select
                        required
                        className={inputClass}
                        disabled={choices.length === 0}
                        value={form[second]}
                        onChange={(event) =>
                            set({ [second]: event.target.value })
                        }
                    >
                        <option value="">{t('classwork.choose')}</option>
                        {choices.map((item) => (
                            <option key={item.id} value={item.id}>
                                {item.name}
                            </option>
                        ))}
                    </select>
                </Field>
            )}
            <TeacherSelect
                label={t('academics.teacher')}
                hint={t('academics.nobodyHint')}
                error={errors.user_id}
                value={form.user_id}
                onChange={(user_id) => set({ user_id })}
                teachers={teachers}
                branchId={chosen?.branch_id ?? null}
            />
            <FormButtons
                label={t('classwork.save')}
                processing={processing}
                onCancel={onClose}
            />
        </FormDialog>
    );
}

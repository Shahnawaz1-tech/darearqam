import { Head, Link } from '@inertiajs/react';
import { useSessionLabel } from '@/components/academics/class-picker';
import {
    CheckList,
    Choices,
    FormBody,
    FormSection,
    PageForm,
    TeacherSelect,
} from '@/components/academics/form';
import { Fact, Outlook } from '@/components/academics/outlook';
import {
    AcademicPage,
    AssignmentList,
    RecordPill,
    Seats,
} from '@/components/academics/shared';
import type {
    Assignment,
    SessionOption,
    TeacherOption,
} from '@/components/academics/types';
import { Field, type Option } from '@/components/classwork/shared';
import { inputClass } from '@/components/exams/shared';
import { useDraft } from '@/hooks/use-draft';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import type { ClassRow } from '@/pages/admin/classes';
import { create as addSession } from '@/routes/admin/academic-sessions';
import { index, show, store, update } from '@/routes/admin/classes';
import { index as departmentsIndex } from '@/routes/admin/departments';

type SubjectChoice = {
    id: number;
    name: string;
    code: string | null;
    class_id: number;
    class: string | null;
    session: string | null;
    branch_id: number | null;
};

const text = (value: string | number | null | undefined) =>
    value == null ? '' : String(value);

export default function ClassForm({
    class: record,
    defaults,
    academicSessions,
    departments,
    branches,
    staffUsers,
    types,
    subjects,
    roleTeachers,
}: {
    class:
        | (ClassRow & {
              subject_ids: number[];
              teacher_ids: number[];
              /** It has students or records, so it stays in its session. */
              session_fixed: boolean;
          })
        | null;
    defaults: {
        academic_session_id: string;
        department_id: string;
        branch_id: string;
    };
    academicSessions: SessionOption[];
    departments: (Option & { is_active: boolean })[];
    branches: Option[];
    staffUsers: TeacherOption[];
    types: string[];
    subjects: SubjectChoice[];
    roleTeachers: Assignment[];
}) {
    const { t, n } = useI18n();
    const sessionLabel = useSessionLabel();
    const draft = useDraft({
        name: record?.name ?? '',
        code: record?.code ?? '',
        type: record?.type ?? 'general',
        description: record?.description ?? '',
        academic_session_id: record
            ? text(record.academic_session_id)
            : defaults.academic_session_id ||
              text(academicSessions.find((item) => item.is_current)?.id),
        department_id: record
            ? text(record.department_id)
            : defaults.department_id,
        branch_id: record ? text(record.branch_id) : defaults.branch_id,
        capacity: text(record?.capacity),
        sort_order: text(record?.sort_order ?? 0),
        class_teacher_id: text(record?.class_teacher_id),
        subject_ids: record?.subject_ids ?? [],
        teacher_ids: record?.teacher_ids ?? [],
        is_active: record?.is_active ?? true,
    });
    const { form, set, refused } = draft;
    const branchId = form.branch_id === '' ? null : Number(form.branch_id);
    const fits = (other: number | null) => other === null || other === branchId;
    const title = t(record ? 'classes.editClass2' : 'classes.addClass');
    const sessions = academicSessions.filter(
        (item) =>
            item.is_active || String(item.id) === form.academic_session_id,
    );
    const openDepartments = departments.filter(
        (item) => item.is_active || String(item.id) === form.department_id,
    );
    const students = record?.student_count ?? 0;
    // A class whose session is not known needs one first.
    const sessionFixed =
        record !== null &&
        record.session_fixed &&
        record.academic_session_id !== null;
    const nameOf = (items: Option[], id: string) =>
        items.find((item) => String(item.id) === id)?.name;
    const subjectCount = new Set([
        ...form.subject_ids,
        ...subjects
            .filter((item) => item.class_id === record?.id)
            .map((item) => item.id),
    ]).size;

    const nameError = refused('name', [
        'name',
        'academic_session_id',
        'branch_id',
    ]);
    const codeError = refused('code', ['code', 'academic_session_id']);
    const capacityError =
        form.capacity !== '' && Number(form.capacity) < students
            ? t('academics.form.belowStudents', { count: n(students) })
            : refused('capacity');
    const sessionError = refused('academic_session_id');
    const departmentError = refused('department_id');
    const branchError = refused('branch_id');
    const typeError = refused('type');
    const orderError = refused('sort_order');

    return (
        <AcademicPage title={title} hint={t('academics.classFormHint')}>
            <Head title={title} />
            <PageForm
                label={t(record ? 'classwork.save' : 'classes.createClass')}
                processing={draft.processing}
                changed={draft.changed}
                cancel={record ? show.url(record.id) : index.url()}
                onSubmit={() =>
                    record
                        ? draft.save('patch', update.url(record.id), form)
                        : draft.save('post', store.url(), form)
                }
            >
                <FormBody
                    fields={draft.fields}
                    summary={
                        <Outlook
                            label={t('academics.form.classOutlook')}
                            name={form.name}
                            pills={
                                <RecordPill
                                    status={
                                        form.is_active
                                            ? 'active'
                                            : record?.status === 'archived'
                                              ? 'archived'
                                              : 'inactive'
                                    }
                                />
                            }
                        >
                            <Fact label={t('academics.session')}>
                                {nameOf(sessions, form.academic_session_id)}
                            </Fact>
                            <Fact label={t('academics.department')}>
                                {nameOf(openDepartments, form.department_id)}
                            </Fact>
                            {branches.length > 0 && (
                                <Fact label={t('academics.branch')}>
                                    {nameOf(branches, form.branch_id) ??
                                        t('academics.noBranch')}
                                </Fact>
                            )}
                            <Fact label={t('academics.studyType')}>
                                {t(
                                    `academics.study.${form.type}` as TranslationKey,
                                )}
                            </Fact>
                            <Fact label={t('academics.capacity')}>
                                {form.capacity === '' ? (
                                    t('academics.form.noLimit')
                                ) : (
                                    <Seats
                                        students={students}
                                        capacity={Number(form.capacity)}
                                    />
                                )}
                            </Fact>
                            {record && form.capacity === '' && (
                                <Fact label={t('academics.studentsNow')}>
                                    {n(students)}
                                </Fact>
                            )}
                            {record && (
                                <Fact label={t('nav.sections')}>
                                    {n(record.sections_count)}
                                </Fact>
                            )}
                            <Fact label={t('academics.role.class_teacher')}>
                                {nameOf(staffUsers, form.class_teacher_id) ??
                                    (form.class_teacher_id
                                        ? record?.class_teacher_name
                                        : null)}
                            </Fact>
                            <Fact label={t('nav.subjects')}>
                                {n(subjectCount)}
                            </Fact>
                        </Outlook>
                    }
                >
                    <FormSection title={t('academics.belongsTo')}>
                        <div>
                            <Field
                                label={t('academics.session')}
                                hint={
                                    sessionFixed
                                        ? t('academics.form.sessionFixed')
                                        : undefined
                                }
                                error={sessionError}
                            >
                                <select
                                    required
                                    className={inputClass}
                                    disabled={sessionFixed}
                                    aria-invalid={Boolean(sessionError)}
                                    value={form.academic_session_id}
                                    onChange={(event) =>
                                        set({
                                            academic_session_id:
                                                event.target.value,
                                        })
                                    }
                                >
                                    <option value="">
                                        {t('classwork.choose')}
                                    </option>
                                    {sessions.map((item) => (
                                        <option key={item.id} value={item.id}>
                                            {sessionLabel(item)}
                                        </option>
                                    ))}
                                </select>
                            </Field>
                            {sessions.length === 0 && (
                                <Link
                                    href={addSession.url()}
                                    className="text-sm text-brand-ink underline"
                                >
                                    {t('academicSessions.addSession')}
                                </Link>
                            )}
                        </div>
                        <div>
                            <Field
                                label={t('academics.department')}
                                error={departmentError}
                            >
                                <select
                                    required
                                    className={inputClass}
                                    aria-invalid={Boolean(departmentError)}
                                    value={form.department_id}
                                    onChange={(event) =>
                                        set({
                                            department_id: event.target.value,
                                        })
                                    }
                                >
                                    <option value="">
                                        {t('classwork.choose')}
                                    </option>
                                    {openDepartments.map((item) => (
                                        <option key={item.id} value={item.id}>
                                            {item.name}
                                        </option>
                                    ))}
                                </select>
                            </Field>
                            {openDepartments.length === 0 && (
                                <Link
                                    href={departmentsIndex.url()}
                                    className="text-sm text-brand-ink underline"
                                >
                                    {t('academics.addDepartment')}
                                </Link>
                            )}
                        </div>
                        {branches.length > 0 && (
                            <Field
                                label={t('academics.branch')}
                                className="sm:col-span-2"
                                hint={
                                    record &&
                                    text(record.branch_id) !== form.branch_id
                                        ? t('academics.branchMoves')
                                        : t('academics.branchHint')
                                }
                                error={branchError}
                            >
                                <select
                                    className={inputClass}
                                    aria-invalid={Boolean(branchError)}
                                    value={form.branch_id}
                                    onChange={(event) =>
                                        set({ branch_id: event.target.value })
                                    }
                                >
                                    <option value="">
                                        {t('academics.noBranch')}
                                    </option>
                                    {branches.map((item) => (
                                        <option key={item.id} value={item.id}>
                                            {item.name}
                                        </option>
                                    ))}
                                </select>
                            </Field>
                        )}
                    </FormSection>

                    <FormSection title={t('academics.basics')}>
                        <Field
                            label={t('academics.name')}
                            error={nameError}
                            className="sm:col-span-2"
                        >
                            <input
                                required
                                maxLength={100}
                                dir="auto"
                                className={inputClass}
                                aria-invalid={Boolean(nameError)}
                                value={form.name}
                                onChange={(event) =>
                                    set({ name: event.target.value })
                                }
                            />
                        </Field>
                        <Field
                            label={t('academics.code')}
                            hint={t('academics.optional')}
                            error={codeError}
                        >
                            <input
                                maxLength={30}
                                dir="ltr"
                                className={`${inputClass} text-start`}
                                aria-invalid={Boolean(codeError)}
                                value={form.code}
                                onChange={(event) =>
                                    set({ code: event.target.value })
                                }
                            />
                        </Field>
                        <Field
                            label={t('academics.studyType')}
                            error={typeError}
                        >
                            <select
                                className={inputClass}
                                aria-invalid={Boolean(typeError)}
                                value={form.type}
                                onChange={(event) =>
                                    set({ type: event.target.value })
                                }
                            >
                                {types.map((type) => (
                                    <option key={type} value={type}>
                                        {t(
                                            `academics.study.${type}` as TranslationKey,
                                        )}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <Field
                            label={t('academics.capacity')}
                            hint={t('academics.capacityHint')}
                            error={capacityError}
                        >
                            <input
                                type="number"
                                min={Math.max(1, students)}
                                max={100000}
                                className={inputClass}
                                aria-invalid={Boolean(capacityError)}
                                value={form.capacity}
                                onChange={(event) =>
                                    set({ capacity: event.target.value })
                                }
                            />
                        </Field>
                        <Field
                            label={t('academics.order')}
                            hint={t('academics.orderHint')}
                            error={orderError}
                        >
                            <input
                                type="number"
                                min={0}
                                max={65000}
                                className={inputClass}
                                aria-invalid={Boolean(orderError)}
                                value={form.sort_order}
                                onChange={(event) =>
                                    set({ sort_order: event.target.value })
                                }
                            />
                        </Field>
                        <Field
                            label={t('academics.description')}
                            hint={t('academics.optional')}
                            error={refused('description')}
                            className="sm:col-span-2"
                        >
                            <textarea
                                maxLength={2000}
                                dir="auto"
                                className={`${inputClass} h-20 py-2`}
                                value={form.description}
                                onChange={(event) =>
                                    set({ description: event.target.value })
                                }
                            />
                        </Field>
                    </FormSection>

                    <FormSection
                        title={t('academics.teachers')}
                        hint={t('academics.classTeachersHint')}
                    >
                        <div className="sm:col-span-2">
                            <TeacherSelect
                                label={t('academics.role.class_teacher')}
                                error={refused('class_teacher_id', [
                                    'class_teacher_id',
                                    'branch_id',
                                ])}
                                value={form.class_teacher_id}
                                onChange={(class_teacher_id) =>
                                    set({ class_teacher_id })
                                }
                                teachers={staffUsers}
                                branchId={branchId}
                                current={{
                                    id: record?.class_teacher_id ?? null,
                                    name: record?.class_teacher_name ?? null,
                                }}
                            />
                        </div>
                        <CheckList
                            label={t('academics.otherTeachers')}
                            items={staffUsers
                                .filter(
                                    (item) =>
                                        // A class without a branch can have any teacher.
                                        branchId === null ||
                                        fits(item.branch_id) ||
                                        form.teacher_ids.includes(item.id),
                                )
                                .map(({ id, name }) => ({ id, name }))}
                            chosen={form.teacher_ids}
                            onChange={(teacher_ids) => set({ teacher_ids })}
                            empty={t('academics.noStaff')}
                            error={refused('teacher_ids', [
                                'teacher_ids',
                                'branch_id',
                            ])}
                        />
                        {roleTeachers.length > 0 && (
                            <div className="sm:col-span-2">
                                <p className="mb-1 text-sm font-medium">
                                    {t('academics.byRole')}
                                </p>
                                <AssignmentList items={roleTeachers} />
                            </div>
                        )}
                    </FormSection>

                    <FormSection
                        title={t('nav.subjects')}
                        hint={t('academics.classSubjectsHint')}
                    >
                        <CheckList
                            label={t('nav.subjects')}
                            items={subjects
                                .filter(
                                    (item) =>
                                        fits(item.branch_id) ||
                                        form.subject_ids.includes(item.id),
                                )
                                .map((item) => ({
                                    id: item.id,
                                    name: item.name,
                                    locked: item.class_id === record?.id,
                                    note:
                                        item.class_id === record?.id
                                            ? t('academics.ownSubject')
                                            : [item.class, item.session]
                                                  .filter(Boolean)
                                                  .join(' · '),
                                }))}
                            chosen={form.subject_ids}
                            onChange={(subject_ids) => set({ subject_ids })}
                            empty={t('academics.noSubjectsYet')}
                            error={refused('subject_ids', [
                                'subject_ids',
                                'branch_id',
                            ])}
                        />
                    </FormSection>

                    <FormSection title={t('academics.statusLabel')}>
                        <Choices
                            name="status"
                            options={[
                                {
                                    value: 'active',
                                    label: t('academics.status.active'),
                                    hint: t('academics.form.classActive'),
                                },
                                {
                                    value: 'off',
                                    label: t('academics.status.inactive'),
                                    // The server refuses it too.
                                    disabled: record?.is_active && students > 0,
                                    hint:
                                        record?.is_active && students > 0
                                            ? t('academics.form.moveFirst', {
                                                  count: n(students),
                                              })
                                            : t(
                                                  'classes.inactiveClassesCantReceiveNew',
                                              ),
                                },
                            ]}
                            value={form.is_active ? 'active' : 'off'}
                            onChange={(value) =>
                                set({ is_active: value === 'active' })
                            }
                            error={refused('is_active')}
                        />
                    </FormSection>
                </FormBody>
            </PageForm>
        </AcademicPage>
    );
}

import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import {
    Check,
    CheckList,
    FormSection,
    PageForm,
    TeacherSelect,
} from '@/components/academics/form';
import { AcademicPage, AssignmentList } from '@/components/academics/shared';
import type {
    Assignment,
    SessionOption,
    TeacherOption,
} from '@/components/academics/types';
import { Field, useSave, type Option } from '@/components/classwork/shared';
import { inputClass } from '@/components/exams/shared';
import { useErrors } from '@/components/finance/dialogs';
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
    class: (ClassRow & { subject_ids: number[]; teacher_ids: number[] }) | null;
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
    const { t } = useI18n();
    const errors = useErrors();
    const { processing, options } = useSave();
    const text = (value: string | number | null | undefined) =>
        value == null ? '' : String(value);
    const [form, setForm] = useState({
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
    const set = (change: Partial<typeof form>) =>
        setForm((now) => ({ ...now, ...change }));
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

    return (
        <AcademicPage title={title} hint={t('academics.classFormHint')}>
            <Head title={title} />
            <PageForm
                label={t('classwork.save')}
                processing={processing}
                cancel={record ? show.url(record.id) : index.url()}
                onSubmit={() =>
                    record
                        ? router.patch(update.url(record.id), form, options())
                        : router.post(store.url(), form, options())
                }
            >
                <FormSection title={t('academics.basics')}>
                    <Field label={t('academics.name')} error={errors.name}>
                        <input
                            required
                            maxLength={100}
                            className={inputClass}
                            aria-invalid={Boolean(errors.name)}
                            value={form.name}
                            onChange={(event) =>
                                set({ name: event.target.value })
                            }
                        />
                    </Field>
                    <Field
                        label={t('academics.code')}
                        hint={t('academics.optional')}
                        error={errors.code}
                    >
                        <input
                            maxLength={30}
                            dir="ltr"
                            className={`${inputClass} text-start`}
                            aria-invalid={Boolean(errors.code)}
                            value={form.code}
                            onChange={(event) =>
                                set({ code: event.target.value })
                            }
                        />
                    </Field>
                    <Field label={t('academics.studyType')} error={errors.type}>
                        <select
                            className={inputClass}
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
                        label={t('academics.order')}
                        hint={t('academics.orderHint')}
                        error={errors.sort_order}
                    >
                        <input
                            type="number"
                            min={0}
                            max={65000}
                            className={inputClass}
                            value={form.sort_order}
                            onChange={(event) =>
                                set({ sort_order: event.target.value })
                            }
                        />
                    </Field>
                    <Field
                        label={t('academics.description')}
                        error={errors.description}
                        className="sm:col-span-2"
                    >
                        <textarea
                            maxLength={2000}
                            className={`${inputClass} h-20 py-2`}
                            value={form.description}
                            onChange={(event) =>
                                set({ description: event.target.value })
                            }
                        />
                    </Field>
                </FormSection>
                <FormSection title={t('academics.belongsTo')}>
                    <div>
                        <Field
                            label={t('academics.session')}
                            error={errors.academic_session_id}
                        >
                            <select
                                required
                                className={inputClass}
                                value={form.academic_session_id}
                                onChange={(event) =>
                                    set({
                                        academic_session_id: event.target.value,
                                    })
                                }
                            >
                                <option value="">
                                    {t('classwork.choose')}
                                </option>
                                {sessions.map((item) => (
                                    <option key={item.id} value={item.id}>
                                        {item.name}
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
                            error={errors.department_id}
                        >
                            <select
                                required
                                className={inputClass}
                                value={form.department_id}
                                onChange={(event) =>
                                    set({ department_id: event.target.value })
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
                            hint={
                                record &&
                                text(record.branch_id) !== form.branch_id
                                    ? t('academics.branchMoves')
                                    : t('academics.branchHint')
                            }
                            error={errors.branch_id}
                        >
                            <select
                                className={inputClass}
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
                    <Field
                        label={t('academics.capacity')}
                        hint={t('academics.capacityHint')}
                        error={errors.capacity}
                    >
                        <input
                            type="number"
                            min={1}
                            max={100000}
                            className={inputClass}
                            aria-invalid={Boolean(errors.capacity)}
                            value={form.capacity}
                            onChange={(event) =>
                                set({ capacity: event.target.value })
                            }
                        />
                    </Field>
                </FormSection>
                <FormSection
                    title={t('academics.teachers')}
                    hint={t('academics.classTeachersHint')}
                >
                    <TeacherSelect
                        label={t('academics.role.class_teacher')}
                        error={errors.class_teacher_id}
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
                        error={errors.teacher_ids}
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
                        error={errors.subject_ids}
                    />
                </FormSection>
                <FormSection title={t('academics.statusLabel')}>
                    <Check
                        label={t('classes.activeClass')}
                        hint={t('classes.inactiveClassesCantReceiveNew')}
                        checked={form.is_active}
                        error={errors.is_active}
                        onChange={(is_active) => set({ is_active })}
                    />
                </FormSection>
            </PageForm>
        </AcademicPage>
    );
}

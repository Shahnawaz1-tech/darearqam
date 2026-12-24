import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import {
    Check,
    FormSection,
    PageForm,
    TeacherSelect,
} from '@/components/academics/form';
import { AcademicPage } from '@/components/academics/shared';
import type {
    ClassOption,
    SessionOption,
    TeacherOption,
} from '@/components/academics/types';
import { Field, useSave, type Option } from '@/components/classwork/shared';
import { inputClass } from '@/components/exams/shared';
import { useErrors } from '@/components/finance/dialogs';
import { useI18n } from '@/lib/i18n';
import type { SectionRow } from '@/pages/admin/sections';
import { index, show, store, update } from '@/routes/admin/sections';

export default function SectionForm({
    section,
    defaults,
    classes,
    academicSessions,
    departments,
    staffUsers,
}: {
    section: SectionRow | null;
    defaults: { class_id: string };
    classes: ClassOption[];
    academicSessions: SessionOption[];
    departments: Option[];
    staffUsers: TeacherOption[];
}) {
    const { t, n } = useI18n();
    const errors = useErrors();
    const { processing, options } = useSave();
    const text = (value: string | number | null | undefined) =>
        value == null ? '' : String(value);
    const [form, setForm] = useState({
        class_id: section ? text(section.class_id) : defaults.class_id,
        name: section?.name ?? '',
        code: section?.code ?? '',
        room_number: section?.room_number ?? '',
        capacity: text(section?.capacity),
        sort_order: text(section?.sort_order ?? 0),
        description: section?.description ?? '',
        teacher_id: text(section?.teacher_id),
        assistant_teacher_id: text(section?.assistant_teacher_id),
        is_active: section?.is_active ?? true,
    });
    const set = (change: Partial<typeof form>) =>
        setForm((now) => ({ ...now, ...change }));
    const chosen = classes.find((item) => String(item.id) === form.class_id);
    // Session and department only narrow the list of classes.
    const [sessionId, setSessionId] = useState(
        text(
            chosen
                ? chosen.session_ids[0]
                : academicSessions.find((item) => item.is_current)?.id,
        ),
    );
    const [departmentId, setDepartmentId] = useState(
        text(chosen?.department_id),
    );
    const offered = classes.filter(
        (item) =>
            String(item.id) === text(section?.class_id) ||
            (item.is_active &&
                (sessionId === '' ||
                    item.session_ids.includes(Number(sessionId))) &&
                (departmentId === '' ||
                    item.department_id === Number(departmentId))),
    );
    const title = t(section ? 'sections.editSection' : 'sections.addSection');
    const narrow = (
        label: string,
        value: string,
        items: Option[],
        change: (value: string) => void,
    ) => (
        <Field label={label}>
            <select
                className={inputClass}
                value={value}
                onChange={(event) => {
                    change(event.target.value);
                    set({ class_id: '' });
                }}
            >
                <option value="">{t('applications.all')}</option>
                {items.map((item) => (
                    <option key={item.id} value={item.id}>
                        {item.name}
                    </option>
                ))}
            </select>
        </Field>
    );

    return (
        <AcademicPage title={title} hint={t('academics.sectionFormHint')}>
            <Head title={title} />
            <PageForm
                label={t('classwork.save')}
                processing={processing}
                cancel={section ? show.url(section.id) : index.url()}
                onSubmit={() =>
                    section
                        ? router.patch(update.url(section.id), form, options())
                        : router.post(store.url(), form, options())
                }
            >
                <FormSection
                    title={t('classwork.class')}
                    hint={
                        section && section.students_count > 0
                            ? t('academics.sectionClassFixed')
                            : undefined
                    }
                >
                    {(!section || section.students_count === 0) && (
                        <>
                            {narrow(
                                t('academics.session'),
                                sessionId,
                                academicSessions,
                                setSessionId,
                            )}
                            {departments.length > 0 &&
                                narrow(
                                    t('academics.department'),
                                    departmentId,
                                    departments,
                                    setDepartmentId,
                                )}
                        </>
                    )}
                    <Field
                        label={t('classwork.class')}
                        error={errors.class_id}
                        hint={
                            offered.length === 0
                                ? t('academics.noClassForChoice')
                                : undefined
                        }
                    >
                        <select
                            required
                            className={inputClass}
                            aria-invalid={Boolean(errors.class_id)}
                            disabled={(section?.students_count ?? 0) > 0}
                            value={form.class_id}
                            onChange={(event) =>
                                set({ class_id: event.target.value })
                            }
                        >
                            <option value="">{t('classwork.choose')}</option>
                            {offered.map((item) => (
                                <option key={item.id} value={item.id}>
                                    {item.name}
                                </option>
                            ))}
                        </select>
                    </Field>
                </FormSection>
                <FormSection title={t('academics.basics')}>
                    <Field label={t('academics.name')} error={errors.name}>
                        <input
                            required
                            maxLength={60}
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
                    <Field
                        label={t('academics.room')}
                        error={errors.room_number}
                    >
                        <input
                            maxLength={60}
                            className={inputClass}
                            value={form.room_number}
                            onChange={(event) =>
                                set({ room_number: event.target.value })
                            }
                        />
                    </Field>
                    <Field
                        label={t('academics.capacity')}
                        hint={
                            section && section.active_students_count > 0
                                ? t('academics.capacityNow', {
                                      count: n(section.active_students_count),
                                  })
                                : t('academics.capacityHint')
                        }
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
                            maxLength={1000}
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
                    hint={t('academics.sectionTeachersHint')}
                >
                    <TeacherSelect
                        label={t('academics.role.section_teacher')}
                        error={errors.teacher_id}
                        value={form.teacher_id}
                        onChange={(teacher_id) => set({ teacher_id })}
                        teachers={staffUsers}
                        branchId={chosen?.branch_id ?? null}
                        without={form.assistant_teacher_id}
                        current={{
                            id: section?.teacher_id ?? null,
                            name: section?.teacher_name ?? null,
                        }}
                    />
                    <TeacherSelect
                        label={t('academics.role.assistant_teacher')}
                        error={errors.assistant_teacher_id}
                        value={form.assistant_teacher_id}
                        onChange={(assistant_teacher_id) =>
                            set({ assistant_teacher_id })
                        }
                        teachers={staffUsers}
                        branchId={chosen?.branch_id ?? null}
                        without={form.teacher_id}
                        current={{
                            id: section?.assistant_teacher_id ?? null,
                            name: section?.assistant_teacher_name ?? null,
                        }}
                    />
                </FormSection>
                <FormSection title={t('academics.statusLabel')}>
                    <Check
                        label={t('academics.sectionActive')}
                        hint={t('academics.sectionActiveHint')}
                        checked={form.is_active}
                        error={errors.is_active}
                        onChange={(is_active) => set({ is_active })}
                    />
                </FormSection>
            </PageForm>
        </AcademicPage>
    );
}

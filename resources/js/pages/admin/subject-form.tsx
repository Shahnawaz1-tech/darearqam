import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import {
    Check,
    CheckList,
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
import { useI18n, type TranslationKey } from '@/lib/i18n';
import type { SubjectRow } from '@/pages/admin/subjects';
import { index, store, update } from '@/routes/admin/subjects';

const UNITS: [string, TranslationKey][] = [
    ['para', 'subjects.paraJuz'],
    ['page', 'subjects.page'],
    ['chapter', 'subjects.chapterBab'],
    ['lesson', 'subjects.lessonSabaq'],
    ['hadith', 'subjects.hadithNumber'],
    ['custom', 'subjects.customText'],
];

export default function SubjectForm({
    subject,
    defaults,
    classes,
    academicSessions,
    departments,
    staffUsers,
    categories,
}: {
    subject:
        | (SubjectRow & { has_results: boolean; has_syllabus: boolean })
        | null;
    defaults: { class_id: string };
    classes: ClassOption[];
    academicSessions: SessionOption[];
    departments: Option[];
    staffUsers: TeacherOption[];
    categories: string[];
}) {
    const { t } = useI18n();
    const errors = useErrors();
    const { processing, options } = useSave();
    const text = (value: string | number | null | undefined) =>
        value == null ? '' : String(value);
    const [form, setForm] = useState({
        name: subject?.name ?? '',
        code: subject?.code ?? '',
        category: subject?.category ?? '',
        description: subject?.description ?? '',
        class_id: subject ? text(subject.class_id) : defaults.class_id,
        class_ids: subject?.class_ids ?? [],
        teacher_id: text(subject?.teacher_id),
        is_compulsory: subject?.is_compulsory ?? true,
        weekly_periods: text(subject?.weekly_periods),
        total_marks: text(subject?.total_marks ?? 100),
        passing_marks: text(subject?.passing_marks ?? 40),
        unit_type: subject?.unit_type ?? 'custom',
        total_units: text(subject?.total_units),
        sort_order: text(subject?.sort_order ?? 0),
        is_active: subject?.is_active ?? true,
    });
    const set = (change: Partial<typeof form>) =>
        setForm((now) => ({ ...now, ...change }));
    const first = classes.find((item) => String(item.id) === form.class_id);
    // Session and department only narrow the lists of classes.
    const [sessionId, setSessionId] = useState(
        text(
            first
                ? first.session_ids[0]
                : academicSessions.find((item) => item.is_current)?.id,
        ),
    );
    const [departmentId, setDepartmentId] = useState('');
    const offered = classes.filter(
        (item) =>
            String(item.id) === form.class_id ||
            (item.is_active &&
                (sessionId === '' ||
                    item.session_ids.includes(Number(sessionId))) &&
                (departmentId === '' ||
                    item.department_id === Number(departmentId))),
    );
    const others = classes.filter(
        (item) =>
            String(item.id) !== form.class_id &&
            (form.class_ids.includes(item.id) ||
                (item.is_active &&
                    // Classes of two branches cannot share a subject.
                    (!first?.branch_id ||
                        !item.branch_id ||
                        item.branch_id === first.branch_id))),
    );
    const sessionName = (item: ClassOption) =>
        academicSessions
            .filter((session) => item.session_ids.includes(session.id))
            .map((session) => session.name)
            .join(', ');
    const title = t(subject ? 'subjects.editSubject' : 'subjects.addSubject');
    const input = (
        key:
            | 'name'
            | 'code'
            | 'weekly_periods'
            | 'total_marks'
            | 'passing_marks'
            | 'total_units'
            | 'sort_order',
        label: string,
        props: React.InputHTMLAttributes<HTMLInputElement>,
        hint?: string,
    ) => (
        <Field label={label} hint={hint} error={errors[key]}>
            <input
                className={inputClass}
                aria-invalid={Boolean(errors[key])}
                value={form[key]}
                onChange={(event) => set({ [key]: event.target.value })}
                {...props}
            />
        </Field>
    );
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
                onChange={(event) => change(event.target.value)}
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
        <AcademicPage title={title} hint={t('academics.subjectFormHint')}>
            <Head title={title} />
            <PageForm
                label={t('classwork.save')}
                processing={processing}
                cancel={index.url()}
                onSubmit={() => {
                    const data = {
                        ...form,
                        class_ids: form.class_ids.filter(
                            (id) => String(id) !== form.class_id,
                        ),
                    };
                    if (subject)
                        router.patch(update.url(subject.id), data, options());
                    else router.post(store.url(), data, options());
                }}
            >
                <FormSection title={t('academics.basics')}>
                    {input('name', t('subjects.subjectName'), {
                        required: true,
                        maxLength: 100,
                    })}
                    {input(
                        'code',
                        t('academics.code'),
                        {
                            maxLength: 30,
                            dir: 'ltr',
                            className: `${inputClass} text-start`,
                        },
                        t('academics.optional'),
                    )}
                    <Field
                        label={t('subjects.category')}
                        hint={t('academics.categoryHint')}
                        error={errors.category}
                    >
                        <input
                            list="subject-categories"
                            maxLength={80}
                            className={inputClass}
                            value={form.category}
                            onChange={(event) =>
                                set({ category: event.target.value })
                            }
                        />
                    </Field>
                    <datalist id="subject-categories">
                        {categories.map((category) => (
                            <option key={category} value={category} />
                        ))}
                    </datalist>
                    {input(
                        'sort_order',
                        t('academics.order'),
                        { type: 'number', min: 0, max: 65000 },
                        t('academics.orderHint'),
                    )}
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
                    title={t('nav.classes')}
                    hint={t('academics.subjectClassesHint')}
                >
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
                    <Field
                        label={t('academics.firstClass')}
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
                    <CheckList
                        label={t('academics.sharedClasses')}
                        items={others.map((item) => ({
                            id: item.id,
                            name: item.name,
                            note: sessionName(item) || undefined,
                        }))}
                        chosen={form.class_ids.filter(
                            (id) => String(id) !== form.class_id,
                        )}
                        onChange={(class_ids) => set({ class_ids })}
                        empty={t('academics.noOtherClass')}
                        error={errors.class_ids}
                    />
                </FormSection>
                <FormSection title={t('academics.teaching')}>
                    <TeacherSelect
                        label={t('academics.role.subject_teacher')}
                        error={errors.teacher_id}
                        value={form.teacher_id}
                        onChange={(teacher_id) => set({ teacher_id })}
                        teachers={staffUsers}
                        branchId={first?.branch_id ?? null}
                        current={{
                            id: subject?.teacher_id ?? null,
                            name: subject?.teacher_name ?? null,
                        }}
                    />
                    {input('weekly_periods', t('subjects.weeklyPeriods'), {
                        type: 'number',
                        min: 1,
                        max: 60,
                    })}
                    <Check
                        label={t('academics.compulsorySubject')}
                        hint={t('academics.compulsoryHint')}
                        checked={form.is_compulsory}
                        error={errors.is_compulsory}
                        onChange={(is_compulsory) => set({ is_compulsory })}
                    />
                </FormSection>
                <FormSection
                    title={t('academics.marksAndSyllabus')}
                    hint={
                        subject?.has_results
                            ? t('academics.marksInUse')
                            : undefined
                    }
                >
                    {input('total_marks', t('academics.totalMarks'), {
                        type: 'number',
                        required: true,
                        min: 1,
                        max: 9999,
                    })}
                    {input('passing_marks', t('subjects.passingMarks'), {
                        type: 'number',
                        required: true,
                        min: 0,
                        max: Number(form.total_marks) || 9999,
                    })}
                    <Field
                        label={t('subjects.syllabusUnitType')}
                        error={errors.unit_type}
                        hint={
                            subject?.has_syllabus
                                ? t('academics.syllabusInUse')
                                : undefined
                        }
                    >
                        <select
                            className={inputClass}
                            value={form.unit_type}
                            onChange={(event) =>
                                set({ unit_type: event.target.value })
                            }
                        >
                            {UNITS.map(([unit, label]) => (
                                <option key={unit} value={unit}>
                                    {t(label)}
                                </option>
                            ))}
                        </select>
                    </Field>
                    {input(
                        'total_units',
                        t('subjects.totalUnits'),
                        { type: 'number', min: 1, max: 1000000 },
                        t('subjects.eG30ParasOr'),
                    )}
                </FormSection>
                <FormSection title={t('academics.statusLabel')}>
                    <Check
                        label={t('subjects.activeSubjectVisibleToStudents')}
                        checked={form.is_active}
                        error={errors.is_active}
                        onChange={(is_active) => set({ is_active })}
                    />
                </FormSection>
            </PageForm>
        </AcademicPage>
    );
}

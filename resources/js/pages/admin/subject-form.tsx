import { Head } from '@inertiajs/react';
import type { InputHTMLAttributes } from 'react';
import { ClassPicker } from '@/components/academics/class-picker';
import {
    CheckList,
    Choices,
    FormBody,
    FormSection,
    PageForm,
    TeacherSelect,
} from '@/components/academics/form';
import { Fact, Outlook, Small } from '@/components/academics/outlook';
import { AcademicPage, RecordPill } from '@/components/academics/shared';
import type {
    ClassOption,
    SessionOption,
    TeacherOption,
} from '@/components/academics/types';
import { Field, type Option } from '@/components/classwork/shared';
import { inputClass } from '@/components/exams/shared';
import { Pill } from '@/components/finance/shared';
import { useDraft } from '@/hooks/use-draft';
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

const text = (value: string | number | null | undefined) =>
    value == null ? '' : String(value);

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
    const { t, n } = useI18n();
    const draft = useDraft({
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
    const { form, set, refused } = draft;
    const first = classes.find((item) => String(item.id) === form.class_id);
    const sharedIds = form.class_ids.filter(
        (id) => String(id) !== form.class_id,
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
    const total = Number(form.total_marks);
    const passing = Number(form.passing_marks);
    const passingWrong =
        form.total_marks !== '' && form.passing_marks !== '' && passing > total;
    const unit = UNITS.find(([key]) => key === form.unit_type);

    const input = (
        key:
            | 'name'
            | 'code'
            | 'category'
            | 'weekly_periods'
            | 'total_marks'
            | 'passing_marks'
            | 'total_units'
            | 'sort_order',
        label: string,
        props: InputHTMLAttributes<HTMLInputElement>,
        hint?: string,
        error = refused(key),
    ) => (
        <Field label={label} hint={hint} error={error}>
            <input
                className={inputClass}
                aria-invalid={Boolean(error)}
                value={form[key]}
                onChange={(event) => set({ [key]: event.target.value })}
                {...props}
            />
        </Field>
    );
    const unitError = refused('unit_type');

    return (
        <AcademicPage title={title} hint={t('academics.subjectFormHint')}>
            <Head title={title} />
            <PageForm
                label={t(subject ? 'classwork.save' : 'subjects.createSubject')}
                processing={draft.processing}
                changed={draft.changed}
                cancel={index.url()}
                onSubmit={() => {
                    const data = { ...form, class_ids: sharedIds };
                    if (subject)
                        draft.save('patch', update.url(subject.id), data);
                    else draft.save('post', store.url(), data);
                }}
            >
                <FormBody
                    fields={draft.fields}
                    summary={
                        <Outlook
                            label={t('academics.form.subjectOutlook')}
                            name={form.name}
                            pills={
                                <>
                                    <RecordPill
                                        status={
                                            form.is_active
                                                ? 'active'
                                                : subject?.status === 'archived'
                                                  ? 'archived'
                                                  : 'inactive'
                                        }
                                    />
                                    <Pill tone="info">
                                        {t(
                                            form.is_compulsory
                                                ? 'academics.compulsory'
                                                : 'academics.optionalSubject',
                                        )}
                                    </Pill>
                                </>
                            }
                        >
                            <Fact label={t('academics.firstClass')}>
                                {first && (
                                    <>
                                        <bdi>{first.name}</bdi>
                                        <Small>
                                            <bdi>{sessionName(first)}</bdi>
                                        </Small>
                                    </>
                                )}
                            </Fact>
                            <Fact label={t('academics.sharedClasses')}>
                                {sharedIds.length === 0 ? (
                                    t('academics.form.onlyHere')
                                ) : (
                                    <ul>
                                        {classes
                                            .filter((item) =>
                                                sharedIds.includes(item.id),
                                            )
                                            .map((item) => (
                                                <li key={item.id}>
                                                    <bdi>{item.name}</bdi>
                                                </li>
                                            ))}
                                    </ul>
                                )}
                            </Fact>
                            <Fact label={t('academics.role.subject_teacher')}>
                                {staffUsers.find(
                                    (item) =>
                                        String(item.id) === form.teacher_id,
                                )?.name ??
                                    (form.teacher_id
                                        ? subject?.teacher_name
                                        : null)}
                            </Fact>
                            <Fact label={t('subjects.weeklyPeriods')}>
                                {form.weekly_periods &&
                                    n(Number(form.weekly_periods))}
                            </Fact>
                            <Fact label={t('subjects.passingMarks')}>
                                {total > 0 &&
                                    form.passing_marks !== '' &&
                                    !passingWrong &&
                                    t('academics.form.passFrom', {
                                        passing: n(passing),
                                        total: n(total),
                                        share: n(
                                            Math.round((passing / total) * 100),
                                        ),
                                    })}
                            </Fact>
                            <Fact label={t('academics.form.syllabus')}>
                                {form.total_units && unit && (
                                    <>
                                        {n(Number(form.total_units))}
                                        {' · '}
                                        {t(unit[1])}
                                    </>
                                )}
                            </Fact>
                        </Outlook>
                    }
                >
                    <FormSection title={t('academics.basics')}>
                        {input(
                            'name',
                            t('subjects.subjectName'),
                            { required: true, maxLength: 100, dir: 'auto' },
                            undefined,
                            refused('name', ['name', 'class_id', 'class_ids']),
                        )}
                        {input(
                            'code',
                            t('academics.code'),
                            {
                                maxLength: 30,
                                dir: 'ltr',
                                className: `${inputClass} text-start`,
                            },
                            t('academics.optional'),
                            refused('code', ['code', 'class_id']),
                        )}
                        {input(
                            'category',
                            t('subjects.category'),
                            {
                                list: 'subject-categories',
                                maxLength: 80,
                                dir: 'auto',
                            },
                            t('academics.categoryHint'),
                        )}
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
                            hint={t('academics.optional')}
                            error={refused('description')}
                            className="sm:col-span-2"
                        >
                            <textarea
                                maxLength={1000}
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
                        title={t('nav.classes')}
                        hint={
                            subject?.has_results
                                ? undefined
                                : t('academics.subjectClassesHint')
                        }
                    >
                        <ClassPicker
                            label={t('academics.firstClass')}
                            value={form.class_id}
                            onChange={(class_id) => set({ class_id })}
                            before={text(subject?.class_id)}
                            fixed={
                                subject?.has_results
                                    ? t('academics.marksInUse')
                                    : undefined
                            }
                            error={refused('class_id')}
                            classes={classes}
                            academicSessions={academicSessions}
                            departments={departments}
                        />
                        <CheckList
                            label={t('academics.sharedClasses')}
                            items={others.map((item) => ({
                                id: item.id,
                                name: item.name,
                                note: sessionName(item) || undefined,
                            }))}
                            chosen={sharedIds}
                            onChange={(class_ids) => set({ class_ids })}
                            empty={t('academics.noOtherClass')}
                            error={refused('class_ids', [
                                'class_ids',
                                'class_id',
                            ])}
                        />
                    </FormSection>

                    <FormSection title={t('academics.teaching')}>
                        <TeacherSelect
                            label={t('academics.role.subject_teacher')}
                            error={refused('teacher_id', [
                                'teacher_id',
                                'class_id',
                                'class_ids',
                            ])}
                            value={form.teacher_id}
                            onChange={(teacher_id) => set({ teacher_id })}
                            teachers={staffUsers}
                            branchId={first?.branch_id ?? null}
                            current={{
                                id: subject?.teacher_id ?? null,
                                name: subject?.teacher_name ?? null,
                            }}
                        />
                        {input(
                            'weekly_periods',
                            t('subjects.weeklyPeriods'),
                            { type: 'number', min: 1, max: 60 },
                            t('academics.optional'),
                        )}
                        <Choices
                            name="kind"
                            options={[
                                {
                                    value: 'compulsory',
                                    label: t('academics.compulsory'),
                                    hint: t('academics.form.compulsoryHint'),
                                },
                                {
                                    value: 'optional',
                                    label: t('academics.optionalSubject'),
                                    hint: t('academics.form.optionalHint'),
                                },
                            ]}
                            value={
                                form.is_compulsory ? 'compulsory' : 'optional'
                            }
                            onChange={(value) =>
                                set({ is_compulsory: value === 'compulsory' })
                            }
                            error={refused('is_compulsory')}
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
                            disabled: subject?.has_results,
                            min: 1,
                            max: 9999,
                        })}
                        {input(
                            'passing_marks',
                            t('subjects.passingMarks'),
                            {
                                type: 'number',
                                required: true,
                                disabled: subject?.has_results,
                                min: 0,
                                max: total || 9999,
                            },
                            undefined,
                            passingWrong
                                ? t('academics.form.passingTooHigh')
                                : refused('passing_marks', [
                                      'passing_marks',
                                      'total_marks',
                                  ]),
                        )}
                        <Field
                            label={t('subjects.syllabusUnitType')}
                            error={unitError}
                            hint={
                                subject?.has_syllabus
                                    ? t('academics.syllabusInUse')
                                    : undefined
                            }
                        >
                            <select
                                className={inputClass}
                                disabled={subject?.has_syllabus}
                                aria-invalid={Boolean(unitError)}
                                value={form.unit_type}
                                onChange={(event) =>
                                    set({ unit_type: event.target.value })
                                }
                            >
                                {UNITS.map(([key, label]) => (
                                    <option key={key} value={key}>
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
                        <Choices
                            name="status"
                            options={[
                                {
                                    value: 'active',
                                    label: t('academics.status.active'),
                                    hint: t('academics.form.subjectActive'),
                                },
                                {
                                    value: 'off',
                                    label: t('academics.status.inactive'),
                                    hint: t('academics.form.subjectOff'),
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

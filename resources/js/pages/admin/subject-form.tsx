import { Head } from '@inertiajs/react';
import type { InputHTMLAttributes } from 'react';
import { plain, textDir } from '@/components/academics/class-parts';
import { ClassChecks } from '@/components/academics/class-picker';
import {
    Choices,
    FormBody,
    FormSection,
    MoreFields,
    PageForm,
    TeacherSelect,
} from '@/components/academics/form';
import { Fact, Outlook, Small } from '@/components/academics/outlook';
import {
    learningSections,
    SectionChecks,
    sectionsOfClasses,
    SectionTeachers,
    type SectionTeacher,
} from '@/components/academics/subject-sections';
import { AcademicPage, RecordPill, UNITS } from '@/components/academics/shared';
import type {
    ClassOption,
    SessionOption,
    TeacherOption,
} from '@/components/academics/types';
import { isolate } from '@/components/admissions/isolate';
import { Field, type Option } from '@/components/classwork/shared';
import { inputClass } from '@/components/exams/shared';
import { Pill } from '@/components/finance/shared';
import { useDraft } from '@/hooks/use-draft';
import { useI18n } from '@/lib/i18n';
import type { SubjectRow } from '@/pages/admin/subjects';
import { index, store, update } from '@/routes/admin/subjects';

const text = (value: string | number | null | undefined) =>
    value == null ? '' : String(value);

export default function SubjectForm({
    subject,
    defaults,
    classes,
    academicSessions,
    departments,
    staffUsers,
    taught,
    categories,
}: {
    subject:
        | (SubjectRow & {
              section_ids: number[];
              section_teachers: SectionTeacher[];
              has_results: boolean;
              has_syllabus: boolean;
          })
        | null;
    defaults: { class_id: string };
    classes: ClassOption[];
    academicSessions: SessionOption[];
    departments: Option[];
    staffUsers: TeacherOption[];
    /** The other subjects, with every class they are taught in. */
    taught: { id: number; name: string; class_ids: number[] }[];
    categories: string[];
}) {
    const { t, n } = useI18n();
    const draft = useDraft({
        name: subject?.name ?? '',
        code: subject?.code ?? '',
        category: subject?.category ?? '',
        description: subject?.description ?? '',
        class_id: subject ? text(subject.class_id) : defaults.class_id,
        // The classes that share it with the first one.
        class_ids: (subject?.class_ids ?? []).filter(
            (id) => id !== subject?.class_id,
        ),
        // None of a class means the whole class.
        section_ids: subject?.section_ids ?? [],
        section_teachers: (subject?.section_teachers ?? []).map(
            ({ section_id, teacher_id }) => ({ section_id, teacher_id }),
        ),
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
    const chosenIds = [Number(form.class_id), ...sharedIds];
    const beside = taught.filter((item) =>
        item.class_ids.some((id) => chosenIds.includes(id)),
    );
    const sections = sectionsOfClasses(
        classes,
        chosenIds,
        subject?.section_ids ?? [],
    );
    const sectionIds = form.section_ids.filter((id) =>
        sections.some((one) => one.id === id),
    );
    const learning = learningSections(sections, sectionIds);
    const there = [...new Set(beside.map((item) => item.name))];
    const names = [...new Set(taught.map((item) => item.name))];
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
        needed = key === 'name',
    ) => (
        <Field label={label} hint={hint} error={error} needed={needed}>
            <input
                className={inputClass}
                data-start={key === 'name' ? '' : undefined}
                aria-invalid={Boolean(error)}
                value={form[key]}
                onChange={(event) => set({ [key]: event.target.value })}
                {...props}
            />
        </Field>
    );
    const unitError = refused('unit_type');
    const codeError = refused('code', ['code', 'class_id']);
    const descriptionError = refused('description');
    const statusError = refused('is_active');
    // An older record may keep a name that is there twice, as long as nobody touches it.
    const asSaved =
        subject !== null &&
        plain(subject.name) === plain(form.name) &&
        chosenIds.length === new Set(subject.class_ids).size &&
        chosenIds.every((id) => subject.class_ids.includes(id));
    const nameError =
        !asSaved && beside.some((item) => plain(item.name) === plain(form.name))
            ? t('academics.form.subjectThere')
            : refused('name', ['name', 'class_id', 'class_ids']);
    const save = (another: boolean) => {
        const data = {
            ...form,
            class_ids: sharedIds,
            section_ids: sectionIds,
            section_teachers: form.section_teachers.filter(
                (row) =>
                    String(row.teacher_id) !== form.teacher_id &&
                    learning.some((one) => one.id === row.section_id),
            ),
        };
        if (subject) draft.save('patch', update.url(subject.id), data);
        else if (!another) draft.save('post', store.url(), data);
        else
            draft.save(
                'post',
                store.url(),
                { ...data, another: true },
                // The next one is for the same classes, usually with the same marks.
                {
                    ...form,
                    name: '',
                    code: '',
                    description: '',
                    teacher_id: '',
                    section_teachers: [],
                    weekly_periods: '',
                    unit_type: 'custom',
                    total_units: '',
                },
            );
    };

    return (
        <AcademicPage title={title} hint={t('academics.subjectFormHint')}>
            <Head title={title} />
            <PageForm
                label={t(subject ? 'classwork.save' : 'subjects.createSubject')}
                processing={draft.processing}
                changed={draft.changed}
                cancel={index.url()}
                onSubmit={() => save(false)}
                also={
                    subject === null
                        ? {
                              label: t('academics.form.saveAnother'),
                              onSubmit: () => save(true),
                          }
                        : undefined
                }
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
                            <Fact label={t('nav.classes')}>
                                {first && (
                                    <>
                                        <span className="block">
                                            {classes
                                                .filter((item) =>
                                                    chosenIds.includes(item.id),
                                                )
                                                .map((item) =>
                                                    isolate(item.name),
                                                )
                                                .join(', ')}
                                        </span>
                                        <Small>
                                            <bdi>{sessionName(first)}</bdi>
                                        </Small>
                                    </>
                                )}
                            </Fact>
                            {sections.length > 0 && (
                                <Fact label={t('nav.sections')}>
                                    {sectionIds.length === 0
                                        ? t('classwork.wholeClass')
                                        : learning
                                              .map((one) => isolate(one.name))
                                              .join(', ')}
                                </Fact>
                            )}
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
                    <FormSection
                        step={1}
                        title={t('academics.form.whereTaught')}
                        hint={t('academics.form.needed')}
                    >
                        <ClassChecks
                            first={form.class_id}
                            others={sharedIds}
                            onChange={(class_id, class_ids) =>
                                set({ class_id, class_ids })
                            }
                            before={
                                subject
                                    ? [subject.class_id, ...subject.class_ids]
                                    : []
                            }
                            fixed={
                                subject?.has_results
                                    ? t('academics.form.usedByResults')
                                    : undefined
                            }
                            error={
                                refused('class_id') ??
                                refused('class_ids', ['class_ids', 'class_id'])
                            }
                            classes={classes}
                            academicSessions={academicSessions}
                            departments={departments}
                        />
                        {form.class_id !== '' && sections.length > 0 && (
                            <SectionChecks
                                sections={sections}
                                chosen={sectionIds}
                                onChange={(section_ids) => set({ section_ids })}
                                error={refused('section_ids', [
                                    'section_ids',
                                    'class_id',
                                    'class_ids',
                                ])}
                            />
                        )}
                        {there.length > 0 && (
                            <p className="rounded-lg bg-subtle px-3 py-2 text-sm sm:col-span-2">
                                {t('academics.form.taughtThere', {
                                    names: there.map(isolate).join(', '),
                                })}
                            </p>
                        )}
                    </FormSection>

                    <FormSection
                        step={2}
                        title={t('academics.form.whichSubject')}
                    >
                        <div className="sm:col-span-2">
                            {input(
                                'name',
                                t('subjects.subjectName'),
                                {
                                    required: true,
                                    maxLength: 100,
                                    dir: 'auto',
                                    list: 'subject-names',
                                    autoComplete: 'off',
                                    placeholder: t(
                                        'academics.form.subjectNameExample',
                                    ),
                                },
                                undefined,
                                nameError,
                            )}
                            <datalist id="subject-names">
                                {names.map((name) => (
                                    <option key={name} value={name} />
                                ))}
                            </datalist>
                        </div>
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
                        step={3}
                        optional
                        title={t('academics.form.teacherAndLessons')}
                    >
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
                        {input('weekly_periods', t('subjects.weeklyPeriods'), {
                            type: 'number',
                            inputMode: 'numeric',
                            min: 1,
                            max: 60,
                            placeholder: '6',
                        })}
                        {learning.length > 0 && (
                            <SectionTeachers
                                sections={learning}
                                value={form.section_teachers}
                                onChange={(section_teachers) =>
                                    set({ section_teachers })
                                }
                                teachers={staffUsers}
                                usual={form.teacher_id}
                                kept={subject?.section_teachers ?? []}
                                error={refused('section_teachers', [
                                    'section_teachers',
                                    'section_ids',
                                    'teacher_id',
                                    'class_id',
                                    'class_ids',
                                ])}
                            />
                        )}
                    </FormSection>

                    <FormSection
                        step={4}
                        title={t('academics.form.marks')}
                        hint={
                            subject?.has_results
                                ? t('academics.marksInUse')
                                : undefined
                        }
                    >
                        {input(
                            'total_marks',
                            t('academics.totalMarks'),
                            {
                                type: 'number',
                                inputMode: 'numeric',
                                required: true,
                                disabled: subject?.has_results,
                                min: 1,
                                max: 9999,
                            },
                            undefined,
                            refused('total_marks'),
                            !subject?.has_results,
                        )}
                        {input(
                            'passing_marks',
                            t('subjects.passingMarks'),
                            {
                                type: 'number',
                                inputMode: 'numeric',
                                required: true,
                                disabled: subject?.has_results,
                                min: 0,
                                max: total || 9999,
                            },
                            total > 0 &&
                                form.passing_marks !== '' &&
                                !passingWrong
                                ? t('academics.form.passShare', {
                                      share: n(
                                          Math.round((passing / total) * 100),
                                      ),
                                  })
                                : undefined,
                            passingWrong
                                ? t('academics.form.passingTooHigh')
                                : refused('passing_marks', [
                                      'passing_marks',
                                      'total_marks',
                                  ]),
                            !subject?.has_results,
                        )}
                    </FormSection>

                    <MoreFields
                        title={t('academics.form.more')}
                        hint={t('academics.form.moreSubject')}
                        refused={[
                            codeError,
                            refused('category'),
                            unitError,
                            refused('total_units'),
                            refused('sort_order'),
                            descriptionError,
                            statusError,
                        ].some(Boolean)}
                    >
                        {input(
                            'code',
                            t('academics.code'),
                            {
                                maxLength: 30,
                                dir: 'ltr',
                                className: `${inputClass} text-start`,
                            },
                            t('academics.form.codeHint'),
                            codeError,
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
                            {
                                type: 'number',
                                inputMode: 'numeric',
                                min: 1,
                                max: 1000000,
                            },
                            t('subjects.eG30ParasOr'),
                        )}
                        {input(
                            'sort_order',
                            t('academics.order'),
                            {
                                type: 'number',
                                inputMode: 'numeric',
                                min: 0,
                                max: 65000,
                            },
                            t('academics.orderHint'),
                        )}
                        <Field
                            label={t('academics.description')}
                            error={descriptionError}
                            className="sm:col-span-2"
                        >
                            <textarea
                                maxLength={1000}
                                dir={textDir(form.description)}
                                className={`${inputClass} h-20 py-2`}
                                aria-invalid={Boolean(descriptionError)}
                                value={form.description}
                                onChange={(event) =>
                                    set({ description: event.target.value })
                                }
                            />
                        </Field>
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
                            error={statusError}
                        />
                    </MoreFields>
                </FormBody>
            </PageForm>
        </AcademicPage>
    );
}

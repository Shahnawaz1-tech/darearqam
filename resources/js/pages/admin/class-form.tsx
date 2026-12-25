import { Head, Link } from '@inertiajs/react';
import { useSessionLabel } from '@/components/academics/class-picker';
import {
    PartList,
    SectionLines,
    SubjectLines,
    plain,
    textDir,
    type SectionLine,
    type SubjectLine,
} from '@/components/academics/class-parts';
import {
    CheckList,
    Choices,
    FormBody,
    FormSection,
    MoreFields,
    PageForm,
    PickOne,
    Suggestions,
    TeacherSelect,
} from '@/components/academics/form';
import { Fact, Outlook, Small } from '@/components/academics/outlook';
import { AcademicPage, RecordPill, Seats } from '@/components/academics/shared';
import type {
    RecordStatus,
    SessionOption,
    TeacherOption,
} from '@/components/academics/types';
import { isolate } from '@/components/admissions/isolate';
import { Field, type Option } from '@/components/classwork/shared';
import { inputClass } from '@/components/exams/shared';
import { useDraft } from '@/hooks/use-draft';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import type { ClassRow } from '@/pages/admin/classes';
import { create as addSession } from '@/routes/admin/academic-sessions';
import { index, show, store, update } from '@/routes/admin/classes';
import { index as departmentsIndex } from '@/routes/admin/departments';
import { edit as editSection } from '@/routes/admin/sections';
import { edit as editSubject } from '@/routes/admin/subjects';

type SubjectChoice = {
    id: number;
    name: string;
    code: string | null;
    class_id: number;
    class: string | null;
    session: string | null;
    branch_id: number | null;
    department_id: number | null;
    teacher: string | null;
    periods: number | null;
};
type KnownClass = {
    id: number;
    name: string;
    department_id: number | null;
    academic_session_id: number | null;
    branch_id: number | null;
    archived: boolean;
};
type SectionNow = {
    id: number;
    name: string;
    teacher: string | null;
    capacity: number | null;
    students: number;
    status: RecordStatus;
};

const text = (value: string | number | null | undefined) =>
    value == null ? '' : String(value);

const distinct = (names: string[]) => [
    ...new Map(names.map((name) => [plain(name), name])).values(),
];

/** A class with all that belongs to it: its sections, its subjects and who teaches them. */
export default function ClassForm({
    class: record,
    defaults,
    academicSessions,
    departments,
    branches,
    staffUsers,
    types,
    knownClasses,
    sections,
    subjects,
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
    departments: (Option & { is_active: boolean; study: string | null })[];
    branches: Option[];
    staffUsers: TeacherOption[];
    types: string[];
    knownClasses: KnownClass[];
    /** The sections the class has now. */
    sections: SectionNow[];
    subjects: SubjectChoice[];
}) {
    const { t, n } = useI18n();
    const sessionLabel = useSessionLabel();
    /** The kind of study most classes of a department have. */
    const studyOf = (id: string) =>
        departments.find((item) => String(item.id) === id)?.study ?? null;
    const draft = useDraft({
        name: record?.name ?? '',
        code: record?.code ?? '',
        type: record?.type ?? studyOf(defaults.department_id) ?? 'general',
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
        sections: [] as SectionLine[],
        new_subjects: [] as SubjectLine[],
    });
    const { form, set, refused } = draft;
    const branchId = form.branch_id === '' ? null : Number(form.branch_id);
    const fits = (other: number | null) => other === null || other === branchId;
    const title = t(record ? 'classes.editClass2' : 'classes.addClass');
    const offeredSessions = academicSessions.filter(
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
    const teacherName = (id: string) => nameOf(staffUsers, id) ?? null;

    // Classes that stand beside this one: the same session and branch.
    const beside = knownClasses.filter(
        (item) =>
            item.id !== record?.id &&
            String(item.academic_session_id) === form.academic_session_id &&
            item.branch_id === branchId,
    );
    const inDepartment = (id: number | null) =>
        form.department_id !== '' && String(id) === form.department_id;
    const neighbours = beside.filter(
        (item) => !item.archived && inDepartment(item.department_id),
    );
    const usedNames = new Set(beside.map((item) => plain(item.name)));
    const otherYears = distinct(
        knownClasses
            .filter(
                (item) =>
                    inDepartment(item.department_id) &&
                    !usedNames.has(plain(item.name)),
            )
            .map((item) => item.name),
    ).slice(0, 6);
    const same = beside.find((item) => plain(item.name) === plain(form.name));

    // What is taught here already, and what other classes of the department are taught.
    const chosenSubjects = subjects.filter(
        (item) =>
            item.class_id === record?.id || form.subject_ids.includes(item.id),
    );
    const knownSubjects = distinct(
        subjects
            .filter((item) => inDepartment(item.department_id))
            .map((item) => item.name),
    );
    const newSections = form.sections.filter((item) => item.name.trim());
    const newSubjects = form.new_subjects.filter((item) => item.name.trim());
    const sectionSeats = [
        ...sections
            .filter((item) => item.status === 'active')
            .map((item) => item.capacity ?? 0),
        ...form.sections.map((item) => Number(item.capacity)),
    ].reduce((sum, seats) => sum + seats, 0);
    const withoutTeacher =
        chosenSubjects.filter((item) => item.teacher === null).length +
        newSubjects.filter((item) => item.teacher_id === '').length;

    const nameError = same
        ? t(
              same.archived
                  ? 'academics.form.classTakenArchived'
                  : 'academics.form.classTaken',
          )
        : refused('name', ['name', 'academic_session_id', 'branch_id']);
    const codeError = refused('code', ['code', 'academic_session_id']);
    const capacityError =
        form.capacity !== '' && Number(form.capacity) < students
            ? t('academics.form.belowStudents', { count: n(students) })
            : refused('capacity');
    const sessionError = refused('academic_session_id');
    const branchError = refused('branch_id');
    const typeError = refused('type');
    const orderError = refused('sort_order');
    const descriptionError = refused('description');
    const teachersError = refused('teacher_ids', ['teacher_ids', 'branch_id']);
    const statusError = refused('is_active');
    const sharedError = refused('subject_ids', ['subject_ids', 'branch_id']);

    const usualStudy = studyOf(form.department_id);
    const study = (type: string) =>
        t(`academics.study.${type}` as TranslationKey);

    const save = () => {
        const data = {
            ...form,
            sections: form.sections.map((line) => ({
                name: line.name,
                room_number: line.room_number,
                capacity: line.capacity,
                teacher_id: line.teacher_id,
            })),
            new_subjects: form.new_subjects.map((line) => ({
                name: line.name,
                weekly_periods: line.weekly_periods,
                teacher_id: line.teacher_id,
            })),
        };
        if (record) draft.save('patch', update.url(record.id), data);
        else draft.save('post', store.url(), data);
    };

    return (
        <AcademicPage title={title} hint={t('academics.classFormHint')}>
            <Head title={title} />
            <PageForm
                label={t(record ? 'classwork.save' : 'classes.createClass')}
                processing={draft.processing}
                changed={draft.changed}
                cancel={record ? show.url(record.id) : index.url()}
                onSubmit={save}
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
                                {nameOf(
                                    offeredSessions,
                                    form.academic_session_id,
                                )}
                            </Fact>
                            <Fact label={t('academics.department')}>
                                {form.department_id && (
                                    <>
                                        {nameOf(
                                            openDepartments,
                                            form.department_id,
                                        )}
                                        <Small>{study(form.type)}</Small>
                                    </>
                                )}
                            </Fact>
                            {branches.length > 0 && (
                                <Fact label={t('academics.branch')}>
                                    {nameOf(branches, form.branch_id) ??
                                        t('academics.noBranch')}
                                </Fact>
                            )}
                            <Fact label={t('academics.role.class_teacher')}>
                                {teacherName(form.class_teacher_id) ??
                                    (form.class_teacher_id
                                        ? record?.class_teacher_name
                                        : null)}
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
                            <Fact label={t('nav.sections')}>
                                {[
                                    ...sections
                                        .filter(
                                            (item) =>
                                                item.status !== 'archived',
                                        )
                                        .map((item) => item.name),
                                    ...newSections.map((item) => item.name),
                                ]
                                    .map(isolate)
                                    .join(', ') || t('academics.form.none')}
                            </Fact>
                            <Fact label={t('nav.subjects')}>
                                {chosenSubjects.length + newSubjects.length ===
                                0 ? (
                                    t('academics.form.none')
                                ) : (
                                    <>
                                        {n(
                                            chosenSubjects.length +
                                                newSubjects.length,
                                        )}
                                        {withoutTeacher > 0 && (
                                            <Small>
                                                {t(
                                                    'academics.form.withoutTeacher',
                                                    {
                                                        count: n(
                                                            withoutTeacher,
                                                        ),
                                                    },
                                                )}
                                            </Small>
                                        )}
                                    </>
                                )}
                            </Fact>
                        </Outlook>
                    }
                >
                    <FormSection
                        step={1}
                        title={t('academics.form.classWhere')}
                        hint={t('academics.form.needed')}
                    >
                        <div
                            className={
                                branches.length > 0 ? '' : 'sm:col-span-2'
                            }
                        >
                            <Field
                                label={t('academics.session')}
                                needed={!sessionFixed}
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
                                    {offeredSessions.map((item) => (
                                        <option key={item.id} value={item.id}>
                                            {sessionLabel(item)}
                                        </option>
                                    ))}
                                </select>
                            </Field>
                            {offeredSessions.length === 0 && (
                                <Link
                                    href={addSession.url()}
                                    className="text-sm text-brand-ink underline"
                                >
                                    {t('academicSessions.addSession')}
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
                        <PickOne
                            name="department"
                            label={t('academics.department')}
                            options={openDepartments}
                            value={form.department_id}
                            onChange={(department_id) =>
                                set({
                                    department_id,
                                    // The study follows, unless someone chose another one.
                                    type:
                                        form.type === (usualStudy ?? 'general')
                                            ? (studyOf(department_id) ??
                                              'general')
                                            : form.type,
                                })
                            }
                            empty={
                                <Link
                                    href={departmentsIndex.url()}
                                    className="text-sm text-brand-ink underline"
                                >
                                    {t('academics.addDepartment')}
                                </Link>
                            }
                            hint={
                                neighbours.length > 0
                                    ? t('academics.form.classesThere', {
                                          names: neighbours
                                              .map((item) => isolate(item.name))
                                              .join(', '),
                                      })
                                    : undefined
                            }
                            error={refused('department_id')}
                        />
                    </FormSection>

                    <FormSection
                        step={2}
                        title={t('academics.form.classAbout')}
                    >
                        <Field
                            label={t('academics.form.className')}
                            needed
                            error={nameError}
                            className="sm:col-span-2"
                        >
                            <input
                                required
                                maxLength={100}
                                dir={textDir(form.name)}
                                className={inputClass}
                                placeholder={t(
                                    'academics.form.classNameExample',
                                )}
                                aria-invalid={Boolean(nameError)}
                                value={form.name}
                                onChange={(event) =>
                                    set({ name: event.target.value })
                                }
                            />
                        </Field>
                        {record === null && (
                            <Suggestions
                                label={t('academics.form.usedBefore')}
                                words={otherYears}
                                onPick={(name) => set({ name })}
                            />
                        )}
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
                        <Field
                            label={t('academics.capacity')}
                            hint={t('academics.capacityHint')}
                            error={capacityError}
                        >
                            <input
                                type="number"
                                inputMode="numeric"
                                min={Math.max(1, students)}
                                max={100000}
                                className={inputClass}
                                placeholder={t('academics.form.noLimit')}
                                aria-invalid={Boolean(capacityError)}
                                value={form.capacity}
                                onChange={(event) =>
                                    set({ capacity: event.target.value })
                                }
                            />
                        </Field>
                        <Field
                            label={t('academics.studyType')}
                            className="sm:col-span-2"
                            hint={
                                usualStudy === null
                                    ? undefined
                                    : usualStudy === form.type
                                      ? t('academics.form.studyFollows')
                                      : t('academics.form.studyDiffers', {
                                            study: study(usualStudy),
                                        })
                            }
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
                                        {study(type)}
                                    </option>
                                ))}
                            </select>
                        </Field>
                    </FormSection>

                    <FormSection
                        step={3}
                        optional
                        title={t('nav.sections')}
                        hint={t('academics.form.sectionsHint')}
                    >
                        <PartList
                            label={t('nav.sections')}
                            items={sections.map((item) => ({
                                id: item.id,
                                name: item.name,
                                href: editSection.url(item.id),
                                teacher: item.teacher,
                                status: item.status,
                                note: t('academics.form.studentsCount', {
                                    count:
                                        item.capacity === null
                                            ? n(item.students)
                                            : `${n(item.students)} / ${n(item.capacity)}`,
                                }),
                            }))}
                        />
                        <SectionLines
                            lines={form.sections}
                            onChange={(lines) => set({ sections: lines })}
                            taken={sections.map((item) => item.name)}
                            teachers={staffUsers}
                            branchId={branchId}
                            refused={(place, field) =>
                                refused(`sections.${place}.${field}`, [
                                    'sections',
                                    'branch_id',
                                ])
                            }
                        />
                        {form.capacity !== '' &&
                            sectionSeats > Number(form.capacity) && (
                                <p
                                    role="status"
                                    className="col-span-full rounded-lg bg-warning-soft px-3 py-2 text-sm text-warning-ink"
                                >
                                    {t('academics.form.moreSeats', {
                                        sections: n(sectionSeats),
                                        capacity: n(Number(form.capacity)),
                                    })}
                                </p>
                            )}
                    </FormSection>

                    <FormSection
                        step={4}
                        optional
                        title={t('academics.form.subjectsTeachers')}
                        hint={t('academics.form.subjectsHint')}
                    >
                        <PartList
                            label={t('nav.subjects')}
                            items={chosenSubjects.map((item) => ({
                                id: item.id,
                                name: item.name,
                                href: editSubject.url(item.id),
                                teacher: item.teacher,
                                note:
                                    item.class_id === record?.id
                                        ? undefined
                                        : t('academics.form.sharedWith', {
                                              name: isolate(item.class ?? '—'),
                                          }),
                            }))}
                        />
                        <SubjectLines
                            lines={form.new_subjects}
                            onChange={(lines) => set({ new_subjects: lines })}
                            taken={chosenSubjects.map((item) => item.name)}
                            known={knownSubjects}
                            teachers={staffUsers}
                            branchId={branchId}
                            refused={(place, field) =>
                                refused(`new_subjects.${place}.${field}`, [
                                    'new_subjects',
                                    'subject_ids',
                                    'branch_id',
                                ])
                            }
                        />
                        <MoreFields
                            inside
                            title={t('academics.form.shareSubject')}
                            hint={t('academics.form.shareSubjectHint')}
                            refused={sharedError !== undefined}
                        >
                            <CheckList
                                label={t('nav.subjects')}
                                items={subjects
                                    .filter(
                                        (item) =>
                                            item.class_id !== record?.id &&
                                            (fits(item.branch_id) ||
                                                form.subject_ids.includes(
                                                    item.id,
                                                )),
                                    )
                                    .sort((a, b) =>
                                        `${a.class}${a.session}`.localeCompare(
                                            `${b.class}${b.session}`,
                                        ),
                                    )
                                    .map((item) => ({
                                        id: item.id,
                                        name: item.name,
                                        note: item.teacher ?? undefined,
                                        group: [item.class, item.session]
                                            .filter(Boolean)
                                            .join(' · '),
                                    }))}
                                chosen={form.subject_ids.filter(
                                    (id) =>
                                        subjects.find((item) => item.id === id)
                                            ?.class_id !== record?.id,
                                )}
                                onChange={(ids) =>
                                    set({
                                        subject_ids: [
                                            ...form.subject_ids.filter(
                                                (id) =>
                                                    subjects.find(
                                                        (item) =>
                                                            item.id === id,
                                                    )?.class_id === record?.id,
                                            ),
                                            ...ids,
                                        ],
                                    })
                                }
                                empty={t('academics.noSubjectsYet')}
                                error={sharedError}
                            />
                        </MoreFields>
                    </FormSection>

                    <MoreFields
                        title={t('academics.form.more')}
                        hint={t('academics.form.moreClass')}
                        refused={[
                            codeError,
                            orderError,
                            descriptionError,
                            teachersError,
                            statusError,
                        ].some(Boolean)}
                    >
                        <Field
                            label={t('academics.code')}
                            hint={t('academics.form.codeHint')}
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
                            label={t('academics.order')}
                            hint={t('academics.orderHint')}
                            error={orderError}
                        >
                            <input
                                type="number"
                                inputMode="numeric"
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
                            error={descriptionError}
                            className="sm:col-span-2"
                        >
                            <textarea
                                maxLength={2000}
                                dir={textDir(form.description)}
                                className={`${inputClass} h-20 py-2`}
                                aria-invalid={Boolean(descriptionError)}
                                value={form.description}
                                onChange={(event) =>
                                    set({ description: event.target.value })
                                }
                            />
                        </Field>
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
                            hint={t('academics.classTeachersHint')}
                            error={teachersError}
                        />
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
                            error={statusError}
                        />
                    </MoreFields>
                </FormBody>
            </PageForm>
        </AcademicPage>
    );
}

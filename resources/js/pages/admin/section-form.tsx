import { Head } from '@inertiajs/react';
import { ClassPicker } from '@/components/academics/class-picker';
import {
    nextLetters,
    plain,
    textDir,
} from '@/components/academics/class-parts';
import {
    Choices,
    FormBody,
    FormSection,
    MoreFields,
    PageForm,
    Suggestions,
    TeacherSelect,
} from '@/components/academics/form';
import { Fact, Outlook, Small } from '@/components/academics/outlook';
import { useSeatLabel } from '@/components/academics/place-fields';
import { AcademicPage, RecordPill, Seats } from '@/components/academics/shared';
import type {
    ClassOption,
    SessionOption,
    TeacherOption,
} from '@/components/academics/types';
import { isolate } from '@/components/admissions/isolate';
import { Field, type Option } from '@/components/classwork/shared';
import { inputClass } from '@/components/exams/shared';
import { useDraft } from '@/hooks/use-draft';
import { useI18n } from '@/lib/i18n';
import type { SectionRow } from '@/pages/admin/sections';
import { index, show, store, update } from '@/routes/admin/sections';

const text = (value: string | number | null | undefined) =>
    value == null ? '' : String(value);

export default function SectionForm({
    section,
    defaults,
    classes,
    academicSessions,
    departments,
    staffUsers,
}: {
    section:
        | (SectionRow & {
              /** It has students or records, so it stays in its class. */
              class_fixed: boolean;
          })
        | null;
    defaults: { class_id: string };
    classes: ClassOption[];
    academicSessions: SessionOption[];
    departments: Option[];
    staffUsers: TeacherOption[];
}) {
    const { t, n, locale } = useI18n();
    const seatLabel = useSeatLabel();
    const draft = useDraft({
        class_id: section ? text(section.class_id) : defaults.class_id,
        name: section?.name ?? '',
        code: section?.code ?? '',
        room_number: section?.room_number ?? '',
        capacity: text(section?.capacity),
        // A new one without a number goes to the end.
        sort_order: text(section?.sort_order),
        description: section?.description ?? '',
        teacher_id: text(section?.teacher_id),
        assistant_teacher_id: text(section?.assistant_teacher_id),
        is_active: section?.is_active ?? true,
    });
    const { form, set, refused } = draft;
    const chosen = classes.find((item) => String(item.id) === form.class_id);
    const others =
        chosen?.sections.filter((item) => item.id !== section?.id) ?? [];
    const besides = others.filter((item) => item.is_active);
    const students = section?.active_students_count ?? 0;
    const title = t(section ? 'sections.editSection' : 'sections.addSection');
    const teacher = (id: string, saved?: string | null) =>
        staffUsers.find((item) => String(item.id) === id)?.name ??
        (id ? saved : null);

    const nameError = others.some(
        (item) => plain(item.name) === plain(form.name),
    )
        ? t('academics.form.sectionTaken')
        : refused('name', ['name', 'class_id']);
    const codeError = refused('code', ['code', 'class_id']);
    const capacityError =
        form.capacity !== '' && Number(form.capacity) < students
            ? t('academics.form.belowStudents', { count: n(students) })
            : refused('capacity');
    const roomError = refused('room_number');
    const orderError = refused('sort_order');
    const descriptionError = refused('description');
    const statusError = refused('is_active');

    return (
        <AcademicPage title={title} hint={t('academics.form.sectionHint')}>
            <Head title={title} />
            <PageForm
                label={t(section ? 'classwork.save' : 'sections.createSection')}
                processing={draft.processing}
                changed={draft.changed}
                cancel={section ? show.url(section.id) : index.url()}
                onSubmit={() =>
                    section
                        ? draft.save('patch', update.url(section.id), form)
                        : draft.save('post', store.url(), form)
                }
                also={
                    section === null
                        ? {
                              label: t('academics.form.saveAnother'),
                              onSubmit: () =>
                                  draft.save(
                                      'post',
                                      store.url(),
                                      { ...form, another: true },
                                      // The next one is in the same class, but it is another group.
                                      {
                                          ...form,
                                          name: '',
                                          code: '',
                                          room_number: '',
                                          sort_order: '',
                                          description: '',
                                          teacher_id: '',
                                          assistant_teacher_id: '',
                                      },
                                  ),
                          }
                        : undefined
                }
            >
                <FormBody
                    fields={draft.fields}
                    summary={
                        <Outlook
                            label={t('academics.form.sectionOutlook')}
                            name={form.name}
                            pills={
                                <RecordPill
                                    status={
                                        form.is_active
                                            ? 'active'
                                            : section?.status === 'archived'
                                              ? 'archived'
                                              : 'inactive'
                                    }
                                />
                            }
                        >
                            <Fact label={t('classwork.class')}>
                                {chosen && (
                                    <>
                                        <bdi>{chosen.name}</bdi>
                                        <Small>
                                            <bdi>
                                                {academicSessions
                                                    .filter((item) =>
                                                        chosen.session_ids.includes(
                                                            item.id,
                                                        ),
                                                    )
                                                    .map((item) => item.name)
                                                    .join(', ')}
                                            </bdi>
                                        </Small>
                                    </>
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
                            {section && form.capacity === '' && (
                                <Fact label={t('academics.studentsNow')}>
                                    {n(students)}
                                </Fact>
                            )}
                            <Fact label={t('academics.room')}>
                                {form.room_number.trim() && (
                                    <bdi>{form.room_number}</bdi>
                                )}
                            </Fact>
                            <Fact label={t('academics.role.section_teacher')}>
                                {teacher(
                                    form.teacher_id,
                                    section?.teacher_name,
                                )}
                            </Fact>
                            <Fact label={t('academics.role.assistant_teacher')}>
                                {teacher(
                                    form.assistant_teacher_id,
                                    section?.assistant_teacher_name,
                                )}
                            </Fact>
                        </Outlook>
                    }
                >
                    <FormSection
                        step={1}
                        title={t('academics.form.whichClass')}
                        hint={t('academics.form.needed')}
                    >
                        <ClassPicker
                            value={form.class_id}
                            onChange={(class_id) => set({ class_id })}
                            before={text(section?.class_id)}
                            fixed={
                                section?.class_fixed
                                    ? t('academics.sectionClassFixed')
                                    : undefined
                            }
                            error={refused('class_id')}
                            classes={classes}
                            academicSessions={academicSessions}
                            departments={departments}
                        />
                        {chosen && (
                            <p className="rounded-lg bg-subtle px-3 py-2 text-sm sm:col-span-2">
                                {besides.length === 0
                                    ? t('academics.form.firstSection')
                                    : t('academics.form.sectionsThere', {
                                          names: besides
                                              .map((item) =>
                                                  isolate(seatLabel(item)),
                                              )
                                              .join(', '),
                                      })}
                            </p>
                        )}
                    </FormSection>

                    <FormSection
                        step={2}
                        title={t('academics.form.sectionAbout')}
                    >
                        <Field
                            label={t('academics.form.sectionName')}
                            needed
                            error={nameError}
                            className="sm:col-span-2"
                        >
                            <input
                                required
                                data-start
                                maxLength={60}
                                dir={textDir(form.name)}
                                className={inputClass}
                                placeholder={t(
                                    'academics.form.sectionNameExample',
                                )}
                                aria-invalid={Boolean(nameError)}
                                value={form.name}
                                onChange={(event) =>
                                    set({ name: event.target.value })
                                }
                            />
                        </Field>
                        {section === null && chosen && (
                            <Suggestions
                                label={t('academics.form.suggested')}
                                words={nextLetters(
                                    locale,
                                    others.map((item) => item.name),
                                )}
                                onPick={(name) => set({ name })}
                            />
                        )}
                        <Field
                            label={t('academics.capacity')}
                            hint={
                                students > 0
                                    ? t('academics.capacityNow', {
                                          count: n(students),
                                      })
                                    : t('academics.capacityHint')
                            }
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
                        <Field label={t('academics.room')} error={roomError}>
                            <input
                                maxLength={60}
                                dir={textDir(form.room_number)}
                                className={inputClass}
                                placeholder={t('academics.form.roomExample')}
                                aria-invalid={Boolean(roomError)}
                                value={form.room_number}
                                onChange={(event) =>
                                    set({ room_number: event.target.value })
                                }
                            />
                        </Field>
                    </FormSection>

                    <FormSection
                        step={3}
                        optional
                        title={t('academics.teachers')}
                        hint={t('academics.sectionTeachersHint')}
                    >
                        <TeacherSelect
                            label={t('academics.role.section_teacher')}
                            error={refused('teacher_id', [
                                'teacher_id',
                                'class_id',
                            ])}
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
                            error={refused('assistant_teacher_id', [
                                'assistant_teacher_id',
                                'teacher_id',
                                'class_id',
                            ])}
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

                    <MoreFields
                        title={t('academics.form.more')}
                        hint={t('academics.form.moreSection')}
                        refused={[
                            codeError,
                            orderError,
                            descriptionError,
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
                            hint={t(
                                section
                                    ? 'academics.orderHint'
                                    : 'academics.form.orderEmpty',
                            )}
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
                                    hint: t('academics.form.sectionActive'),
                                },
                                {
                                    value: 'off',
                                    label: t('academics.status.inactive'),
                                    // The server refuses it too.
                                    disabled:
                                        section?.is_active && students > 0,
                                    hint:
                                        section?.is_active && students > 0
                                            ? t('academics.form.moveFirst', {
                                                  count: n(students),
                                              })
                                            : t('academics.form.sectionOff'),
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

import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import { Check, FormSection, PageForm } from '@/components/academics/form';
import { Field, useSave, type Option } from '@/components/classwork/shared';
import { inputClass } from '@/components/exams/shared';
import { useErrors } from '@/components/finance/dialogs';
import { MiqdarPage } from '@/components/miqdar/shared';
import {
    useProgramName,
    type SyllabusSummary,
} from '@/components/miqdar/syllabus';
import { useI18n } from '@/lib/i18n';

type Values = {
    title: string;
    description: string;
    program: string;
    academic_session_id: string;
    department_id: string;
    branch_id: string;
    starts_on: string;
    target_on: string;
    revision_counts: boolean;
    is_template: boolean;
    copy_from: string;
};

/** What a syllabus is about. Its topics are added on the next page. */
export default function MiqdarSyllabusForm({
    syllabus,
    values,
    isPublished,
    isAssigned,
    programs,
    starters,
    sources,
    sessions,
    departments,
    branches,
    base,
}: {
    syllabus: SyllabusSummary | null;
    values: Values;
    isPublished: boolean;
    isAssigned: boolean;
    programs: { key: string; program: string; name: string | null }[];
    starters: string[];
    sources: {
        id: number;
        name: string;
        session: string | null;
        is_template: boolean;
    }[];
    sessions: (Option & { starts_at: string | null; ends_at: string | null })[];
    departments: Option[];
    branches: Option[];
    base: string;
}) {
    const { t } = useI18n();
    const programName = useProgramName();
    const errors = useErrors();
    const { processing, options } = useSave();
    const [form, setForm] = useState({
        ...values,
        start_with: values.copy_from ? 'copy' : 'empty',
    });
    const set = (change: Partial<typeof form>) =>
        setForm((current) => ({ ...current, ...change }));
    const session = sessions.find(
        (item) => String(item.id) === form.academic_session_id,
    );
    const program = programs.find((item) => item.key === form.program);
    const hasStarter = starters.includes(program?.program ?? '');
    const title = t(
        syllabus
            ? 'miqdar.editSyllabus'
            : form.is_template
              ? 'miqdar.newTemplate'
              : 'miqdar.newSyllabus',
    );
    const select = (
        name: 'academic_session_id' | 'department_id' | 'branch_id',
        items: Option[],
        empty: string,
        disabled = false,
    ) => (
        <select
            className={inputClass}
            disabled={disabled}
            value={form[name]}
            onChange={(event) => set({ [name]: event.target.value })}
        >
            <option value="">{empty}</option>
            {items.map((item) => (
                <option key={item.id} value={item.id}>
                    {item.name}
                </option>
            ))}
        </select>
    );

    return (
        <MiqdarPage
            base={base}
            title={title}
            hint={t('miqdar.syllabusFormHint')}
        >
            <Head title={title} />
            <PageForm
                processing={processing}
                label={t(syllabus ? 'classwork.save' : 'miqdar.createAndFill')}
                cancel={
                    syllabus
                        ? `${base}/syllabi/${syllabus.id}`
                        : `${base}/syllabi`
                }
                onSubmit={() =>
                    syllabus
                        ? router.patch(
                              `${base}/syllabi/${syllabus.id}`,
                              form,
                              options(),
                          )
                        : router.post(`${base}/syllabi`, form, options())
                }
            >
                <FormSection title={t('miqdar.about')}>
                    <Field
                        label={t('miqdar.titleLabel')}
                        error={errors.title}
                        className="sm:col-span-2"
                    >
                        <input
                            className={inputClass}
                            required
                            maxLength={150}
                            dir="auto"
                            value={form.title}
                            onChange={(event) =>
                                set({ title: event.target.value })
                            }
                        />
                    </Field>
                    <Field
                        label={t('miqdar.programLabel')}
                        hint={t('miqdar.programHint')}
                        error={errors.program}
                    >
                        <select
                            className={inputClass}
                            value={form.program}
                            onChange={(event) =>
                                set({
                                    program: event.target.value,
                                    ...(form.start_with === 'starter'
                                        ? { start_with: 'empty' }
                                        : {}),
                                })
                            }
                        >
                            {programs.map((item) => (
                                <option key={item.key} value={item.key}>
                                    {programName(item.program, item.name)}
                                </option>
                            ))}
                        </select>
                    </Field>
                    <Field
                        label={t('academics.department')}
                        error={errors.department_id}
                    >
                        {select(
                            'department_id',
                            departments,
                            t('miqdar.allDepartments'),
                        )}
                    </Field>
                    {!form.is_template && (
                        <Field
                            label={t('academics.session')}
                            error={errors.academic_session_id}
                        >
                            {select(
                                'academic_session_id',
                                sessions,
                                t('miqdar.chooseSession'),
                                isAssigned,
                            )}
                        </Field>
                    )}
                    {branches.length > 1 && (
                        <Field
                            label={t('academics.branch')}
                            hint={t('miqdar.branchHint')}
                            error={errors.branch_id}
                        >
                            {select(
                                'branch_id',
                                branches,
                                t('miqdar.allBranches'),
                            )}
                        </Field>
                    )}
                    <Field
                        label={t('miqdar.description')}
                        error={errors.description}
                        className="sm:col-span-2"
                    >
                        <textarea
                            className={`${inputClass} h-24 py-2`}
                            maxLength={3000}
                            dir="auto"
                            value={form.description}
                            onChange={(event) =>
                                set({ description: event.target.value })
                            }
                        />
                    </Field>
                </FormSection>
                {!form.is_template && (
                    <FormSection
                        title={t('miqdar.dates')}
                        hint={t('miqdar.datesHint')}
                    >
                        <Field
                            label={t('miqdar.startsOn')}
                            error={errors.starts_on}
                        >
                            <input
                                type="date"
                                className={inputClass}
                                min={session?.starts_at ?? undefined}
                                max={session?.ends_at ?? undefined}
                                value={form.starts_on}
                                onChange={(event) =>
                                    set({ starts_on: event.target.value })
                                }
                            />
                        </Field>
                        <Field
                            label={t('miqdar.targetOn')}
                            error={errors.target_on}
                        >
                            <input
                                type="date"
                                className={inputClass}
                                min={
                                    form.starts_on ||
                                    (session?.starts_at ?? undefined)
                                }
                                max={session?.ends_at ?? undefined}
                                value={form.target_on}
                                onChange={(event) =>
                                    set({ target_on: event.target.value })
                                }
                            />
                        </Field>
                    </FormSection>
                )}
                <FormSection title={t('miqdar.counting')}>
                    <Check
                        label={t('miqdar.revisionCounts')}
                        hint={t(
                            isPublished
                                ? 'miqdar.revisionLocked'
                                : 'miqdar.revisionCountsHint',
                        )}
                        checked={form.revision_counts}
                        onChange={(revision_counts) =>
                            !isPublished && set({ revision_counts })
                        }
                        error={errors.revision_counts}
                    />
                </FormSection>
                {syllabus === null && (
                    <FormSection
                        title={t('miqdar.startWith')}
                        hint={t('miqdar.startWithHint')}
                    >
                        <Field
                            label={t('miqdar.startWith')}
                            error={errors.start_with}
                        >
                            <select
                                className={inputClass}
                                value={form.start_with}
                                onChange={(event) =>
                                    set({ start_with: event.target.value })
                                }
                            >
                                <option value="empty">
                                    {t('miqdar.start.empty')}
                                </option>
                                {hasStarter && (
                                    <option value="starter">
                                        {t('miqdar.start.starter')}
                                    </option>
                                )}
                                {sources.length > 0 && (
                                    <option value="copy">
                                        {t('miqdar.start.copy')}
                                    </option>
                                )}
                            </select>
                        </Field>
                        {form.start_with === 'copy' && (
                            <Field
                                label={t('miqdar.copyFrom')}
                                error={errors.copy_from}
                            >
                                <select
                                    className={inputClass}
                                    required
                                    value={form.copy_from}
                                    onChange={(event) =>
                                        set({ copy_from: event.target.value })
                                    }
                                >
                                    <option value="">
                                        {t('miqdar.chooseSyllabus')}
                                    </option>
                                    {sources.map((item) => (
                                        <option key={item.id} value={item.id}>
                                            {item.name}
                                            {' — '}
                                            {item.is_template
                                                ? t('miqdar.template')
                                                : item.session}
                                        </option>
                                    ))}
                                </select>
                            </Field>
                        )}
                    </FormSection>
                )}
            </PageForm>
        </MiqdarPage>
    );
}

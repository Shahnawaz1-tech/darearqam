import { router } from '@inertiajs/react';
import { useState } from 'react';
import { Field, FormButtons, useSave } from '@/components/classwork/shared';
import { FormDialog, useErrors } from '@/components/finance/dialogs';
import InputError from '@/components/input-error';
import { useI18n } from '@/lib/i18n';
import {
    inputClass,
    typeKey,
    type ExamHeader,
    type SessionChoice,
} from './shared';

export type ClassChoice = {
    id: number;
    name: string;
    students: number;
    subjects: number;
    sections: { id: number; name: string }[];
};

/** Makes an exam for one class or for many at once, or changes one. */
export function ExamForm({
    base,
    exam,
    classes = [],
    types,
    sessions,
    sections,
    onClose,
}: {
    base: string;
    /** Left out for a new exam. */
    exam?: ExamHeader;
    classes?: ClassChoice[];
    types: string[];
    sessions: SessionChoice[];
    /** The sections of the class of an exam that is changed. */
    sections?: { id: number; name: string }[];
    onClose: () => void;
}) {
    const { t, n } = useI18n();
    const errors = useErrors();
    const { processing, options } = useSave();
    const suggest = (type: string, sessionId: string) =>
        `${t(typeKey(type))} ${sessions.find((item) => String(item.id) === sessionId)?.name ?? ''}`.trim();
    const now = String(
        (sessions.find((item) => item.current) ?? sessions[0])?.id ?? '',
    );
    const [form, setForm] = useState(() => ({
        type: exam?.type ?? 'midterm',
        title: exam?.title ?? suggest('midterm', now),
        exam_date: exam?.examDate ?? '',
        academic_session_id: exam ? String(exam.academicSessionId ?? '') : now,
        marks_due_on: exam?.marksDueOn ?? '',
        hall: exam?.hall ?? '',
    }));
    const [chosen, setChosen] = useState<number[]>(
        classes.length === 1 ? [classes[0].id] : [],
    );
    // The sections that write it. None named: the whole class.
    const [only, setOnly] = useState<number[]>(
        exam?.sections.map((section) => section.id) ?? [],
    );
    const locked = exam?.status === 'published';
    const set = (change: Partial<typeof form>) =>
        setForm((current) => {
            const next = { ...current, ...change };
            // The name follows the type and year until someone types their own.
            const own =
                current.title !==
                suggest(current.type, current.academic_session_id);

            return !exam && !own && change.title === undefined
                ? {
                      ...next,
                      title: suggest(next.type, next.academic_session_id),
                  }
                : next;
        });
    const classError = Object.entries(errors).find(([key]) =>
        key.startsWith('class_id'),
    )?.[1];

    function submit() {
        if (exam) {
            router.patch(
                `${base}/${exam.id}`,
                sections && !locked ? { ...form, section_ids: only } : form,
                options(onClose),
            );
        } else if (chosen.length > 0) {
            router.post(
                base,
                {
                    ...form,
                    class_ids: chosen,
                    section_ids: only.filter((id) =>
                        classes.some(
                            (item) =>
                                chosen.includes(item.id) &&
                                item.sections.some(
                                    (section) => section.id === id,
                                ),
                        ),
                    ),
                },
                {
                    ...options(onClose),
                    preserveScroll: false,
                    preserveState: 'errors',
                },
            );
        }
    }

    return (
        <FormDialog
            title={exam ? t('exams.edit') : t('exams.new')}
            text={exam ? (exam.className ?? '') : t('exams.formHint')}
            onClose={onClose}
            onSubmit={submit}
        >
            <fieldset>
                <legend className="mb-1 text-sm font-medium">
                    {t('exams.field.type')}
                </legend>
                <div className="flex flex-wrap gap-2">
                    {types.map((type) => (
                        <label
                            key={type}
                            className="cursor-pointer rounded-full border border-border bg-background px-3 py-1.5 text-sm font-medium transition-colors has-checked:border-brand has-checked:bg-brand has-checked:text-brand-foreground has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-ring"
                        >
                            <input
                                type="radio"
                                name="exam-type"
                                className="sr-only"
                                checked={form.type === type}
                                onChange={() => set({ type })}
                            />
                            {t(typeKey(type))}
                        </label>
                    ))}
                </div>
                <InputError message={errors.type} className="mt-1" />
            </fieldset>
            <Field label={t('exams.field.title')} error={errors.title} needed>
                <input
                    dir="auto"
                    className={inputClass}
                    required
                    maxLength={120}
                    value={form.title}
                    onChange={(event) => set({ title: event.target.value })}
                />
            </Field>
            <div className="grid gap-3 sm:grid-cols-2">
                <Field
                    label={t('exams.field.session')}
                    error={errors.academic_session_id}
                >
                    <select
                        className={inputClass}
                        value={form.academic_session_id}
                        onChange={(event) =>
                            set({ academic_session_id: event.target.value })
                        }
                    >
                        <option value="">{t('exams.noSession')}</option>
                        {sessions.map((item) => (
                            <option key={item.id} value={item.id}>
                                {item.name}
                            </option>
                        ))}
                    </select>
                </Field>
                <Field label={t('exams.startsOn')} error={errors.exam_date}>
                    <input
                        type="date"
                        className={inputClass}
                        value={form.exam_date}
                        onChange={(event) =>
                            set({ exam_date: event.target.value })
                        }
                    />
                </Field>
                <Field label={t('exams.field.hall')} error={errors.hall}>
                    <input
                        dir="auto"
                        className={inputClass}
                        maxLength={80}
                        value={form.hall}
                        onChange={(event) => set({ hall: event.target.value })}
                    />
                </Field>
                <Field
                    label={t('exams.dueOn')}
                    hint={t('exams.dueOnHint')}
                    error={errors.marks_due_on}
                >
                    <input
                        type="date"
                        className={inputClass}
                        value={form.marks_due_on}
                        onChange={(event) =>
                            set({ marks_due_on: event.target.value })
                        }
                    />
                </Field>
            </div>

            {exam && sections && sections.length > 1 && (
                <SectionPicks
                    sections={sections}
                    chosen={only}
                    disabled={locked}
                    onChange={setOnly}
                />
            )}

            {!exam && (
                <fieldset className="min-w-0">
                    <legend className="sr-only">{t('exams.forClasses')}</legend>
                    <div className="mb-1 flex flex-wrap items-center justify-between gap-2 text-sm">
                        <span aria-hidden="true" className="font-medium">
                            {t('exams.forClasses')}
                        </span>
                        {classes.length > 1 && (
                            <label className="flex cursor-pointer items-center gap-2">
                                <input
                                    type="checkbox"
                                    className="size-4 accent-brand"
                                    checked={chosen.length === classes.length}
                                    onChange={(event) =>
                                        setChosen(
                                            event.target.checked
                                                ? classes.map((item) => item.id)
                                                : [],
                                        )
                                    }
                                />
                                {t('exams.everyClass')}
                            </label>
                        )}
                    </div>
                    <ul className="max-h-56 divide-y divide-border overflow-y-auto rounded-xl border border-border">
                        {classes.map((item) => (
                            <li key={item.id}>
                                <label className="flex cursor-pointer items-center gap-3 px-3 py-2 text-sm hover:bg-muted has-checked:bg-brand/5">
                                    <input
                                        type="checkbox"
                                        className="size-4 shrink-0 accent-brand"
                                        checked={chosen.includes(item.id)}
                                        onChange={(event) =>
                                            setChosen((current) =>
                                                event.target.checked
                                                    ? [...current, item.id]
                                                    : current.filter(
                                                          (id) =>
                                                              id !== item.id,
                                                      ),
                                            )
                                        }
                                    />
                                    <span className="min-w-0 flex-1 font-medium">
                                        <bdi>{item.name}</bdi>
                                    </span>
                                    <span
                                        className={`text-xs ${item.subjects === 0 ? 'font-semibold text-warning-ink' : 'text-muted-foreground'}`}
                                    >
                                        {item.subjects === 0
                                            ? t('exams.classNoSubjects')
                                            : t('exams.classSize', {
                                                  students: n(item.students),
                                                  subjects: n(item.subjects),
                                              })}
                                    </span>
                                </label>
                                {chosen.includes(item.id) &&
                                    item.sections.length > 1 && (
                                        <div className="px-3 ps-10 pb-3">
                                            <SectionPicks
                                                sections={item.sections}
                                                chosen={only}
                                                onChange={setOnly}
                                            />
                                        </div>
                                    )}
                            </li>
                        ))}
                    </ul>
                    <InputError message={classError} className="mt-1" />
                </fieldset>
            )}
            <InputError
                message={
                    errors.section_ids ?? errors['section_ids.0'] ?? errors.exam
                }
            />
            <FormButtons
                label={
                    exam
                        ? t('exams.save')
                        : chosen.length > 1
                          ? t('exams.createMany', { count: n(chosen.length) })
                          : t('exams.create')
                }
                processing={processing}
                disabled={!exam && chosen.length === 0}
                onCancel={onClose}
            />
        </FormDialog>
    );
}

/** The whole class, or only the sections that are chosen here. */
function SectionPicks({
    sections,
    chosen,
    disabled = false,
    onChange,
}: {
    sections: { id: number; name: string }[];
    /** May name sections of other classes too; they are left as they are. */
    chosen: number[];
    disabled?: boolean;
    onChange: (ids: number[]) => void;
}) {
    const { t } = useI18n();
    const own = sections.filter((section) => chosen.includes(section.id));
    const others = chosen.filter(
        (id) => !sections.some((section) => section.id === id),
    );
    const look =
        'cursor-pointer rounded-full border border-border bg-background px-3 py-1 text-xs font-medium transition-colors has-checked:border-brand has-checked:bg-brand/10 has-checked:text-brand-ink has-disabled:cursor-not-allowed has-disabled:opacity-60 has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-ring';

    return (
        <fieldset disabled={disabled}>
            <legend className="mb-1 text-xs font-medium text-muted-foreground">
                {t('exams.forSections')}
            </legend>
            <div className="flex flex-wrap gap-2">
                <label className={look}>
                    <input
                        type="checkbox"
                        className="sr-only"
                        checked={own.length === 0}
                        onChange={() => onChange(others)}
                    />
                    {t('exams.wholeClass')}
                </label>
                {sections.map((section) => (
                    <label key={section.id} className={look}>
                        <input
                            type="checkbox"
                            className="sr-only"
                            checked={chosen.includes(section.id)}
                            onChange={(event) =>
                                onChange(
                                    event.target.checked
                                        ? [...chosen, section.id]
                                        : chosen.filter(
                                              (id) => id !== section.id,
                                          ),
                                )
                            }
                        />
                        <bdi>{section.name}</bdi>
                    </label>
                ))}
            </div>
        </fieldset>
    );
}

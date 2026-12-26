import { router } from '@inertiajs/react';
import { useState } from 'react';
import { Field, FormButtons, useSave } from '@/components/classwork/shared';
import { FormDialog, useErrors } from '@/components/finance/dialogs';
import InputError from '@/components/input-error';
import { useI18n } from '@/lib/i18n';
import { inputClass, typeKey, type ExamHeader } from './shared';

export type ClassChoice = {
    id: number;
    name: string;
    students: number;
    subjects: number;
};

/** Makes an exam for one class or for many at once, or changes one. */
export function ExamForm({
    base,
    exam,
    classes = [],
    types,
    years,
    onClose,
}: {
    base: string;
    /** Left out for a new exam. */
    exam?: ExamHeader;
    classes?: ClassChoice[];
    types: string[];
    years: string[];
    onClose: () => void;
}) {
    const { t, n } = useI18n();
    const errors = useErrors();
    const { processing, options } = useSave();
    const suggest = (type: string, year: string) =>
        `${t(typeKey(type))} ${year}`.trim();
    const [form, setForm] = useState(() => ({
        type: exam?.type ?? 'midterm',
        title: exam?.title ?? suggest('midterm', years[0] ?? ''),
        exam_date: exam?.examDate ?? '',
        academic_year: exam?.academicYear ?? years[0] ?? '',
        hall: exam?.hall ?? '',
    }));
    const [chosen, setChosen] = useState<number[]>(
        classes.length === 1 ? [classes[0].id] : [],
    );
    const set = (change: Partial<typeof form>) =>
        setForm((current) => {
            const next = { ...current, ...change };
            // The name follows the type and year until someone types their own.
            const own =
                current.title !== suggest(current.type, current.academic_year);

            return !exam && !own && change.title === undefined
                ? { ...next, title: suggest(next.type, next.academic_year) }
                : next;
        });
    const classError = Object.entries(errors).find(([key]) =>
        key.startsWith('class_id'),
    )?.[1];

    function submit() {
        if (exam) {
            router.patch(`${base}/${exam.id}`, form, options(onClose));
        } else if (chosen.length > 0) {
            router.post(
                base,
                { ...form, class_ids: chosen },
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
            <div className="grid gap-3 sm:grid-cols-3">
                <Field
                    label={t('exams.field.year')}
                    error={errors.academic_year}
                >
                    <input
                        className={inputClass}
                        maxLength={20}
                        list="exam-years"
                        value={form.academic_year}
                        onChange={(event) =>
                            set({ academic_year: event.target.value })
                        }
                    />
                    <datalist id="exam-years">
                        {years.map((year) => (
                            <option key={year} value={year} />
                        ))}
                    </datalist>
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
            </div>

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
                            </li>
                        ))}
                    </ul>
                    <InputError message={classError} className="mt-1" />
                </fieldset>
            )}
            <InputError message={errors.exam} />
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

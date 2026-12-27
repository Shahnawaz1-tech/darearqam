import { router } from '@inertiajs/react';
import { useState } from 'react';
import { Field, FormButtons, useSave } from '@/components/classwork/shared';
import { FormDialog, useErrors } from '@/components/finance/dialogs';
import InputError from '@/components/input-error';
import { useI18n } from '@/lib/i18n';
import { isolate } from '@/lib/utils';
import {
    inputClass,
    MarkValue,
    type ExamStudent,
    type Mark,
    type Paper,
} from './shared';

/** A teacher asks the office to open one locked mark. */
export function AskRecheck({
    url,
    student,
    paper,
    onClose,
}: {
    url: string;
    student: ExamStudent;
    paper: Paper;
    onClose: () => void;
}) {
    const { t } = useI18n();
    const errors = useErrors();
    const { processing, options } = useSave();
    const [reason, setReason] = useState('');

    return (
        <FormDialog
            title={t('exams.recheck.ask')}
            text={`${isolate(student.name)} · ${isolate(paper.name)}`}
            onClose={onClose}
            onSubmit={() =>
                !processing &&
                router.post(
                    url,
                    {
                        student_id: student.id,
                        subject_id: paper.subject_id,
                        reason,
                    },
                    options(onClose),
                )
            }
        >
            <p className="text-sm">
                {t('exams.recheck.now')}:{' '}
                <strong>
                    <MarkValue value={student.marks[paper.subject_id]} />
                </strong>
                . {t('exams.recheck.askText')}
            </p>
            <Field
                label={t('exams.recheck.reason')}
                error={errors.reason ?? errors.recheck}
                needed
            >
                <textarea
                    dir="auto"
                    rows={3}
                    required
                    minLength={5}
                    maxLength={1000}
                    className={`${inputClass} h-auto py-2`}
                    value={reason}
                    onChange={(event) => setReason(event.target.value)}
                />
            </Field>
            <FormButtons
                label={t('exams.recheck.send')}
                processing={processing}
                onCancel={onClose}
            />
        </FormDialog>
    );
}

/** The one correction an approval allows. The mark is locked again after it. */
export function CorrectMark({
    url,
    name,
    original,
    total,
    onClose,
}: {
    url: string;
    /** The student and the subject. */
    name: string;
    original: Mark;
    total: number | null;
    onClose: () => void;
}) {
    const { t, n } = useI18n();
    const errors = useErrors();
    const { processing, options } = useSave();
    const [form, setForm] = useState({
        marks: original.marks === null ? '' : String(original.marks),
        absent: original.absent,
    });

    return (
        <FormDialog
            title={t('exams.recheck.correct')}
            text={name}
            onClose={onClose}
            onSubmit={() =>
                !processing &&
                router.post(
                    url,
                    {
                        marks: form.absent ? null : Number(form.marks),
                        absent: form.absent,
                    },
                    options(onClose),
                )
            }
        >
            <p className="text-sm text-muted-foreground">
                {t('exams.recheck.correctText')}
            </p>
            <div className="grid items-end gap-3 sm:grid-cols-2">
                <Field
                    label={`${t('exams.recheck.newMark')}${total === null ? '' : ` (${t('exams.outOf', { total: n(total) })})`}`}
                >
                    <input
                        type="number"
                        inputMode="numeric"
                        min={0}
                        max={total ?? undefined}
                        step={1}
                        required={!form.absent}
                        disabled={form.absent}
                        className={inputClass}
                        value={form.absent ? '' : form.marks}
                        onChange={(event) =>
                            setForm({ ...form, marks: event.target.value })
                        }
                    />
                </Field>
                <label className="flex min-h-10 cursor-pointer items-center gap-2 text-sm font-medium">
                    <input
                        type="checkbox"
                        className="size-4 accent-brand"
                        checked={form.absent}
                        onChange={(event) =>
                            setForm({ ...form, absent: event.target.checked })
                        }
                    />
                    {t('exams.absent')}
                </label>
            </div>
            <InputError message={errors.marks ?? errors.exam} />
            <FormButtons
                label={t('exams.recheck.saveCorrection')}
                processing={processing}
                onCancel={onClose}
            />
        </FormDialog>
    );
}

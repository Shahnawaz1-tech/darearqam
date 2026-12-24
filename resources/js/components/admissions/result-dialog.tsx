import { router, usePage } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { Field, FormButtons, useSave } from '@/components/classwork/shared';
import { inputClass } from '@/components/exams/shared';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useI18n } from '@/lib/i18n';
import { record } from '@/routes/admission-meetings';
import type { Assessment, Interview, MeetingKind } from './types';

export const RECOMMENDATIONS = [
    'admit',
    'admit_with_condition',
    'do_not_admit',
] as const;

/** How a test or interview went. Used by the office and by the examiner. */
export function ResultDialog({
    kind,
    meeting,
    onClose,
}: {
    kind: MeetingKind;
    meeting: Assessment | Interview;
    onClose: () => void;
}) {
    const { t } = useI18n();
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const { processing, options } = useSave();
    const test = 'total' in meeting ? meeting : null;
    const interview = 'recommendation' in meeting ? meeting : null;
    const parts = test?.criteria ?? [];
    const [marks, setMarks] = useState(String(test?.marks ?? ''));
    const [scores, setScores] = useState(
        parts.map((_, index) => String(test?.scores?.[index] ?? '')),
    );
    const [remarks, setRemarks] = useState(meeting.remarks ?? '');
    const [recommendation, setRecommendation] = useState(
        interview?.recommendation ?? '',
    );
    const [came, setCame] = useState({
        student: interview?.student_attended ?? true,
        parent: interview?.parent_attended ?? true,
    });
    const sum = parts.length
        ? scores.reduce((total, score) => total + Number(score || 0), 0)
        : Number(marks || 0);
    const complete = parts.length ? scores.every(Boolean) : marks !== '';

    function submit(event: FormEvent) {
        event.preventDefault();
        router.patch(
            record.url({ type: kind, meeting: meeting.id }),
            test
                ? {
                      ...(parts.length ? { scores } : { marks }),
                      remarks: remarks || null,
                  }
                : {
                      student_attended: came.student ? 1 : 0,
                      parent_attended: came.parent ? 1 : 0,
                      recommendation,
                      remarks: remarks || null,
                  },
            options(onClose),
        );
    }

    return (
        <Dialog open onOpenChange={(next) => !next && onClose()}>
            <DialogContent className="max-h-[90svh] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>
                        {test ? test.name : t('applications.interview')}
                    </DialogTitle>
                    <DialogDescription>
                        {test
                            ? t('applications.passFrom', {
                                  passing: test.passing,
                                  total: test.total,
                              })
                            : t('applications.interviewText')}
                    </DialogDescription>
                </DialogHeader>
                {test?.instructions && (
                    <p
                        dir="auto"
                        className="rounded-lg bg-muted/50 p-3 text-sm whitespace-pre-line"
                    >
                        {test.instructions}
                    </p>
                )}
                <form onSubmit={submit} className="grid gap-3">
                    {test &&
                        (parts.length > 0 ? (
                            <>
                                {parts.map((part, index) => (
                                    <Field
                                        key={index}
                                        label={t('applications.partMarks', {
                                            name: part.name,
                                            marks: part.marks,
                                        })}
                                        error={errors[`scores.${index}`]}
                                    >
                                        <input
                                            type="number"
                                            required
                                            min={0}
                                            max={part.marks}
                                            step="0.01"
                                            className={inputClass}
                                            value={scores[index]}
                                            onChange={(event) =>
                                                setScores(
                                                    scores.map((score, at) =>
                                                        at === index
                                                            ? event.target.value
                                                            : score,
                                                    ),
                                                )
                                            }
                                        />
                                    </Field>
                                ))}
                                {errors.scores && (
                                    <p
                                        role="alert"
                                        className="text-sm text-destructive"
                                    >
                                        {errors.scores}
                                    </p>
                                )}
                            </>
                        ) : (
                            <Field
                                label={t('applications.marksLabel', {
                                    total: test.total,
                                })}
                                error={errors.marks}
                            >
                                <input
                                    type="number"
                                    required
                                    min={0}
                                    max={test.total}
                                    step="0.01"
                                    className={inputClass}
                                    value={marks}
                                    onChange={(event) =>
                                        setMarks(event.target.value)
                                    }
                                />
                            </Field>
                        ))}
                    {test && complete && (
                        <p role="status" className="text-sm">
                            {t('applications.marksOf', {
                                marks: Math.round(sum * 100) / 100,
                                total: test.total,
                            })}{' '}
                            ·{' '}
                            <strong
                                className={
                                    sum >= test.passing
                                        ? 'text-success-ink'
                                        : 'text-danger-ink'
                                }
                            >
                                {t(
                                    sum >= test.passing
                                        ? 'applications.passed'
                                        : 'applications.notPassed',
                                )}
                            </strong>
                        </p>
                    )}
                    {!test && (
                        <>
                            {(['student', 'parent'] as const).map((who) => (
                                <label
                                    key={who}
                                    className="flex min-h-11 cursor-pointer items-center gap-3 text-sm font-medium"
                                >
                                    <input
                                        type="checkbox"
                                        className="size-5"
                                        checked={came[who]}
                                        onChange={(event) =>
                                            setCame({
                                                ...came,
                                                [who]: event.target.checked,
                                            })
                                        }
                                    />
                                    {t(
                                        who === 'student'
                                            ? 'applications.childCame'
                                            : 'applications.parentCame',
                                    )}
                                </label>
                            ))}
                            <Field
                                label={t('applications.recommendation')}
                                error={errors.recommendation}
                            >
                                <select
                                    required
                                    className={inputClass}
                                    value={recommendation}
                                    onChange={(event) =>
                                        setRecommendation(event.target.value)
                                    }
                                >
                                    <option value="">
                                        {t('apply.choose')}
                                    </option>
                                    {RECOMMENDATIONS.map((value) => (
                                        <option key={value} value={value}>
                                            {t(
                                                `applications.recommend.${value}`,
                                            )}
                                        </option>
                                    ))}
                                </select>
                            </Field>
                        </>
                    )}
                    <Field
                        label={t('applications.remarks')}
                        error={errors.remarks}
                        hint={t('applications.officeOnly')}
                    >
                        <textarea
                            rows={3}
                            maxLength={2000}
                            dir="auto"
                            className={`${inputClass} h-auto py-2`}
                            value={remarks}
                            onChange={(event) => setRemarks(event.target.value)}
                        />
                    </Field>
                    {errors.status && (
                        <p role="alert" className="text-sm text-destructive">
                            {errors.status}
                        </p>
                    )}
                    <FormButtons
                        label={t('applications.saveResult')}
                        processing={processing}
                        onCancel={onClose}
                    />
                </form>
            </DialogContent>
        </Dialog>
    );
}

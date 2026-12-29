import { router } from '@inertiajs/react';
import { useState } from 'react';
import { Field, FormButtons, useSave } from '@/components/classwork/shared';
import { formatDate, inputClass } from '@/components/exams/shared';
import {
    FormDialog,
    useErrors,
    useForgetErrors,
} from '@/components/finance/dialogs';
import { Pill } from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import { submit } from '@/routes/student/homework';

export type StudentHomework = {
    canEdit?: boolean;
    id: number;
    title: string;
    description: string;
    course: string;
    dueAt: string | null;
    status: 'pending' | 'submitted' | 'late' | 'graded';
    attachment: string | null;
    submissionText: string | null;
    submissionFile: string | null;
    feedback: string | null;
    marks: number | null;
    totalMarks: number | null;
    overdue: boolean;
};

const TONES = {
    pending: 'wait',
    submitted: 'info',
    late: 'wait',
    graded: 'good',
} as const;

const linkClass =
    'font-medium text-brand-ink underline-offset-4 hover:underline';

/** The homework of a student, who hands it in right here. */
export function HomeworkList({
    items,
    empty,
}: {
    items: StudentHomework[];
    empty: string;
}) {
    const { t, n, locale } = useI18n();
    const [chosen, setChosen] = useState<StudentHomework | null>(null);

    return (
        <>
            {items.length === 0 ? (
                <p className="py-3 text-sm text-muted-foreground">{empty}</p>
            ) : (
                <ul className="divide-y divide-border">
                    {items.map((item) => (
                        <li key={item.id} className="py-3 text-sm first:pt-0">
                            <div className="flex items-start justify-between gap-3">
                                <p className="min-w-0 font-medium break-words">
                                    <bdi>{item.title}</bdi>
                                </p>
                                <Pill
                                    tone={
                                        item.overdue
                                            ? 'bad'
                                            : TONES[item.status]
                                    }
                                >
                                    {t(
                                        item.overdue
                                            ? 'studentProfile.missed'
                                            : item.status === 'pending'
                                              ? 'parent.toDo'
                                              : `homework.status.${item.status}`,
                                    )}
                                </Pill>
                            </div>
                            <p className="text-xs text-muted-foreground">
                                {item.course && (
                                    <>
                                        <bdi>{item.course}</bdi>
                                        {' · '}
                                    </>
                                )}
                                {item.dueAt
                                    ? t('homework.due', {
                                          date: formatDate(item.dueAt, locale),
                                      })
                                    : t('homework.noDue')}
                                {item.marks !== null && (
                                    <>
                                        {' · '}
                                        {t('studentProfile.marks')}{' '}
                                        <bdi dir="ltr">
                                            {n(item.marks)}
                                            {item.totalMarks !== null &&
                                                ` / ${n(item.totalMarks)}`}
                                        </bdi>
                                    </>
                                )}
                            </p>
                            {item.description && (
                                <p className="mt-1 break-words whitespace-pre-line">
                                    <bdi>{item.description}</bdi>
                                </p>
                            )}
                            {item.feedback && (
                                <p className="mt-1 break-words">
                                    <span className="text-muted-foreground">
                                        {t('parent.teacherNote')}:
                                    </span>{' '}
                                    <bdi>{item.feedback}</bdi>
                                </p>
                            )}
                            <div className="mt-2 flex flex-wrap items-center gap-x-4 gap-y-2 empty:hidden">
                                {item.canEdit !== false && item.status !== 'graded' && (
                                    <Button
                                        size="sm"
                                        variant={
                                            item.status === 'pending'
                                                ? 'default'
                                                : 'outline'
                                        }
                                        onClick={() => setChosen(item)}
                                    >
                                        {t(
                                            item.status === 'pending'
                                                ? 'studentHome.handIn'
                                                : 'studentHome.changeWork',
                                        )}
                                    </Button>
                                )}
                                {item.attachment && (
                                    <a
                                        href={item.attachment}
                                        target="_blank"
                                        rel="noreferrer"
                                        className={linkClass}
                                    >
                                        {t('homework.openFile')}
                                    </a>
                                )}
                                {item.submissionFile && (
                                    <a
                                        href={item.submissionFile}
                                        className={linkClass}
                                    >
                                        {t('studentHome.myFile')}
                                    </a>
                                )}
                            </div>
                        </li>
                    ))}
                </ul>
            )}
            {chosen && (
                <HandIn
                    key={chosen.id}
                    work={chosen}
                    onClose={() => setChosen(null)}
                />
            )}
        </>
    );
}

function HandIn({
    work,
    onClose,
}: {
    work: StudentHomework;
    onClose: () => void;
}) {
    const { t } = useI18n();
    const errors = useErrors();
    const forgetErrors = useForgetErrors();
    const { processing, options } = useSave();
    const [text, setText] = useState(work.submissionText ?? '');
    const [file, setFile] = useState<File | null>(null);
    const close = () => {
        forgetErrors();
        onClose();
    };

    return (
        <FormDialog
            title={work.title}
            text={t('studentHome.handInHint')}
            onClose={close}
            // Refused: the window stays open, so that nothing written is lost.
            onSubmit={() =>
                router.post(
                    submit.url(work.id),
                    { text, file },
                    { ...options(close), forceFormData: true },
                )
            }
        >
            <Field label={t('studentHome.answer')} error={errors.text}>
                <textarea
                    rows={5}
                    maxLength={5000}
                    className={`${inputClass} h-auto py-2`}
                    value={text}
                    onChange={(event) => setText(event.target.value)}
                />
            </Field>
            <Field
                label={t('studentHome.file')}
                hint={t('homework.fileHint')}
                error={errors.file}
            >
                <input
                    type="file"
                    accept=".pdf,.jpg,.jpeg,.png,.docx"
                    className={`${inputClass} py-1.5`}
                    onChange={(event) =>
                        setFile(event.target.files?.[0] ?? null)
                    }
                />
            </Field>
            <FormButtons
                label={t('studentHome.send')}
                processing={processing}
                disabled={text.trim() === '' && file === null}
                onCancel={close}
            />
        </FormDialog>
    );
}

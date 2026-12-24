import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { FormButtons, useSave } from '@/components/classwork/shared';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import { accept } from '@/routes/admin/admission-applications';
import type { Application, Lookalike } from './types';
import { isolate } from '@/components/admissions/isolate';

/**
 * Accepting makes the student. When a child like this is already on the books,
 * the office says whether it is the same one, so that nobody is entered twice.
 */
export function AcceptDialog({
    application,
    lookalikes,
    onClose,
}: {
    application: Application;
    lookalikes: Lookalike[];
    onClose: () => void;
}) {
    const { t } = useI18n();
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const { processing, options } = useSave();
    const returning = lookalikes.filter((student) => student.can_return);
    // The same B-form number is the same child: no new student beside it.
    const sameChild = lookalikes.some((student) => student.same_b_form);
    const canBeNew = !sameChild;
    const [choice, setChoice] = useState(lookalikes.length === 0 ? 'new' : '');
    const blocked = lookalikes.length > 0 && !canBeNew && !returning.length;

    return (
        <Dialog open onOpenChange={(next) => !next && onClose()}>
            <DialogContent className="max-h-[90svh] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>{t('applications.accept')}</DialogTitle>
                    <DialogDescription>
                        {t('applications.acceptText', {
                            name: application.student ?? '',
                        })}
                    </DialogDescription>
                </DialogHeader>
                {lookalikes.length > 0 && (
                    <div className="grid gap-3 text-sm">
                        <p className="rounded-lg bg-warning-soft p-3 text-warning-ink">
                            {t(
                                blocked
                                    ? 'applications.alreadyHere'
                                    : 'applications.looksAlike',
                            )}
                        </p>
                        <ul className="grid gap-2">
                            {lookalikes.map((student, index) => (
                                <li
                                    key={index}
                                    className="rounded-lg border border-border p-3"
                                >
                                    <label className="flex items-start gap-3">
                                        {student.can_return && (
                                            <input
                                                type="radio"
                                                name="student"
                                                className="mt-0.5 size-5 shrink-0"
                                                checked={
                                                    choice ===
                                                    String(student.id)
                                                }
                                                onChange={() =>
                                                    setChoice(
                                                        String(student.id),
                                                    )
                                                }
                                            />
                                        )}
                                        <span className="min-w-0">
                                            <span className="block font-medium">
                                                {student.can_return
                                                    ? t(
                                                          'applications.returning',
                                                          {
                                                              name: student.name,
                                                          },
                                                      )
                                                    : student.name}
                                            </span>
                                            <span className="block text-muted-foreground">
                                                {[
                                                    student.father &&
                                                        `${t('applications.father')}: ${student.father}`,
                                                    student.number,
                                                    student.class,
                                                    t(
                                                        `applications.studentStatus.${student.status}` as TranslationKey,
                                                    ),
                                                    student.id === 0 &&
                                                        t(
                                                            'applications.otherBranch',
                                                        ),
                                                    student.same_b_form &&
                                                        t(
                                                            'applications.sameBForm',
                                                        ),
                                                ]
                                                    .filter(Boolean)
                                                    .map(isolate)
                                                    .join(' · ')}
                                            </span>
                                        </span>
                                    </label>
                                </li>
                            ))}
                            {canBeNew && (
                                <li className="rounded-lg border border-border p-3">
                                    <label className="flex items-center gap-3 font-medium">
                                        <input
                                            type="radio"
                                            name="student"
                                            className="size-5 shrink-0"
                                            checked={choice === 'new'}
                                            onChange={() => setChoice('new')}
                                        />
                                        {t('applications.differentChild')}
                                    </label>
                                </li>
                            )}
                        </ul>
                    </div>
                )}
                {(errors.student_id || errors.status) && (
                    <p role="alert" className="text-sm text-destructive">
                        {errors.student_id ?? errors.status}
                    </p>
                )}
                <FormButtons
                    label={t('applications.accept')}
                    cancel={t('classwork.back')}
                    processing={processing}
                    disabled={blocked || choice === ''}
                    onCancel={onClose}
                    onSubmit={() =>
                        router.post(
                            accept.url(application.id),
                            choice === 'new'
                                ? lookalikes.length > 0
                                    ? { different: 1 }
                                    : {}
                                : { student_id: Number(choice) },
                            options(onClose),
                        )
                    }
                />
            </DialogContent>
        </Dialog>
    );
}

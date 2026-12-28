import { router } from '@inertiajs/react';
import { LockOpen, Send } from 'lucide-react';
import { useState } from 'react';
import { ConfirmDialog, useSave } from '@/components/classwork/shared';
import { useErrors } from '@/components/finance/dialogs';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import type { Entry } from './marks-tab';
import { ReasonDialog } from './reason-dialog';
import { Bar, formatDate, PaperPill, percent, type Paper } from './shared';

/**
 * Where one paper stands, in words, with the one step that is next: the teacher
 * submits it, the office opens a locked one again.
 */
export function PaperStatus({
    url,
    paper,
    entry,
    dueOn,
    unsaved,
}: {
    /** The address of this paper of the exam. */
    url: string;
    paper: Paper;
    entry: Entry;
    dueOn: string | null;
    unsaved: boolean;
}) {
    const { t, n, locale } = useI18n();
    const errors = useErrors();
    const { processing, options } = useSave();
    const [asking, setAsking] = useState<'submit' | 'reopen' | null>(null);
    const { state } = paper;
    const mayRead = entry.office || state.mine;
    const canSubmit = !entry.office && state.mine && state.open > 0;
    const second = state.sent > 0;
    const next = !entry.office
        ? !state.mine
            ? t('exams.paper.colleague')
            : entry.closed
              ? t(`exams.closed.${entry.closed}`)
              : state.status === 'locked'
                ? t('exams.paper.lockedHint')
                : state.entered < state.students
                  ? t('exams.paper.enterAll')
                  : second
                    ? t('exams.paper.secondHint')
                    : t('exams.paper.firstHint')
        : entry.closed === 'late'
          ? t('exams.closed.lateOffice')
          : null;

    return (
        <div className="mx-3 mt-3 grid gap-3 rounded-xl bg-subtle p-3 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-center">
            <div className="min-w-0">
                <div className="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm">
                    {mayRead && <PaperPill status={state.status} />}
                    {mayRead && state.students > 0 && (
                        <span className="text-muted-foreground">
                            {t('exams.paper.sent', {
                                done: n(state.sent),
                                total: n(state.students),
                            })}
                        </span>
                    )}
                    {entry.office && (
                        <span className="text-muted-foreground">
                            {t('exams.paper.teacher')}:{' '}
                            <bdi className="font-medium text-foreground">
                                {paper.teachers.join(
                                    locale === 'en' ? ', ' : '، ',
                                ) || t('exams.paper.noTeacher')}
                            </bdi>
                        </span>
                    )}
                    {dueOn && !entry.closed && (
                        <span className="text-muted-foreground">
                            {t('exams.dueOn')}:{' '}
                            <bdi className="font-medium text-foreground">
                                {formatDate(dueOn, locale)}
                            </bdi>
                        </span>
                    )}
                </div>
                {next && <p className="mt-1.5 text-sm">{next}</p>}
                {mayRead && state.students > 0 && (
                    <span className="mt-2 block max-w-sm">
                        <Bar
                            value={percent(state.entered, state.students)}
                            tone={
                                state.entered === state.students
                                    ? 'good'
                                    : 'brand'
                            }
                        />
                    </span>
                )}
                <InputError message={errors.submit} className="mt-1" />
            </div>
            {canSubmit && (
                <div className="grid gap-1 sm:justify-items-end">
                    <Button
                        disabled={
                            processing ||
                            unsaved ||
                            state.entered < state.students
                        }
                        onClick={() => setAsking('submit')}
                    >
                        <Send aria-hidden="true" className="rtl:-scale-x-100" />
                        {t(second ? 'exams.submitAgain' : 'exams.submitMarks')}
                    </Button>
                    {unsaved && (
                        <span className="text-xs text-muted-foreground">
                            {t('exams.saveFirst')}
                        </span>
                    )}
                </div>
            )}
            {entry.office && state.locked > 0 && !entry.closed && (
                <Button
                    variant="outline"
                    className="text-foreground"
                    onClick={() => setAsking('reopen')}
                >
                    <LockOpen aria-hidden="true" />
                    {t('exams.reopenPaper')}
                </Button>
            )}

            {asking === 'submit' && (
                <ConfirmDialog
                    title={t(
                        second ? 'exams.submitAgain' : 'exams.submitMarks',
                    )}
                    text={t(
                        second ? 'exams.submitAgainText' : 'exams.submitText',
                        { subject: paper.name },
                    )}
                    action={t(
                        second ? 'exams.submitAgain' : 'exams.submitMarks',
                    )}
                    destructive={false}
                    processing={processing}
                    onClose={() => setAsking(null)}
                    onConfirm={() =>
                        router.post(
                            `${url}/submit`,
                            {},
                            options(undefined, () => setAsking(null)),
                        )
                    }
                />
            )}
            <ReasonDialog
                key={asking}
                open={asking === 'reopen'}
                title={t('exams.reopenPaper')}
                description={t('exams.reopenPaperText', {
                    subject: paper.name,
                })}
                confirmLabel={t('exams.reopenPaper')}
                error={errors.reason}
                processing={processing}
                onClose={() => setAsking(null)}
                onConfirm={(reason) =>
                    router.post(
                        `${url}/reopen`,
                        { reason },
                        options(() => setAsking(null)),
                    )
                }
            />
        </div>
    );
}

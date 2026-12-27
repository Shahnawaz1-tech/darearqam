import { Loader2 } from 'lucide-react';
import type { ReactNode } from 'react';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useI18n } from '@/lib/i18n';
import { AuditList, type HistoryEntry } from './history-tab';
import {
    formatDateTime,
    MarkValue,
    RecheckPill,
    type Mark,
    type RecheckRow,
} from './shared';

export type OneMark = {
    key: string;
    student: string | null;
    subject: string | null;
    attempts: (Mark & {
        number: number;
        by: string | null;
        at: string | null;
        reopenedBy: string | null;
    })[];
    changes: HistoryEntry[];
    rechecks: RecheckRow[];
};

/** Everything that ever happened to one mark. */
export function MarkHistory({
    mark,
    total,
    onClose,
}: {
    /** Null while it loads. */
    mark: OneMark | null;
    total: number;
    onClose: () => void;
}) {
    const { t, n, locale } = useI18n();
    const when = (by: string | null, at: string | null) => (
        <span className="text-xs text-muted-foreground">
            <bdi>{by ?? '—'}</bdi>
            {at && (
                <>
                    {' · '}
                    <bdi>{formatDateTime(at, locale)}</bdi>
                </>
            )}
        </span>
    );

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-h-[90svh] overflow-y-auto sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>{t('exams.markHistory')}</DialogTitle>
                    <DialogDescription>
                        {mark ? (
                            <>
                                <bdi>{mark.student}</bdi> ·{' '}
                                <bdi>{mark.subject}</bdi> ·{' '}
                                {t('exams.outOf', { total: n(total) })}
                            </>
                        ) : (
                            t('common.loading')
                        )}
                    </DialogDescription>
                </DialogHeader>
                {mark === null ? (
                    <Loader2
                        aria-hidden="true"
                        className="mx-auto my-8 size-6 animate-spin text-muted-foreground"
                    />
                ) : (
                    <div className="grid gap-5 text-sm">
                        <Part title={t('exams.attempts')}>
                            {mark.attempts.length === 0 ? (
                                <p className="text-muted-foreground">
                                    {t('exams.noAttempts')}
                                </p>
                            ) : (
                                <ol className="grid gap-2">
                                    {mark.attempts.map((attempt) => (
                                        <li
                                            key={attempt.number}
                                            className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-border px-3 py-2"
                                        >
                                            <span>
                                                <span className="block font-medium">
                                                    {t('exams.attemptNo', {
                                                        number: n(
                                                            attempt.number,
                                                        ),
                                                    })}
                                                </span>
                                                {when(attempt.by, attempt.at)}
                                                {attempt.reopenedBy && (
                                                    <span className="block text-xs text-muted-foreground">
                                                        {t('exams.reopenedBy')}:{' '}
                                                        <bdi>
                                                            {attempt.reopenedBy}
                                                        </bdi>
                                                    </span>
                                                )}
                                            </span>
                                            <strong className="text-lg">
                                                <MarkValue value={attempt} />
                                            </strong>
                                        </li>
                                    ))}
                                </ol>
                            )}
                        </Part>
                        {mark.rechecks.length > 0 && (
                            <Part title={t('exams.rechecks')}>
                                <ul className="grid gap-2">
                                    {mark.rechecks.map((row) => (
                                        <li
                                            key={row.id}
                                            className="grid gap-1 rounded-xl border border-border px-3 py-2"
                                        >
                                            <span className="flex flex-wrap items-center justify-between gap-2">
                                                <RecheckPill
                                                    status={row.status}
                                                />
                                                <RecheckChange row={row} />
                                            </span>
                                            <bdi className="break-words">
                                                {row.reason}
                                            </bdi>
                                            {when(
                                                row.requestedBy,
                                                row.requestedAt,
                                            )}
                                            {row.decidedBy && (
                                                <span className="text-xs text-muted-foreground">
                                                    {t('leave.answeredBy')}:{' '}
                                                    <bdi>{row.decidedBy}</bdi>
                                                    {row.note && (
                                                        <>
                                                            {' · '}
                                                            <bdi>
                                                                {row.note}
                                                            </bdi>
                                                        </>
                                                    )}
                                                </span>
                                            )}
                                        </li>
                                    ))}
                                </ul>
                            </Part>
                        )}
                        <Part title={t('exams.changes')}>
                            {mark.changes.length === 0 ? (
                                <p className="text-muted-foreground">
                                    {t('exams.noChanges')}
                                </p>
                            ) : (
                                <AuditList entries={mark.changes} plain />
                            )}
                        </Part>
                    </div>
                )}
            </DialogContent>
        </Dialog>
    );
}

/** 50 → 65 once it is corrected, else the mark the request is about. */
export function RecheckChange({
    row,
}: {
    row: Pick<RecheckRow, 'original' | 'corrected'>;
}) {
    return (
        <span className="inline-flex items-center gap-2 font-semibold">
            <MarkValue value={row.original} />
            {row.corrected && (
                <>
                    <span aria-hidden="true" className="rtl:-scale-x-100">
                        →
                    </span>
                    <span className="text-success-ink">
                        <MarkValue value={row.corrected} />
                    </span>
                </>
            )}
        </span>
    );
}

function Part({ title, children }: { title: string; children: ReactNode }) {
    return (
        <section>
            <h3 className="mb-2 font-semibold">{title}</h3>
            {children}
        </section>
    );
}

import { EmptyCard } from '@/components/classwork/shared';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import { cardClass, formatDateTime } from './shared';

export type HistoryEntry = {
    id: number;
    action: string;
    by: string | null;
    at: string | null;
    reason: string | null;
    student: string | null;
    subject: string | null;
    old: number | null;
    new: number | null;
};

const TONES: Record<string, string> = {
    publish: 'bg-success-ink',
    reopen: 'bg-info-ink',
    post_publish_edit: 'bg-warning-ink',
    unpublish: 'bg-danger-ink',
    cancel: 'bg-danger-ink',
};

/** Who published, changed or cancelled, when and why. Nobody can edit it. */
export function HistoryTab({ entries }: { entries: HistoryEntry[] }) {
    const { t, n, locale } = useI18n();
    if (entries.length === 0) {
        return <EmptyCard>{t('exams.historyEmpty')}</EmptyCard>;
    }
    const mark = (value: number | null) => (value === null ? '—' : n(value));

    return (
        <ol className={`${cardClass} grid`}>
            {entries.map((entry) => (
                <li
                    key={entry.id}
                    className="relative border-s border-border ps-5 pb-5 text-sm last:border-transparent last:pb-0"
                >
                    <span
                        aria-hidden="true"
                        className={`absolute -start-[5px] top-1.5 size-2.5 rounded-full ring-4 ring-card ${TONES[entry.action] ?? 'bg-brand'}`}
                    />
                    <p className="font-semibold">
                        {t(`exams.history.${entry.action}` as TranslationKey)}
                        {entry.student && (
                            <>
                                {': '}
                                <bdi>{entry.student}</bdi> ·{' '}
                                <bdi>{entry.subject}</bdi>{' '}
                                <bdi dir="ltr" className="tabular-nums">
                                    ({mark(entry.old)} → {mark(entry.new)})
                                </bdi>
                            </>
                        )}
                    </p>
                    <p className="text-muted-foreground">
                        <bdi>{entry.by ?? '—'}</bdi>
                        {entry.at && (
                            <>
                                {' · '}
                                <bdi>{formatDateTime(entry.at, locale)}</bdi>
                            </>
                        )}
                    </p>
                    {entry.reason && (
                        <p className="mt-1 break-words">
                            <bdi>{entry.reason}</bdi>
                        </p>
                    )}
                </li>
            ))}
        </ol>
    );
}

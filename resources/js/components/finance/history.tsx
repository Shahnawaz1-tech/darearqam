import { formatDateTime } from '@/components/classwork/shared';
import { Money, Panel } from '@/components/finance/shared';
import { useI18n, type TranslationKey } from '@/lib/i18n';

export type HistoryRow = {
    id: number;
    action: string;
    by: string | null;
    amount: number | null;
    reason: string | null;
    at: string;
};

/** Who changed this money record, when and why. */
export function History({ rows }: { rows: HistoryRow[] }) {
    const { t, locale } = useI18n();
    if (rows.length === 0) return null;

    return (
        <Panel title={t('finance.history')}>
            <ol className="divide-y divide-border text-sm">
                {rows.map((row) => (
                    <li key={row.id} className="py-2 first:pt-0">
                        <p className="font-medium">
                            {t(
                                `finance.history.${row.action}` as TranslationKey,
                            )}
                            {row.amount !== null && (
                                <>
                                    {' · '}
                                    <Money value={row.amount} />
                                </>
                            )}
                        </p>
                        <p className="text-xs text-muted-foreground">
                            <bdi>{row.by}</bdi> ·{' '}
                            {formatDateTime(row.at, locale)}
                        </p>
                        {row.reason && (
                            <p className="mt-0.5 break-words">
                                <bdi>{row.reason}</bdi>
                            </p>
                        )}
                    </li>
                ))}
            </ol>
        </Panel>
    );
}

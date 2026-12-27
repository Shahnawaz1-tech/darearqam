import { router } from '@inertiajs/react';
import { RotateCcw } from 'lucide-react';
import { useSave } from '@/components/classwork/shared';
import { formatDate } from '@/components/exams/shared';
import { Panel } from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import { database } from '@/routes/platform/madrasas';

export type Records = {
    state: 'shared' | 'preparing' | 'failed' | 'own';
    since: string | null;
    /** How far it came. */
    step: 'tables' | 'people' | 'records' | 'compare' | null;
    can_retry: boolean;
};

/** Which database the records of a madrasa are in, and what to do when that is not ready. */
export function RecordsPanel({
    madrasaId,
    records,
    isOwner,
}: {
    madrasaId: number;
    records: Records;
    isOwner: boolean;
}) {
    const { t, locale } = useI18n();
    const { processing, options } = useSave();
    const waiting =
        records.state === 'preparing' && records.can_retry
            ? 'slow'
            : records.state;

    return (
        <Panel
            title={t('platform.records.title')}
            actions={
                isOwner &&
                records.can_retry && (
                    <Button
                        disabled={processing}
                        onClick={() =>
                            router.post(database.url(madrasaId), {}, options())
                        }
                    >
                        <RotateCcw aria-hidden="true" />
                        {t('platform.records.retry')}
                    </Button>
                )
            }
        >
            <p className="text-sm">
                {t(`platform.records.${waiting}`, {
                    date: records.since
                        ? formatDate(records.since, locale)
                        : '',
                })}
            </p>
            {records.step && (
                <p className="mt-1 text-sm text-muted-foreground">
                    {t('platform.records.step', {
                        step: t(`platform.records.step.${records.step}`),
                    })}
                </p>
            )}
        </Panel>
    );
}

import { StatusPill } from '@/components/attendance/shared';
import { useI18n } from '@/lib/i18n';

/** What a record was and what it became. */
export function Change({ from, to }: { from: string | null; to: string }) {
    const { t } = useI18n();

    return (
        <span className="flex flex-wrap items-center gap-1.5">
            {from !== null && from !== to && (
                <>
                    <StatusPill status={from} />
                    <span
                        aria-hidden="true"
                        className="inline-block rtl:rotate-180"
                    >
                        →
                    </span>
                    <span className="sr-only">{t('attendance.became')}</span>
                </>
            )}
            <StatusPill status={to} />
        </span>
    );
}

import { CircleAlert, CircleCheck, Clock3, RefreshCw } from 'lucide-react';
import { COLORS } from '@/components/attendance/types';
import type { Status } from '@/components/attendance/types';
import { Pill } from '@/components/finance/shared';
import { useOfflineWords } from '@/components/offline/words';
import type { SyncState } from '@/lib/offline-attendance';

const STATES = {
    pending: { tone: 'wait', icon: Clock3 },
    syncing: { tone: 'info', icon: RefreshCw },
    synced: { tone: 'good', icon: CircleCheck },
    failed: { tone: 'bad', icon: CircleAlert },
    conflict: { tone: 'bad', icon: CircleAlert },
} as const;

/** What became of one record, in a word, a colour and a sign. */
export function StateBadge({ state }: { state: SyncState }) {
    const { t } = useOfflineWords();
    const { tone, icon: Icon } = STATES[state];

    return (
        <Pill tone={tone}>
            <span className="inline-flex items-center gap-1">
                <Icon
                    aria-hidden="true"
                    className={`size-3.5 ${state === 'syncing' ? 'motion-safe:animate-spin' : ''}`}
                />
                {t(`offline.state.${state}`)}
            </span>
        </Pill>
    );
}

export function StatusBadge({ status }: { status: string | null }) {
    const { t, word } = useOfflineWords();

    return (
        <span
            className={`inline-block rounded-md px-2 py-0.5 text-xs font-semibold whitespace-nowrap ${COLORS[status as Status] ?? 'border border-dashed border-border-strong text-muted-foreground'}`}
        >
            {status === null ? t('attendance.notMarked') : word(status)}
        </span>
    );
}

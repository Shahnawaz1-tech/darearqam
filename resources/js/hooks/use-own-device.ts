import { useCallback, useEffect, useEffectEvent, useState } from 'react';
import {
    isPageStored,
    offlineSupport,
    ownProfiles,
} from '@/lib/offline-device';
import type { OfflineProfile } from '@/lib/offline-device';
import {
    countQueue,
    onOfflineChange,
    syncOfflineAttendance,
} from '@/lib/offline-store';
import type { OfflineProfileRow } from '@/lib/offline-store';

type Found = {
    row: OfflineProfileRow | null;
    waiting: number;
    refused: number;
    isPageStored: boolean;
};

const NOTHING: Found = {
    row: null,
    waiting: 0,
    refused: 0,
    isPageStored: false,
};

/** What this browser itself has saved for a person. It follows every change, also those of other tabs. */
export function useOwnDevice({
    tenantId,
    userId,
}: Pick<OfflineProfile, 'tenantId' | 'userId'>) {
    const [support] = useState(offlineSupport);
    const [found, setFound] = useState<Found | null>(null);
    const [sending, setSending] = useState(false);
    const [online, setOnline] = useState(navigator.onLine);
    const [error, setError] = useState('');

    const read = useCallback(async () => {
        if (support !== 'ok') return setFound(NOTHING);
        try {
            const row = (await ownProfiles({ tenantId, userId }))[0] ?? null;
            setFound({
                row,
                ...(row
                    ? await countQueue(row.deviceId)
                    : { waiting: 0, refused: 0 }),
                isPageStored: await isPageStored(),
            });
        } catch {
            setFound(NOTHING);
        }
    }, [support, tenantId, userId]);

    async function send() {
        if (!found?.row || sending) return;
        setSending(true);
        setError('');
        try {
            await syncOfflineAttendance(found.row.deviceId);
        } catch (caught) {
            setError(caught instanceof Error ? caught.message : String(caught));
        } finally {
            setSending(false);
        }
    }

    const sendWaiting = useEffectEvent(() => {
        if (navigator.onLine) void send();
    });
    const waits = (found?.waiting ?? 0) > 0;
    useEffect(() => {
        if (waits && online) sendWaiting();
    }, [waits, online]);

    useEffect(() => {
        const refresh = () => void read();
        const connection = () => setOnline(navigator.onLine);
        refresh();
        const stop = onOfflineChange(refresh);
        window.addEventListener('online', connection);
        window.addEventListener('offline', connection);
        // The offline page is stored in the background, a moment after the first visit.
        void navigator.serviceWorker?.ready.then(refresh);

        return () => {
            stop();
            window.removeEventListener('online', connection);
            window.removeEventListener('offline', connection);
        };
    }, [read]);

    return { support, found, online, sending, error, send, refresh: read };
}

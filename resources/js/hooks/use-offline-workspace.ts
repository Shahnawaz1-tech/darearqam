import { useEffect, useEffectEvent, useRef, useState } from 'react';
import { toast } from 'sonner';
import i18n from '@/i18n';
import type { TranslationKey } from '@/lib/i18n';
import { finished } from '@/lib/offline-attendance';
import { fetchCopy, offlineSupport } from '@/lib/offline-device';
import {
    clearFinishedOfflineAttendance,
    enqueueOfflineAttendance,
    listOfflineProfiles,
    onOfflineChange,
    pendingOfflineAttendance,
    removeQueued,
    renewOfflineProfile,
    sendLater,
    SyncError,
    syncOfflineAttendance,
    unlockOfflineProfile,
} from '@/lib/offline-store';
import type {
    OfflineProfileRow,
    OfflineSnapshot,
    PendingAttendance,
    QueuedAttendance,
} from '@/lib/offline-store';

const RECORDERS = ['owner', 'admin', 'branch_admin', 'staff', 'member'];

/** Time to correct a wrong tap before a mark is sent, and to wait after a failure. */
const SEND_AFTER = 8_000;
const RETRY_AFTER = 30_000;
const COPY_AGE = 5 * 60_000;

/** How the last try to bring the copy up to date ended. */
export type CopyState = 'fresh' | 'updating' | 'signIn' | 'gone' | 'failed';

export type Mark = Omit<
    PendingAttendance,
    'operation_id' | 'client_recorded_at'
>;

type Opened = {
    profile: OfflineProfileRow;
    key: CryptoKey;
    snapshot: OfflineSnapshot;
};

/**
 * The offline register behind its screens: the opened copy, the marks that
 * wait, and the traffic with the madrasa while there is a connection.
 */
export function useOfflineWorkspace() {
    const [support] = useState(offlineSupport);
    const [profiles, setProfiles] = useState<OfflineProfileRow[] | null>(null);
    const [opened, setOpened] = useState<Opened | null>(null);
    const [queue, setQueue] = useState<QueuedAttendance[]>([]);
    const [online, setOnline] = useState(navigator.onLine);
    const [working, setWorking] = useState(false);
    const [sending, setSending] = useState(false);
    const [error, setError] = useState('');
    /** Sending failed: null, "passing" or a reason that needs a person. */
    const [failure, setFailure] = useState<'passing' | 'lasting' | null>(null);
    const [copy, setCopy] = useState<CopyState>('fresh');
    const busy = useRef(false);
    const triedAt = useRef(0);

    const t = (key: TranslationKey, params?: Record<string, string | number>) =>
        String(i18n.t(key, params ?? {}));
    const deviceId = opened?.profile.deviceId;
    const waiting = queue.filter((item) => !item.result).length;

    async function send(isAsked = true) {
        if (!deviceId || busy.current) return;
        busy.current = true;
        setSending(true);
        if (isAsked) setError('');
        try {
            const { results } = await syncOfflineAttendance(deviceId);
            const refused = results.filter(
                (item) => item.status !== 'accepted',
            ).length;
            setError('');
            setFailure(null);
            if (refused > 0)
                toast.warning(
                    t('offline.syncedSome', {
                        saved: results.length - refused,
                        kept: refused,
                    }),
                );
            else if (results.length > 0) toast.success(t('offline.synced'));
            // The copy learns at once what the madrasa has now.
            if (results.length > 0 && copy !== 'signIn' && copy !== 'gone')
                void renew(false);
        } catch (caught) {
            setFailure(
                caught instanceof SyncError && caught.isLasting
                    ? 'lasting'
                    : 'passing',
            );
            setError(
                caught instanceof Error
                    ? caught.message
                    : t('offline.error.sync'),
            );
        } finally {
            busy.current = false;
            setSending(false);
        }
    }

    async function renew(isAsked = true, current = opened) {
        if (!current || copy === 'updating') return undefined;
        triedAt.current = Date.now();
        setCopy('updating');
        const answer = await fetchCopy(current.profile.deviceId);
        if (answer.state !== 'fresh') {
            setCopy(answer.state);

            return undefined;
        }
        try {
            const profile = await renewOfflineProfile(
                current.profile,
                current.key,
                answer.snapshot,
                answer.expiresAt,
            );
            // Locked or opened by somebody else in the meantime.
            setOpened((now) =>
                now?.key === current.key
                    ? { ...now, profile, snapshot: answer.snapshot }
                    : now,
            );
            setCopy('fresh');
            if (isAsked) toast.success(t('offline.copyFresh'));

            return answer.snapshot;
        } catch {
            setCopy('failed');

            return undefined;
        }
    }

    const connection = useEffectEvent(() => {
        setOnline(navigator.onLine);
        if (!navigator.onLine) return;
        setFailure(null);
        void renew(false);
    });
    const look = useEffectEvent(() => {
        if (document.visibilityState === 'hidden') {
            if (waiting > 0) void sendLater();

            return;
        }
        if (navigator.onLine && Date.now() - triedAt.current > COPY_AGE)
            void renew(false);
    });
    const sendSoon = useEffectEvent(() => void send(false));

    // Marks go out by themselves, a little after the last one.
    useEffect(() => {
        if (!online || waiting === 0 || sending || failure === 'lasting')
            return;
        const timer = setTimeout(
            sendSoon,
            failure === 'passing' ? RETRY_AFTER : SEND_AFTER,
        );

        return () => clearTimeout(timer);
    }, [online, waiting, queue, sending, failure]);

    useEffect(() => {
        if (support === 'ok')
            void listOfflineProfiles()
                .then((rows) =>
                    setProfiles(
                        rows.sort((a, b) =>
                            b.updatedAt.localeCompare(a.updatedAt),
                        ),
                    ),
                )
                .catch(() => setError(i18n.t('offline.error.open')));
        const changed = () => connection();
        const seen = () => look();
        window.addEventListener('online', changed);
        window.addEventListener('offline', changed);
        document.addEventListener('visibilitychange', seen);
        const timer = setInterval(seen, 60_000);

        return () => {
            window.removeEventListener('online', changed);
            window.removeEventListener('offline', changed);
            document.removeEventListener('visibilitychange', seen);
            clearInterval(timer);
        };
    }, [support]);

    useEffect(() => {
        if (!deviceId) return;
        const read = () =>
            void pendingOfflineAttendance(deviceId).then(setQueue);
        read();

        return onOfflineChange(read);
    }, [deviceId]);

    async function unlock(profile: OfflineProfileRow, pin: string) {
        setError('');
        setWorking(true);
        try {
            const current = {
                profile,
                ...(await unlockOfflineProfile(profile, pin)),
            };
            setOpened(current);
            setFailure(null);
            if (navigator.onLine) void renew(false, current);
        } catch {
            setError(t('offline.unlockError'));
        } finally {
            setWorking(false);
        }
    }

    function lock() {
        setOpened(null);
        setQueue([]);
        setError('');
        setCopy('fresh');
    }

    /** Runs one change of the list. The list itself follows by itself. */
    async function change(work: (device: string) => Promise<void>) {
        if (!deviceId || busy.current) return false;
        setWorking(true);
        try {
            await work(deviceId);
            setQueue(await pendingOfflineAttendance(deviceId));

            return true;
        } catch (caught) {
            setError(
                caught instanceof Error
                    ? caught.message
                    : t('offline.error.transaction'),
            );

            return false;
        } finally {
            setWorking(false);
        }
    }

    /** Keeps marks on the device. A mark that was not sent yet is replaced, not doubled. */
    async function mark(marks: Mark[]): Promise<string[]> {
        const at = new Date().toISOString();
        const operations = marks.map((item) => ({
            ...item,
            operation_id: crypto.randomUUID(),
            client_recorded_at: at,
        }));
        const replaced = queue
            .filter((item) =>
                marks.some(
                    (one) =>
                        one.student_id === item.student_id &&
                        one.date === item.date &&
                        one.session === item.session,
                ),
            )
            .map((item) => item.operation_id);
        const isDone = await change((device) =>
            enqueueOfflineAttendance(device, operations, replaced),
        );

        return isDone ? operations.map((item) => item.operation_id) : [];
    }

    return {
        support,
        profiles,
        opened,
        queue,
        waiting,
        online,
        working,
        sending,
        error,
        copy,
        canRecord: RECORDERS.includes(opened?.snapshot.role ?? ''),
        isOver:
            opened !== null &&
            new Date(opened.profile.expiresAt).getTime() < Date.now(),
        unlock,
        lock,
        send,
        renew: () => renew(),
        mark,
        remove: (ids: string[]) =>
            change((device) => removeQueued(device, ids)),
        /** The answered records that can leave the list now. */
        cleared: opened ? finished(opened.snapshot, queue) : [],
        clear: (ids: string[]) =>
            change((device) => clearFinishedOfflineAttendance(device, ids)),
        /** The answer to a number never changes, so a refused record goes out with a new one. */
        tryAgain: async (item: QueuedAttendance) => {
            if (item.result)
                await change((device) =>
                    enqueueOfflineAttendance(
                        device,
                        [
                            {
                                operation_id: crypto.randomUUID(),
                                student_id: item.student_id,
                                class_id: item.class_id,
                                date: item.date,
                                session: item.session,
                                status: item.status,
                                client_recorded_at: item.client_recorded_at,
                            },
                        ],
                        [item.operation_id],
                    ),
                );
            await send();
        },
    };
}

export type OfflineWorkspace = ReturnType<typeof useOfflineWorkspace>;

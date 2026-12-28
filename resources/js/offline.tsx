import React, { useEffect, useEffectEvent, useRef, useState } from 'react';
import { createRoot } from 'react-dom/client';
import { I18nextProvider, useTranslation } from 'react-i18next';
import {
    CalendarOff,
    Cloud,
    LockKeyhole,
    RefreshCw,
    RotateCcw,
    ShieldCheck,
    WifiOff,
} from 'lucide-react';
import i18n from '@/i18n';
import { CHOSEN, COLORS, STATUSES } from '@/components/attendance/types';
import type { Status } from '@/components/attendance/types';
import { Button } from '@/components/ui/button';
import type { TranslationKey } from '@/lib/i18n';
import {
    canMark,
    registerRow,
    schoolDay,
    inSession,
    sessionsFor,
    syncState,
} from '@/lib/offline-attendance';
import type { SyncState } from '@/lib/offline-attendance';
import {
    clearFinishedOfflineAttendance,
    listOfflineProfiles,
    pendingOfflineAttendance,
    syncOfflineAttendance,
    unlockOfflineProfile,
    enqueueOfflineAttendance,
} from '@/lib/offline-store';
import type {
    OfflineProfileRow,
    OfflineSnapshot,
    OfflineStudent,
    QueuedAttendance,
} from '@/lib/offline-store';
import { statusWordKey } from '@/lib/status-words';

const RECORDERS = ['owner', 'admin', 'branch_admin', 'staff', 'member'];

const STATE_COLORS: Record<SyncState, string> = {
    pending: 'bg-amber-100 text-amber-900',
    syncing: 'bg-sky-100 text-sky-900',
    synced: 'bg-emerald-100 text-emerald-900',
    failed: 'bg-rose-100 text-rose-900',
    conflict: 'bg-violet-100 text-violet-900',
};

function OfflineWorkspace() {
    // Draws the page again when the language of the profile is known.
    useTranslation();
    const [profiles, setProfiles] = useState<OfflineProfileRow[]>([]);
    const [selected, setSelected] = useState('');
    const [pin, setPin] = useState('');
    const [snapshot, setSnapshot] = useState<OfflineSnapshot | null>(null);
    const [activeProfile, setActiveProfile] =
        useState<OfflineProfileRow | null>(null);
    const [queue, setQueue] = useState<QueuedAttendance[]>([]);
    const [classId, setClassId] = useState(0);
    const [session, setSession] = useState('');
    const [search, setSearch] = useState('');
    const [message, setMessage] = useState('');
    const [error, setError] = useState('');
    const [working, setWorking] = useState(false);
    const [sending, setSending] = useState(false);
    const [online, setOnline] = useState(navigator.onLine);
    const busy = useRef(false);

    const t = (key: TranslationKey, params?: Record<string, string | number>) =>
        String(i18n.t(key, params ?? {}));
    const statusText = (value: string) => {
        const key = statusWordKey(value);

        return key ? t(key) : value.replace(/_/g, ' ');
    };
    const sessionText = (key: string, name?: string | null) =>
        name ?? snapshot?.sessionNames?.[key] ?? statusText(key);
    const time = (iso: string) =>
        new Date(iso).toLocaleString(
            i18n.language === 'en' ? 'en-PK' : `${i18n.language}-PK`,
            {
                timeZone: snapshot?.timezone,
                dateStyle: 'medium',
                timeStyle: 'short',
                numberingSystem: 'latn',
            },
        );

    const canRecord = RECORDERS.includes(snapshot?.role ?? '');
    const expired =
        activeProfile !== null &&
        new Date(activeProfile.expiresAt).getTime() < Date.now();
    const sessions = snapshot ? sessionsFor(snapshot, classId) : [];
    // A class without the chosen session starts with its own first one.
    const chosen =
        sessions.find((item) => item.key === session)?.key ??
        sessions[0]?.key ??
        '';
    const today = snapshot ? schoolDay(snapshot.timezone) : '';
    const word = search.trim().toLocaleLowerCase();
    const roster = (snapshot?.students ?? [])
        .filter(
            (student) =>
                student.classId === classId &&
                inSession(snapshot!, chosen, student),
        )
        .map((student) => ({
            student,
            row: registerRow(snapshot!, queue, student.id, today, chosen),
        }));
    const shown = roster.filter(({ student }) =>
        [student.name, student.rollNumber, student.admissionNumber].some(
            (value) => value?.toLocaleLowerCase().includes(word),
        ),
    );
    const unmarked = roster.filter(({ row }) => row.status === null);
    const waiting = queue.filter((item) => !item.result).length;
    const finished = queue.length - waiting;

    async function refreshQueue(deviceId: string) {
        setQueue(await pendingOfflineAttendance(deviceId));
    }

    async function sync(profile = activeProfile, isAsked = true) {
        if (!profile || busy.current) return;
        busy.current = true;
        setSending(true);
        if (isAsked) {
            setError('');
            setMessage('');
        }
        try {
            const { results } = await syncOfflineAttendance(profile.deviceId);
            const kept = results.filter(
                (item) => item.status !== 'accepted',
            ).length;
            if (results.length > 0) {
                setError('');
                setMessage(
                    kept > 0
                        ? t('offline.syncedSome', {
                              saved: results.length - kept,
                              kept,
                          })
                        : t('offline.synced'),
                );
            }
        } catch (caught) {
            setMessage('');
            setError(
                caught instanceof Error
                    ? caught.message
                    : t('offline.error.sync'),
            );
        } finally {
            busy.current = false;
            setSending(false);
            await refreshQueue(profile.deviceId);
        }
    }

    const connected = useEffectEvent(() => {
        setOnline(true);
        if (waiting > 0) void sync(activeProfile, false);
    });

    useEffect(() => {
        void listOfflineProfiles()
            .then((rows) => {
                setProfiles(rows);
                if (rows.length === 1) setSelected(rows[0].key);
            })
            .catch(() => setError(i18n.t('offline.error.open')));
        const onOnline = () => connected();
        const onOffline = () => setOnline(false);
        window.addEventListener('online', onOnline);
        window.addEventListener('offline', onOffline);

        return () => {
            window.removeEventListener('online', onOnline);
            window.removeEventListener('offline', onOffline);
        };
    }, []);

    const deviceId = activeProfile?.deviceId;
    useEffect(() => {
        if (!deviceId) return;
        const onMessage = (event: MessageEvent<{ type?: string } | null>) => {
            if (event.data?.type === 'OFFLINE_ATTENDANCE_SYNCED')
                void pendingOfflineAttendance(deviceId).then(setQueue);
        };
        navigator.serviceWorker?.addEventListener('message', onMessage);

        return () =>
            navigator.serviceWorker?.removeEventListener('message', onMessage);
    }, [deviceId]);

    async function unlock() {
        setError('');
        setMessage('');
        const profile = profiles.find((item) => item.key === selected);
        if (!profile) return;
        setWorking(true);
        try {
            const vault = await unlockOfflineProfile(profile, pin);
            setSnapshot(vault.snapshot);
            setActiveProfile(profile);
            setPin('');
            void i18n.changeLanguage(profile.locale);
            document.documentElement.lang = profile.locale;
            document.documentElement.dir =
                profile.locale === 'en' ? 'ltr' : 'rtl';
            setClassId(vault.snapshot.classes[0]?.id ?? 0);
            await refreshQueue(profile.deviceId);
        } catch {
            setError(t('offline.unlockError'));
            setWorking(false);

            return;
        }
        setWorking(false);
        if (navigator.onLine) await sync(profile, false);
    }

    function lock() {
        setSnapshot(null);
        setActiveProfile(null);
        setQueue([]);
        setSearch('');
        setPin('');
        setError('');
        setMessage('');
    }

    /** Keeps the marks on the device. A mark that was not sent yet is replaced, not doubled. */
    async function mark(students: OfflineStudent[], status: Status) {
        if (!activeProfile || busy.current) return;
        setError('');
        setMessage('');
        const at = new Date().toISOString();
        const replaced = roster.flatMap(({ student, row }) =>
            row.queued && students.some((item) => item.id === student.id)
                ? [row.queued.operation_id]
                : [],
        );
        setWorking(true);
        try {
            await enqueueOfflineAttendance(
                activeProfile.deviceId,
                students.map((student) => ({
                    operation_id: crypto.randomUUID(),
                    student_id: student.id,
                    class_id: classId,
                    date: today,
                    session: chosen,
                    status,
                    client_recorded_at: at,
                })),
                replaced,
            );
            await refreshQueue(activeProfile.deviceId);
        } catch (caught) {
            setError(
                caught instanceof Error
                    ? caught.message
                    : t('offline.error.transaction'),
            );
        } finally {
            setWorking(false);
        }
    }

    /** The answer to a number never changes, so a refused record goes out with a new one. */
    async function tryAgain(item: QueuedAttendance) {
        if (!activeProfile || busy.current) return;
        const { result, lastError: _, ...operation } = item;
        if (result)
            await enqueueOfflineAttendance(
                activeProfile.deviceId,
                [{ ...operation, operation_id: crypto.randomUUID() }],
                [item.operation_id],
            );
        await sync();
    }

    async function clearResults() {
        if (!activeProfile) return;
        await clearFinishedOfflineAttendance(activeProfile.deviceId);
        await refreshQueue(activeProfile.deviceId);
    }

    return (
        <main className="mx-auto grid min-h-svh w-full max-w-3xl content-start gap-4 p-3 pb-8 sm:gap-6 sm:p-6 lg:p-8">
            <header className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-border bg-card p-4 shadow-sm sm:p-6">
                <div className="flex min-w-0 items-center gap-3">
                    <span className="flex size-11 shrink-0 items-center justify-center rounded-xl bg-spring-green-50 text-spring-green-600">
                        <ShieldCheck className="size-6" />
                    </span>
                    <div className="min-w-0">
                        <h1 className="truncate text-lg font-bold sm:text-xl">
                            {snapshot?.tenantName ?? t('offline.setupTitle')}
                        </h1>
                        <p className="text-xs text-foreground-secondary">
                            {snapshot
                                ? `${t('offline.savedAt')}: ${time(snapshot.syncedAt)}`
                                : t('offline.locked')}
                        </p>
                    </div>
                </div>
                <span
                    className={`inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-xs font-semibold ${online ? 'bg-spring-green-50 text-spring-green-600' : 'bg-amber-50 text-amber-800'}`}
                >
                    {online ? (
                        <Cloud className="size-3.5" />
                    ) : (
                        <WifiOff className="size-3.5" />
                    )}
                    {online ? t('common.online') : t('offline.offline')}
                </span>
            </header>
            {!snapshot ? (
                <section className="grid gap-4 rounded-2xl border border-border bg-card p-4 shadow-sm sm:p-6">
                    <div className="flex items-center gap-2">
                        <LockKeyhole className="size-5 text-brand" />
                        <h2 className="font-semibold">
                            {t('offline.unlockTitle')}
                        </h2>
                    </div>
                    {profiles.length ? (
                        <>
                            <label className="grid gap-1.5 text-sm font-medium">
                                {t('offline.selectProfile')}
                                <select
                                    value={selected}
                                    onChange={(event) =>
                                        setSelected(event.target.value)
                                    }
                                    className="h-11 min-w-0 rounded-lg border border-input bg-background px-3"
                                >
                                    <option value="">—</option>
                                    {profiles.map((profile) => (
                                        <option
                                            key={profile.key}
                                            value={profile.key}
                                        >
                                            {profile.tenantName} ·{' '}
                                            {statusText(profile.role)}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            <form
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    void unlock();
                                }}
                                className="grid gap-3 sm:grid-cols-[1fr_auto]"
                            >
                                <input
                                    type="password"
                                    autoComplete="current-password"
                                    aria-label={t('offline.pin')}
                                    placeholder={t('offline.pin')}
                                    value={pin}
                                    onChange={(event) =>
                                        setPin(event.target.value)
                                    }
                                    className="h-11 min-w-0 rounded-lg border border-input bg-background px-3"
                                    required
                                />
                                <Button
                                    type="submit"
                                    disabled={working || !selected}
                                    className="min-h-11"
                                >
                                    {working
                                        ? t('offline.unlocking')
                                        : t('offline.unlock')}
                                </Button>
                            </form>
                        </>
                    ) : (
                        <p className="rounded-xl bg-subtle p-3 text-sm text-foreground-secondary">
                            {t('offline.noProfiles')}
                        </p>
                    )}
                </section>
            ) : (
                <>
                    {expired && (
                        <p
                            role="alert"
                            className="rounded-xl border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900"
                        >
                            {t('offline.expired')}
                        </p>
                    )}
                    {snapshot.children.length > 0 && (
                        <section className="grid gap-3 rounded-2xl border border-border bg-card p-4 shadow-sm sm:p-6">
                            <h2 className="font-semibold">
                                {t('offline.childRecords')}
                            </h2>
                            {snapshot.children.map((child) => (
                                <article
                                    key={child.id}
                                    className="rounded-xl border border-border p-3"
                                >
                                    <h3 className="font-medium">
                                        {child.name} · {child.className ?? ''}
                                    </h3>
                                    <p className="mt-2 text-xs text-foreground-secondary">
                                        {child.attendance
                                            .slice(0, 8)
                                            .map(
                                                (item) =>
                                                    `${item.date} ${sessionText(item.session)}: ${statusText(item.status)}`,
                                            )
                                            .join(' · ') || '—'}
                                    </p>
                                </article>
                            ))}
                        </section>
                    )}
                    {snapshot.role === 'student' && snapshot.students[0] && (
                        <section className="grid gap-3 rounded-2xl border border-border bg-card p-4 shadow-sm sm:p-6">
                            <h2 className="font-semibold">
                                {snapshot.students[0].name} ·{' '}
                                {snapshot.students[0].className ??
                                    snapshot.classes[0]?.name ??
                                    ''}
                            </h2>
                            <p className="text-sm text-foreground-secondary">
                                {t('offline.recentAttendance')}
                            </p>
                            <ul className="grid gap-2 sm:grid-cols-2">
                                {snapshot.attendance
                                    .slice(0, 14)
                                    .map((item, index) => (
                                        <li
                                            key={`${item.date}-${item.session}-${index}`}
                                            className="rounded-lg bg-subtle px-3 py-2 text-sm"
                                        >
                                            {item.date} · {sessionText(item.session)} ·{' '}
                                            {statusText(item.status)}
                                        </li>
                                    ))}
                            </ul>
                        </section>
                    )}
                    {canRecord && snapshot.classes.length === 0 && (
                        <p className="rounded-2xl border border-border bg-card p-4 text-sm text-foreground-secondary">
                            {t('offline.noRoster')}
                        </p>
                    )}
                    {canRecord && snapshot.classes.length > 0 && (
                        <section className="grid gap-4 rounded-2xl border border-border bg-card p-4 shadow-sm sm:p-6">
                            <div className="flex flex-wrap items-baseline justify-between gap-2">
                                <h2 className="font-semibold">
                                    {t('offline.register')}
                                </h2>
                                <p className="text-sm text-foreground-secondary">
                                    <span dir="ltr">{today}</span> ·{' '}
                                    {t('offline.markedCount', {
                                        marked: roster.length - unmarked.length,
                                        total: roster.length,
                                    })}
                                </p>
                            </div>
                            <div className="grid gap-3 sm:grid-cols-3">
                                <label className="grid gap-1.5 text-sm font-medium">
                                    {t('offline.chooseClass')}
                                    <select
                                        value={classId}
                                        onChange={(event) =>
                                            setClassId(
                                                Number(event.target.value),
                                            )
                                        }
                                        className="h-11 min-w-0 rounded-lg border border-input bg-background px-3"
                                    >
                                        {snapshot.classes.map((item) => (
                                            <option
                                                key={item.id}
                                                value={item.id}
                                            >
                                                {item.name}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                                <label className="grid gap-1.5 text-sm font-medium">
                                    {t('offline.session')}
                                    <select
                                        value={chosen}
                                        onChange={(event) =>
                                            setSession(event.target.value)
                                        }
                                        className="h-11 min-w-0 rounded-lg border border-input bg-background px-3"
                                    >
                                        {sessions.map((item) => (
                                            <option
                                                key={item.key}
                                                value={item.key}
                                            >
                                                {sessionText(
                                                    item.key,
                                                    item.name,
                                                )}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                                <label className="grid gap-1.5 text-sm font-medium">
                                    {t('offline.search')}
                                    <input
                                        type="search"
                                        value={search}
                                        onChange={(event) =>
                                            setSearch(event.target.value)
                                        }
                                        className="h-11 min-w-0 rounded-lg border border-input bg-background px-3"
                                    />
                                </label>
                            </div>
                            {unmarked.length > 0 && chosen !== '' && (
                                <Button
                                    type="button"
                                    variant="outline"
                                    disabled={working || sending || expired}
                                    onClick={() =>
                                        void mark(
                                            unmarked
                                                .filter(
                                                    ({ row }) => !row.onLeave,
                                                )
                                                .map(({ student }) => student),
                                            'present',
                                        )
                                    }
                                    className="min-h-11 w-full sm:w-fit"
                                >
                                    {t('offline.restPresent')}
                                </Button>
                            )}
                            {chosen === '' ? (
                                <p className="text-sm text-foreground-secondary">
                                    {t('offline.noSession')}
                                </p>
                            ) : (
                                <ul className="grid gap-2">
                                    {shown.map(({ student, row }) => (
                                        <li
                                            key={student.id}
                                            className="grid gap-2 rounded-xl border border-border p-3"
                                        >
                                            <div className="flex min-w-0 flex-wrap items-center justify-between gap-2">
                                                <p className="min-w-0 text-sm font-medium">
                                                    {student.name}
                                                    {student.rollNumber && (
                                                        <span className="ms-2 text-xs font-normal text-foreground-secondary">
                                                            <bdi>
                                                                {
                                                                    student.rollNumber
                                                                }
                                                            </bdi>
                                                        </span>
                                                    )}
                                                </p>
                                                <span className="flex flex-wrap items-center gap-1.5 text-xs">
                                                    {row.onLeave && (
                                                        <span className="inline-flex items-center gap-1 rounded-md bg-violet-100 px-2 py-0.5 font-semibold text-violet-900">
                                                            <CalendarOff className="size-3.5" />
                                                            {t(
                                                                'offline.onLeave',
                                                            )}
                                                        </span>
                                                    )}
                                                    {row.isSaved &&
                                                        row.status && (
                                                            <StatusBadge
                                                                status={
                                                                    row.status
                                                                }
                                                                text={statusText(
                                                                    row.status,
                                                                )}
                                                            />
                                                        )}
                                                    {row.isSaved ? (
                                                        <span className="text-foreground-secondary">
                                                            {t(
                                                                'offline.alreadySaved',
                                                            )}
                                                        </span>
                                                    ) : (
                                                        row.queued && (
                                                            <StateBadge
                                                                state={syncState(
                                                                    row.queued,
                                                                    sending,
                                                                )}
                                                            />
                                                        )
                                                    )}
                                                </span>
                                            </div>
                                            {canMark(row) ? (
                                                <div
                                                    role="group"
                                                    aria-label={student.name}
                                                    className="grid grid-cols-3 gap-1.5 sm:grid-cols-6"
                                                >
                                                    {STATUSES.map((value) => (
                                                        <button
                                                            key={value}
                                                            type="button"
                                                            aria-pressed={
                                                                row.status ===
                                                                value
                                                            }
                                                            disabled={
                                                                working ||
                                                                sending ||
                                                                expired
                                                            }
                                                            onClick={() =>
                                                                void mark(
                                                                    [student],
                                                                    value,
                                                                )
                                                            }
                                                            className={`min-h-11 rounded-lg border px-1 text-xs font-semibold disabled:opacity-60 ${row.status === value ? CHOSEN[value] : 'border-border bg-background'}`}
                                                        >
                                                            {statusText(value)}
                                                        </button>
                                                    ))}
                                                </div>
                                            ) : (
                                                !row.isSaved &&
                                                row.status && (
                                                    <p className="text-sm">
                                                        <StatusBadge
                                                            status={row.status}
                                                            text={statusText(
                                                                row.status,
                                                            )}
                                                        />
                                                    </p>
                                                )
                                            )}
                                        </li>
                                    ))}
                                </ul>
                            )}
                            {chosen !== '' && shown.length === 0 && (
                                <p className="text-sm text-foreground-secondary">
                                    {roster.length === 0
                                        ? t('offline.noRoster')
                                        : t('offline.nobodyFound')}
                                </p>
                            )}
                        </section>
                    )}
                    {canRecord && (
                        <section className="grid gap-3 rounded-2xl border border-border bg-card p-4 shadow-sm sm:p-6">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <h2 className="font-semibold">
                                    {t('offline.pending')} ({waiting})
                                </h2>
                                <div className="flex flex-wrap gap-2">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        disabled={
                                            !online || sending || waiting === 0
                                        }
                                        onClick={() => void sync()}
                                        className="min-h-11"
                                    >
                                        <RefreshCw
                                            className={`me-2 size-4 ${sending ? 'motion-safe:animate-spin' : ''}`}
                                        />
                                        {sending
                                            ? t('offline.syncing')
                                            : t('offline.sync')}
                                    </Button>
                                    {finished > 0 && (
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            disabled={sending}
                                            onClick={() => void clearResults()}
                                            className="min-h-11"
                                        >
                                            {t('offline.clearResults')}
                                        </Button>
                                    )}
                                </div>
                            </div>
                            <p className="text-sm text-foreground-secondary">
                                {waiting > 0
                                    ? t('offline.keepOpen')
                                    : t('offline.nothingWaits')}
                            </p>
                            {queue.length > 0 && (
                                <ul className="grid gap-2">
                                    {queue.toReversed().map((item) => {
                                        const state = syncState(item, sending);

                                        return (
                                            <li
                                                key={item.operation_id}
                                                className="grid min-w-0 gap-1.5 rounded-xl border border-border p-3 text-sm"
                                            >
                                                <div className="flex flex-wrap items-center justify-between gap-2">
                                                    <span className="min-w-0 font-medium">
                                                        {snapshot.students.find(
                                                            (student) =>
                                                                student.id ===
                                                                item.student_id,
                                                        )?.name ??
                                                            item.student_id}
                                                    </span>
                                                    <StateBadge state={state} />
                                                </div>
                                                <p className="text-xs text-foreground-secondary">
                                                    <bdi dir="ltr">
                                                        {item.date}
                                                    </bdi>{' '}
                                                    · {sessionText(item.session)}{' '}
                                                    · {statusText(item.status)}
                                                </p>
                                                {(item.result?.detail ||
                                                    item.lastError) &&
                                                    state !== 'syncing' && (
                                                        <p className="text-xs text-foreground-secondary">
                                                            {item.result
                                                                ?.detail ??
                                                                item.lastError}
                                                        </p>
                                                    )}
                                                {state === 'failed' && (
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        disabled={
                                                            !online || sending
                                                        }
                                                        onClick={() =>
                                                            void tryAgain(item)
                                                        }
                                                        className="min-h-11 w-fit"
                                                    >
                                                        <RotateCcw className="me-2 size-4" />
                                                        {t('offline.tryAgain')}
                                                    </Button>
                                                )}
                                            </li>
                                        );
                                    })}
                                </ul>
                            )}
                        </section>
                    )}
                    {message && (
                        <p
                            role="status"
                            className="rounded-lg bg-spring-green-50 p-3 text-sm text-spring-green-600"
                        >
                            {message}
                        </p>
                    )}
                    <Button
                        type="button"
                        variant="ghost"
                        onClick={lock}
                        className="min-h-11 w-fit"
                    >
                        {t('offline.close')}
                    </Button>
                </>
            )}
            {error && (
                <p
                    role="alert"
                    className="rounded-lg bg-destructive/10 p-3 text-sm text-destructive"
                >
                    {error}
                </p>
            )}
        </main>
    );
}

/** What became of one record, in a word and a colour. */
function StateBadge({ state }: { state: SyncState }) {
    const words = {
        pending: 'offline.state.pending',
        syncing: 'offline.state.syncing',
        synced: 'offline.state.synced',
        failed: 'offline.state.failed',
        conflict: 'offline.state.conflict',
    } as const;

    return (
        <span
            className={`rounded-md px-2 py-0.5 text-xs font-semibold ${STATE_COLORS[state]}`}
        >
            {i18n.t(words[state])}
        </span>
    );
}

function StatusBadge({ status, text }: { status: string; text: string }) {
    return (
        <span
            className={`rounded-md px-2 py-0.5 text-xs font-semibold ${COLORS[status as Status] ?? 'bg-subtle'}`}
        >
            {text}
        </span>
    );
}

createRoot(document.getElementById('offline-root')!).render(
    <React.StrictMode>
        <I18nextProvider i18n={i18n}>
            <OfflineWorkspace />
        </I18nextProvider>
    </React.StrictMode>,
);

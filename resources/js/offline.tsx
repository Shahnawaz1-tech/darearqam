import React, { useEffect, useMemo, useState } from 'react';
import { createRoot } from 'react-dom/client';
import { I18nextProvider } from 'react-i18next';
import {
    Cloud,
    LockKeyhole,
    RefreshCw,
    ShieldCheck,
    WifiOff,
} from 'lucide-react';
import i18n from '@/i18n';
import { Button } from '@/components/ui/button';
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
    PendingAttendance,
} from '@/lib/offline-store';
import { statusWordKey } from '@/lib/status-words';

function OfflineWorkspace() {
    const [profiles, setProfiles] = useState<OfflineProfileRow[]>([]);
    const [selected, setSelected] = useState('');
    const [pin, setPin] = useState('');
    const [snapshot, setSnapshot] = useState<OfflineSnapshot | null>(null);
    const [activeProfile, setActiveProfile] =
        useState<OfflineProfileRow | null>(null);
    const [queue, setQueue] = useState<
        (PendingAttendance & { result?: { status: string; detail: string } })[]
    >([]);
    const [classId, setClassId] = useState('');
    const [studentId, setStudentId] = useState('');
    const [session, setSession] = useState<'morning' | 'evening'>('morning');
    const [status, setStatus] = useState('present');
    const [message, setMessage] = useState('');
    const [error, setError] = useState('');
    const [working, setWorking] = useState(false);
    const [online, setOnline] = useState(navigator.onLine);

    const t = (key: string) => i18n.t(key);
    const statusText = (value: string) => {
        const key = statusWordKey(value);

        return key ? t(key) : value.replace(/_/g, ' ');
    };
    const role = snapshot?.role ?? '';
    const isStudent = role === 'student';
    const canRecord = [
        'owner',
        'admin',
        'branch_admin',
        'staff',
        'member',
    ].includes(role);
    const activeClass = useMemo(
        () => snapshot?.classes.find((item) => item.id === Number(classId)),
        [snapshot, classId],
    );
    const visibleStudents = useMemo(
        () =>
            snapshot?.students.filter(
                (student) => student.classId === Number(classId),
            ) ?? [],
        [snapshot, classId],
    );
    const finishedCount = queue.filter((item) => item.result).length;

    async function refreshProfiles() {
        setProfiles(await listOfflineProfiles());
    }
    async function refreshQueue(deviceId = activeProfile?.deviceId) {
        if (deviceId) setQueue(await pendingOfflineAttendance(deviceId));
    }

    useEffect(() => {
        void refreshProfiles().catch(() => setError(t('offline.noProfiles')));
        const onOnline = () => setOnline(true);
        const onOffline = () => setOnline(false);
        window.addEventListener('online', onOnline);
        window.addEventListener('offline', onOffline);
        return () => {
            window.removeEventListener('online', onOnline);
            window.removeEventListener('offline', onOffline);
        };
    }, []);

    useEffect(() => {
        if (!activeProfile) return;
        void refreshQueue(activeProfile.deviceId);
        const onMessage = (event: MessageEvent) => {
            if (event.data?.type === 'OFFLINE_ATTENDANCE_SYNCED')
                void refreshQueue(activeProfile.deviceId);
        };
        navigator.serviceWorker?.addEventListener('message', onMessage);
        return () =>
            navigator.serviceWorker?.removeEventListener('message', onMessage);
    }, [activeProfile?.deviceId]);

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
            setClassId(String(vault.snapshot.classes[0]?.id ?? ''));
            setStudentId(
                vault.snapshot.role === 'student'
                    ? String(vault.snapshot.students[0]?.id ?? '')
                    : '',
            );
            await refreshQueue(profile.deviceId);
        } catch {
            setError(t('offline.unlockError'));
        } finally {
            setWorking(false);
        }
    }

    function lock() {
        setSnapshot(null);
        setActiveProfile(null);
        setQueue([]);
        setPin('');
        setError('');
        setMessage('');
    }

    async function saveAttendance(event: React.FormEvent) {
        event.preventDefault();
        setError('');
        setMessage('');
        if (!snapshot || !activeProfile) return;
        const student = snapshot.students.find(
            (item) => item.id === Number(studentId),
        );
        if (
            !student ||
            !student.classId ||
            (isStudent && student.id !== snapshot.students[0]?.id)
        ) {
            setError(t('offline.noRoster'));
            return;
        }
        const now = new Date();
        const parts = new Intl.DateTimeFormat('en-CA', {
            timeZone: snapshot.timezone,
            year: 'numeric',
            month: '2-digit',
            day: '2-digit',
        }).formatToParts(now);
        const part = (key: string) =>
            parts.find((item) => item.type === key)?.value ?? '';
        const date = `${part('year')}-${part('month')}-${part('day')}`;
        const duplicate =
            snapshot.attendance.some(
                (item) =>
                    item.studentId === student.id &&
                    item.date === date &&
                    item.session === session,
            ) ||
            queue.some(
                (item) =>
                    item.student_id === student.id &&
                    item.date === date &&
                    item.session === session,
            );
        if (duplicate) {
            setError(t('offline.alreadyRecorded'));
            return;
        }
        const operation: PendingAttendance = {
            operation_id: crypto.randomUUID(),
            student_id: student.id,
            class_id: student.classId,
            date,
            session,
            status: isStudent ? 'present' : status,
            client_recorded_at: now.toISOString(),
        };
        setWorking(true);
        try {
            await enqueueOfflineAttendance(activeProfile.deviceId, operation);
            await refreshQueue(activeProfile.deviceId);
            setMessage(t('offline.savedAttendance'));
        } catch (caught) {
            setError(
                caught instanceof Error
                    ? caught.message
                    : t('offline.prepareError'),
            );
        } finally {
            setWorking(false);
        }
    }

    async function sync() {
        if (!activeProfile || !online) return;
        setWorking(true);
        setError('');
        setMessage('');
        try {
            await syncOfflineAttendance(activeProfile.deviceId);
            await refreshQueue(activeProfile.deviceId);
            setMessage(t('offline.synced'));
        } catch (caught) {
            setError(
                caught instanceof Error
                    ? caught.message
                    : t('offline.rejected'),
            );
        } finally {
            setWorking(false);
        }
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
                                ? `${t('offline.savedAt')}: ${new Date(snapshot.syncedAt).toLocaleString(i18n.language === 'en' ? 'en-PK' : `${i18n.language}-PK`)}`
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
                    {new Date(activeProfile?.expiresAt ?? 0).getTime() <
                        Date.now() && (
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
                                                    `${item.date} ${statusText(item.session)}: ${statusText(item.status)}`,
                                            )
                                            .join(' · ') || '—'}
                                    </p>
                                </article>
                            ))}
                        </section>
                    )}
                    {isStudent && snapshot.students[0] && (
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
                                            {item.date} · {statusText(item.session)} ·{' '}
                                            {statusText(item.status)}
                                        </li>
                                    ))}
                            </ul>
                        </section>
                    )}
                    {canRecord &&
                        snapshot.classes.length > 0 &&
                        snapshot.students.length > 0 && (
                            <form
                                onSubmit={(event) => void saveAttendance(event)}
                                className="grid gap-4 rounded-2xl border border-border bg-card p-4 shadow-sm sm:p-6"
                            >
                                <h2 className="font-semibold">
                                    {t('offline.saveAttendance')}
                                </h2>
                                {!isStudent && (
                                    <label className="grid gap-1.5 text-sm font-medium">
                                        {t('offline.chooseClass')}
                                        <select
                                            required
                                            value={classId}
                                            onChange={(event) => {
                                                setClassId(event.target.value);
                                                setStudentId('');
                                            }}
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
                                )}
                                {!isStudent && (
                                    <label className="grid gap-1.5 text-sm font-medium">
                                        {t('offline.students')}
                                        <select
                                            required
                                            value={studentId}
                                            onChange={(event) =>
                                                setStudentId(event.target.value)
                                            }
                                            className="h-11 min-w-0 rounded-lg border border-input bg-background px-3"
                                        >
                                            <option value="">—</option>
                                            {visibleStudents.map((student) => (
                                                <option
                                                    key={student.id}
                                                    value={student.id}
                                                >
                                                    {student.name}
                                                    {student.rollNumber
                                                        ? ` · ${student.rollNumber}`
                                                        : ''}
                                                </option>
                                            ))}
                                        </select>
                                    </label>
                                )}
                                <div className="grid gap-3 sm:grid-cols-2">
                                    <label className="grid gap-1.5 text-sm font-medium">
                                        {t('offline.session')}
                                        <select
                                            value={session}
                                            onChange={(event) =>
                                                setSession(
                                                    event.target.value as
                                                        | 'morning'
                                                        | 'evening',
                                                )
                                            }
                                            className="h-11 min-w-0 rounded-lg border border-input bg-background px-3"
                                        >
                                            <option value="morning">
                                                {t('offline.morning')}
                                            </option>
                                            <option value="evening">
                                                {t('offline.evening')}
                                            </option>
                                        </select>
                                    </label>
                                    {!isStudent && (
                                        <label className="grid gap-1.5 text-sm font-medium">
                                            {t('offline.status')}
                                            <select
                                                value={status}
                                                onChange={(event) =>
                                                    setStatus(
                                                        event.target.value,
                                                    )
                                                }
                                                className="h-11 min-w-0 rounded-lg border border-input bg-background px-3"
                                            >
                                                {[
                                                    'present',
                                                    'absent',
                                                    'late',
                                                    'half_day',
                                                    'leave',
                                                    'excused',
                                                ].map((value) => (
                                                    <option
                                                        key={value}
                                                        value={value}
                                                    >
                                                        {t(
                                                            `offline.${value === 'half_day' ? 'halfDay' : value}`,
                                                        )}
                                                    </option>
                                                ))}
                                            </select>
                                        </label>
                                    )}
                                </div>
                                {isStudent && (
                                    <p className="rounded-lg bg-subtle p-3 text-sm text-foreground-secondary">
                                        {t('offline.present')}
                                    </p>
                                )}
                                <Button
                                    disabled={
                                        working ||
                                        (isStudent
                                            ? !studentId
                                            : !studentId || !activeClass)
                                    }
                                    className="min-h-11 w-full sm:w-fit"
                                >
                                    {t('offline.saveAttendance')}
                                </Button>
                            </form>
                        )}
                    <section className="grid gap-3 rounded-2xl border border-border bg-card p-4 shadow-sm sm:p-6">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <h2 className="font-semibold">
                                {t('offline.pending')} (
                                {queue.filter((item) => !item.result).length})
                            </h2>
                            <div className="flex gap-2">
                                <Button
                                    type="button"
                                    variant="outline"
                                    disabled={
                                        !online ||
                                        working ||
                                        !queue.some((item) => !item.result)
                                    }
                                    onClick={() => void sync()}
                                    className="min-h-10"
                                >
                                    <RefreshCw className="me-2 size-4" />
                                    {working
                                        ? t('offline.syncing')
                                        : t('offline.sync')}
                                </Button>
                                {finishedCount > 0 && (
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        onClick={() => void clearResults()}
                                        className="min-h-10"
                                    >
                                        {t('offline.clearResults')}
                                    </Button>
                                )}
                            </div>
                        </div>
                        {queue.length ? (
                            <ul className="grid gap-2">
                                {queue.map((item) => (
                                    <li
                                        key={item.operation_id}
                                        className="flex min-w-0 flex-wrap justify-between gap-2 rounded-xl border border-border p-3 text-sm"
                                    >
                                        <span className="min-w-0 truncate">
                                            {snapshot.students.find(
                                                (student) =>
                                                    student.id ===
                                                    item.student_id,
                                            )?.name ?? item.student_id}{' '}
                                            · {item.date} · {statusText(item.session)} ·{' '}
                                            {statusText(item.status)}
                                        </span>
                                        <span className="text-xs text-foreground-secondary">
                                            {item.result
                                                ? `${item.result.status}: ${item.result.detail}`
                                                : t('offline.pending')}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        ) : (
                            <p className="text-sm text-foreground-secondary">
                                {t('offline.keepOpen')}
                            </p>
                        )}
                    </section>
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

createRoot(document.getElementById('offline-root')!).render(
    <React.StrictMode>
        <I18nextProvider i18n={i18n}>
            <OfflineWorkspace />
        </I18nextProvider>
    </React.StrictMode>,
);

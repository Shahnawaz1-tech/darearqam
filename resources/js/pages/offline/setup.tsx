import { useState, type FormEvent } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    CloudDownload,
    LaptopMinimal,
    ShieldCheck,
    Trash2,
} from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import {
    adoptUnsent,
    countUnsent,
    deleteDeviceData,
    listOfflineProfiles,
    profileKey,
    saveOfflineProfile,
    saveSyncCredential,
} from '@/lib/offline-store';
import type { Enrollment } from '@/lib/offline-store';
import { formatDate } from '@/components/exams/shared';

type Props = {
    classes: { id: number; name: string }[];
    profile: {
        tenantId: number;
        tenantName: string;
        userId: number;
        role: string;
        locale: 'en' | 'ur' | 'ar';
        canRecordAttendance: boolean;
    };
    rules: { enabled: boolean; deviceDays: number; days: number };
    existingDevices: {
        deviceId: string;
        expiresAt: string | null;
        lastSyncAt: string | null;
    }[];
};

export default function OfflineSetup({
    classes,
    profile,
    rules,
    existingDevices,
}: Props) {
    const { t, dir, locale } = useI18n();
    const [selected, setSelected] = useState<number[]>([]);
    const [pin, setPin] = useState('');
    const [confirmPin, setConfirmPin] = useState('');
    const [processing, setProcessing] = useState(false);
    const [message, setMessage] = useState('');
    const [error, setError] = useState('');

    function toggleClass(classId: number) {
        setSelected((current) =>
            current.includes(classId)
                ? current.filter((id) => id !== classId)
                : [...current, classId],
        );
    }

    async function prepare(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        setMessage('');
        setError('');
        if (pin.trim().length < 8 || pin !== confirmPin) {
            setError(t('offline.pinMismatch'));
            return;
        }
        if (classes.length > 0 && selected.length === 0) {
            setError(t('offline.chooseClasses'));
            return;
        }
        if (!crypto?.subtle || !indexedDB) {
            setError(t('offline.prepareError'));
            return;
        }
        setProcessing(true);
        try {
            // One permission per person and browser. A second one would leave
            // records behind that were marked with the first and not sent yet.
            const own = (await listOfflineProfiles())
                .filter(
                    (item) =>
                        item.tenantId === profile.tenantId &&
                        item.userId === profile.userId,
                )
                .sort((a, b) => b.updatedAt.localeCompare(a.updatedAt));
            const deviceId = own[0]?.deviceId ?? crypto.randomUUID();
            const csrfToken = document.querySelector<HTMLMetaElement>(
                'meta[name="csrf-token"]',
            )?.content;
            const response = await fetch('/offline/enroll', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    ...(csrfToken ? { 'X-CSRF-TOKEN': csrfToken } : {}),
                },
                body: JSON.stringify({
                    device_id: deviceId,
                    class_ids: selected,
                }),
            });
            if (!response.ok) {
                const details = (await response.json().catch(() => ({}))) as {
                    message?: string;
                    errors?: Record<string, string[]>;
                };
                throw new Error(
                    Object.values(details.errors ?? {})[0]?.[0] ??
                        details.message ??
                        t('offline.prepareError'),
                );
            }
            const enrolled = (await response.json()) as Enrollment;
            const key = profileKey(profile.tenantId, profile.userId, deviceId);
            await saveSyncCredential(deviceId, enrolled.deviceToken);
            await saveOfflineProfile(
                {
                    key,
                    tenantId: profile.tenantId,
                    userId: profile.userId,
                    deviceId,
                    tenantName: profile.tenantName,
                    role: profile.role,
                    locale: profile.locale,
                    expiresAt: enrolled.expiresAt,
                },
                pin,
                { snapshot: enrolled.snapshot },
            );
            for (const old of own.slice(1)) {
                await adoptUnsent(old.deviceId, deviceId);
                await deleteDeviceData(old);
            }
            setPin('');
            setConfirmPin('');
            setMessage(t('offline.ready'));
            router.reload({ only: ['existingDevices'] });
        } catch (caught) {
            setError(
                caught instanceof Error
                    ? caught.message
                    : t('offline.prepareError'),
            );
        } finally {
            setProcessing(false);
        }
    }

    async function revoke(deviceId: string) {
        const unsent = await countUnsent(deviceId).catch(() => 0);
        if (
            !window.confirm(
                unsent > 0
                    ? t('offline.revokeLoses', { count: unsent })
                    : t('offline.revokeAsk'),
            )
        )
            return;
        router.delete(`/offline/devices/${encodeURIComponent(deviceId)}`, {
            preserveScroll: true,
            onSuccess: async () => {
                const key = profileKey(
                    profile.tenantId,
                    profile.userId,
                    deviceId,
                );
                await deleteDeviceData({ key, deviceId });
                router.reload({ only: ['existingDevices'] });
            },
        });
    }

    return (
        <>
            <Head title={t('offline.setupTitle')} />
            <main
                dir={dir}
                className="mx-auto grid w-full max-w-3xl gap-5 p-3 pb-8 sm:gap-6 sm:p-6 lg:p-8"
            >
                <Link
                    href="/dashboard"
                    className="inline-flex min-h-11 w-fit items-center gap-2 text-sm font-medium text-brand hover:underline"
                >
                    <ArrowLeft className="size-4 rtl:rotate-180" />
                    {t('nav.dashboard')}
                </Link>
                <header className="rounded-2xl border border-border bg-card p-4 shadow-sm sm:p-6">
                    <span className="flex size-11 items-center justify-center rounded-xl bg-spring-green-50 text-spring-green-600">
                        <CloudDownload className="size-6" />
                    </span>
                    <h1 className="mt-3 text-xl font-bold sm:text-2xl">
                        {t('offline.setupTitle')}
                    </h1>
                    <p className="mt-2 text-sm text-foreground-secondary">
                        {t('offline.setupDescription')}
                    </p>
                    <p className="mt-2 text-sm text-foreground-secondary">
                        {rules.enabled
                            ? t('offline.rules', {
                                  deviceDays: rules.deviceDays,
                                  days: rules.days,
                              })
                            : t('attendance.offlineOff')}
                    </p>
                </header>
                <form
                    onSubmit={(event) => void prepare(event)}
                    className="grid gap-5 rounded-2xl border border-border bg-card p-4 shadow-sm sm:p-6"
                >
                    <section className="grid gap-3">
                        <h2 className="text-sm font-semibold">
                            {t('offline.chooseClasses')}
                        </h2>
                        {classes.length ? (
                            <div className="grid gap-2 sm:grid-cols-2">
                                {classes.map((item) => (
                                    <label
                                        key={item.id}
                                        className="flex min-h-12 items-center gap-3 rounded-xl border border-border px-3 py-2 text-sm"
                                    >
                                        <input
                                            type="checkbox"
                                            checked={selected.includes(item.id)}
                                            onChange={() =>
                                                toggleClass(item.id)
                                            }
                                            className="size-5 accent-spring-green-600"
                                        />
                                        <span>{item.name}</span>
                                    </label>
                                ))}
                            </div>
                        ) : (
                            <p className="rounded-xl bg-subtle p-3 text-sm text-foreground-secondary">
                                {t('offline.noClasses')}
                            </p>
                        )}
                    </section>
                    <section className="grid gap-3 sm:grid-cols-2">
                        <label className="grid gap-1.5 text-sm font-medium">
                            {t('offline.pin')}
                            <input
                                type="password"
                                autoComplete="new-password"
                                minLength={8}
                                maxLength={64}
                                value={pin}
                                onChange={(event) => setPin(event.target.value)}
                                className="h-11 min-w-0 rounded-lg border border-input bg-background px-3"
                                required
                            />
                        </label>
                        <label className="grid gap-1.5 text-sm font-medium">
                            {t('offline.confirmPin')}
                            <input
                                type="password"
                                autoComplete="new-password"
                                minLength={8}
                                maxLength={64}
                                value={confirmPin}
                                onChange={(event) =>
                                    setConfirmPin(event.target.value)
                                }
                                className="h-11 min-w-0 rounded-lg border border-input bg-background px-3"
                                required
                            />
                        </label>
                    </section>
                    <p className="flex gap-2 rounded-xl bg-subtle p-3 text-xs text-foreground-secondary">
                        <ShieldCheck className="size-4 shrink-0 text-brand" />
                        {t('offline.pinHelp')}
                    </p>
                    <p className="rounded-xl border border-spring-green-200 bg-spring-green-50 p-3 text-xs text-spring-green-600">
                        {t('offline.studentPrivacy')}
                    </p>
                    {error && (
                        <p role="alert" className="text-sm text-destructive">
                            {error}
                        </p>
                    )}
                    {message && (
                        <p
                            role="status"
                            className="text-sm text-spring-green-600"
                        >
                            {message}{' '}
                            <a
                                href="/offline-shell"
                                className="font-semibold underline"
                            >
                                {t('offline.open')}
                            </a>
                        </p>
                    )}
                    <div className="flex flex-wrap gap-2">
                        <Button
                            type="submit"
                            disabled={processing || !rules.enabled}
                            className="min-h-11"
                        >
                            {processing
                                ? t('offline.preparing')
                                : t('offline.prepare')}
                        </Button>
                        <a
                            href="/offline-shell"
                            className="inline-flex min-h-11 items-center rounded-lg border border-border px-4 text-sm font-medium hover:bg-subtle"
                        >
                            {t('offline.open')}
                        </a>
                    </div>
                </form>
                {existingDevices.length > 0 && (
                    <section className="grid gap-3 rounded-2xl border border-border bg-card p-4 sm:p-6">
                        <h2 className="font-semibold">{t('offline.device')}</h2>
                        <ul className="grid gap-2 sm:grid-cols-2">
                            {existingDevices.map((device) => (
                                <li
                                    key={device.deviceId}
                                    className="flex min-w-0 items-center gap-3 rounded-xl border border-border p-3"
                                >
                                    <LaptopMinimal className="size-5 shrink-0 text-brand" />
                                    <div className="min-w-0 flex-1">
                                        <p className="truncate text-xs font-medium">
                                            {device.deviceId.slice(0, 8)}…
                                        </p>
                                        <p className="text-xs text-foreground-tertiary">
                                            {t('offline.expires')}:{' '}
                                            {device.expiresAt
                                                ? formatDate(device.expiresAt, locale)
                                                : '—'}
                                        </p>
                                    </div>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        aria-label={t('offline.revoke')}
                                        onClick={() => void revoke(device.deviceId)}
                                    >
                                        <Trash2 className="size-4 text-destructive" />
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
            </main>
        </>
    );
}

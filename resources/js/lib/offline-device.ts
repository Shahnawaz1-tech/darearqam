import i18n from '@/i18n';
import {
    adoptUnsent,
    deleteDeviceData,
    listOfflineProfiles,
    profileKey,
    saveOfflineProfile,
    saveSyncCredential,
} from '@/lib/offline-store';
import type {
    Enrollment,
    OfflineProfileRow,
    OfflineSnapshot,
} from '@/lib/offline-store';

export type OfflineProfile = {
    tenantId: number;
    tenantName: string;
    userId: number;
    role: string;
    locale: 'en' | 'ur' | 'ar';
    canRecordAttendance: boolean;
};

/**
 * Whether this browser can keep a protected copy. On a plain http address it
 * switches off encryption and the service worker, whatever the connection.
 */
export function offlineSupport(): 'ok' | 'insecure' | 'unsupported' {
    if (!window.isSecureContext) return 'insecure';

    return crypto.subtle && 'indexedDB' in window ? 'ok' : 'unsupported';
}

/** A first name for a device, such as "Chrome · Android". */
export function guessDeviceName(agent: string): string {
    const find = (known: [RegExp, string][]) =>
        known.find(([pattern]) => pattern.test(agent))?.[1];

    return [
        find([
            [/Edg/, 'Edge'],
            [/OPR|Opera/, 'Opera'],
            [/SamsungBrowser/, 'Samsung Internet'],
            [/Firefox|FxiOS/, 'Firefox'],
            [/Chrome|CriOS/, 'Chrome'],
            [/Safari/, 'Safari'],
        ]),
        find([
            [/Android/, 'Android'],
            [/iPhone/, 'iPhone'],
            [/iPad/, 'iPad'],
            [/Windows/, 'Windows'],
            [/CrOS/, 'Chromebook'],
            [/Mac OS/, 'Mac'],
            [/Linux/, 'Linux'],
        ]),
    ]
        .filter(Boolean)
        .join(' · ');
}

/** What this person prepared in this browser, the newest first. */
export async function ownProfiles(
    profile: Pick<OfflineProfile, 'tenantId' | 'userId'>,
): Promise<OfflineProfileRow[]> {
    return (await listOfflineProfiles())
        .filter(
            (row) =>
                row.tenantId === profile.tenantId &&
                row.userId === profile.userId,
        )
        .sort((a, b) => b.updatedAt.localeCompare(a.updatedAt));
}

/** Whether the offline page itself is stored, so that it opens without a connection. */
export async function isPageStored(): Promise<boolean> {
    if (!('serviceWorker' in navigator)) return false;

    return (await caches.match('/offline-shell')) !== undefined;
}

/** The first message of a refusal. */
async function reason(response: Response): Promise<string> {
    const { message, errors } = (await response.json().catch(() => ({}))) as {
        message?: string;
        errors?: Record<string, string[]>;
    };

    return (
        Object.values(errors ?? {})[0]?.[0] ||
        message ||
        i18n.t('offline.prepareError')
    );
}

/** The page may be older than the sign-in; the cookie never is. */
function csrfHeader(): Record<string, string> {
    const cookie = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/)?.[1];
    if (cookie) return { 'X-XSRF-TOKEN': decodeURIComponent(cookie) };
    const token = document.querySelector<HTMLMetaElement>(
        'meta[name="csrf-token"]',
    )?.content;

    return token ? { 'X-CSRF-TOKEN': token } : {};
}

/** Saves a copy on this device, or puts a new one in the place of the old. */
export async function prepareDevice(
    profile: OfflineProfile,
    { classIds, name, pin }: { classIds: number[]; name: string; pin: string },
): Promise<void> {
    // One permission per person and browser. A second one would leave records
    // behind that were marked with the first and not sent yet.
    const own = await ownProfiles(profile);
    const deviceId = own[0]?.deviceId ?? crypto.randomUUID();
    const response = await fetch('/offline/enroll', {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            ...csrfHeader(),
        },
        body: JSON.stringify({
            device_id: deviceId,
            name: name.trim(),
            class_ids: classIds,
        }),
    }).catch(() => {
        throw new Error(i18n.t('offline.prepareError'));
    });
    if (!response.ok) throw new Error(await reason(response));

    const { deviceToken, snapshot, expiresAt } =
        (await response.json()) as Enrollment;
    await saveSyncCredential(deviceId, deviceToken);
    await saveOfflineProfile(
        {
            key: profileKey(profile.tenantId, profile.userId, deviceId),
            tenantId: profile.tenantId,
            userId: profile.userId,
            deviceId,
            tenantName: profile.tenantName,
            role: profile.role,
            locale: profile.locale,
            students: snapshot.students.length + snapshot.children.length,
            expiresAt,
        },
        pin,
        { snapshot },
    );
    for (const old of own.slice(1)) {
        await adoptUnsent(old.deviceId, deviceId);
        await deleteDeviceData(old);
    }
    // Otherwise the browser may clear marks that wait here when its room gets short.
    await navigator.storage?.persist?.().catch(() => false);
}

export type CopyAnswer =
    | { state: 'fresh'; snapshot: OfflineSnapshot; expiresAt: string }
    /** Not signed in, or as somebody else. */
    | { state: 'signIn' }
    /** Taken off the list, or its time is over. */
    | { state: 'gone' }
    | { state: 'failed' };

/** Asks for a newer copy. That needs the sign-in of the person who prepared the device. */
export async function fetchCopy(deviceId: string): Promise<CopyAnswer> {
    try {
        const response = await fetch(`/offline/devices/${deviceId}/copy`, {
            credentials: 'same-origin',
            headers: { Accept: 'application/json' },
        });
        if (response.status === 410) return { state: 'gone' };
        if ([401, 403, 404, 409].includes(response.status))
            return { state: 'signIn' };
        if (!response.ok || response.redirected) return { state: 'failed' };
        const { snapshot, expiresAt } = (await response.json()) as Enrollment;

        return { state: 'fresh', snapshot, expiresAt };
    } catch {
        return { state: 'failed' };
    }
}

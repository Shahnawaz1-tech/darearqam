import i18n from '@/i18n';
import { isFinal } from '@/lib/offline-attendance';

export type OfflineStudent = {
    id: number;
    name: string;
    rollNumber: string | null;
    admissionNumber: string | null;
    classId: number | null;
    sectionId?: number | null;
    className?: string | null;
    sectionName?: string | null;
};
export type OfflineClass = {
    id: number;
    name: string;
    /** Days off by date, with the name of the holiday or "" for the weekly one. */
    daysOff?: Record<string, string>;
};
export type OfflineRecord = {
    studentId: number;
    classId: number;
    date: string;
    session: string;
    status: string;
};
export type OfflineSnapshot = {
    tenantId: number;
    tenantName: string;
    userId: number;
    userName?: string;
    /** The language its reader uses, when the copy was made. */
    locale?: 'en' | 'ur' | 'ar';
    role: string;
    timezone: string;
    syncedAt: string;
    /** How many days before today can still be marked. */
    daysBack?: number;
    /** Nothing can be marked on a day off. */
    closesDaysOff?: boolean;
    /** Missing in copies from before the attendance settings. */
    sessions?: {
        key: string;
        name: string;
        starts?: string | null;
        ends?: string | null;
        class_ids: number[];
        /** Missing in copies from before a session could be for a section. */
        section_ids?: number[];
        section_classes?: number[];
    }[];
    sessionNames?: Record<string, string>;
    leave?: { studentId: number; from: string; to: string }[];
    classes: OfflineClass[];
    students: OfflineStudent[];
    attendance: OfflineRecord[];
    children: (OfflineStudent & {
        attendance: { date: string; session: string; status: string }[];
    })[];
};
export type PendingAttendance = {
    operation_id: string;
    student_id: number;
    class_id: number;
    date: string;
    session: string;
    status: string;
    client_recorded_at: string;
};
/** A record on this device with what is known about its sending. */
export type QueuedAttendance = PendingAttendance & {
    result?: { status: string; detail: string };
    /** The last sending failed on the way; it is tried again. */
    lastError?: string;
};
export type Enrollment = {
    deviceToken: string;
    snapshot: OfflineSnapshot;
    expiresAt: string;
};
export type OfflineProfileRow = {
    key: string;
    tenantId: number;
    userId: number;
    deviceId: string;
    tenantName: string;
    role: string;
    expiresAt: string;
    locale: 'en' | 'ur' | 'ar';
    salt: string;
    iv: string;
    ciphertext: string;
    updatedAt: string;
    /** For the page that prepares devices, which does not know the PIN. */
    students?: number;
};
type SyncCredential = {
    deviceId: string;
    key: CryptoKey;
    iv: string;
    ciphertext: string;
};
type OutboxRow = {
    id: string;
    deviceId: string;
    key: CryptoKey;
    iv: string;
    ciphertext: string;
    result?: { status: string; detail: string };
    lastError?: string;
    createdAt: string;
};

const DB_NAME = 'dar-e-arqam-offline';
const DB_VERSION = 1;

/** Tells every open page of this browser that something on the device changed. */
const changes =
    typeof BroadcastChannel === 'undefined'
        ? null
        : new BroadcastChannel('dar-e-arqam-offline');
const listeners = new Set<() => void>();

function changed(): void {
    changes?.postMessage('changed');
    listeners.forEach((listener) => listener());
}

/** Runs when this page, another one or the service worker changed something. */
export function onOfflineChange(listener: () => void): () => void {
    const fromWorker = (event: MessageEvent<{ type?: string } | null>) => {
        if (event.data?.type === 'OFFLINE_ATTENDANCE_SYNCED') listener();
    };
    listeners.add(listener);
    changes?.addEventListener('message', listener);
    navigator.serviceWorker?.addEventListener('message', fromWorker);

    return () => {
        listeners.delete(listener);
        changes?.removeEventListener('message', listener);
        navigator.serviceWorker?.removeEventListener('message', fromWorker);
    };
}

/** Attendance could not be sent. Some reasons do not pass by waiting. */
export class SyncError extends Error {
    constructor(
        message: string,
        readonly isLasting: boolean,
        options?: ErrorOptions,
    ) {
        super(message, options);
    }
}

function openDatabase(): Promise<IDBDatabase> {
    return new Promise((resolve, reject) => {
        const request = indexedDB.open(DB_NAME, DB_VERSION);
        request.onupgradeneeded = () => {
            const db = request.result;
            db.createObjectStore('profiles', { keyPath: 'key' });
            db.createObjectStore('syncCredentials', { keyPath: 'deviceId' });
            const outbox = db.createObjectStore('outbox', { keyPath: 'id' });
            outbox.createIndex('deviceId', 'deviceId', { unique: false });
        };
        request.onsuccess = () => resolve(request.result);
        request.onerror = () =>
            reject(
                request.error ?? new Error(i18n.t('offline.error.open')),
            );
    });
}

function requestResult<T>(request: IDBRequest<T>): Promise<T> {
    return new Promise((resolve, reject) => {
        request.onsuccess = () => resolve(request.result);
        request.onerror = () =>
            reject(
                request.error ?? new Error(i18n.t('offline.error.request')),
            );
    });
}

async function withStore<T>(
    name: string,
    mode: IDBTransactionMode,
    work: (store: IDBObjectStore) => IDBRequest<T>,
): Promise<T> {
    const db = await openDatabase();
    try {
        const transaction = db.transaction(name, mode);
        const completed = new Promise<void>((resolve, reject) => {
            transaction.oncomplete = () => resolve();
            transaction.onerror = () =>
                reject(
                    transaction.error ??
                        new Error(i18n.t('offline.error.transaction')),
                );
            transaction.onabort = () =>
                reject(
                    transaction.error ??
                        new Error(i18n.t('offline.error.cancelled')),
                );
        });
        const result = await requestResult(work(transaction.objectStore(name)));
        await completed;
        return result;
    } finally {
        db.close();
    }
}

function toBase64(bytes: Uint8Array): string {
    let binary = '';
    for (let offset = 0; offset < bytes.length; offset += 0x8000)
        binary += String.fromCharCode(
            ...bytes.subarray(offset, offset + 0x8000),
        );
    return btoa(binary);
}

function fromBase64(value: string): Uint8Array<ArrayBuffer> {
    return Uint8Array.from(atob(value), (character) => character.charCodeAt(0));
}

async function derivePinKey(
    pin: string,
    salt: Uint8Array<ArrayBuffer>,
): Promise<CryptoKey> {
    const material = await crypto.subtle.importKey(
        'raw',
        new TextEncoder().encode(pin),
        'PBKDF2',
        false,
        ['deriveKey'],
    );
    return crypto.subtle.deriveKey(
        { name: 'PBKDF2', salt, iterations: 310_000, hash: 'SHA-256' },
        material,
        { name: 'AES-GCM', length: 256 },
        false,
        ['encrypt', 'decrypt'],
    );
}

async function encryptJson(
    key: CryptoKey,
    value: unknown,
): Promise<{ iv: string; ciphertext: string }> {
    const iv = crypto.getRandomValues(new Uint8Array(12));
    const ciphertext = await crypto.subtle.encrypt(
        { name: 'AES-GCM', iv },
        key,
        new TextEncoder().encode(JSON.stringify(value)),
    );
    return {
        iv: toBase64(iv),
        ciphertext: toBase64(new Uint8Array(ciphertext)),
    };
}

async function decryptJson<T>(
    key: CryptoKey,
    iv: string,
    ciphertext: string,
): Promise<T> {
    const plaintext = await crypto.subtle.decrypt(
        { name: 'AES-GCM', iv: fromBase64(iv) },
        key,
        fromBase64(ciphertext),
    );
    return JSON.parse(new TextDecoder().decode(plaintext)) as T;
}

export function profileKey(
    tenantId: number,
    userId: number,
    deviceId: string,
): string {
    return `${tenantId}:${userId}:${deviceId}`;
}

export async function saveOfflineProfile(
    meta: Omit<OfflineProfileRow, 'salt' | 'iv' | 'ciphertext' | 'updatedAt'>,
    pin: string,
    vault: { snapshot: OfflineSnapshot },
): Promise<OfflineProfileRow> {
    const salt = crypto.getRandomValues(new Uint8Array(16));
    const key = await derivePinKey(pin, salt);
    const encrypted = await encryptJson(key, vault);
    const row: OfflineProfileRow = {
        ...meta,
        salt: toBase64(salt),
        ...encrypted,
        updatedAt: new Date().toISOString(),
    };
    await withStore('profiles', 'readwrite', (store) => store.put(row));
    changed();
    return row;
}

/** Opens the copy with the PIN. The key is for `renewOfflineProfile`; it cannot be read out. */
export async function unlockOfflineProfile(
    row: OfflineProfileRow,
    pin: string,
): Promise<{ key: CryptoKey; snapshot: OfflineSnapshot }> {
    const key = await derivePinKey(pin, fromBase64(row.salt));
    const { snapshot } = await decryptJson<{ snapshot: OfflineSnapshot }>(
        key,
        row.iv,
        row.ciphertext,
    );

    return { key, snapshot };
}

/** Puts a newer copy in the place of the one that is open. */
export async function renewOfflineProfile(
    row: OfflineProfileRow,
    key: CryptoKey,
    snapshot: OfflineSnapshot,
    expiresAt: string,
): Promise<OfflineProfileRow> {
    const renewed: OfflineProfileRow = {
        ...row,
        ...(await encryptJson(key, { snapshot })),
        tenantName: snapshot.tenantName,
        role: snapshot.role,
        locale: snapshot.locale ?? row.locale,
        students: snapshot.students.length + snapshot.children.length,
        expiresAt,
        updatedAt: new Date().toISOString(),
    };
    // Prepared again with another PIN in the meantime: that one stays.
    const stored = (await withStore('profiles', 'readonly', (store) =>
        store.get(row.key),
    )) as OfflineProfileRow | undefined;
    if (stored?.salt !== row.salt) return row;
    await withStore('profiles', 'readwrite', (store) => store.put(renewed));
    changed();

    return renewed;
}

export async function listOfflineProfiles(): Promise<OfflineProfileRow[]> {
    return withStore('profiles', 'readonly', (store) => store.getAll());
}

export async function removeOfflineProfile(key: string): Promise<void> {
    await withStore('profiles', 'readwrite', (store) => store.delete(key));
}

export async function saveSyncCredential(
    deviceId: string,
    deviceToken: string,
): Promise<void> {
    const key = await crypto.subtle.generateKey(
        { name: 'AES-GCM', length: 256 },
        false,
        ['encrypt', 'decrypt'],
    );
    const encrypted = await encryptJson(key, { deviceToken });
    const row: SyncCredential = { deviceId, key, ...encrypted };
    await withStore('syncCredentials', 'readwrite', (store) => store.put(row));
}

async function rowsOf(deviceId: string): Promise<OutboxRow[]> {
    return (await withStore('outbox', 'readonly', (store) =>
        store.index('deviceId').getAll(deviceId),
    )) as OutboxRow[];
}

/** Several changes of the outbox that happen together or not at all. */
async function changeOutbox(
    work: (store: IDBObjectStore) => void,
): Promise<void> {
    const db = await openDatabase();
    try {
        const transaction = db.transaction('outbox', 'readwrite');
        const completed = new Promise<void>((resolve, reject) => {
            transaction.oncomplete = () => resolve();
            transaction.onerror = () => reject(transaction.error);
            transaction.onabort = () => reject(transaction.error);
        });
        work(transaction.objectStore('outbox'));
        await completed;
    } finally {
        db.close();
    }
    changed();
}

/** Keeps records until they can be sent. `replaces` are the unsent ones they correct. */
export async function enqueueOfflineAttendance(
    deviceId: string,
    operations: PendingAttendance[],
    replaces: string[] = [],
): Promise<void> {
    const credential = (await withStore(
        'syncCredentials',
        'readonly',
        (store) => store.get(deviceId),
    )) as SyncCredential | undefined;
    if (!credential) throw new Error(i18n.t('offline.error.deviceKey'));
    const rows = await Promise.all(
        operations.map(async (operation): Promise<OutboxRow> => ({
            id: operation.operation_id,
            deviceId,
            key: credential.key,
            ...(await encryptJson(credential.key, operation)),
            createdAt: new Date().toISOString(),
        })),
    );
    await changeOutbox((store) => {
        replaces.forEach((id) => store.delete(id));
        rows.forEach((row) => store.put(row));
    });
    if (!navigator.onLine) await sendLater();
}

/** Asks the browser to send when there is a connection, also with this page closed. Not every browser can. */
export async function sendLater(): Promise<void> {
    const registration = (await navigator.serviceWorker
        ?.getRegistration()
        .catch(() => undefined)) as
        | (ServiceWorkerRegistration & {
              sync?: { register: (tag: string) => Promise<void> };
          })
        | undefined;
    await registration?.sync
        ?.register('dar-e-arqam-attendance-sync')
        .catch(() => undefined);
}

/** Takes records off the list. One that the madrasa took in stays, whatever is asked. */
export async function removeQueued(
    deviceId: string,
    ids: string[],
): Promise<void> {
    const rows = (await rowsOf(deviceId)).filter(
        (row) => ids.includes(row.id) && row.result?.status !== 'accepted',
    );
    if (rows.length > 0)
        await changeOutbox((store) =>
            rows.forEach((row) => store.delete(row.id)),
        );
}

export async function pendingOfflineAttendance(
    deviceId: string,
): Promise<QueuedAttendance[]> {
    const output = await Promise.all(
        (await rowsOf(deviceId)).map(
            async (row): Promise<QueuedAttendance> => ({
                ...(await decryptJson<PendingAttendance>(
                    row.key,
                    row.iv,
                    row.ciphertext,
                )),
                result: row.result,
                lastError: row.lastError,
            }),
        ),
    );

    return output.sort((a, b) =>
        a.client_recorded_at.localeCompare(b.client_recorded_at),
    );
}

/** How many records the madrasa does not have yet, and how many it did not take. */
export async function countQueue(
    deviceId: string,
): Promise<{ waiting: number; refused: number }> {
    const rows = await rowsOf(deviceId);

    return {
        waiting: rows.filter((row) => !row.result).length,
        refused: rows.filter(
            (row) => row.result && row.result.status !== 'accepted',
        ).length,
    };
}

/**
 * Sends everything that waits, fifty at a time. Every record keeps its number,
 * so one that arrived without us hearing of it is not saved twice.
 */
export async function syncOfflineAttendance(deviceId: string): Promise<{
    results: { operationId: string; status: string; detail: string }[];
}> {
    const credential = (await withStore(
        'syncCredentials',
        'readonly',
        (store) => store.get(deviceId),
    )) as SyncCredential | undefined;
    if (!credential) throw new SyncError(i18n.t('offline.error.syncKey'), true);
    const { deviceToken } = await decryptJson<{ deviceToken: string }>(
        credential.key,
        credential.iv,
        credential.ciphertext,
    );
    const waiting = (await rowsOf(deviceId)).filter((row) => !row.result);
    const results: { operationId: string; status: string; detail: string }[] =
        [];
    for (let start = 0; start < waiting.length; start += 50) {
        const rows = waiting.slice(start, start + 50);
        let answers: typeof results;
        try {
            answers = await send(deviceToken, rows);
        } catch (caught) {
            const lastError =
                caught instanceof Error
                    ? caught.message
                    : i18n.t('offline.error.sync');
            await changeOutbox((store) =>
                waiting
                    .slice(start)
                    .forEach((row) => note(store, { ...row, lastError })),
            );
            throw new SyncError(
                lastError,
                caught instanceof SyncError && caught.isLasting,
                { cause: caught },
            );
        }
        const byId = new Map(answers.map((item) => [item.operationId, item]));
        await changeOutbox((store) => {
            for (const row of rows) {
                const answer = byId.get(row.id);
                // Anything else means the server is still busy with it.
                if (answer && isFinal(answer.status))
                    note(store, {
                        ...row,
                        lastError: undefined,
                        result: {
                            status: answer.status,
                            detail: answer.detail,
                        },
                    });
            }
        });
        results.push(...answers);
    }

    return { results };
}

/** Writes down what became of a record, unless it was taken back or answered in the meantime. */
function note(store: IDBObjectStore, row: OutboxRow): void {
    const kept = store.get(row.id);
    kept.onsuccess = () => {
        const now = kept.result as OutboxRow | undefined;
        if (now && !now.result) store.put(row);
    };
}

async function send(
    deviceToken: string,
    rows: OutboxRow[],
): Promise<{ operationId: string; status: string; detail: string }[]> {
    const operations = await Promise.all(
        rows.map((row) =>
            decryptJson<PendingAttendance>(row.key, row.iv, row.ciphertext),
        ),
    );
    const response = await fetch('/api/offline/sync', {
        method: 'POST',
        credentials: 'omit',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
        },
        body: JSON.stringify({ device_token: deviceToken, operations }),
    }).catch(() => {
        throw new SyncError(i18n.t('offline.error.sync'), false);
    });
    if (response.status === 401 || response.status === 403)
        throw new SyncError(i18n.t('offline.error.expired'), true);
    if (response.status === 423) {
        const { message } = (await response.json().catch(() => ({}))) as {
            message?: string;
        };
        throw new SyncError(message || i18n.t('offline.error.sync'), true);
    }
    if (!response.ok)
        throw new SyncError(i18n.t('offline.error.sync'), false);
    const payload = (await response.json()) as {
        results: { operationId: string; status: string; detail: string }[];
    };

    return payload.results;
}

/** A new device permission takes over what older ones of the same person had not sent. */
export async function adoptUnsent(from: string, to: string): Promise<void> {
    const rows = (await rowsOf(from)).filter((row) => !row.result);
    if (rows.length > 0)
        await changeOutbox((store) =>
            rows.forEach((row) => store.put({ ...row, deviceId: to })),
        );
}

/** Takes answered records off the list. */
export async function clearFinishedOfflineAttendance(
    deviceId: string,
    ids: string[],
): Promise<void> {
    const rows = (await rowsOf(deviceId)).filter(
        (row) => row.result && ids.includes(row.id),
    );
    await changeOutbox((store) => rows.forEach((row) => store.delete(row.id)));
}

export async function deleteDeviceData(profile: {
    key: string;
    deviceId: string;
}): Promise<void> {
    const rows = await rowsOf(profile.deviceId);
    await removeOfflineProfile(profile.key);
    const db = await openDatabase();
    try {
        const transaction = db.transaction(
            ['syncCredentials', 'outbox'],
            'readwrite',
        );
        const completed = new Promise<void>((resolve, reject) => {
            transaction.oncomplete = () => resolve();
            transaction.onerror = () => reject(transaction.error);
        });
        transaction.objectStore('syncCredentials').delete(profile.deviceId);
        rows.forEach((row) => transaction.objectStore('outbox').delete(row.id));
        await completed;
    } finally {
        db.close();
    }
    changed();
}

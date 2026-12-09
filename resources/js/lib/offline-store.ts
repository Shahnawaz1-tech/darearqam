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
export type OfflineClass = { id: number; name: string };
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
    role: string;
    timezone: string;
    syncedAt: string;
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
    createdAt: string;
};

const DB_NAME = 'dar-e-arqam-offline';
const DB_VERSION = 1;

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
                request.error ?? new Error('Could not open offline storage.'),
            );
    });
}

function requestResult<T>(request: IDBRequest<T>): Promise<T> {
    return new Promise((resolve, reject) => {
        request.onsuccess = () => resolve(request.result);
        request.onerror = () =>
            reject(
                request.error ?? new Error('Offline storage request failed.'),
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
                        new Error('Offline storage transaction failed.'),
                );
            transaction.onabort = () =>
                reject(
                    transaction.error ??
                        new Error('Offline storage transaction was cancelled.'),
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
    return row;
}

export async function unlockOfflineProfile(
    row: OfflineProfileRow,
    pin: string,
): Promise<{ snapshot: OfflineSnapshot }> {
    const key = await derivePinKey(pin, fromBase64(row.salt));
    return decryptJson(key, row.iv, row.ciphertext);
}

export async function updateOfflineProfile(
    row: OfflineProfileRow,
    pin: string,
    vault: { snapshot: OfflineSnapshot },
): Promise<OfflineProfileRow> {
    const key = await derivePinKey(pin, fromBase64(row.salt));
    const encrypted = await encryptJson(key, vault);
    const updated = {
        ...row,
        ...encrypted,
        updatedAt: new Date().toISOString(),
    };
    await withStore('profiles', 'readwrite', (store) => store.put(updated));
    return updated;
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

export async function enqueueOfflineAttendance(
    deviceId: string,
    operation: PendingAttendance,
): Promise<void> {
    const credential = (await withStore(
        'syncCredentials',
        'readonly',
        (store) => store.get(deviceId),
    )) as SyncCredential | undefined;
    if (!credential)
        throw new Error(
            'The offline device key is missing. Prepare offline access again while online.',
        );
    const encrypted = await encryptJson(credential.key, operation);
    const row: OutboxRow = {
        id: operation.operation_id,
        deviceId,
        key: credential.key,
        ...encrypted,
        createdAt: new Date().toISOString(),
    };
    await withStore('outbox', 'readwrite', (store) => store.put(row));
    if ('serviceWorker' in navigator) {
        const registration = await navigator.serviceWorker.ready.catch(
            () => null,
        );
        const sync = registration as
            | (ServiceWorkerRegistration & {
                  sync?: { register: (tag: string) => Promise<void> };
              })
            | null;
        await sync?.sync
            ?.register('dar-e-arqam-attendance-sync')
            .catch(() => undefined);
    }
}

export async function pendingOfflineAttendance(
    deviceId: string,
): Promise<
    (PendingAttendance & { result?: { status: string; detail: string } })[]
> {
    const rows = (await withStore('outbox', 'readonly', (store) =>
        store.index('deviceId').getAll(deviceId),
    )) as OutboxRow[];
    const output: (PendingAttendance & {
        result?: { status: string; detail: string };
    })[] = [];
    for (const row of rows)
        output.push({
            ...(await decryptJson<PendingAttendance>(
                row.key,
                row.iv,
                row.ciphertext,
            )),
            result: row.result,
        });
    return output.sort((a, b) =>
        a.client_recorded_at.localeCompare(b.client_recorded_at),
    );
}

export async function syncOfflineAttendance(deviceId: string): Promise<{
    results: { operationId: string; status: string; detail: string }[];
}> {
    const credential = (await withStore(
        'syncCredentials',
        'readonly',
        (store) => store.get(deviceId),
    )) as SyncCredential | undefined;
    if (!credential)
        throw new Error('No offline sync key is available for this device.');
    const { deviceToken } = await decryptJson<{ deviceToken: string }>(
        credential.key,
        credential.iv,
        credential.ciphertext,
    );
    const rows = (await withStore('outbox', 'readonly', (store) =>
        store.index('deviceId').getAll(deviceId),
    )) as OutboxRow[];
    const pending: OutboxRow[] = [];
    for (const row of rows) if (!row.result) pending.push(row);
    const operations = await Promise.all(
        pending
            .slice(0, 50)
            .map((row) =>
                decryptJson<PendingAttendance>(row.key, row.iv, row.ciphertext),
            ),
    );
    if (operations.length === 0) return { results: [] };
    const response = await fetch('/api/offline/sync', {
        method: 'POST',
        credentials: 'omit',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
        },
        body: JSON.stringify({ device_token: deviceToken, operations }),
    });
    if (!response.ok) {
        if (response.status === 401 || response.status === 403)
            throw new Error(
                'Offline access expired or was revoked. Reconnect and prepare offline data again.',
            );
        throw new Error(
            'Sync could not finish. Your attendance remains saved on this device and will retry.',
        );
    }
    const payload = (await response.json()) as {
        results: { operationId: string; status: string; detail: string }[];
    };
    const resultMap = new Map(
        payload.results.map((result) => [result.operationId, result]),
    );
    const db = await openDatabase();
    try {
        const transaction = db.transaction('outbox', 'readwrite');
        const completed = new Promise<void>((resolve, reject) => {
            transaction.oncomplete = () => resolve();
            transaction.onerror = () => reject(transaction.error);
        });
        const store = transaction.objectStore('outbox');
        for (const row of pending) {
            const result = resultMap.get(row.id);
            if (result)
                store.put({
                    ...row,
                    result: { status: result.status, detail: result.detail },
                });
        }
        await completed;
    } finally {
        db.close();
    }
    return payload;
}

export async function clearSyncedOfflineAttendance(
    deviceId: string,
): Promise<void> {
    const rows = (await withStore('outbox', 'readonly', (store) =>
        store.index('deviceId').getAll(deviceId),
    )) as OutboxRow[];
    const db = await openDatabase();
    try {
        const transaction = db.transaction('outbox', 'readwrite');
        const store = transaction.objectStore('outbox');
        rows.filter((row) => row.result?.status === 'accepted').forEach((row) =>
            store.delete(row.id),
        );
        await new Promise<void>((resolve, reject) => {
            transaction.oncomplete = () => resolve();
            transaction.onerror = () => reject(transaction.error);
        });
    } finally {
        db.close();
    }
}

export async function clearFinishedOfflineAttendance(
    deviceId: string,
): Promise<void> {
    const rows = (await withStore('outbox', 'readonly', (store) =>
        store.index('deviceId').getAll(deviceId),
    )) as OutboxRow[];
    const db = await openDatabase();
    try {
        const transaction = db.transaction('outbox', 'readwrite');
        const completed = new Promise<void>((resolve, reject) => {
            transaction.oncomplete = () => resolve();
            transaction.onerror = () => reject(transaction.error);
        });
        const store = transaction.objectStore('outbox');
        rows.filter((row) => Boolean(row.result)).forEach((row) =>
            store.delete(row.id),
        );
        await completed;
    } finally {
        db.close();
    }
}

export async function deleteDeviceData(profile: {
    key: string;
    deviceId: string;
}): Promise<void> {
    const rows = (await withStore('outbox', 'readonly', (store) =>
        store.index('deviceId').getAll(profile.deviceId),
    )) as OutboxRow[];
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
}

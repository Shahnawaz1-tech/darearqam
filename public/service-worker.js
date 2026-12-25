const CACHE_PREFIX = 'dar-e-arqam-static-';
const CACHE_NAME = `${CACHE_PREFIX}v3`;
const OFFLINE_SHELL = '/offline-shell';

self.addEventListener('install', (event) => {
    event.waitUntil(
        (async () => {
            const cache = await caches.open(CACHE_NAME);
            const response = await fetch(OFFLINE_SHELL, { cache: 'reload' });
            if (!response.ok)
                throw new Error('Could not cache the offline shell.');
            const html = await response.clone().text();
            await cache.put(OFFLINE_SHELL, response);
            const assets = [
                ...html.matchAll(/(?:src|href)="(\/build\/assets\/[^"?#]+)/g),
            ].map((match) => match[1]);
            await cache.addAll([
                '/manifest.webmanifest',
                '/pwa-icon-192.png',
                '/pwa-icon-512.png',
                '/pwa-icon-maskable-512.png',
                ...assets,
            ]);
        })(),
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        (async () => {
            const keys = await caches.keys();
            await Promise.all(
                keys
                    .filter(
                        (key) =>
                            key.startsWith(CACHE_PREFIX) && key !== CACHE_NAME,
                    )
                    .map((key) => caches.delete(key)),
            );
            await self.clients.claim();
            const clients = await self.clients.matchAll({
                type: 'window',
                includeUncontrolled: true,
            });
            clients.forEach((client) =>
                client.postMessage({ type: 'PWA_UPDATED' }),
            );
        })(),
    );
});

self.addEventListener('message', (event) => {
    if (event.data?.type === 'ACTIVATE_UPDATE') self.skipWaiting();
    if (event.data?.type === 'SYNC_ATTENDANCE')
        event.waitUntil(syncOfflineAttendance());
});

self.addEventListener('sync', (event) => {
    if (event.tag === 'dar-e-arqam-attendance-sync')
        event.waitUntil(syncOfflineAttendance());
});

function openOfflineDatabase() {
    return new Promise((resolve, reject) => {
        const request = indexedDB.open('dar-e-arqam-offline', 1);
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error);
    });
}

function fromBase64(value) {
    return Uint8Array.from(atob(value), (character) => character.charCodeAt(0));
}

async function decryptJson(key, iv, ciphertext) {
    const bytes = await crypto.subtle.decrypt(
        { name: 'AES-GCM', iv: fromBase64(iv) },
        key,
        fromBase64(ciphertext),
    );
    return JSON.parse(new TextDecoder().decode(bytes));
}

async function syncOfflineAttendance() {
    const db = await openOfflineDatabase();
    try {
        const credentials = await new Promise((resolve, reject) => {
            const transaction = db.transaction('syncCredentials', 'readonly');
            const request = transaction.objectStore('syncCredentials').getAll();
            request.onsuccess = () => resolve(request.result);
            request.onerror = () => reject(request.error);
        });
        let didWork = false;
        let isLeft = false;
        for (const credential of credentials) {
            const rows = await new Promise((resolve, reject) => {
                const transaction = db.transaction('outbox', 'readonly');
                const request = transaction
                    .objectStore('outbox')
                    .index('deviceId')
                    .getAll(credential.deviceId);
                request.onsuccess = () => resolve(request.result);
                request.onerror = () => reject(request.error);
            });
            const pending = rows.filter((row) => !row.result).slice(0, 50);
            if (!pending.length) continue;
            const { deviceToken } = await decryptJson(
                credential.key,
                credential.iv,
                credential.ciphertext,
            );
            const operations = await Promise.all(
                pending.map((row) =>
                    decryptJson(row.key, row.iv, row.ciphertext),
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
            });
            if (!response.ok) {
                // An expired or revoked device stays refused; anything else may pass.
                if (response.status !== 401 && response.status !== 403)
                    isLeft = true;
                continue;
            }
            const payload = await response.json();
            const byId = new Map(
                payload.results.map((result) => [result.operationId, result]),
            );
            await new Promise((resolve, reject) => {
                const transaction = db.transaction('outbox', 'readwrite');
                for (const row of pending) {
                    const result = byId.get(row.id);
                    // Another answer means the server is still busy with it.
                    if (
                        result &&
                        ['accepted', 'conflict', 'rejected'].includes(
                            result.status,
                        )
                    )
                        transaction.objectStore('outbox').put({
                            ...row,
                            lastError: undefined,
                            result: {
                                status: result.status,
                                detail: result.detail,
                            },
                        });
                }
                transaction.oncomplete = resolve;
                transaction.onerror = () => reject(transaction.error);
            });
            didWork = true;
            if (rows.filter((row) => !row.result).length > pending.length)
                isLeft = true;
        }
        if (didWork) {
            const clients = await self.clients.matchAll({
                type: 'window',
                includeUncontrolled: true,
            });
            clients.forEach((client) =>
                client.postMessage({ type: 'OFFLINE_ATTENDANCE_SYNCED' }),
            );
        }
        // The browser calls again later when this fails.
        if (isLeft) throw new Error('Some attendance is still waiting.');
    } finally {
        db.close();
    }
}

self.addEventListener('fetch', (event) => {
    const request = event.request;
    const url = new URL(request.url);
    if (request.method !== 'GET' || url.origin !== self.location.origin) return;

    if (request.mode === 'navigate') {
        event.respondWith(
            fetch(request).catch(
                async () =>
                    (await caches.match(OFFLINE_SHELL)) ?? Response.error(),
            ),
        );
        return;
    }

    if (
        url.pathname.startsWith('/build/assets/') ||
        url.pathname.startsWith('/pwa-icon-') ||
        url.pathname === '/manifest.webmanifest'
    ) {
        event.respondWith(
            (async () => {
                const cached = await caches.match(request);
                if (cached) return cached;
                const response = await fetch(request);
                if (response.ok && response.type === 'basic') {
                    const cache = await caches.open(CACHE_NAME);
                    await cache.put(request, response.clone());
                }
                return response;
            })(),
        );
    }
});

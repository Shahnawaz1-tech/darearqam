import { useEffect, useState } from 'react';
import { Download, RefreshCw, WifiOff, X } from 'lucide-react';
import { Button } from '@/components/ui/button';
import i18n from '@/i18n';

type InstallPrompt = Event & {
    prompt: () => Promise<void>;
    userChoice: Promise<{ outcome: 'accepted' | 'dismissed' }>;
};

export function PwaRuntime() {
    const [installPrompt, setInstallPrompt] = useState<InstallPrompt | null>(
        null,
    );
    const [registration, setRegistration] =
        useState<ServiceWorkerRegistration | null>(null);
    const [updateReady, setUpdateReady] = useState(false);
    const [offline, setOffline] = useState(
        typeof navigator !== 'undefined' && !navigator.onLine,
    );

    useEffect(() => {
        const online = () => setOffline(false);
        const offlineNow = () => setOffline(true);
        const installable = (event: Event) => {
            event.preventDefault();
            setInstallPrompt(event as InstallPrompt);
        };
        window.addEventListener('online', online);
        window.addEventListener('offline', offlineNow);
        window.addEventListener('beforeinstallprompt', installable);

        if (import.meta.env.PROD && 'serviceWorker' in navigator) {
            navigator.serviceWorker
                .register('/service-worker.js', { scope: '/' })
                .then((activeRegistration) => {
                    setRegistration(activeRegistration);
                    if (activeRegistration.waiting) setUpdateReady(true);
                    activeRegistration.addEventListener('updatefound', () => {
                        const worker = activeRegistration.installing;
                        worker?.addEventListener('statechange', () => {
                            if (
                                worker.state === 'installed' &&
                                navigator.serviceWorker.controller
                            )
                                setUpdateReady(true);
                        });
                    });
                    void activeRegistration.update().catch(() => undefined);
                })
                .catch(() => undefined);
        }
        const message = (event: MessageEvent) => {
            if (event.data?.type === 'PWA_UPDATED') setUpdateReady(false);
        };
        // The first one takes over quietly: a reload would throw away what is being typed.
        let hadWorker = Boolean(navigator.serviceWorker?.controller);
        const controllerChanged = () => {
            if (hadWorker) window.location.reload();
            hadWorker = true;
        };
        navigator.serviceWorker?.addEventListener('message', message);
        navigator.serviceWorker?.addEventListener(
            'controllerchange',
            controllerChanged,
        );
        return () => {
            window.removeEventListener('online', online);
            window.removeEventListener('offline', offlineNow);
            window.removeEventListener('beforeinstallprompt', installable);
            navigator.serviceWorker?.removeEventListener('message', message);
            navigator.serviceWorker?.removeEventListener(
                'controllerchange',
                controllerChanged,
            );
        };
    }, []);

    async function install() {
        if (!installPrompt) return;
        await installPrompt.prompt();
        await installPrompt.userChoice;
        setInstallPrompt(null);
    }

    function update() {
        registration?.waiting?.postMessage({ type: 'ACTIVATE_UPDATE' });
    }

    if (!offline && !updateReady && !installPrompt) return null;
    return (
        <div className="fixed inset-x-3 bottom-[calc(4.9rem+env(safe-area-inset-bottom))] z-50 mx-auto flex max-w-xl flex-wrap items-center justify-between gap-3 rounded-2xl border border-border bg-card p-3 text-sm text-foreground shadow-xl md:bottom-4">
            <div className="flex min-w-0 items-center gap-2">
                {offline ? (
                    <WifiOff className="size-4 shrink-0 text-amber-700" />
                ) : updateReady ? (
                    <RefreshCw className="size-4 shrink-0 text-brand" />
                ) : (
                    <Download className="size-4 shrink-0 text-brand" />
                )}
                <span>
                    {offline
                        ? i18n.t('pwa.offlineNotice')
                        : updateReady
                          ? i18n.t('pwa.updateReady')
                          : i18n.t('pwa.installPrompt')}
                </span>
            </div>
            {updateReady ? (
                <Button size="sm" onClick={update}>
                    {i18n.t('pwa.update')}
                </Button>
            ) : installPrompt ? (
                <Button size="sm" onClick={() => void install()}>
                    {i18n.t('pwa.install')}
                </Button>
            ) : offline ? (
                <>
                    <a
                        href="/offline-shell"
                        className="text-xs font-semibold text-brand underline underline-offset-2"
                    >
                        {i18n.t('pwa.openOffline')}
                    </a>
                    <Button
                        size="icon"
                        variant="ghost"
                        aria-label={i18n.t('pwa.dismiss')}
                        onClick={() => setOffline(false)}
                    >
                        <X className="size-4" />
                    </Button>
                </>
            ) : null}
        </div>
    );
}

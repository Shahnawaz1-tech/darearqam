import { useEffect, useState } from 'react';
import { Download, RefreshCw, WifiOff, X } from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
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
    const [offlineNoticeDismissed, setOfflineNoticeDismissed] = useState(false);
    const [guideOpen, setGuideOpen] = useState(false);

    useEffect(() => {
        const online = () => {
            setOffline(false);
            setOfflineNoticeDismissed(false);
        };
        const offlineNow = () => {
            setOffline(true);
            setOfflineNoticeDismissed(false);
        };
        const installed = () => setInstallPrompt(null);
        const openGuide = () => setGuideOpen(true);
        const installable = (event: Event) => {
            event.preventDefault();
            setInstallPrompt(event as InstallPrompt);
        };
        window.addEventListener('online', online);
        window.addEventListener('offline', offlineNow);
        window.addEventListener('beforeinstallprompt', installable);
        window.addEventListener('appinstalled', installed);
        window.addEventListener('pwa:open-install-guide', openGuide);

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
            window.removeEventListener('appinstalled', installed);
            window.removeEventListener('pwa:open-install-guide', openGuide);
            navigator.serviceWorker?.removeEventListener('message', message);
            navigator.serviceWorker?.removeEventListener(
                'controllerchange',
                controllerChanged,
            );
        };
    }, []);

    async function install() {
        if (!installPrompt) return;
        try {
            await installPrompt.prompt();
            await installPrompt.userChoice;
        } finally {
            setInstallPrompt(null);
        }
    }

    function update() {
        registration?.waiting?.postMessage({ type: 'ACTIVATE_UPDATE' });
    }

    const showOffline = offline && !offlineNoticeDismissed;
    const showUpdate = !offline && updateReady;
    const showInstall = !offline && !showUpdate && Boolean(installPrompt);
    return (
        <>
            <Dialog open={guideOpen} onOpenChange={setGuideOpen}>
                <DialogContent className="max-h-[85svh] overflow-y-auto sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>{i18n.t('pwa.mobileTitle')}</DialogTitle>
                        <DialogDescription>
                            {i18n.t('pwa.mobileDescription')}
                        </DialogDescription>
                    </DialogHeader>
                    <div className="space-y-4 text-sm">
                        <div>
                            <p className="font-semibold">Android</p>
                            <p className="text-muted-foreground">
                                {i18n.t('pwa.androidSteps')}
                            </p>
                        </div>
                        <div>
                            <p className="font-semibold">iPhone / iPad</p>
                            <p className="text-muted-foreground">
                                {i18n.t('pwa.iosSteps')}
                            </p>
                        </div>
                        {showInstall && (
                            <Button
                                onClick={() => {
                                    setGuideOpen(false);
                                    void install().catch(() => undefined);
                                }}
                            >
                                {i18n.t('pwa.install')}
                            </Button>
                        )}
                    </div>
                </DialogContent>
            </Dialog>
            {(showOffline || showUpdate || showInstall) && (
                <div className="fixed inset-x-3 bottom-[calc(4.9rem+env(safe-area-inset-bottom))] z-50 mx-auto flex max-w-xl flex-wrap items-center justify-between gap-3 rounded-2xl border border-border bg-card p-3 text-sm text-foreground shadow-xl md:bottom-4">
                    <div className="flex min-w-0 items-center gap-2">
                        {showOffline ? (
                            <WifiOff className="size-4 shrink-0 text-amber-700" />
                        ) : showUpdate ? (
                            <RefreshCw className="size-4 shrink-0 text-brand" />
                        ) : (
                            <Download className="size-4 shrink-0 text-brand" />
                        )}
                        <span>
                            {showOffline
                                ? i18n.t('pwa.offlineNotice')
                                : showUpdate
                                  ? i18n.t('pwa.updateReady')
                                  : i18n.t('pwa.installPrompt')}
                        </span>
                    </div>
                    {showUpdate ? (
                        <Button size="sm" onClick={update}>
                            {i18n.t('pwa.update')}
                        </Button>
                    ) : showInstall ? (
                        <Button
                            size="sm"
                            onClick={() =>
                                void install().catch(() => undefined)
                            }
                        >
                            {i18n.t('pwa.install')}
                        </Button>
                    ) : showOffline ? (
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
                                onClick={() => setOfflineNoticeDismissed(true)}
                            >
                                <X className="size-4" />
                            </Button>
                        </>
                    ) : null}
                </div>
            )}
        </>
    );
}

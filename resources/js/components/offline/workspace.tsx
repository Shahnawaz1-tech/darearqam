import {
    CircleAlert,
    CloudOff,
    LayoutDashboard,
    Lock,
    LockKeyhole,
    RefreshCw,
    TriangleAlert,
    Wifi,
    WifiOff,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import { cardClass } from '@/components/exams/shared';
import { OwnRecords } from '@/components/offline/own-records';
import { Notice } from '@/components/offline/parts';
import { Empty, Register, type Place } from '@/components/offline/register';
import { SendingList } from '@/components/offline/sending-list';
import { Unlock } from '@/components/offline/unlock';
import { useOfflineWords } from '@/components/offline/words';
import { Button } from '@/components/ui/button';
import {
    useOfflineWorkspace,
    type OfflineWorkspace,
} from '@/hooks/use-offline-workspace';
import i18n from '@/i18n';
import type { OfflineProfileRow } from '@/lib/offline-store';

function speak(locale: OfflineProfileRow['locale']) {
    void i18n.changeLanguage(locale);
    document.documentElement.lang = locale;
    document.documentElement.dir = locale === 'en' ? 'ltr' : 'rtl';
}

/** The page that opens without a connection: first the PIN, then the saved copy. */
export function Workspace() {
    const work = useOfflineWorkspace();
    const { t } = useOfflineWords();
    const { support, profiles, opened } = work;
    const locale = opened?.profile.locale ?? profiles?.[0]?.locale;

    useEffect(() => {
        if (locale) speak(locale);
    }, [locale]);

    if (opened) return <Opened key={opened.profile.key} work={work} />;
    if (profiles && profiles.length > 0)
        return (
            <main className="offline-page p-3 sm:p-6">
                <Unlock
                    profiles={profiles}
                    working={work.working}
                    error={work.error}
                    onLanguage={speak}
                    onUnlock={(profile, pin) => void work.unlock(profile, pin)}
                />
            </main>
        );
    if (support === 'ok' && profiles === null && work.error === '') return null;

    return (
        <main className="offline-page p-3 sm:p-6">
            <section
                className={`${cardClass} mx-auto mt-[8svh] grid max-w-md justify-items-center gap-4 text-center sm:p-6`}
            >
                <span className="flex size-14 items-center justify-center rounded-2xl bg-iris-soft text-iris-ink">
                    {support === 'ok' ? (
                        <CloudOff aria-hidden="true" className="size-7" />
                    ) : (
                        <Lock aria-hidden="true" className="size-7" />
                    )}
                </span>
                <h1 className="text-xl font-bold">
                    {t(
                        support === 'ok'
                            ? 'offline.emptyTitle'
                            : support === 'insecure'
                              ? 'offline.insecureTitle'
                              : 'offline.unsupportedTitle',
                    )}
                </h1>
                <p className="text-sm text-muted-foreground">
                    {work.error ||
                        t(
                            support === 'ok'
                                ? 'offline.noProfiles'
                                : support === 'insecure'
                                  ? 'offline.insecureText'
                                  : 'offline.unsupportedText',
                        )}
                </p>
                <Button asChild className="h-11">
                    <a href="/offline/setup">{t('offline.goPrepare')}</a>
                </Button>
            </section>
        </main>
    );
}

function Opened({ work }: { work: OfflineWorkspace }) {
    const { profile, snapshot } = work.opened!;
    const { t, n, word, time } = useOfflineWords(snapshot.timezone);
    const [view, setView] = useState<'register' | 'sending'>('register');
    const [place, setPlace] = useState<Place>({
        classId: snapshot.classes[0]?.id ?? 0,
        date: '',
        session: '',
        search: '',
    });
    const { online, copy, canRecord } = work;
    const isFamily = ['student', 'parent'].includes(snapshot.role);
    const tab = (active: boolean) =>
        `inline-flex min-h-11 flex-1 items-center justify-center gap-2 rounded-lg px-4 text-sm font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-brand sm:flex-none ${active ? 'bg-brand text-white shadow-sm' : 'text-foreground-tertiary hover:bg-subtle hover:text-foreground'}`;

    return (
        <div className="offline-page min-h-svh">
            <header className="sticky top-0 z-20 border-b border-border bg-card/95 backdrop-blur">
                <div className="mx-auto flex w-full max-w-5xl items-center gap-3 px-3 py-2.5 sm:px-6">
                    <div className="min-w-0 flex-1">
                        <h1 className="truncate font-bold sm:text-lg">
                            <bdi>{snapshot.tenantName}</bdi>
                        </h1>
                        <p className="truncate text-xs text-muted-foreground">
                            {snapshot.userName && (
                                <>
                                    <bdi>{snapshot.userName}</bdi> ·{' '}
                                </>
                            )}
                            {word(snapshot.role)}
                        </p>
                    </div>
                    <span
                        role="status"
                        className={`inline-flex shrink-0 items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs font-semibold ${online ? 'border-success-border bg-success-soft text-success-ink' : 'border-warning-border bg-warning-soft text-warning-ink'}`}
                    >
                        {online ? (
                            <Wifi aria-hidden="true" className="size-3.5" />
                        ) : (
                            <WifiOff aria-hidden="true" className="size-3.5" />
                        )}
                        {t(online ? 'common.online' : 'offline.offline')}
                    </span>
                    {online && (
                        <Button
                            asChild
                            variant="outline"
                            className="h-11 max-sm:w-11 max-sm:px-0"
                        >
                            <a href="/dashboard">
                                <LayoutDashboard aria-hidden="true" />
                                <span className="max-sm:sr-only">
                                    {t('offline.fullSystem')}
                                </span>
                            </a>
                        </Button>
                    )}
                    <Button
                        type="button"
                        variant="outline"
                        className="h-11 max-sm:w-11 max-sm:px-0"
                        onClick={work.lock}
                    >
                        <LockKeyhole aria-hidden="true" />
                        <span className="max-sm:sr-only">
                            {t('offline.close')}
                        </span>
                    </Button>
                </div>
            </header>
            <main className="mx-auto grid w-full max-w-5xl min-w-0 gap-4 p-3 pb-8 sm:p-6">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    {canRecord && (
                        <nav
                            aria-label={t('offline.setupTitle')}
                            className="flex w-full gap-1 rounded-xl border border-border bg-card p-1 sm:w-auto"
                        >
                            <button
                                type="button"
                                aria-current={
                                    view === 'register' ? 'page' : undefined
                                }
                                className={tab(view === 'register')}
                                onClick={() => setView('register')}
                            >
                                {t('offline.register')}
                            </button>
                            <button
                                type="button"
                                aria-current={
                                    view === 'sending' ? 'page' : undefined
                                }
                                className={tab(view === 'sending')}
                                onClick={() => setView('sending')}
                            >
                                {t('offline.outbox')}
                                {work.waiting > 0 && (
                                    <span className="rounded-full bg-amber-400 px-2 py-0.5 text-xs font-bold text-amber-950">
                                        {n(work.waiting)}
                                    </span>
                                )}
                            </button>
                        </nav>
                    )}
                    <div className="flex min-w-0 flex-wrap items-center gap-x-2 text-xs text-muted-foreground">
                        <span>
                            {t('offline.copyFrom', {
                                time: time(snapshot.syncedAt),
                            })}
                        </span>
                        {online && copy !== 'signIn' && copy !== 'gone' && (
                            <Button
                                type="button"
                                size="sm"
                                variant="ghost"
                                className="max-sm:h-11"
                                disabled={copy === 'updating'}
                                onClick={() => void work.renew()}
                            >
                                <RefreshCw
                                    aria-hidden="true"
                                    className={
                                        copy === 'updating'
                                            ? 'motion-safe:animate-spin'
                                            : ''
                                    }
                                />
                                {t(
                                    copy === 'updating'
                                        ? 'offline.updating'
                                        : 'offline.updateShort',
                                )}
                            </Button>
                        )}
                    </div>
                </div>
                {work.isOver && (
                    <Notice
                        tone="bad"
                        icon={TriangleAlert}
                        title={t('offline.overTitle')}
                        actions={
                            online && (
                                <PrepareLink>
                                    {t('offline.prepareAgain')}
                                </PrepareLink>
                            )
                        }
                    >
                        <p>{t('offline.againText')}</p>
                    </Notice>
                )}
                {online && !work.isOver && copy === 'gone' && (
                    <Notice
                        tone="bad"
                        icon={TriangleAlert}
                        title={t('offline.removedTitle')}
                        actions={
                            <PrepareLink>
                                {t('offline.prepareAgain')}
                            </PrepareLink>
                        }
                    >
                        <p>{t('offline.againText')}</p>
                    </Notice>
                )}
                {online && copy === 'signIn' && (
                    <Notice
                        tone="info"
                        icon={RefreshCw}
                        actions={
                            <PrepareLink>{t('offline.signIn')}</PrepareLink>
                        }
                    >
                        <p>{t('offline.signInText')}</p>
                    </Notice>
                )}
                {work.error && (
                    <Notice tone="bad" icon={CircleAlert}>
                        <p>{work.error}</p>
                    </Notice>
                )}
                {isFamily ? (
                    <OwnRecords snapshot={snapshot} />
                ) : view === 'sending' && canRecord ? (
                    <SendingList
                        snapshot={snapshot}
                        work={work}
                        onChange={(next) => {
                            setPlace(next);
                            setView('register');
                        }}
                    />
                ) : snapshot.classes.length === 0 ? (
                    <Empty>{t('offline.noRoster')}</Empty>
                ) : (
                    <>
                        {!canRecord && (
                            <p className="text-sm text-muted-foreground">
                                {t('offline.readOnly')}
                            </p>
                        )}
                        <Register
                            snapshot={snapshot}
                            work={work}
                            place={place}
                            onPlace={(change) =>
                                setPlace((now) => ({
                                    ...now,
                                    // Another class has other students.
                                    ...(change.classId === undefined
                                        ? {}
                                        : { search: '' }),
                                    ...change,
                                }))
                            }
                        />
                    </>
                )}
                <p className="text-center text-xs text-muted-foreground">
                    {t('offline.until', { date: time(profile.expiresAt) })}
                </p>
            </main>
        </div>
    );
}

function PrepareLink({ children }: { children: string }) {
    return (
        <Button asChild variant="outline" className="h-11 text-foreground">
            <a href="/offline/setup">{children}</a>
        </Button>
    );
}

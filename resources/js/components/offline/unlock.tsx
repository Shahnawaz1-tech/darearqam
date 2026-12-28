import { Eye, EyeOff, LockKeyhole, LockOpen } from 'lucide-react';
import { useState } from 'react';
import { cardClass, inputClass } from '@/components/exams/shared';
import { useOfflineWords } from '@/components/offline/words';
import { Button } from '@/components/ui/button';
import type { OfflineProfileRow } from '@/lib/offline-store';

/** Asks for the PIN, and first for the person when several use this device. */
export function Unlock({
    profiles,
    working,
    error,
    onLanguage,
    onUnlock,
}: {
    profiles: OfflineProfileRow[];
    working: boolean;
    error: string;
    onLanguage: (locale: OfflineProfileRow['locale']) => void;
    onUnlock: (profile: OfflineProfileRow, pin: string) => void;
}) {
    const { t, word, time } = useOfflineWords();
    const [selected, setSelected] = useState(profiles[0]);
    const [pin, setPin] = useState('');
    const [isShown, setIsShown] = useState(false);
    const Icon = isShown ? EyeOff : Eye;

    return (
        <section
            className={`${cardClass} mx-auto mt-[8svh] grid w-full max-w-md gap-5 sm:p-6`}
        >
            <div className="grid justify-items-center gap-3 text-center">
                <span className="flex size-14 items-center justify-center rounded-2xl bg-brand text-white">
                    <LockKeyhole aria-hidden="true" className="size-7" />
                </span>
                <div>
                    <h1 className="text-xl font-bold">
                        {t('offline.unlockTitle')}
                    </h1>
                    <p className="mt-1 text-sm text-muted-foreground">
                        {profiles.length === 1 ? (
                            <>
                                <bdi>{selected.tenantName}</bdi> ·{' '}
                                {word(selected.role)}
                            </>
                        ) : (
                            t('offline.selectProfile')
                        )}
                    </p>
                </div>
            </div>
            <form
                className="grid gap-4"
                onSubmit={(event) => {
                    event.preventDefault();
                    if (!working) onUnlock(selected, pin);
                }}
            >
                {profiles.length > 1 && (
                    <div
                        role="radiogroup"
                        aria-label={t('offline.selectProfile')}
                        className="grid gap-2"
                    >
                        {profiles.map((profile) => (
                            <label
                                key={profile.key}
                                className={`flex min-h-14 cursor-pointer items-center gap-3 rounded-xl border p-3 text-sm has-focus-visible:ring-2 has-focus-visible:ring-ring/40 ${profile === selected ? 'border-brand-ink bg-iris-soft' : 'border-border hover:bg-subtle'}`}
                            >
                                <input
                                    type="radio"
                                    name="profile"
                                    className="size-4 shrink-0 accent-brand"
                                    checked={profile === selected}
                                    onChange={() => {
                                        setSelected(profile);
                                        setPin('');
                                        onLanguage(profile.locale);
                                    }}
                                />
                                <span className="min-w-0">
                                    <bdi className="block font-medium break-words">
                                        {profile.tenantName}
                                    </bdi>
                                    <span className="block text-xs text-muted-foreground">
                                        {word(profile.role)} ·{' '}
                                        {time(profile.updatedAt)}
                                    </span>
                                </span>
                            </label>
                        ))}
                    </div>
                )}
                <label className="grid gap-1.5 text-sm font-medium">
                    {t('offline.pin')}
                    <span className="relative block">
                        <input
                            type={isShown ? 'text' : 'password'}
                            autoComplete="current-password"
                            dir="ltr"
                            autoFocus
                            required
                            aria-invalid={error !== ''}
                            className={`${inputClass} h-12 bg-card pe-12 text-base`}
                            value={pin}
                            onChange={(event) => setPin(event.target.value)}
                        />
                        <button
                            type="button"
                            aria-label={t(
                                isShown
                                    ? 'auth.hidePassword'
                                    : 'auth.showPassword',
                            )}
                            aria-pressed={isShown}
                            onClick={() => setIsShown(!isShown)}
                            className="absolute inset-y-0 end-0 flex w-12 items-center justify-center rounded-e-lg text-muted-foreground hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                        >
                            <Icon aria-hidden="true" className="size-5" />
                        </button>
                    </span>
                </label>
                {error && (
                    <p role="alert" className="text-sm text-destructive">
                        {error}
                    </p>
                )}
                <Button type="submit" className="h-12" disabled={working}>
                    <LockOpen aria-hidden="true" />
                    {t(working ? 'offline.unlocking' : 'offline.unlock')}
                </Button>
            </form>
            <p className="text-center text-xs text-muted-foreground">
                {t('offline.forgot')}{' '}
                <a
                    href="/offline/setup"
                    className="font-medium whitespace-nowrap text-brand-ink underline underline-offset-2"
                >
                    {t('offline.setupTitle')}
                </a>
            </p>
        </section>
    );
}

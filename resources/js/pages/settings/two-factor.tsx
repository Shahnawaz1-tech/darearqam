import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, Download, ShieldCheck, Smartphone } from 'lucide-react';
import { useEffect, useState, type FormEvent } from 'react';
import { useQuestion } from '@/components/academics/form';
import { cardClass } from '@/components/exams/shared';
import { Pill } from '@/components/finance/shared';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useI18n } from '@/lib/i18n';
import { home as platform } from '@/routes/platform';
import { edit as security } from '@/routes/security';
import {
    confirm,
    disable,
    enable,
    qrCode,
    recoveryCodes,
    regenerateRecoveryCodes,
    secretKey,
} from '@/routes/two-factor';

type Props = {
    enabled: boolean;
    /** Begun, but no code from the phone has proved it yet. */
    started: boolean;
    /** This person cannot open the platform without it. */
    needed: boolean;
    platform: boolean;
};

/** Secrets are asked for when they are shown, so they never stay with the page. */
async function read<T>(url: string): Promise<T> {
    const response = await fetch(url, {
        headers: { Accept: 'application/json' },
        cache: 'no-store',
    });
    if (!response.ok) throw new Error(String(response.status));

    return (await response.json()) as T;
}

export default function TwoFactor(props: Props) {
    const { enabled, started, needed } = props;
    const { t } = useI18n();
    const [justOn, setJustOn] = useState(false);
    const { processing, post } = useForm({});

    return (
        <>
            <Head title={t('twoFactor.title')} />
            <h1 className="sr-only">{t('twoFactor.title')}</h1>

            <div className="grid max-w-2xl gap-5">
                <Link
                    href={security()}
                    className="flex w-fit items-center gap-2 text-sm font-medium text-muted-foreground hover:text-foreground"
                >
                    <ArrowLeft
                        className="size-4 rtl:rotate-180"
                        aria-hidden="true"
                    />
                    {t('settings.tab.security')}
                </Link>

                <section className={`${cardClass} grid gap-4`}>
                    <div className="flex items-start gap-3">
                        <span className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary">
                            <ShieldCheck className="size-5" />
                        </span>
                        <div className="min-w-0 space-y-1">
                            <h2 className="text-base font-semibold">
                                {t('twoFactor.title')}{' '}
                                <Pill tone={enabled ? 'good' : 'quiet'}>
                                    {t(
                                        enabled
                                            ? 'twoFactor.on'
                                            : 'twoFactor.off',
                                    )}
                                </Pill>
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                {t('twoFactor.about')}
                            </p>
                        </div>
                    </div>
                    {needed && !enabled && (
                        <p className="rounded-xl bg-warning-soft p-3 text-sm text-warning-ink">
                            {t('twoFactor.needed')}
                        </p>
                    )}
                    {!enabled && !started && (
                        <Button
                            className="w-full sm:w-fit"
                            disabled={processing}
                            onClick={() =>
                                post(enable.url(), { preserveScroll: true })
                            }
                        >
                            <Smartphone aria-hidden="true" />
                            {t('twoFactor.start')}
                        </Button>
                    )}
                    {enabled && props.platform && (
                        <Button asChild className="w-full sm:w-fit">
                            <Link href={platform()}>
                                {t('twoFactor.toPlatform')}
                            </Link>
                        </Button>
                    )}
                </section>

                {started && <SetUp onDone={() => setJustOn(true)} />}
                {enabled && <Codes shownAtOnce={justOn} />}
                {enabled && <SwitchOff needed={needed} />}
            </div>
        </>
    );
}

/** The picture for the phone, and the first code that proves it works. */
function SetUp({ onDone }: { onDone: () => void }) {
    const { t } = useI18n();
    const [secret, setSecret] = useState<{ svg: string; key: string } | null>(
        null,
    );
    const [failed, setFailed] = useState(false);
    const form = useForm({ code: '' });

    useEffect(() => {
        let left = false;
        Promise.all([
            read<{ svg: string }>(qrCode.url()),
            read<{ secretKey: string }>(secretKey.url()),
        ])
            .then(([{ svg }, { secretKey: key }]) => {
                if (!left) setSecret({ svg, key });
            })
            .catch(() => {
                if (!left) setFailed(true);
            });

        return () => {
            left = true;
        };
    }, []);

    function submit(event: FormEvent) {
        event.preventDefault();
        form.post(confirm.url(), {
            errorBag: 'confirmTwoFactorAuthentication',
            preserveScroll: true,
            onSuccess: onDone,
            onError: () => form.reset(),
        });
    }

    return (
        <section className={`${cardClass} grid gap-5`}>
            <h2 className="font-semibold">{t('twoFactor.setUp')}</h2>
            <ol className="grid list-decimal gap-5 ps-5 text-sm">
                <li>{t('twoFactor.step.app')}</li>
                <li>
                    {t('twoFactor.step.scan')}
                    {failed && (
                        <div role="alert" className="mt-3 grid gap-2">
                            <p className="text-danger-ink">
                                {t('twoFactor.notLoaded')}
                            </p>
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                className="w-fit"
                                onClick={() => router.reload()}
                            >
                                {t('twoFactor.again')}
                            </Button>
                        </div>
                    )}
                    {!failed && (
                        <div className="mt-3 flex flex-col gap-4 sm:flex-row sm:items-center">
                            {/* White around it in the dark theme too, or a camera cannot read it. */}
                            <span className="flex size-48 shrink-0 items-center justify-center rounded-xl border border-border bg-white p-2">
                                {secret && (
                                    <img
                                        src={`data:image/svg+xml;utf8,${encodeURIComponent(secret.svg)}`}
                                        alt={t('twoFactor.picture')}
                                        className="size-full"
                                    />
                                )}
                            </span>
                            <div className="min-w-0">
                                <p className="text-muted-foreground">
                                    {t('twoFactor.type')}
                                </p>
                                <bdi
                                    dir="ltr"
                                    className="mt-1 block font-mono text-sm font-semibold break-all"
                                >
                                    {secret?.key.match(/.{1,4}/g)?.join(' ')}
                                </bdi>
                            </div>
                        </div>
                    )}
                </li>
                <li>
                    <form onSubmit={submit} className="grid gap-3">
                        <Label htmlFor="code">{t('twoFactor.step.code')}</Label>
                        <Input
                            id="code"
                            required
                            dir="ltr"
                            inputMode="numeric"
                            autoComplete="one-time-code"
                            pattern="[0-9 ]{6,7}"
                            maxLength={7}
                            placeholder="000000"
                            aria-invalid={Boolean(form.errors.code)}
                            aria-describedby="code-error"
                            className="h-11 max-w-48 text-center font-mono text-lg tracking-widest"
                            value={form.data.code}
                            onChange={(event) =>
                                form.setData('code', event.target.value)
                            }
                        />
                        <InputError
                            id="code-error"
                            message={form.errors.code}
                        />
                        <div className="flex flex-wrap gap-2">
                            <Button disabled={form.processing || !secret}>
                                {t('twoFactor.confirm')}
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={form.processing}
                                onClick={() =>
                                    router.delete(disable.url(), {
                                        preserveScroll: true,
                                    })
                                }
                            >
                                {t('common.cancel')}
                            </Button>
                        </div>
                    </form>
                </li>
            </ol>
        </section>
    );
}

/** The way in without the phone. Each code works once. */
function Codes({ shownAtOnce }: { shownAtOnce: boolean }) {
    const { t } = useI18n();
    const [codes, setCodes] = useState<string[] | null>(null);
    const [failed, setFailed] = useState(false);
    const [busy, setBusy] = useState(false);
    const { ask, dialog } = useQuestion();

    function load() {
        setFailed(false);
        read<string[]>(recoveryCodes.url())
            .then(setCodes)
            .catch(() => setFailed(true))
            .finally(() => setBusy(false));
    }

    useEffect(() => {
        if (shownAtOnce) load();
    }, [shownAtOnce]);

    return (
        <section className={`${cardClass} grid gap-4`}>
            <div>
                <h2 className="font-semibold">{t('twoFactor.codes.title')}</h2>
                <p className="mt-1 text-sm text-muted-foreground">
                    {t('twoFactor.codes.about')}
                </p>
            </div>
            {failed && (
                <p role="alert" className="text-sm text-danger-ink">
                    {t('twoFactor.notLoaded')}
                </p>
            )}
            {codes && (
                <ul
                    dir="ltr"
                    aria-label={t('twoFactor.codes.title')}
                    className="grid gap-x-6 gap-y-2 rounded-xl bg-muted p-4 font-mono text-sm sm:grid-cols-2"
                >
                    {codes.map((code) => (
                        <li key={code} className="break-all">
                            {code}
                        </li>
                    ))}
                </ul>
            )}
            <div className="flex flex-wrap gap-2">
                {codes ? (
                    <>
                        <Button asChild>
                            <a
                                download="recovery-codes.txt"
                                href={`data:text/plain;charset=utf-8,${encodeURIComponent(`${codes.join('\r\n')}\r\n`)}`}
                            >
                                <Download aria-hidden="true" />
                                {t('twoFactor.codes.save')}
                            </a>
                        </Button>
                        <Button
                            variant="outline"
                            onClick={() => setCodes(null)}
                        >
                            {t('twoFactor.codes.hide')}
                        </Button>
                    </>
                ) : (
                    <Button
                        variant="outline"
                        disabled={busy}
                        onClick={() => {
                            setBusy(true);
                            load();
                        }}
                    >
                        {t('twoFactor.codes.show')}
                    </Button>
                )}
                <Button
                    variant="outline"
                    onClick={() => {
                        // The old ones on the screen would be worthless a moment later.
                        setCodes(null);
                        ask({
                            title: t('twoFactor.codes.new'),
                            text: t('twoFactor.codes.newText'),
                            action: t('twoFactor.codes.new'),
                            url: regenerateRecoveryCodes.url(),
                        });
                    }}
                >
                    {t('twoFactor.codes.new')}
                </Button>
            </div>
            {dialog}
        </section>
    );
}

function SwitchOff({ needed }: { needed: boolean }) {
    const { t } = useI18n();
    const { ask, dialog } = useQuestion();

    return (
        <section className={`${cardClass} grid gap-3`}>
            <h2 className="font-semibold">{t('twoFactor.switchOff')}</h2>
            <p className="text-sm text-muted-foreground">
                {t(needed ? 'twoFactor.offNeeded' : 'twoFactor.offText')}
            </p>
            <Button
                variant="outline"
                className="w-full text-danger-ink hover:text-danger-ink sm:w-fit"
                onClick={() =>
                    ask({
                        title: t('twoFactor.switchOff'),
                        text: t(
                            needed
                                ? 'twoFactor.offNeeded'
                                : 'twoFactor.offText',
                        ),
                        action: t('twoFactor.switchOff'),
                        url: disable.url(),
                        method: 'delete',
                        destructive: true,
                    })
                }
            >
                {t('twoFactor.switchOff')}
            </Button>
            {dialog}
        </section>
    );
}

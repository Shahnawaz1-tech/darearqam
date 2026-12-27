import { router } from '@inertiajs/react';
import {
    CircleAlert,
    CircleCheck,
    CircleX,
    LoaderCircle,
    type LucideIcon,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import { isolate } from '@/components/admissions/isolate';
import { Field, FormButtons } from '@/components/classwork/shared';
import { inputClass } from '@/components/exams/shared';
import { FormDialog, useErrors } from '@/components/finance/dialogs';
import {
    Money,
    useMoney,
    useMoneySave,
    type Pill,
} from '@/components/finance/shared';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import type { TranslationKey } from '@/lib/i18n';
import { store } from '@/routes/admin/plan/online';

/** A payment gateway a madrasa can pay with. */
export type PayGateway = { id: string; name: string; phone: boolean };

export type CheckoutState = 'open' | 'paid' | 'failed' | 'expired' | 'review';

/** One attempt to pay online. */
export type Checkout = {
    reference: string;
    gateway: string;
    /** The payer agrees on the phone and not on a page of the gateway. */
    onPhone: boolean;
    amount: number;
    state: CheckoutState;
    invoice: string | null;
};

export const CHECKOUT_TONES: Record<
    CheckoutState,
    Parameters<typeof Pill>[0]['tone']
> = {
    open: 'wait',
    paid: 'good',
    failed: 'bad',
    expired: 'quiet',
    review: 'bad',
};

const LOOKS: Record<CheckoutState, { icon: LucideIcon; colour: string }> = {
    open: { icon: LoaderCircle, colour: 'bg-warning-soft text-warning-ink' },
    paid: { icon: CircleCheck, colour: 'bg-success-soft text-success-ink' },
    failed: { icon: CircleX, colour: 'bg-danger-soft text-danger-ink' },
    expired: { icon: CircleX, colour: 'bg-muted text-foreground' },
    review: { icon: CircleAlert, colour: 'bg-danger-soft text-danger-ink' },
};

/** How often, and how many times, the page asks by itself: three minutes in all. */
const EVERY = 10000;
const TIMES = 18;

/** How the payment ended that someone just came back from. */
export function OnlineResult({
    checkout,
    checkUrl,
    test = false,
}: {
    checkout: Checkout;
    checkUrl: string;
    /** A test payment of the platform owner. */
    test?: boolean;
}) {
    const { t } = useI18n();
    const money = useMoney();
    const [asking, setAsking] = useState(false);
    const { state } = checkout;
    const { icon: Icon, colour } = LOOKS[state];

    useEffect(() => {
        if (state !== 'open') return;
        let times = 0;
        const timer = setInterval(() => {
            times += 1;
            if (times >= TIMES) clearInterval(timer);
            ask(checkUrl);
        }, EVERY);

        return () => clearInterval(timer);
    }, [state, checkUrl]);

    const words = {
        amount: isolate(money(checkout.amount)),
        gateway: isolate(checkout.gateway),
        invoice: isolate(checkout.invoice),
    };
    const text: TranslationKey = test
        ? `platform.gateways.result.${state}`
        : state === 'open' && checkout.onPhone
          ? 'myPlan.online.openPhone'
          : `myPlan.online.${state}`;

    return (
        <div
            role="status"
            className={`flex flex-wrap items-center gap-3 rounded-lg p-4 text-sm ${colour}`}
        >
            <Icon
                className={`size-5 shrink-0 ${state === 'open' ? 'motion-safe:animate-spin' : ''}`}
                aria-hidden="true"
            />
            <p className="min-w-0 flex-1 basis-60 break-words">
                {t(text, words)}
            </p>
            {(state === 'open' || state === 'failed') && (
                <Button
                    size="sm"
                    variant="outline"
                    className="text-foreground"
                    disabled={asking}
                    onClick={() => {
                        setAsking(true);
                        ask(checkUrl, () => setAsking(false));
                    }}
                >
                    {t('myPlan.online.check')}
                </Button>
            )}
        </div>
    );
}

/** Our server asks the gateway. The answer of an earlier save stays untouched. */
function ask(url: string, done?: () => void) {
    router.post(
        url,
        {},
        {
            async: true,
            showProgress: false,
            preserveScroll: true,
            preserveState: true,
            headers: { 'X-Refresh': '1' },
            onFinish: done,
        },
    );
}

/** Which gateway, and for some of them the number of the wallet. */
export function PayOnline({
    invoice,
    gateways,
    onClose,
}: {
    invoice: { id: number; number: string; left: number };
    gateways: PayGateway[];
    onClose: () => void;
}) {
    const { t } = useI18n();
    const errors = useErrors();
    const { processing, options } = useMoneySave();
    const [gateway, setGateway] = useState(gateways[0].id);
    const [phone, setPhone] = useState('');
    const chosen = gateways.find((item) => item.id === gateway) ?? gateways[0];

    return (
        <FormDialog
            title={t('myPlan.online.title', {
                invoice: isolate(invoice.number),
            })}
            onClose={onClose}
            onSubmit={() =>
                router.post(
                    store.url(invoice.id),
                    { gateway, phone },
                    options(onClose),
                )
            }
        >
            <p className="flex items-baseline justify-between gap-3 rounded-md bg-muted px-3 py-2">
                <span className="text-sm">{t('platform.invoices.left')}</span>
                <Money value={invoice.left} className="text-lg font-semibold" />
            </p>
            <fieldset className="grid gap-2">
                <legend className="mb-1 text-sm font-medium">
                    {t('myPlan.online.with')}
                </legend>
                {gateways.map((item) => (
                    <label
                        key={item.id}
                        className="has-checked:bg-brand-soft flex cursor-pointer items-center gap-3 rounded-md border border-border px-3 py-2.5 text-sm has-checked:border-brand"
                    >
                        <input
                            type="radio"
                            name="gateway"
                            value={item.id}
                            checked={gateway === item.id}
                            onChange={() => setGateway(item.id)}
                        />
                        <span>
                            <bdi className="font-semibold">{item.name}</bdi>
                            <span className="block text-xs text-muted-foreground">
                                {t(GATEWAY_WORDS[item.id])}
                            </span>
                        </span>
                    </label>
                ))}
            </fieldset>
            {chosen.phone && (
                <WalletField
                    value={phone}
                    error={errors.phone}
                    onChange={setPhone}
                />
            )}
            <p className="text-sm text-muted-foreground">
                {t(
                    chosen.phone
                        ? 'myPlan.online.phoneText'
                        : 'myPlan.online.pageText',
                    { gateway: isolate(chosen.name) },
                )}
            </p>
            <InputError
                message={errors.gateway ?? errors.action ?? errors.madrasa}
            />
            <FormButtons
                label={t('myPlan.online.go')}
                processing={processing}
                onCancel={onClose}
            />
        </FormDialog>
    );
}

/** What each gateway takes, in a few words. */
export const GATEWAY_WORDS: Record<string, TranslationKey> = {
    safepay: 'platform.gateways.about.safepay',
    jazzcash: 'platform.gateways.about.jazzcash',
    easypaisa: 'platform.gateways.about.easypaisa',
};

export function WalletField({
    value,
    error,
    onChange,
}: {
    value: string;
    error?: string;
    onChange: (value: string) => void;
}) {
    const { t } = useI18n();

    return (
        <Field
            label={t('myPlan.online.wallet')}
            hint={t('myPlan.online.walletHint')}
            needed
            error={error}
        >
            <input
                type="tel"
                required
                dir="ltr"
                maxLength={20}
                autoComplete="tel"
                className={`${inputClass} text-start`}
                value={value}
                onChange={(event) => onChange(event.target.value)}
            />
        </Field>
    );
}

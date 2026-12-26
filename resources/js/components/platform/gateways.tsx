import { Link, router } from '@inertiajs/react';
import { FlaskConical, KeyRound, Power } from 'lucide-react';
import { useState } from 'react';
import { isolate } from '@/components/admissions/isolate';
import { Field, FormButtons } from '@/components/classwork/shared';
import { cardClass, formatDate, inputClass } from '@/components/exams/shared';
import {
    FormDialog,
    useErrors,
    useForgetErrors,
} from '@/components/finance/dialogs';
import {
    AmountInput,
    Money,
    Panel,
    Pill,
    Table,
    useMoneySave,
} from '@/components/finance/shared';
import InputError from '@/components/input-error';
import { CopyLine } from '@/components/platform/copy-line';
import {
    CHECKOUT_TONES,
    GATEWAY_WORDS,
    WalletField,
    type Checkout,
} from '@/components/platform/online';
import { PasswordField } from '@/components/platform/password-field';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import type { TranslationKey } from '@/lib/i18n';
import {
    check,
    test as testUrl,
    toggle,
    update,
} from '@/routes/platform/accounts/gateways';
import { show } from '@/routes/platform/madrasas';

type KeyName =
    | 'public_key'
    | 'secret_key'
    | 'webhook_secret'
    | 'merchant_id'
    | 'password'
    | 'integrity_salt'
    | 'store_id'
    | 'account_number'
    | 'username';

export type Gateway = {
    id: string;
    name: string;
    phone: boolean;
    /** Written from the gateway's own guide, not from public programs. */
    guided: boolean;
    live: boolean;
    enabled: boolean;
    /** Madrasas can pay with it now. */
    open: boolean;
    tested: boolean;
    /** Only whether each key is there. The key itself never comes to a page. */
    keys: { name: KeyName; needed: boolean; saved: boolean }[];
    newsUrl: string | null;
    by: string | null;
    changedOn: string | null;
};

export type OnlineRow = Checkout & {
    live: boolean;
    madrasa: { id: number; name: string } | null;
    by: string | null;
    problem: 'reference' | 'currency' | 'amount' | 'changed' | null;
    on: string;
    /** The one that was just made. */
    now: boolean;
};

type Step = 'none' | 'untested' | 'works' | 'off' | 'on';

const TONES = {
    none: 'quiet',
    untested: 'wait',
    works: 'info',
    off: 'wait',
    on: 'good',
} as const;

function stepOf(gateway: Gateway): Step {
    if (!gateway.keys.some((key) => key.saved)) return 'none';
    if (!gateway.tested) return 'untested';
    if (!gateway.live) return 'works';

    return gateway.open ? 'on' : 'off';
}

/** The platform owner's payment gateways: keys, a test payment, on and off. */
export function Gateways({
    gateways,
    ready,
}: {
    gateways: Gateway[];
    /** False until the tables for it are made on this server. */
    ready: boolean;
}) {
    const { t } = useI18n();
    const [open, setOpen] = useState<{
        form: 'keys' | 'test' | 'switch';
        id: string;
    } | null>(null);
    const chosen = gateways.find((gateway) => gateway.id === open?.id);
    const forgetErrors = useForgetErrors();
    const close = () => {
        forgetErrors();
        setOpen(null);
    };

    return (
        <Panel
            title={t('platform.gateways.title')}
            hint={t('platform.gateways.hint')}
        >
            {!ready && (
                <p
                    role="status"
                    className="rounded-md bg-warning-soft px-3 py-2 text-sm text-warning-ink"
                >
                    {t('platform.gateways.notReady')}
                </p>
            )}
            <ul className="grid items-stretch gap-4 lg:grid-cols-3">
                {gateways.map((gateway) => (
                    <GatewayCard
                        key={gateway.id}
                        gateway={gateway}
                        ready={ready}
                        onOpen={(form) => setOpen({ form, id: gateway.id })}
                    />
                ))}
            </ul>

            {open?.form === 'keys' && chosen && (
                <KeysForm gateway={chosen} onClose={close} />
            )}
            {open?.form === 'test' && chosen && (
                <TestForm gateway={chosen} onClose={close} />
            )}
            {open?.form === 'switch' && chosen && (
                <SwitchForm gateway={chosen} onClose={close} />
            )}
        </Panel>
    );
}

function GatewayCard({
    gateway,
    ready,
    onOpen,
}: {
    gateway: Gateway;
    ready: boolean;
    onOpen: (form: 'keys' | 'test' | 'switch') => void;
}) {
    const { t, locale } = useI18n();
    const step = stepOf(gateway);

    return (
        <li className={`${cardClass} flex min-w-0 flex-col gap-3`}>
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h3 className="font-semibold">
                    <bdi>{gateway.name}</bdi>
                </h3>
                <span className="flex flex-wrap gap-1">
                    {step !== 'none' && (
                        <Pill tone={gateway.live ? 'info' : 'quiet'}>
                            {t(
                                gateway.live
                                    ? 'platform.gateways.live'
                                    : 'platform.gateways.testing',
                            )}
                        </Pill>
                    )}
                    <Pill tone={TONES[step]}>
                        {t(`platform.gateways.step.${step}`)}
                    </Pill>
                </span>
            </div>
            <p className="text-sm text-muted-foreground">
                {t(GATEWAY_WORDS[gateway.id])}
            </p>
            <p className="text-sm">
                {t(`platform.gateways.next.${step}`, {
                    gateway: isolate(gateway.name),
                })}
            </p>
            {!gateway.guided && step !== 'on' && (
                <p className="text-xs text-muted-foreground">
                    {t('platform.gateways.unguided', {
                        gateway: isolate(gateway.name),
                    })}
                </p>
            )}
            {gateway.newsUrl && step !== 'none' && (
                <CopyLine
                    label={t('platform.gateways.newsUrl')}
                    value={gateway.newsUrl}
                />
            )}
            {gateway.changedOn && (
                <p className="text-xs text-muted-foreground">
                    {t('pay.setup.changed', {
                        name: isolate(gateway.by),
                        date: formatDate(gateway.changedOn, locale),
                    })}
                </p>
            )}
            <div className="mt-auto flex flex-wrap gap-2 pt-1">
                <Button
                    size="sm"
                    variant={step === 'none' ? 'default' : 'outline'}
                    disabled={!ready}
                    onClick={() => onOpen('keys')}
                >
                    <KeyRound aria-hidden="true" />
                    {t(
                        step === 'none'
                            ? 'platform.gateways.addKeys'
                            : 'platform.gateways.changeKeys',
                    )}
                </Button>
                <Button
                    size="sm"
                    variant={step === 'untested' ? 'default' : 'outline'}
                    disabled={!ready || step === 'none'}
                    onClick={() => onOpen('test')}
                >
                    <FlaskConical aria-hidden="true" />
                    {t('platform.gateways.test')}
                </Button>
                <Button
                    size="sm"
                    variant={step === 'off' ? 'default' : 'outline'}
                    disabled={!ready || !(step === 'off' || gateway.enabled)}
                    onClick={() => onOpen('switch')}
                >
                    <Power aria-hidden="true" />
                    {t(
                        gateway.enabled
                            ? 'platform.gateways.off'
                            : 'platform.gateways.on',
                    )}
                </Button>
            </div>
        </li>
    );
}

function KeysForm({
    gateway,
    onClose,
}: {
    gateway: Gateway;
    onClose: () => void;
}) {
    const { t } = useI18n();
    const errors = useErrors();
    const { processing, options } = useMoneySave();
    const [live, setLive] = useState(gateway.live);
    const [keys, setKeys] = useState<Partial<Record<KeyName, string>>>({});
    const [password, setPassword] = useState('');

    return (
        <FormDialog
            title={t('platform.gateways.keysTitle', {
                gateway: isolate(gateway.name),
            })}
            text={t('platform.gateways.keysText')}
            onClose={onClose}
            onSubmit={() =>
                router.put(
                    update.url(gateway.id),
                    { live, keys, password },
                    options(onClose),
                )
            }
        >
            <Field
                label={t('platform.gateways.mode')}
                hint={t(
                    live
                        ? 'platform.gateways.liveHint'
                        : 'platform.gateways.testingHint',
                )}
                error={errors.live}
            >
                <select
                    className={inputClass}
                    value={live ? '1' : '0'}
                    onChange={(event) => setLive(event.target.value === '1')}
                >
                    <option value="0">{t('platform.gateways.testing')}</option>
                    <option value="1">{t('platform.gateways.live')}</option>
                </select>
            </Field>
            {gateway.keys.map((key) => {
                const kept = key.saved && live === gateway.live;

                return (
                    <Field
                        key={key.name}
                        label={t(`platform.gateways.key.${key.name}`)}
                        needed={key.needed && !kept}
                        hint={
                            kept
                                ? t('platform.gateways.keyKept')
                                : key.name === 'webhook_secret'
                                  ? t('platform.gateways.webhookHint')
                                  : undefined
                        }
                        error={errors[`keys.${key.name}`]}
                    >
                        <input
                            type="password"
                            dir="ltr"
                            required={key.needed && !kept}
                            maxLength={500}
                            autoComplete="new-password"
                            spellCheck={false}
                            className={`${inputClass} text-start`}
                            value={keys[key.name] ?? ''}
                            onChange={(event) =>
                                setKeys({
                                    ...keys,
                                    [key.name]: event.target.value,
                                })
                            }
                        />
                    </Field>
                );
            })}
            <PasswordField
                hint={t('pay.setup.passwordHint')}
                value={password}
                error={errors.password}
                onChange={setPassword}
            />
            <InputError message={errors.gateway ?? errors.keys} />
            <FormButtons
                label={t('platform.gateways.saveKeys')}
                processing={processing}
                onCancel={onClose}
            />
        </FormDialog>
    );
}

function TestForm({
    gateway,
    onClose,
}: {
    gateway: Gateway;
    onClose: () => void;
}) {
    const { t } = useI18n();
    const errors = useErrors();
    const { processing, options } = useMoneySave();
    const [amount, setAmount] = useState('10');
    const [phone, setPhone] = useState('');

    return (
        <FormDialog
            title={t('platform.gateways.testTitle', {
                gateway: isolate(gateway.name),
            })}
            text={t(
                gateway.live
                    ? 'platform.gateways.testLive'
                    : 'platform.gateways.testText',
            )}
            onClose={onClose}
            onSubmit={() =>
                router.post(
                    testUrl.url(gateway.id),
                    { amount, phone },
                    options(onClose),
                )
            }
        >
            <Field
                label={t('finance.amount')}
                hint={t('platform.gateways.testAmount')}
                needed
                error={errors.amount}
            >
                <AmountInput
                    value={amount}
                    invalid={Boolean(errors.amount)}
                    onChange={setAmount}
                />
            </Field>
            {gateway.phone && (
                <WalletField
                    value={phone}
                    error={errors.phone}
                    onChange={setPhone}
                />
            )}
            <InputError message={errors.gateway} />
            <FormButtons
                label={t('platform.gateways.test')}
                processing={processing}
                onCancel={onClose}
            />
        </FormDialog>
    );
}

function SwitchForm({
    gateway,
    onClose,
}: {
    gateway: Gateway;
    onClose: () => void;
}) {
    const { t } = useI18n();
    const errors = useErrors();
    const { processing, options } = useMoneySave();
    const [password, setPassword] = useState('');
    const words = { gateway: isolate(gateway.name) };

    return (
        <FormDialog
            title={`${t(gateway.enabled ? 'platform.gateways.off' : 'platform.gateways.on')}: ${isolate(gateway.name)}`}
            text={t(
                gateway.enabled
                    ? 'platform.gateways.offText'
                    : 'platform.gateways.onText',
                words,
            )}
            onClose={onClose}
            onSubmit={() =>
                router.patch(
                    toggle.url(gateway.id),
                    { enabled: !gateway.enabled, password },
                    options(onClose),
                )
            }
        >
            <PasswordField
                hint={t('pay.setup.passwordHint')}
                value={password}
                error={errors.password}
                onChange={setPassword}
            />
            <InputError message={errors.enabled ?? errors.gateway} />
            <FormButtons
                label={t(
                    gateway.enabled
                        ? 'platform.gateways.off'
                        : 'platform.gateways.on',
                )}
                processing={processing}
                destructive={gateway.enabled}
                onCancel={onClose}
            />
        </FormDialog>
    );
}

const PROBLEMS: Record<NonNullable<OnlineRow['problem']>, TranslationKey> = {
    reference: 'platform.online.problem.reference',
    currency: 'platform.online.problem.currency',
    amount: 'platform.online.problem.amount',
    changed: 'platform.online.problem.changed',
};

const quiet = 'text-xs font-normal break-words text-muted-foreground';

/** The last attempts to pay online, also the ones nobody finished. */
export function OnlinePayments({ rows }: { rows: OnlineRow[] }) {
    const { t, locale } = useI18n();
    const { processing, options } = useMoneySave();

    return (
        <Panel
            title={t('platform.online.title')}
            hint={t('platform.online.hint')}
        >
            <Table
                label={t('platform.online.title')}
                rows={rows.map((row) => ({ ...row, id: row.reference }))}
                faded={(row) => row.state === 'expired'}
                columns={[
                    {
                        label: t('platform.payments.madrasa'),
                        main: true,
                        cell: (row) => (
                            <>
                                {row.madrasa ? (
                                    <Link
                                        href={show(row.madrasa.id)}
                                        className="break-words text-brand-ink underline"
                                    >
                                        <bdi>{row.madrasa.name}</bdi>
                                    </Link>
                                ) : (
                                    t('platform.online.ownTest')
                                )}{' '}
                                <Pill tone={CHECKOUT_TONES[row.state]}>
                                    {t(`platform.online.state.${row.state}`)}
                                </Pill>{' '}
                                {!row.live && (
                                    <Pill tone="quiet">
                                        {t('platform.gateways.testing')}
                                    </Pill>
                                )}
                                {row.problem && (
                                    <p className="text-xs font-normal text-danger-ink">
                                        {t(PROBLEMS[row.problem])}
                                    </p>
                                )}
                                <p className={quiet}>
                                    <bdi>{row.gateway}</bdi>
                                    {' · '}
                                    <bdi dir="ltr">{row.reference}</bdi>
                                    {row.invoice && (
                                        <>
                                            {' · '}
                                            <bdi
                                                dir="ltr"
                                                className="whitespace-nowrap"
                                            >
                                                {row.invoice}
                                            </bdi>
                                        </>
                                    )}
                                </p>
                            </>
                        ),
                    },
                    {
                        label: t('platform.online.begun'),
                        cell: (row) => (
                            <>
                                <span className="whitespace-nowrap">
                                    {formatDate(row.on, locale)}
                                </span>
                                <p className={quiet}>
                                    <bdi>{row.by}</bdi>
                                </p>
                            </>
                        ),
                    },
                    {
                        label: t('finance.amount'),
                        amount: true,
                        cell: (row) => <Money value={row.amount} />,
                    },
                ]}
                actions={(row) =>
                    row.state !== 'paid' &&
                    row.state !== 'review' && (
                        <Button
                            size="sm"
                            variant="outline"
                            disabled={processing}
                            onClick={() =>
                                router.post(
                                    check.url(row.reference),
                                    {},
                                    options(),
                                )
                            }
                        >
                            {t('myPlan.online.check')}
                        </Button>
                    )
                }
            />
        </Panel>
    );
}

import { Head, router } from '@inertiajs/react';
import {
    Building2,
    CreditCard,
    GraduationCap,
    HardDrive,
    Send,
    Users,
    type LucideIcon,
} from 'lucide-react';
import { useState } from 'react';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import {
    Field,
    FormButtons,
    Pager,
    type Paginated,
} from '@/components/classwork/shared';
import { formatDate, inputClass } from '@/components/exams/shared';
import {
    FormDialog,
    useErrors,
    useForgetErrors,
} from '@/components/finance/dialogs';
import {
    AmountInput,
    MethodSelect,
    Money,
    Panel,
    Pill,
    Stat,
    Stats,
    newKey,
    today,
    useMoneySave,
} from '@/components/finance/shared';
import InputError from '@/components/input-error';
import {
    AccountDetails,
    type PlatformAccount,
} from '@/components/platform/accounts';
import { InvoiceTable, type PlanInvoice } from '@/components/platform/invoices';
import {
    OnlineResult,
    PayOnline,
    type Checkout,
    type PayGateway,
} from '@/components/platform/online';
import {
    InvoiceSelect,
    PaymentTable,
    type OpenInvoice,
    type PlanPayment,
} from '@/components/platform/payments';
import {
    Detail,
    fileSize,
    StateBadge,
    usePlanName,
    usePrice,
    type Billing,
    type MadrasaState,
} from '@/components/platform/shared';
import { Button } from '@/components/ui/button';
import { useRefresh } from '@/hooks/use-refresh';
import { useI18n } from '@/lib/i18n';
import type { TranslationKey } from '@/lib/i18n';
import { pay } from '@/routes/admin/plan';
import { check } from '@/routes/admin/plan/online';

type Kind = 'student' | 'staff' | 'branch' | 'storage';

type Props = {
    plan: {
        plan: string | null;
        trial: boolean;
        state: MadrasaState;
        ends_on: string | null;
        cancelled: boolean;
        billing: Billing | null;
        price: string | null;
    };
    /** Files in bytes. */
    usage: { kind: Kind; used: number; limit: number | null }[];
    owed: number;
    invoices: Paginated<PlanInvoice>;
    payments: Paginated<PlanPayment>;
    openInvoices: OpenInvoice[];
    accounts: PlatformAccount[];
    gateways: PayGateway[];
    /** The online payment someone just came back from. */
    checkout: Checkout | null;
};

const KINDS: Record<Kind, { icon: LucideIcon; label: TranslationKey }> = {
    student: { icon: GraduationCap, label: 'platform.usage.students' },
    staff: { icon: Users, label: 'platform.usage.staff' },
    branch: { icon: Building2, label: 'platform.usage.branches' },
    storage: { icon: HardDrive, label: 'platform.usage.storage' },
};

/** What this madrasa has with the software office. */
export default function MadrasaPlan({
    plan,
    usage,
    owed,
    invoices,
    payments,
    openInvoices,
    accounts,
    gateways,
    checkout,
}: Props) {
    const { t, n, locale } = useI18n();
    const planName = usePlanName();
    const price = usePrice();
    /** The invoice whose button was pressed, or "any" for the general one. */
    const [paying, setPaying] = useState<number | 'any' | null>(null);
    const [online, setOnline] = useState<PlanInvoice | null>(null);
    const forgetErrors = useForgetErrors();
    const close = () => {
        forgetErrors();
        setOnline(null);
        setPaying(null);
    };
    // The software office confirms or refuses a payment while this is open.
    useRefresh(60000, [
        'plan',
        'owed',
        'invoices',
        'payments',
        'openInvoices',
        'checkout',
    ]);

    return (
        <>
            <Head title={t('myPlan.title')} />
            <AdminPageContent className="platform-page space-y-5">
                <AdminPageHeader
                    eyebrow={t('nav.group.administration')}
                    title={t('myPlan.title')}
                    description={t('myPlan.description')}
                    actions={
                        <Button onClick={() => setPaying('any')}>
                            <Send
                                className="rtl:-scale-x-100"
                                aria-hidden="true"
                            />
                            {t('myPlan.paid')}
                        </Button>
                    }
                />

                {checkout && (
                    <OnlineResult
                        checkout={checkout}
                        checkUrl={check.url(checkout.reference)}
                    />
                )}

                <div className="grid items-start gap-5 lg:grid-cols-2">
                    <Panel title={t('platform.plan')}>
                        <dl className="grid gap-x-4 gap-y-3 text-sm sm:grid-cols-2">
                            <Detail label={t('platform.plan')}>
                                <bdi className="font-semibold">
                                    {planName(plan)}
                                </bdi>{' '}
                                {plan.cancelled ? (
                                    <Pill tone="bad">
                                        {t('platform.period.cancelled')}
                                    </Pill>
                                ) : (
                                    <StateBadge state={plan.state} />
                                )}
                            </Detail>
                            <Detail label={t('platform.field.price')}>
                                {plan.plan && price(plan.price, plan.billing)}
                            </Detail>
                            <Detail label={t('platform.endsOn')}>
                                {plan.ends_on
                                    ? formatDate(plan.ends_on, locale)
                                    : t('platform.noEnd')}
                            </Detail>
                            <Detail label={t('platform.invoices.left')}>
                                <Money
                                    value={owed}
                                    className={`font-semibold ${owed > 0 ? 'text-danger-ink' : ''}`}
                                />
                            </Detail>
                        </dl>
                    </Panel>

                    <Panel title={t('pay.title')} hint={t('myPlan.payHint')}>
                        {accounts.length === 0 && (
                            <p className="text-sm text-muted-foreground">
                                {t('myPlan.noAccounts')}
                            </p>
                        )}
                        <ul className="grid gap-4 divide-y divide-border empty:hidden">
                            {accounts.map((account) => (
                                <li
                                    key={account.id}
                                    className="pt-4 first:pt-0"
                                >
                                    <AccountDetails account={account} />
                                </li>
                            ))}
                        </ul>
                    </Panel>
                </div>

                <Stats>
                    {usage.map(({ kind, used, limit }) => (
                        <Stat
                            key={kind}
                            label={t(KINDS[kind].label)}
                            icon={KINDS[kind].icon}
                            tone={
                                limit !== null && used > limit ? 'bad' : 'plain'
                            }
                            value={
                                <bdi dir="ltr" className="tabular-nums">
                                    {kind === 'storage'
                                        ? fileSize(used, locale)
                                        : n(used)}
                                    {limit !== null &&
                                        ` / ${kind === 'storage' ? fileSize(limit, locale) : n(limit)}`}
                                </bdi>
                            }
                            bar={
                                limit
                                    ? Math.min(100, (used / limit) * 100)
                                    : undefined
                            }
                        />
                    ))}
                </Stats>

                <Panel title={t('platform.invoices.title')}>
                    {invoices.data.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            {t('platform.invoices.empty')}
                        </p>
                    ) : (
                        <InvoiceTable
                            rows={invoices.data}
                            own
                            pay={(row) => (
                                <>
                                    {gateways.length > 0 && !row.waiting && (
                                        <Button
                                            size="sm"
                                            onClick={() => setOnline(row)}
                                        >
                                            <CreditCard aria-hidden="true" />
                                            {t('myPlan.online.pay')}
                                        </Button>
                                    )}
                                    <Button
                                        size="sm"
                                        variant={
                                            gateways.length > 0
                                                ? 'outline'
                                                : 'default'
                                        }
                                        onClick={() => setPaying(row.id)}
                                    >
                                        {t('myPlan.paid')}
                                    </Button>
                                </>
                            )}
                        />
                    )}
                    <Pager links={invoices.links} />
                </Panel>

                <Panel title={t('myPlan.payments')}>
                    {payments.data.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            {t('platform.payments.empty')}
                        </p>
                    ) : (
                        <PaymentTable rows={payments.data} own />
                    )}
                    <Pager links={payments.links} />
                </Panel>
            </AdminPageContent>

            {online && (
                <PayOnline
                    invoice={online}
                    gateways={gateways}
                    onClose={close}
                />
            )}
            {paying !== null && (
                <SendPayment
                    invoices={openInvoices}
                    invoice={paying === 'any' ? null : paying}
                    onClose={close}
                />
            )}
        </>
    );
}

/** Tells the software office about a payment. It checks the payment first. */
function SendPayment({
    invoices,
    invoice,
    onClose,
}: {
    invoices: OpenInvoice[];
    invoice: number | null;
    onClose: () => void;
}) {
    const { t } = useI18n();
    const errors = useErrors();
    const { processing, options } = useMoneySave();
    const leftOn = (id: string) =>
        invoices.find((item) => String(item.id) === id)?.left.toString() ?? '';
    // With only one invoice there is little doubt which one it is.
    const first = (
        invoice ?? (invoices.length === 1 ? invoices[0].id : '')
    ).toString();
    const [form, setForm] = useState({
        invoice_id: first,
        amount: leftOn(first),
        paid_on: today(),
        method: 'bank',
        reference: '',
        note: '',
        request_key: newKey(),
    });
    const [proof, setProof] = useState<File | null>(null);
    const set = (change: Partial<typeof form>) =>
        setForm((current) => ({ ...current, ...change }));

    return (
        <FormDialog
            title={t('myPlan.paid')}
            text={t('myPlan.paidText')}
            onClose={onClose}
            onSubmit={() =>
                router.post(
                    pay.url(),
                    { ...form, proof },
                    { ...options(onClose), forceFormData: true },
                )
            }
        >
            <InvoiceSelect
                value={form.invoice_id}
                invoices={invoices}
                error={errors.invoice_id}
                onChange={(invoice_id) =>
                    set({ invoice_id, amount: leftOn(invoice_id) })
                }
            />
            <div className="grid gap-3 sm:grid-cols-2">
                <Field label={t('finance.amount')} needed error={errors.amount}>
                    <AmountInput
                        value={form.amount}
                        invalid={Boolean(errors.amount)}
                        onChange={(amount) => set({ amount })}
                    />
                </Field>
                <Field
                    label={t('finance.paidOn')}
                    needed
                    error={errors.paid_on}
                >
                    <input
                        type="date"
                        required
                        max={today()}
                        className={inputClass}
                        value={form.paid_on}
                        onChange={(event) =>
                            set({ paid_on: event.target.value })
                        }
                    />
                </Field>
                <Field label={t('finance.method')} error={errors.method}>
                    <MethodSelect
                        value={form.method}
                        onChange={(method) => set({ method })}
                    />
                </Field>
                <Field
                    label={t('myPlan.reference')}
                    hint={t('myPlan.referenceHint')}
                    error={errors.reference}
                >
                    <input
                        dir="auto"
                        maxLength={100}
                        className={inputClass}
                        value={form.reference}
                        onChange={(event) =>
                            set({ reference: event.target.value })
                        }
                    />
                </Field>
            </div>
            <Field
                label={t('myPlan.proof')}
                hint={t('myPlan.proofHint')}
                error={errors.proof}
            >
                <input
                    type="file"
                    accept="image/png,image/jpeg,image/webp,application/pdf"
                    className="w-full text-sm file:me-3 file:rounded-md file:border-0 file:bg-muted file:px-3 file:py-2"
                    onChange={(event) =>
                        setProof(event.target.files?.[0] ?? null)
                    }
                />
            </Field>
            <Field label={t('finance.note')} error={errors.note}>
                <input
                    maxLength={500}
                    className={inputClass}
                    value={form.note}
                    onChange={(event) => set({ note: event.target.value })}
                />
            </Field>
            <InputError message={errors.action ?? errors.madrasa} />
            <FormButtons
                label={t('myPlan.send')}
                processing={processing}
                onCancel={onClose}
            />
        </FormDialog>
    );
}

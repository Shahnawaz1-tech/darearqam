import { Link, router } from '@inertiajs/react';
import { Printer } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { isolate } from '@/components/admissions/isolate';
import { Field, FormButtons } from '@/components/classwork/shared';
import { formatDate, inputClass } from '@/components/exams/shared';
import {
    CancelDialog,
    FormDialog,
    useErrors,
} from '@/components/finance/dialogs';
import {
    AmountInput,
    BillPill,
    Money,
    Pill,
    Table,
    newKey,
    today,
    useMoney,
    useMoneySave,
    type BillStatus,
} from '@/components/finance/shared';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import { invoice as ownPrint } from '@/routes/admin/plan';
import { cancel, print } from '@/routes/platform/invoices';
import { show } from '@/routes/platform/madrasas';
import { store } from '@/routes/platform/madrasas/invoices';

export type PlanInvoice = {
    id: number;
    number: string;
    title: string;
    from: string | null;
    to: string | null;
    amount: number;
    paid: number;
    left: number;
    issuedOn: string;
    dueOn: string;
    status: BillStatus;
    late: boolean;
    /** A payment for it was sent and is not checked yet. */
    waiting: boolean;
    note: string | null;
    by: string | null;
    cancelledBy: string | null;
    cancelReason: string | null;
    /** Only in the list of all madrasas. */
    madrasa?: { id: number; name: string | null };
};

const quiet = 'text-xs font-normal break-words text-muted-foreground';

/** So many days after another day. */
function daysLater(day: string, days: number): string {
    const date = new Date(`${day}T00:00:00Z`);
    date.setUTCDate(date.getUTCDate() + days);

    return date.toISOString().slice(0, 10);
}

/**
 * Invoices of one madrasa, or of all of them with the madrasa's name first. The
 * madrasa itself sees the same list and cannot cancel.
 */
export function InvoiceTable({
    rows,
    own = false,
    pay,
}: {
    rows: PlanInvoice[];
    own?: boolean;
    /** The button for an invoice that is not fully paid. */
    pay?: (row: PlanInvoice) => ReactNode;
}) {
    const { t, locale } = useI18n();
    const [cancelling, setCancelling] = useState<PlanInvoice | null>(null);

    return (
        <>
            <Table
                label={t('platform.invoices.title')}
                rows={rows}
                faded={(row) => row.status === 'cancelled'}
                columns={[
                    {
                        label: t(
                            rows[0]?.madrasa
                                ? 'platform.payments.madrasa'
                                : 'platform.payments.number',
                        ),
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
                                    <bdi dir="ltr">{row.number}</bdi>
                                )}{' '}
                                <BillPill status={row.status} late={row.late} />{' '}
                                {row.waiting && (
                                    <Pill tone="wait">
                                        {t('platform.invoices.waiting')}
                                    </Pill>
                                )}
                                <p className={quiet}>
                                    {row.madrasa && (
                                        <>
                                            <bdi dir="ltr">{row.number}</bdi>
                                            {' · '}
                                        </>
                                    )}
                                    <bdi>{row.title}</bdi>
                                </p>
                                {row.from && row.to && (
                                    <p className={quiet}>
                                        {t('platform.sub.fromTo', {
                                            from: formatDate(row.from, locale),
                                            to: formatDate(row.to, locale),
                                        })}
                                    </p>
                                )}
                                {row.status === 'cancelled' && (
                                    <p className={quiet}>
                                        {row.cancelledBy && (
                                            <>
                                                <bdi>{row.cancelledBy}</bdi>
                                                {': '}
                                            </>
                                        )}
                                        <bdi>{row.cancelReason}</bdi>
                                    </p>
                                )}
                            </>
                        ),
                    },
                    {
                        label: t('finance.dueDate'),
                        cell: (row) => (
                            <>
                                <span className="whitespace-nowrap">
                                    {formatDate(row.dueOn, locale)}
                                </span>
                                <p className="text-xs text-muted-foreground">
                                    {t('platform.invoices.issued', {
                                        date: formatDate(row.issuedOn, locale),
                                    })}
                                </p>
                            </>
                        ),
                    },
                    {
                        label: t('finance.amount'),
                        amount: true,
                        cell: (row) => <Money value={row.amount} />,
                    },
                    {
                        label: t('platform.invoices.left'),
                        amount: true,
                        cell: (row) => (
                            <Money
                                value={row.left}
                                className={`font-semibold ${row.late ? 'text-danger-ink' : ''}`}
                            />
                        ),
                    },
                ]}
                actions={(row) => (
                    <>
                        {row.left > 0 && pay?.(row)}
                        <Button asChild size="sm" variant="outline">
                            <a
                                href={
                                    own
                                        ? ownPrint.url(row.id)
                                        : print.url(row.id)
                                }
                                target="_blank"
                                rel="noopener"
                            >
                                <Printer aria-hidden="true" />
                                {t('finance.print')}
                            </a>
                        </Button>
                        {!own && row.status === 'pending' && !row.waiting && (
                            <Button
                                size="sm"
                                variant="outline"
                                onClick={() => setCancelling(row)}
                            >
                                {t('platform.invoices.cancel')}
                            </Button>
                        )}
                    </>
                )}
            />
            {cancelling && (
                <CancelDialog
                    url={cancel.url(cancelling.id)}
                    title={t('platform.invoices.cancel')}
                    text={t('platform.invoices.cancelText', {
                        number: isolate(cancelling.number),
                    })}
                    action={t('platform.invoices.cancel')}
                    onClose={() => setCancelling(null)}
                />
            )}
        </>
    );
}

/** A new invoice, filled in for the next period of the plan. */
export function InvoiceForm({
    madrasa,
    price,
    from,
    to,
    onClose,
}: {
    madrasa: { id: number; name: string; plan: string | null };
    /** What was agreed for one period of its plan. */
    price: string | null;
    /** The next period, if its plan can be renewed. */
    from: string | null;
    to: string | null;
    onClose: () => void;
}) {
    const { t } = useI18n();
    const money = useMoney();
    const errors = useErrors();
    const { processing, options } = useMoneySave();
    const usual = price === null ? 0 : Math.round(Number(price));
    const [form, setForm] = useState({
        title: madrasa.plan ?? '',
        period_from: from ?? '',
        period_to: to ?? '',
        amount: usual > 0 ? String(usual) : '',
        issued_on: today(),
        due_on: daysLater(today(), 7),
        note: '',
        request_key: newKey(),
    });
    const set = (change: Partial<typeof form>) =>
        setForm((current) => ({ ...current, ...change }));
    const day = (
        field: 'period_from' | 'period_to' | 'issued_on' | 'due_on',
        rules: { min?: string; max?: string; required?: boolean },
    ) => (
        <input
            type="date"
            {...rules}
            className={inputClass}
            value={form[field]}
            onChange={(event) => set({ [field]: event.target.value })}
        />
    );

    return (
        <FormDialog
            title={t('platform.invoices.add')}
            text={madrasa.name}
            onClose={onClose}
            onSubmit={() =>
                router.post(store.url(madrasa.id), form, options(onClose))
            }
        >
            <Field
                label={t('platform.invoices.for')}
                hint={t('platform.invoices.forHint')}
                needed
                error={errors.title}
            >
                <input
                    required
                    maxLength={150}
                    className={inputClass}
                    value={form.title}
                    onChange={(event) => set({ title: event.target.value })}
                />
            </Field>
            <div className="grid gap-3 sm:grid-cols-2">
                <Field
                    label={t('platform.invoices.from')}
                    error={errors.period_from}
                >
                    {day('period_from', { required: form.period_to !== '' })}
                </Field>
                <Field
                    label={t('platform.invoices.to')}
                    error={errors.period_to}
                >
                    {day('period_to', {
                        min: form.period_from || undefined,
                        required: form.period_from !== '',
                    })}
                </Field>
                <Field
                    label={t('finance.amount')}
                    hint={
                        usual > 0
                            ? t('platform.invoices.usual', {
                                  amount: money(usual),
                              })
                            : undefined
                    }
                    needed
                    error={errors.amount}
                >
                    <AmountInput
                        value={form.amount}
                        invalid={Boolean(errors.amount)}
                        onChange={(amount) => set({ amount })}
                    />
                </Field>
                <Field
                    label={t('platform.invoices.date')}
                    needed
                    error={errors.issued_on}
                >
                    {day('issued_on', { required: true, max: today() })}
                </Field>
                <Field
                    label={t('platform.invoices.payBy')}
                    needed
                    error={errors.due_on}
                >
                    {day('due_on', { required: true, min: form.issued_on })}
                </Field>
            </div>
            <Field
                label={t('finance.note')}
                hint={t('platform.invoices.noteHint')}
                error={errors.note}
            >
                <textarea
                    maxLength={500}
                    className={`${inputClass} h-20 py-2`}
                    value={form.note}
                    onChange={(event) => set({ note: event.target.value })}
                />
            </Field>
            <p className="text-xs text-muted-foreground">
                {t('platform.invoices.emailed')}
            </p>
            <InputError message={errors.action} />
            <FormButtons
                label={t('platform.invoices.save')}
                processing={processing}
                onCancel={onClose}
            />
        </FormDialog>
    );
}

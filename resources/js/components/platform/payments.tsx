import { Link, router } from '@inertiajs/react';
import { FileText } from 'lucide-react';
import { useState } from 'react';
import { Suggestions } from '@/components/academics/form';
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
    MethodSelect,
    Money,
    Pill,
    Table,
    newKey,
    today,
    useMoney,
    useMoneySave,
    type Method,
} from '@/components/finance/shared';
import InputError from '@/components/input-error';
import { Detail } from '@/components/platform/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import { proof as ownProof } from '@/routes/admin/plan';
import { show } from '@/routes/platform/madrasas';
import { store } from '@/routes/platform/madrasas/payments';
import {
    cancel,
    proof,
    refund,
    refuse,
    verify,
} from '@/routes/platform/payments';
import { cancel as cancelRefund } from '@/routes/platform/refunds';

/** An invoice a payment can be for. */
export type OpenInvoice = {
    id: number;
    number: string;
    title: string;
    left: number;
    /** The last day it is for, when that is later than the one there is now. */
    suggested: string | null;
};

type Refund = {
    id: number;
    number: string;
    date: string;
    amount: number;
    method: Method;
    reference: string | null;
    reason: string;
    by: string | null;
    cancelled: boolean;
};

export type PlanPayment = {
    id: number;
    number: string;
    date: string;
    amount: number;
    method: Method;
    reference: string | null;
    note: string | null;
    by: string | null;
    cancelled: boolean;
    cancelledBy: string | null;
    cancelReason: string | null;
    state: 'waiting' | 'verified' | 'refused';
    /** The madrasa sent it. Otherwise the platform wrote it down. */
    fromMadrasa: boolean;
    checkedBy: string | null;
    refuseReason: string | null;
    hasProof: boolean;
    invoice: { id: number; number: string } | null;
    /** What can still be paid back. */
    refundable: number;
    refunds: Refund[];
    /** Only while it waits, and only for the platform. */
    check?: {
        invoices: OpenInvoice[];
        suggested: string | null;
        endsOn: string | null;
        canMoveEnd: boolean;
        /** Other payments with the same transaction number. */
        sameReference: string[];
    } | null;
    /** Only in the list of all madrasas. */
    madrasa?: { id: number; name: string | null };
};

type Doing = {
    what: 'check' | 'refuse' | 'refund' | 'cancel';
    payment: PlanPayment;
};

const quiet = 'text-xs font-normal break-words text-muted-foreground';

function StatePill({ row, own }: { row: PlanPayment; own: boolean }) {
    const { t } = useI18n();

    if (row.cancelled)
        return <Pill tone="quiet">{t('finance.status.cancelled')}</Pill>;
    if (row.state === 'waiting')
        return <Pill tone="wait">{t('platform.payments.state.waiting')}</Pill>;
    if (row.state === 'refused')
        return <Pill tone="bad">{t('platform.payments.state.refused')}</Pill>;

    return own ? (
        <Pill tone="good">{t('platform.payments.state.verified')}</Pill>
    ) : null;
}

/**
 * Payments of one madrasa, or of all of them with the madrasa's name first. The
 * madrasa itself sees the same list without the buttons.
 */
export function PaymentTable({
    rows,
    own = false,
}: {
    rows: PlanPayment[];
    own?: boolean;
}) {
    const { t, locale } = useI18n();
    const money = useMoney();
    const [doing, setDoing] = useState<Doing | null>(null);
    const [undoing, setUndoing] = useState<Refund | null>(null);
    const close = () => setDoing(null);

    return (
        <>
            <Table
                label={t('platform.payments.title')}
                rows={rows}
                faded={(row) => row.cancelled || row.state === 'refused'}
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
                                <StatePill row={row} own={own} />
                                {(row.madrasa || row.invoice) && (
                                    <p className={quiet}>
                                        <bdi dir="ltr">
                                            {[
                                                row.madrasa && row.number,
                                                row.invoice?.number,
                                            ]
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </bdi>
                                    </p>
                                )}
                                {row.note && (
                                    <p className={quiet}>
                                        <bdi>{row.note}</bdi>
                                    </p>
                                )}
                                {row.refuseReason && (
                                    <p className={quiet}>
                                        {row.checkedBy && (
                                            <>
                                                <bdi>{row.checkedBy}</bdi>
                                                {': '}
                                            </>
                                        )}
                                        <bdi>{row.refuseReason}</bdi>
                                    </p>
                                )}
                                {row.cancelled && (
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
                                {row.refunds.map((item) => (
                                    <div
                                        key={item.id}
                                        className={`${quiet} ${item.cancelled ? 'line-through opacity-60' : ''}`}
                                    >
                                        {t('platform.refund.line', {
                                            amount: money(item.amount),
                                            date: formatDate(item.date, locale),
                                            number: isolate(item.number),
                                        })}{' '}
                                        <bdi>{item.reason}</bdi>
                                        {!own && !item.cancelled && (
                                            <button
                                                type="button"
                                                onClick={() => setUndoing(item)}
                                                className="ms-2 inline-block min-h-6 font-medium text-danger-ink underline underline-offset-2 focus-visible:outline-2 focus-visible:outline-ring"
                                            >
                                                {t('platform.refund.cancel')}
                                            </button>
                                        )}
                                    </div>
                                ))}
                            </>
                        ),
                    },
                    {
                        label: t('finance.paidOn'),
                        cell: (row) => (
                            <>
                                <span className="whitespace-nowrap">
                                    {formatDate(row.date, locale)}
                                </span>
                                {row.by && (
                                    <p className="text-xs text-muted-foreground">
                                        <bdi>{row.by}</bdi>
                                    </p>
                                )}
                            </>
                        ),
                    },
                    {
                        label: t('finance.method'),
                        cell: (row) => (
                            <>
                                {t(`finance.method.${row.method}`)}
                                {row.reference && (
                                    <p className="text-xs break-all text-muted-foreground">
                                        <bdi>{row.reference}</bdi>
                                    </p>
                                )}
                                {row.hasProof && (
                                    <ProofLink
                                        url={
                                            own
                                                ? ownProof.url(row.id)
                                                : proof.url(row.id)
                                        }
                                    />
                                )}
                            </>
                        ),
                    },
                    {
                        label: t('finance.amount'),
                        amount: true,
                        cell: (row) => (
                            <Money
                                value={row.amount}
                                className="font-semibold"
                            />
                        ),
                    },
                ]}
                actions={
                    own
                        ? undefined
                        : (row) => (
                              <>
                                  {row.state === 'waiting' && row.check && (
                                      <Button
                                          size="sm"
                                          onClick={() =>
                                              setDoing({
                                                  what: 'check',
                                                  payment: row,
                                              })
                                          }
                                      >
                                          {t('platform.check.open')}
                                      </Button>
                                  )}
                                  {row.refundable > 0 && (
                                      <Button
                                          size="sm"
                                          variant="outline"
                                          onClick={() =>
                                              setDoing({
                                                  what: 'refund',
                                                  payment: row,
                                              })
                                          }
                                      >
                                          {t('platform.refund.add')}
                                      </Button>
                                  )}
                                  {row.refundable === row.amount && (
                                      <Button
                                          size="sm"
                                          variant="outline"
                                          onClick={() =>
                                              setDoing({
                                                  what: 'cancel',
                                                  payment: row,
                                              })
                                          }
                                      >
                                          {t('finance.cancelEntry')}
                                      </Button>
                                  )}
                              </>
                          )
                }
            />
            {doing?.what === 'check' && doing.payment.check && (
                <CheckPayment
                    payment={doing.payment}
                    check={doing.payment.check}
                    onRefuse={() =>
                        setDoing({ what: 'refuse', payment: doing.payment })
                    }
                    onClose={close}
                />
            )}
            {doing?.what === 'refuse' && (
                <CancelDialog
                    url={refuse.url(doing.payment.id)}
                    title={t('platform.check.refuse')}
                    text={t('platform.check.refuseText', {
                        number: isolate(doing.payment.number),
                    })}
                    action={t('platform.check.refuse')}
                    onClose={close}
                />
            )}
            {doing?.what === 'refund' && (
                <RefundForm payment={doing.payment} onClose={close} />
            )}
            {doing?.what === 'cancel' && (
                <CancelDialog
                    url={cancel.url(doing.payment.id)}
                    title={t('finance.cancelEntry')}
                    text={t('platform.payments.cancelHint', {
                        number: isolate(doing.payment.number),
                    })}
                    action={t('finance.cancelEntry')}
                    onClose={close}
                />
            )}
            {undoing && (
                <CancelDialog
                    url={cancelRefund.url(undoing.id)}
                    title={t('platform.refund.cancel')}
                    text={t('platform.refund.cancelText', {
                        number: isolate(undoing.number),
                    })}
                    action={t('platform.refund.cancel')}
                    onClose={() => setUndoing(null)}
                />
            )}
        </>
    );
}

function ProofLink({ url }: { url: string }) {
    const { t } = useI18n();

    return (
        <a
            href={url}
            download
            className="inline-flex min-h-6 items-center gap-1 text-xs font-medium text-brand-ink underline underline-offset-2 focus-visible:outline-2 focus-visible:outline-ring"
        >
            <FileText className="size-3.5" aria-hidden="true" />
            {t('platform.payments.proof')}
        </a>
    );
}

export function InvoiceSelect({
    value,
    invoices,
    error,
    onChange,
}: {
    value: string;
    invoices: OpenInvoice[];
    error?: string;
    onChange: (value: string) => void;
}) {
    const { t } = useI18n();
    const money = useMoney();

    if (invoices.length === 0) return null;

    return (
        <Field label={t('platform.payments.forInvoice')} error={error}>
            <select
                className={inputClass}
                value={value}
                onChange={(event) => onChange(event.target.value)}
            >
                <option value="">{t('platform.payments.noInvoice')}</option>
                {invoices.map((invoice) => (
                    <option key={invoice.id} value={invoice.id}>
                        {t('platform.payments.invoiceOption', {
                            number: isolate(invoice.number),
                            title: isolate(invoice.title),
                            left: money(invoice.left),
                        })}
                    </option>
                ))}
            </select>
        </Field>
    );
}

/** The plan's last day. It stays unless someone types or picks a new one here. */
function EndDate({
    value,
    endsOn,
    suggested,
    renews,
    error,
    onChange,
}: {
    value: string;
    endsOn: string | null;
    suggested: string | null;
    /** Whether a later day adds a period to its plan. */
    renews: boolean;
    error?: string;
    onChange: (value: string) => void;
}) {
    const { t, locale } = useI18n();

    return (
        <div className="grid gap-1.5">
            <Field
                label={t('platform.payments.newEnd')}
                hint={
                    endsOn
                        ? t(
                              renews
                                  ? 'platform.payments.newEndRenews'
                                  : 'platform.payments.newEndHint',
                              { date: formatDate(endsOn, locale) },
                          )
                        : t('platform.payments.newEndNone')
                }
                error={error}
            >
                <input
                    type="date"
                    className={inputClass}
                    value={value}
                    onChange={(event) => onChange(event.target.value)}
                />
            </Field>
            {suggested && value !== suggested && (
                <Suggestions
                    label={t('platform.payments.suggested')}
                    words={[formatDate(suggested, locale)]}
                    onPick={() => onChange(suggested)}
                />
            )}
        </div>
    );
}

/** A payment the madrasa sent: compare it with the account, then say yes or no. */
function CheckPayment({
    payment,
    check,
    onRefuse,
    onClose,
}: {
    payment: PlanPayment;
    check: NonNullable<PlanPayment['check']>;
    onRefuse: () => void;
    onClose: () => void;
}) {
    const { t, locale } = useI18n();
    const money = useMoney();
    const errors = useErrors();
    const { processing, options } = useMoneySave();
    const [form, setForm] = useState({
        invoice_id: payment.invoice?.id.toString() ?? '',
        access_ends_on: '',
    });
    const invoice = check.invoices.find(
        (item) => String(item.id) === form.invoice_id,
    );
    const left = invoice ? invoice.left - payment.amount : 0;

    return (
        <FormDialog
            title={t('platform.check.title')}
            text={t('platform.check.text')}
            onClose={onClose}
            onSubmit={() =>
                router.post(verify.url(payment.id), form, options(onClose))
            }
        >
            <dl className="grid grid-cols-2 gap-3 rounded-xl bg-muted/50 p-3 text-sm">
                {payment.madrasa && (
                    <Detail label={t('platform.payments.madrasa')} wide>
                        <bdi className="font-semibold break-words">
                            {payment.madrasa.name}
                        </bdi>
                    </Detail>
                )}
                <Detail label={t('finance.amount')}>
                    <Money value={payment.amount} className="font-semibold" />
                </Detail>
                <Detail label={t('finance.paidOn')}>
                    {formatDate(payment.date, locale)}
                </Detail>
                <Detail label={t('finance.method')}>
                    {t(`finance.method.${payment.method}`)}
                </Detail>
                <Detail label={t('finance.reference')}>
                    {payment.reference && (
                        <bdi className="break-all">{payment.reference}</bdi>
                    )}
                </Detail>
                <Detail label={t('platform.check.sentBy')}>
                    <bdi>{payment.by}</bdi>
                </Detail>
                <Detail label={t('platform.payments.proof')}>
                    {payment.hasProof && (
                        <ProofLink url={proof.url(payment.id)} />
                    )}
                </Detail>
                {payment.note && (
                    <Detail label={t('finance.note')} wide>
                        <bdi>{payment.note}</bdi>
                    </Detail>
                )}
            </dl>
            {check.sameReference.length > 0 && (
                <p className="rounded-xl bg-danger-soft p-3 text-sm text-danger-ink">
                    {t('platform.check.sameReference', {
                        numbers: isolate(check.sameReference.join(', ')),
                    })}
                </p>
            )}
            <InvoiceSelect
                value={form.invoice_id}
                invoices={check.invoices}
                error={errors.invoice_id}
                onChange={(invoice_id) => setForm({ ...form, invoice_id })}
            />
            {invoice && left !== 0 && (
                <p className="text-sm">
                    {left > 0
                        ? t('platform.check.stillLeft', {
                              amount: money(left),
                          })
                        : t('platform.check.tooMuch', {
                              amount: money(-left),
                          })}
                </p>
            )}
            {check.canMoveEnd && (
                <EndDate
                    value={form.access_ends_on}
                    endsOn={check.endsOn}
                    suggested={invoice ? invoice.suggested : check.suggested}
                    renews={check.suggested !== null}
                    error={errors.access_ends_on}
                    onChange={(access_ends_on) =>
                        setForm({ ...form, access_ends_on })
                    }
                />
            )}
            <InputError message={errors.payment ?? errors.action} />
            <div className="flex flex-wrap items-end justify-between gap-2">
                <Button
                    type="button"
                    variant="outline"
                    className="text-danger-ink hover:text-danger-ink"
                    disabled={processing}
                    onClick={onRefuse}
                >
                    {t('platform.check.refuse')}
                </Button>
                <FormButtons
                    label={t('platform.check.confirm')}
                    cancel={t('classwork.back')}
                    processing={processing}
                    onCancel={onClose}
                />
            </div>
        </FormDialog>
    );
}

/** Writes down money the platform owner sent back. */
function RefundForm({
    payment,
    onClose,
}: {
    payment: PlanPayment;
    onClose: () => void;
}) {
    const { t } = useI18n();
    const money = useMoney();
    const errors = useErrors();
    const { processing, options } = useMoneySave();
    const [form, setForm] = useState({
        amount: String(payment.refundable),
        refunded_on: today(),
        method: payment.method as string,
        reference: '',
        reason: '',
        request_key: newKey(),
    });
    const set = (change: Partial<typeof form>) =>
        setForm((current) => ({ ...current, ...change }));

    return (
        <FormDialog
            title={t('platform.refund.title', {
                number: isolate(payment.number),
            })}
            text={t('platform.refund.text', {
                amount: money(payment.refundable),
            })}
            onClose={onClose}
            onSubmit={() =>
                router.post(refund.url(payment.id), form, options(onClose))
            }
        >
            <div className="grid gap-3 sm:grid-cols-2">
                <Field label={t('finance.amount')} needed error={errors.amount}>
                    <AmountInput
                        value={form.amount}
                        max={payment.refundable}
                        invalid={Boolean(errors.amount)}
                        onChange={(amount) => set({ amount })}
                    />
                </Field>
                <Field
                    label={t('platform.refund.on')}
                    needed
                    error={errors.refunded_on}
                >
                    <input
                        type="date"
                        required
                        min={payment.date}
                        max={today()}
                        className={inputClass}
                        value={form.refunded_on}
                        onChange={(event) =>
                            set({ refunded_on: event.target.value })
                        }
                    />
                </Field>
                <Field label={t('platform.refund.by')} error={errors.method}>
                    <MethodSelect
                        value={form.method}
                        onChange={(method) => set({ method })}
                    />
                </Field>
                <Field
                    label={t('finance.reference')}
                    hint={t('finance.referenceHint')}
                    error={errors.reference}
                >
                    <input
                        className={inputClass}
                        maxLength={100}
                        value={form.reference}
                        onChange={(event) =>
                            set({ reference: event.target.value })
                        }
                    />
                </Field>
            </div>
            <Field
                label={t('finance.reason')}
                hint={t('platform.refund.reasonHint')}
                needed
                error={errors.reason}
            >
                <textarea
                    required
                    minLength={5}
                    maxLength={255}
                    className={`${inputClass} h-20 py-2`}
                    value={form.reason}
                    onChange={(event) => set({ reason: event.target.value })}
                />
            </Field>
            {payment.invoice && (
                <p className="rounded-xl bg-info-soft p-3 text-sm text-info-ink">
                    {t('platform.refund.invoice', {
                        number: isolate(payment.invoice.number),
                    })}
                </p>
            )}
            <FormButtons
                label={t('platform.refund.save')}
                cancel={t('classwork.back')}
                processing={processing}
                onCancel={onClose}
            />
        </FormDialog>
    );
}

/** One payment, with a new end date only if the owner types or picks one. */
export function PaymentForm({
    madrasa,
    price,
    invoices,
    invoice,
    suggested,
    onClose,
}: {
    madrasa: {
        id: number;
        name: string;
        trial: boolean;
        ends_on: string | null;
    };
    /** What was agreed for its plan, shown as a reminder. */
    price: string | null;
    invoices: OpenInvoice[];
    /** The invoice whose button was pressed. */
    invoice: number | null;
    /** The end date one more period would give. Null: there is nothing to renew. */
    suggested: string | null;
    onClose: () => void;
}) {
    const { t } = useI18n();
    const errors = useErrors();
    const { processing, options } = useMoneySave();
    const leftOn = (id: string) =>
        invoices.find((item) => String(item.id) === id)?.left.toString() ?? '';
    const first = invoice?.toString() ?? '';
    const [form, setForm] = useState({
        invoice_id: first,
        amount: leftOn(first),
        paid_on: today(),
        method: 'bank',
        reference: '',
        note: '',
        access_ends_on: '',
        request_key: newKey(),
    });
    const set = (change: Partial<typeof form>) =>
        setForm((current) => ({ ...current, ...change }));
    const chosen = invoices.find((item) => String(item.id) === form.invoice_id);

    return (
        <FormDialog
            title={t('platform.payments.add')}
            text={madrasa.name}
            onClose={onClose}
            onSubmit={() =>
                router.post(store.url(madrasa.id), form, options(onClose))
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
                <Field
                    label={t('finance.amount')}
                    error={errors.amount}
                    hint={price ?? undefined}
                >
                    <AmountInput
                        value={form.amount}
                        invalid={Boolean(errors.amount)}
                        onChange={(amount) => set({ amount })}
                    />
                </Field>
                <Field label={t('finance.paidOn')} error={errors.paid_on}>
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
                    label={t('finance.reference')}
                    hint={t('finance.referenceHint')}
                    error={errors.reference}
                >
                    <input
                        className={inputClass}
                        maxLength={100}
                        value={form.reference}
                        onChange={(event) =>
                            set({ reference: event.target.value })
                        }
                    />
                </Field>
            </div>
            <Field label={t('finance.note')} error={errors.note}>
                <input
                    className={inputClass}
                    maxLength={500}
                    value={form.note}
                    onChange={(event) => set({ note: event.target.value })}
                />
            </Field>
            <EndDate
                value={form.access_ends_on}
                endsOn={madrasa.ends_on}
                suggested={chosen ? chosen.suggested : suggested}
                renews={suggested !== null}
                error={errors.access_ends_on}
                onChange={(access_ends_on) => set({ access_ends_on })}
            />
            {madrasa.trial && (
                <p className="rounded-lg bg-info-soft p-3 text-sm text-info-ink">
                    {t('platform.payments.onTrial')}
                </p>
            )}
            <InputError message={errors.action} />
            <FormButtons
                label={t('finance.savePayment')}
                processing={processing}
                onCancel={onClose}
            />
        </FormDialog>
    );
}

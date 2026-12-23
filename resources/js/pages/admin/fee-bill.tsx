import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import {
    Field,
    FormButtons,
    formatDateTime,
} from '@/components/classwork/shared';
import { formatDate, inputClass } from '@/components/exams/shared';
import {
    AmountReasonDialog,
    CancelDialog,
    FormDialog,
    PaymentDialog,
    useErrors,
} from '@/components/finance/dialogs';
import { History, type HistoryRow } from '@/components/finance/history';
import {
    AmountInput,
    BillPill,
    Money,
    Panel,
    Pill,
    Stat,
    Stats,
    monthName,
    useMoney,
    useMoneySave,
    type Method,
} from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import type { BillRow } from '@/pages/admin/fees';
import { print as printReceipt } from '@/routes/admin/documents/fee-receipts';
import { print as printChallan } from '@/routes/admin/documents/fee-vouchers';
import { cancel, index, show, update } from '@/routes/admin/fees';
import {
    cancel as cancelDiscount,
    store as giveDiscount,
} from '@/routes/admin/fees/discounts';
import { reverse, store as collect } from '@/routes/admin/fees/payments';

type Bill = BillRow & {
    branch: string | null;
    subtotal: number;
    discount: number;
    lines: { name: string; amount: number }[];
    fixedAmount: boolean;
    note: string | null;
    madeBy: string | null;
    madeAt: string | null;
    cancelledBy: string | null;
    cancelledAt: string | null;
    cancelReason: string | null;
};
type Payment = {
    id: number;
    receipt: string;
    amount: number;
    reversed: number;
    reversals: {
        id: number;
        amount: number;
        reason: string;
        by: string | null;
        on: string | null;
    }[];
    paidOn: string;
    method: Method;
    reference: string | null;
    by: string | null;
};
type Discount = {
    id: number;
    amount: number;
    reason: string;
    by: string | null;
    cancelled: boolean;
    cancelReason: string | null;
};
type Props = {
    bill: Bill;
    payments: Payment[];
    discounts: Discount[];
    older: { id: number; number: string; title: string; balance: number }[];
    history: HistoryRow[];
    canApprove: boolean;
};

export default function FeeBill({
    bill,
    payments,
    discounts,
    older,
    history,
    canApprove,
}: Props) {
    const { t, locale } = useI18n();
    const money = useMoney();
    const [dialog, setDialog] = useState<ReactNode>(null);
    const close = () => setDialog(null);
    const live = bill.status !== 'cancelled';

    return (
        <AdminPageContent>
            <Head title={`${bill.number} · ${bill.student?.name ?? ''}`} />
            <Button asChild variant="ghost" size="sm" className="self-start">
                <Link href={index.url()}>
                    <ArrowLeft className="size-4 rtl:rotate-180" />
                    {t('finance.bills.title')}
                </Link>
            </Button>
            <AdminPageHeader
                title={bill.student?.name ?? ''}
                description={[
                    bill.student?.father,
                    bill.student?.class,
                    bill.student?.number,
                    bill.branch,
                ]
                    .filter(Boolean)
                    .join(' · ')}
                actions={
                    <>
                        {bill.balance > 0 && (
                            <Button
                                onClick={() =>
                                    setDialog(
                                        <PaymentDialog
                                            url={collect.url(bill.id)}
                                            name={bill.student?.name ?? ''}
                                            owed={bill.balance}
                                            onClose={close}
                                        />,
                                    )
                                }
                            >
                                {t('finance.takePayment')}
                            </Button>
                        )}
                        <Button asChild variant="outline">
                            <a
                                href={printChallan.url(bill.id)}
                                target="_blank"
                                rel="noreferrer"
                            >
                                <Printer className="size-4" />
                                {t('finance.printChallan')}
                            </a>
                        </Button>
                    </>
                }
            />

            <Panel
                title={bill.title}
                actions={<BillPill status={bill.status} late={bill.late} />}
            >
                <p className="text-sm text-muted-foreground">
                    <bdi dir="ltr">{bill.number}</bdi>
                    {bill.month && ` · ${monthName(bill.month, locale)}`}
                    {' · '}
                    {t('finance.dueDate')}: {formatDate(bill.dueDate, locale)}
                </p>
                {bill.lines.length > 1 && (
                    <ul className="divide-y divide-border text-sm">
                        {bill.lines.map((line, position) => (
                            <li
                                key={position}
                                className="flex justify-between gap-3 py-1.5"
                            >
                                <bdi className="break-words">{line.name}</bdi>
                                <Money value={line.amount} />
                            </li>
                        ))}
                    </ul>
                )}
                {bill.note && (
                    <p className="text-sm break-words">
                        <bdi>{bill.note}</bdi>
                    </p>
                )}
                {!live && (
                    <p className="rounded-lg bg-muted p-3 text-sm">
                        {t('finance.cancelledBy', {
                            name: bill.cancelledBy ?? '—',
                            date: bill.cancelledAt
                                ? formatDateTime(bill.cancelledAt, locale)
                                : '—',
                        })}{' '}
                        <bdi>{bill.cancelReason}</bdi>
                    </p>
                )}
                <p className="text-xs text-muted-foreground">
                    {t('finance.madeBy', {
                        name: bill.madeBy ?? '—',
                        date: bill.madeAt
                            ? formatDateTime(bill.madeAt, locale)
                            : '—',
                    })}
                </p>
            </Panel>

            <Stats>
                <Stat
                    label={t('finance.fee')}
                    value={<Money value={bill.subtotal} />}
                />
                <Stat
                    label={t('finance.concession')}
                    value={<Money value={bill.discount} />}
                />
                <Stat
                    label={t('finance.paid')}
                    value={<Money value={bill.paid} />}
                    tone="good"
                />
                <Stat
                    label={t('finance.left')}
                    value={<Money value={bill.balance} />}
                    tone={bill.late ? 'bad' : 'plain'}
                />
            </Stats>

            {live && (
                <div className="flex flex-wrap gap-2">
                    <Button
                        variant="outline"
                        onClick={() =>
                            setDialog(
                                <CorrectBill
                                    bill={bill}
                                    canApprove={canApprove}
                                    onClose={close}
                                />,
                            )
                        }
                    >
                        {t('finance.bills.correct')}
                    </Button>
                    {canApprove && bill.balance > 0 && (
                        <Button
                            variant="outline"
                            onClick={() =>
                                setDialog(
                                    <AmountReasonDialog
                                        url={giveDiscount.url(bill.id)}
                                        title={t('finance.bills.takeOff')}
                                        text={t('finance.bills.takeOffHint', {
                                            amount: money(bill.balance),
                                        })}
                                        action={t('finance.bills.takeOff')}
                                        max={bill.balance}
                                        onClose={close}
                                    />,
                                )
                            }
                        >
                            {t('finance.bills.takeOff')}
                        </Button>
                    )}
                    {canApprove && (
                        <Button
                            variant="outline"
                            disabled={bill.paid > 0}
                            onClick={() =>
                                setDialog(
                                    <CancelDialog
                                        url={cancel.url(bill.id)}
                                        title={t('finance.bills.cancel')}
                                        text={t('finance.bills.cancelHint')}
                                        action={t('finance.bills.cancel')}
                                        onClose={close}
                                    />,
                                )
                            }
                        >
                            {t('finance.bills.cancel')}
                        </Button>
                    )}
                    {canApprove && bill.paid > 0 && (
                        <p className="self-center text-xs text-muted-foreground">
                            {t('finance.bills.cancelBlocked')}
                        </p>
                    )}
                    {!canApprove && (
                        <p className="self-center text-xs text-muted-foreground">
                            {t('finance.needsApproval')}
                        </p>
                    )}
                </div>
            )}

            <Panel title={t('finance.payments')}>
                {payments.length === 0 && (
                    <p className="text-sm text-muted-foreground">
                        {t('finance.noPayments')}
                    </p>
                )}
                <ul className="divide-y divide-border text-sm">
                    {payments.map((payment) => (
                        <li key={payment.id} className="py-3 first:pt-0">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <div className="min-w-0">
                                    <p className="font-semibold">
                                        <Money value={payment.amount} />{' '}
                                        {payment.reversed > 0 && (
                                            <Pill tone="bad">
                                                {t('finance.reversedAmount', {
                                                    amount: money(
                                                        payment.reversed,
                                                    ),
                                                })}
                                            </Pill>
                                        )}
                                    </p>
                                    <p className="text-xs break-words text-muted-foreground">
                                        <bdi dir="ltr">{payment.receipt}</bdi>
                                        {' · '}
                                        {formatDate(payment.paidOn, locale)}
                                        {' · '}
                                        {t(`finance.method.${payment.method}`)}
                                        {payment.reference && (
                                            <>
                                                {' · '}
                                                <bdi>{payment.reference}</bdi>
                                            </>
                                        )}
                                        {' · '}
                                        <bdi>{payment.by}</bdi>
                                    </p>
                                </div>
                                <div className="flex flex-wrap gap-2">
                                    <Button asChild size="sm" variant="outline">
                                        <a
                                            href={printReceipt.url(payment.id)}
                                            target="_blank"
                                            rel="noreferrer"
                                        >
                                            <Printer className="size-4" />
                                            {t('finance.receipt')}
                                        </a>
                                    </Button>
                                    {canApprove &&
                                        payment.reversed < payment.amount && (
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                onClick={() =>
                                                    setDialog(
                                                        <AmountReasonDialog
                                                            url={reverse.url(
                                                                payment.id,
                                                            )}
                                                            title={t(
                                                                'finance.reverse',
                                                            )}
                                                            text={t(
                                                                'finance.reverseHint',
                                                                {
                                                                    receipt:
                                                                        payment.receipt,
                                                                },
                                                            )}
                                                            action={t(
                                                                'finance.reverse',
                                                            )}
                                                            max={
                                                                payment.amount -
                                                                payment.reversed
                                                            }
                                                            amount={String(
                                                                payment.amount -
                                                                    payment.reversed,
                                                            )}
                                                            destructive
                                                            onClose={close}
                                                        />,
                                                    )
                                                }
                                            >
                                                {t('finance.reverse')}
                                            </Button>
                                        )}
                                </div>
                            </div>
                            {payment.reversals.map((reversal) => (
                                <p
                                    key={reversal.id}
                                    className="mt-1 text-xs break-words text-muted-foreground"
                                >
                                    <Money value={-reversal.amount} />
                                    {' · '}
                                    {formatDate(reversal.on, locale)}
                                    {' · '}
                                    <bdi>{reversal.reason}</bdi>
                                    {' · '}
                                    <bdi>{reversal.by}</bdi>
                                </p>
                            ))}
                        </li>
                    ))}
                </ul>
            </Panel>

            {discounts.length > 0 && (
                <Panel title={t('finance.concession')}>
                    <ul className="divide-y divide-border text-sm">
                        {discounts.map((discount) => (
                            <li
                                key={discount.id}
                                className={`flex flex-wrap items-center justify-between gap-2 py-2 first:pt-0 ${discount.cancelled ? 'opacity-60' : ''}`}
                            >
                                <div className="min-w-0">
                                    <p className="font-semibold">
                                        <Money value={discount.amount} />{' '}
                                        {discount.cancelled && (
                                            <Pill tone="quiet">
                                                {t('finance.status.cancelled')}
                                            </Pill>
                                        )}
                                    </p>
                                    <p className="text-xs break-words text-muted-foreground">
                                        <bdi>{discount.reason}</bdi> ·{' '}
                                        <bdi>{discount.by}</bdi>
                                        {discount.cancelReason && (
                                            <>
                                                {' · '}
                                                <bdi>
                                                    {discount.cancelReason}
                                                </bdi>
                                            </>
                                        )}
                                    </p>
                                </div>
                                {canApprove && live && !discount.cancelled && (
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() =>
                                            setDialog(
                                                <CancelDialog
                                                    url={cancelDiscount.url(
                                                        discount.id,
                                                    )}
                                                    title={t(
                                                        'finance.bills.putBack',
                                                    )}
                                                    text={t(
                                                        'finance.bills.putBackHint',
                                                        {
                                                            amount: money(
                                                                discount.amount,
                                                            ),
                                                        },
                                                    )}
                                                    action={t(
                                                        'finance.bills.putBack',
                                                    )}
                                                    onClose={close}
                                                />,
                                            )
                                        }
                                    >
                                        {t('finance.bills.putBack')}
                                    </Button>
                                )}
                            </li>
                        ))}
                    </ul>
                </Panel>
            )}

            {older.length > 0 && (
                <Panel title={t('finance.bills.others')}>
                    <ul className="divide-y divide-border text-sm">
                        {older.map((other) => (
                            <li
                                key={other.id}
                                className="flex flex-wrap justify-between gap-2 py-2 first:pt-0"
                            >
                                <Link
                                    href={show.url(other.id)}
                                    className="min-w-0 break-words underline-offset-4 hover:underline"
                                >
                                    <bdi>{other.title}</bdi>{' '}
                                    <bdi
                                        dir="ltr"
                                        className="text-xs text-muted-foreground"
                                    >
                                        {other.number}
                                    </bdi>
                                </Link>
                                <Money
                                    value={other.balance}
                                    className="font-semibold"
                                />
                            </li>
                        ))}
                    </ul>
                </Panel>
            )}

            <History rows={history} />
            {dialog}
        </AdminPageContent>
    );
}

function CorrectBill({
    bill,
    canApprove,
    onClose,
}: {
    bill: Bill;
    canApprove: boolean;
    onClose: () => void;
}) {
    const { t } = useI18n();
    const errors = useErrors();
    const { processing, options } = useMoneySave();
    const [form, setForm] = useState({
        title: bill.title,
        amount: String(bill.subtotal),
        due_date: bill.dueDate ?? '',
        note: bill.note ?? '',
    });
    const set = (change: Partial<typeof form>) =>
        setForm((current) => ({ ...current, ...change }));
    const locked = !canApprove || bill.fixedAmount;

    return (
        <FormDialog
            title={t('finance.bills.correct')}
            onClose={onClose}
            onSubmit={() =>
                router.patch(update.url(bill.id), form, options(onClose))
            }
        >
            <Field label={t('finance.bills.what')} error={errors.title}>
                <input
                    className={inputClass}
                    required
                    maxLength={100}
                    value={form.title}
                    onChange={(event) => set({ title: event.target.value })}
                />
            </Field>
            <div className="grid gap-3 sm:grid-cols-2">
                <Field
                    label={t('finance.amount')}
                    error={errors.amount}
                    hint={
                        locked
                            ? t(
                                  bill.fixedAmount
                                      ? 'finance.bills.amountFixed'
                                      : 'finance.bills.amountLocked',
                              )
                            : undefined
                    }
                >
                    {locked ? (
                        <input
                            className={inputClass}
                            readOnly
                            disabled
                            value={form.amount}
                        />
                    ) : (
                        <AmountInput
                            value={form.amount}
                            invalid={Boolean(errors.amount)}
                            onChange={(amount) => set({ amount })}
                        />
                    )}
                </Field>
                <Field label={t('finance.dueDate')} error={errors.due_date}>
                    <input
                        type="date"
                        className={inputClass}
                        value={form.due_date}
                        onChange={(event) =>
                            set({ due_date: event.target.value })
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
            <FormButtons
                label={t('finance.saveChanges')}
                processing={processing}
                onCancel={onClose}
            />
        </FormDialog>
    );
}

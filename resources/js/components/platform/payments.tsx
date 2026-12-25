import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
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
    useMoneySave,
    type Method,
} from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import { show } from '@/routes/platform/madrasas';
import { store } from '@/routes/platform/madrasas/payments';
import { cancel } from '@/routes/platform/payments';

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
    /** Only in the list of all madrasas. */
    madrasa?: { id: number; name: string | null };
};

/** Payments of one madrasa, or of all of them with the madrasa's name first. */
export function PaymentTable({ rows }: { rows: PlanPayment[] }) {
    const { t, locale } = useI18n();
    const [cancelling, setCancelling] = useState<PlanPayment | null>(null);

    return (
        <>
            <Table
                label={t('platform.payments.title')}
                rows={rows}
                faded={(row) => row.cancelled}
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
                                {row.cancelled && (
                                    <Pill tone="quiet">
                                        {t('finance.status.cancelled')}
                                    </Pill>
                                )}
                                {row.madrasa && (
                                    <p className="text-xs font-normal text-muted-foreground">
                                        <bdi dir="ltr">{row.number}</bdi>
                                    </p>
                                )}
                                {row.note && (
                                    <p className="text-xs font-normal break-words text-muted-foreground">
                                        <bdi>{row.note}</bdi>
                                    </p>
                                )}
                                {row.cancelled && (
                                    <p className="text-xs font-normal break-words text-muted-foreground">
                                        <bdi>{row.cancelledBy}</bdi>:{' '}
                                        <bdi>{row.cancelReason}</bdi>
                                    </p>
                                )}
                            </>
                        ),
                    },
                    {
                        label: t('finance.paidOn'),
                        cell: (row) => (
                            <>
                                {formatDate(row.date, locale)}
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
                actions={(row) =>
                    !row.cancelled && (
                        <Button
                            size="sm"
                            variant="outline"
                            onClick={() => setCancelling(row)}
                        >
                            {t('finance.cancelEntry')}
                        </Button>
                    )
                }
            />
            {cancelling && (
                <CancelDialog
                    url={cancel.url(cancelling.id)}
                    title={t('finance.cancelEntry')}
                    text={t('platform.payments.cancelHint', {
                        number: cancelling.number,
                    })}
                    action={t('finance.cancelEntry')}
                    onClose={() => setCancelling(null)}
                />
            )}
        </>
    );
}

/** One payment, with a new end date only if the owner types one. */
export function PaymentForm({
    madrasa,
    price,
    onClose,
}: {
    madrasa: {
        id: number;
        name: string;
        trial: boolean;
        ends_on: string | null;
    };
    /** What its plan costs per month, shown as a reminder. */
    price: string | null;
    onClose: () => void;
}) {
    const { t, locale } = useI18n();
    const errors = useErrors();
    const { processing, options } = useMoneySave();
    const [form, setForm] = useState({
        amount: '',
        paid_on: today(),
        method: 'bank',
        reference: '',
        note: '',
        access_ends_on: '',
        request_key: newKey(),
    });
    const set = (change: Partial<typeof form>) =>
        setForm((current) => ({ ...current, ...change }));

    return (
        <FormDialog
            title={t('platform.payments.add')}
            text={madrasa.name}
            onClose={onClose}
            onSubmit={() =>
                router.post(store.url(madrasa.id), form, options(onClose))
            }
        >
            <div className="grid gap-3 sm:grid-cols-2">
                <Field
                    label={t('finance.amount')}
                    error={errors.amount}
                    hint={
                        price === null
                            ? undefined
                            : t('platform.plans.price', {
                                  amount: Number(price).toLocaleString('en-PK'),
                              })
                    }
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
            <Field
                label={t('platform.payments.newEnd')}
                hint={
                    madrasa.ends_on
                        ? t('platform.payments.newEndHint', {
                              date: formatDate(madrasa.ends_on, locale),
                          })
                        : t('platform.payments.newEndNone')
                }
                error={errors.access_ends_on}
            >
                <input
                    type="date"
                    className={inputClass}
                    value={form.access_ends_on}
                    onChange={(event) =>
                        set({ access_ends_on: event.target.value })
                    }
                />
            </Field>
            {madrasa.trial && (
                <p className="rounded-lg bg-info-soft p-3 text-sm text-info-ink">
                    {t('platform.payments.onTrial')}
                </p>
            )}
            <FormButtons
                label={t('finance.savePayment')}
                processing={processing}
                onCancel={onClose}
            />
        </FormDialog>
    );
}

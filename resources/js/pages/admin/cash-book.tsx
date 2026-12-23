import { Head, router } from '@inertiajs/react';
import { ArrowLeftRight, Download, Printer } from 'lucide-react';
import { useState } from 'react';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import {
    EmptyCard,
    Field,
    FormButtons,
    Pager,
    type Paginated,
} from '@/components/classwork/shared';
import { formatDate, inputClass } from '@/components/exams/shared';
import {
    CancelDialog,
    FormDialog,
    useErrors,
} from '@/components/finance/dialogs';
import {
    AmountInput,
    Money,
    Panel,
    Pill,
    Stat,
    Stats,
    Table,
    monthName,
    newKey,
    today,
    useMoneySave,
} from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import { exportMethod, index, print } from '@/routes/admin/cash-book';
import { cancel, store } from '@/routes/admin/cash-book/transfers';

type Channel = 'cash' | 'bank';
type Entry = {
    key: string;
    date: string;
    type: string;
    number: string | null;
    details: string | null;
    category: string | null;
    fund: string;
    channel: Channel;
    in: number;
    out: number;
    cash: number | null;
    bank: number | null;
};
type Balances = { cash: number; bank: number };
type Transfer = {
    id: number;
    date: string;
    source: Channel;
    amount: number;
    fund: string;
    by: string | null;
    cancelled: boolean;
    cancelReason: string | null;
    canCancel: boolean;
};
type Props = {
    month: string;
    fund: string;
    kinds: string[];
    entries: Paginated<Entry>;
    opening: Balances | null;
    closing: Balances | null;
    received: number;
    paid: number;
    funds:
        | {
              kind: string;
              opening: number;
              received: number;
              paid: number;
              closing: number;
          }[]
        | null;
    income: { type: string; fund: string; amount: number }[];
    spending: { type: string; category: string | null; amount: number }[];
    transfers: Transfer[];
};

export default function CashBook(props: Props) {
    const { month, fund, kinds, entries, opening, closing, transfers } = props;
    const { t, locale } = useI18n();
    const [moving, setMoving] = useState(false);
    const [cancelling, setCancelling] = useState<Transfer | null>(null);
    const fundName = (kind: string) =>
        t(`finance.fund.${kind}` as TranslationKey);
    const typeName = (type: string) =>
        t(`finance.book.type.${type}` as TranslationKey);
    const query = { month, ...(fund ? { fund } : {}) };

    function show(next: { month?: string; fund?: string }) {
        const chosen = { month, fund, ...next };
        router.get(
            index.url(),
            chosen.fund ? chosen : { month: chosen.month },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    }

    return (
        <AdminPageContent>
            <Head title={t('finance.book.title')} />
            <AdminPageHeader
                title={t('finance.book.title')}
                description={t('finance.book.description')}
                actions={
                    <>
                        <Button onClick={() => setMoving(true)}>
                            <ArrowLeftRight className="size-4" />
                            {t('finance.book.transfer')}
                        </Button>
                        <Button asChild variant="outline">
                            <a
                                href={print.url({ query })}
                                target="_blank"
                                rel="noreferrer"
                            >
                                <Printer className="size-4" />
                                {t('finance.print')}
                            </a>
                        </Button>
                        <Button asChild variant="outline">
                            <a href={exportMethod.url({ query })}>
                                <Download className="size-4" />
                                {t('finance.download')}
                            </a>
                        </Button>
                    </>
                }
            />

            <div className="flex flex-wrap items-end gap-3">
                <Field label={t('finance.month')}>
                    <input
                        type="month"
                        className={inputClass}
                        value={month}
                        onChange={(event) =>
                            event.target.value &&
                            show({ month: event.target.value })
                        }
                    />
                </Field>
                <Field label={t('finance.fundLabel')}>
                    <select
                        className={inputClass}
                        value={fund}
                        onChange={(event) =>
                            show({ fund: event.target.value })
                        }
                    >
                        <option value="">{t('finance.all')}</option>
                        {kinds.map((kind) => (
                            <option key={kind} value={kind}>
                                {fundName(kind)}
                            </option>
                        ))}
                    </select>
                </Field>
            </div>

            <Stats>
                <Stat
                    label={t('finance.book.moneyIn')}
                    value={<Money value={props.received} />}
                    tone="good"
                />
                <Stat
                    label={t('finance.book.moneyOut')}
                    value={<Money value={props.paid} />}
                />
                {closing && opening && (
                    <>
                        <Stat
                            label={t('finance.book.cashInHand')}
                            value={<Money value={closing.cash} />}
                            hint={
                                <>
                                    {t('finance.book.atStart')}:{' '}
                                    <Money value={opening.cash} />
                                </>
                            }
                        />
                        <Stat
                            label={t('finance.book.inBank')}
                            value={<Money value={closing.bank} />}
                            hint={
                                <>
                                    {t('finance.book.atStart')}:{' '}
                                    <Money value={opening.bank} />
                                </>
                            }
                        />
                    </>
                )}
            </Stats>
            {!closing && (
                <p className="text-sm text-muted-foreground">
                    {t('finance.book.branchOnly')}
                </p>
            )}

            {props.funds && (
                <Panel
                    title={t('finance.book.funds', {
                        month: monthName(month, locale),
                    })}
                >
                    <Table
                        label={t('finance.donations.funds')}
                        rows={props.funds.map((row) => ({
                            ...row,
                            id: row.kind,
                        }))}
                        columns={[
                            {
                                label: t('finance.fundLabel'),
                                main: true,
                                cell: (row) => fundName(row.kind),
                            },
                            {
                                label: t('finance.book.atStart'),
                                amount: true,
                                cell: (row) => <Money value={row.opening} />,
                            },
                            {
                                label: t('finance.book.moneyIn'),
                                amount: true,
                                cell: (row) => <Money value={row.received} />,
                            },
                            {
                                label: t('finance.book.moneyOut'),
                                amount: true,
                                cell: (row) => <Money value={row.paid} />,
                            },
                            {
                                label: t('finance.book.atEnd'),
                                amount: true,
                                cell: (row) => (
                                    <Money
                                        value={row.closing}
                                        className="font-semibold"
                                    />
                                ),
                            },
                        ]}
                    />
                </Panel>
            )}

            <div className="grid gap-4 lg:grid-cols-2">
                <Summary
                    title={t('finance.book.moneyIn')}
                    rows={props.income.map((row) => ({
                        key: `${row.type}-${row.fund}`,
                        label: `${typeName(row.type)} · ${fundName(row.fund)}`,
                        amount: row.amount,
                    }))}
                />
                <Summary
                    title={t('finance.book.moneyOut')}
                    rows={props.spending.map((row) => ({
                        key: `${row.type}-${row.category}`,
                        label: row.category
                            ? row.category
                            : typeName(row.type),
                        amount: row.amount,
                    }))}
                />
            </div>

            <Panel title={t('finance.book.daily')}>
                {entries.data.length === 0 ? (
                    <EmptyCard>{t('finance.book.empty')}</EmptyCard>
                ) : (
                    <Table
                        label={t('finance.book.daily')}
                        rows={entries.data.map((entry) => ({
                            ...entry,
                            id: entry.key,
                        }))}
                        columns={[
                            {
                                label: t('finance.details'),
                                main: true,
                                cell: (entry) => (
                                    <>
                                        {typeName(entry.type)}
                                        <p className="text-xs font-normal break-words text-muted-foreground">
                                            <bdi dir="ltr">{entry.number}</bdi>
                                            {entry.details && (
                                                <>
                                                    {entry.number && ' · '}
                                                    <bdi>{entry.details}</bdi>
                                                </>
                                            )}
                                        </p>
                                    </>
                                ),
                            },
                            {
                                label: t('finance.date'),
                                cell: (entry) =>
                                    formatDate(entry.date, locale),
                            },
                            {
                                label: t('finance.method'),
                                cell: (entry) => (
                                    <>
                                        {t(`finance.method.${entry.channel}`)}
                                        <p className="text-xs text-muted-foreground">
                                            {fundName(entry.fund)}
                                        </p>
                                    </>
                                ),
                            },
                            {
                                label: t('finance.book.moneyIn'),
                                amount: true,
                                cell: (entry) =>
                                    entry.in ? (
                                        <Money
                                            value={entry.in}
                                            className="text-success-ink"
                                        />
                                    ) : (
                                        '—'
                                    ),
                            },
                            {
                                label: t('finance.book.moneyOut'),
                                amount: true,
                                cell: (entry) =>
                                    entry.out ? (
                                        <Money
                                            value={entry.out}
                                            className="text-danger-ink"
                                        />
                                    ) : (
                                        '—'
                                    ),
                            },
                            ...(opening
                                ? [
                                      {
                                          label: t('finance.book.cashInHand'),
                                          amount: true,
                                          cell: (entry: Entry) => (
                                              <Money value={entry.cash ?? 0} />
                                          ),
                                      },
                                      {
                                          label: t('finance.book.inBank'),
                                          amount: true,
                                          cell: (entry: Entry) => (
                                              <Money value={entry.bank ?? 0} />
                                          ),
                                      },
                                  ]
                                : []),
                        ]}
                    />
                )}
                <Pager links={entries.links} />
            </Panel>

            {transfers.length > 0 && (
                <Panel title={t('finance.book.transfers')}>
                    <ul className="divide-y divide-border text-sm">
                        {transfers.map((transfer) => (
                            <li
                                key={transfer.id}
                                className={`flex flex-wrap items-center justify-between gap-2 py-2 first:pt-0 ${transfer.cancelled ? 'opacity-60' : ''}`}
                            >
                                <div className="min-w-0">
                                    <p className="font-semibold">
                                        <Money value={transfer.amount} />{' '}
                                        {t(
                                            transfer.source === 'cash'
                                                ? 'finance.book.toBank'
                                                : 'finance.book.toCash',
                                        )}{' '}
                                        {transfer.cancelled && (
                                            <Pill tone="quiet">
                                                {t('finance.status.cancelled')}
                                            </Pill>
                                        )}
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        {formatDate(transfer.date, locale)} ·{' '}
                                        {fundName(transfer.fund)} ·{' '}
                                        <bdi>{transfer.by}</bdi>
                                        {transfer.cancelReason && (
                                            <>
                                                {' · '}
                                                <bdi>
                                                    {transfer.cancelReason}
                                                </bdi>
                                            </>
                                        )}
                                    </p>
                                </div>
                                {transfer.canCancel && (
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() => setCancelling(transfer)}
                                    >
                                        {t('finance.cancelEntry')}
                                    </Button>
                                )}
                            </li>
                        ))}
                    </ul>
                </Panel>
            )}

            {moving && (
                <TransferForm kinds={kinds} onClose={() => setMoving(false)} />
            )}
            {cancelling && (
                <CancelDialog
                    url={cancel.url(cancelling.id)}
                    title={t('finance.cancelEntry')}
                    text={t('finance.book.cancelHint')}
                    action={t('finance.cancelEntry')}
                    onClose={() => setCancelling(null)}
                />
            )}
        </AdminPageContent>
    );
}

function Summary({
    title,
    rows,
}: {
    title: string;
    rows: { key: string; label: string; amount: number }[];
}) {
    const { t } = useI18n();

    return (
        <Panel title={title}>
            {rows.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    {t('finance.book.nothing')}
                </p>
            ) : (
                <ul className="divide-y divide-border text-sm">
                    {rows.map((row) => (
                        <li
                            key={row.key}
                            className="flex justify-between gap-3 py-1.5"
                        >
                            <span className="min-w-0 break-words">
                                <bdi>{row.label}</bdi>
                            </span>
                            <Money value={row.amount} />
                        </li>
                    ))}
                </ul>
            )}
        </Panel>
    );
}

function TransferForm({
    kinds,
    onClose,
}: {
    kinds: string[];
    onClose: () => void;
}) {
    const { t } = useI18n();
    const errors = useErrors();
    const { processing, options } = useMoneySave();
    const [form, setForm] = useState({
        fund: 'general',
        source: 'cash' as Channel,
        amount: '',
        moved_on: today(),
        reference: '',
        request_key: newKey(),
    });
    const set = (change: Partial<typeof form>) =>
        setForm((current) => ({ ...current, ...change }));

    return (
        <FormDialog
            title={t('finance.book.transfer')}
            text={t('finance.book.transferHint')}
            onClose={onClose}
            onSubmit={() => router.post(store.url(), form, options(onClose))}
        >
            <div className="grid gap-3 sm:grid-cols-2">
                <Field
                    label={t('finance.book.direction')}
                    error={errors.source}
                >
                    <select
                        className={inputClass}
                        value={form.source}
                        onChange={(event) =>
                            set({ source: event.target.value as Channel })
                        }
                    >
                        <option value="cash">{t('finance.book.toBank')}</option>
                        <option value="bank">{t('finance.book.toCash')}</option>
                    </select>
                </Field>
                <Field label={t('finance.fundLabel')} error={errors.fund}>
                    <select
                        className={inputClass}
                        value={form.fund}
                        onChange={(event) => set({ fund: event.target.value })}
                    >
                        {kinds.map((kind) => (
                            <option key={kind} value={kind}>
                                {t(`finance.fund.${kind}` as TranslationKey)}
                            </option>
                        ))}
                    </select>
                </Field>
                <Field label={t('finance.amount')} error={errors.amount}>
                    <AmountInput
                        value={form.amount}
                        invalid={Boolean(errors.amount)}
                        onChange={(amount) => set({ amount })}
                    />
                </Field>
                <Field label={t('finance.date')} error={errors.moved_on}>
                    <input
                        type="date"
                        required
                        max={today()}
                        className={inputClass}
                        value={form.moved_on}
                        onChange={(event) =>
                            set({ moved_on: event.target.value })
                        }
                    />
                </Field>
            </div>
            <Field label={t('finance.reference')} error={errors.reference}>
                <input
                    className={inputClass}
                    maxLength={100}
                    value={form.reference}
                    onChange={(event) =>
                        set({ reference: event.target.value })
                    }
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

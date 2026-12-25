import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowDownLeft,
    ArrowLeftRight,
    ArrowUpRight,
    BookOpen,
    Download,
    Flag,
    Landmark,
    Printer,
} from 'lucide-react';
import { useState } from 'react';
import { Empty } from '@/components/academics/empty';
import {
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
    FinancePage,
    MonthPicker,
    MoreMenu,
    SelectBox,
    Shares,
    useFunds,
} from '@/components/finance/page';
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
    useMoney,
    useMoneySave,
} from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { useRefresh } from '@/hooks/use-refresh';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import { exportMethod, index, print } from '@/routes/admin/cash-book';
import { cancel, store } from '@/routes/admin/cash-book/transfers';
import { index as donations } from '@/routes/admin/donations';
import { index as expenses } from '@/routes/admin/expenses';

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
    reference: string | null;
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
    /** Today, for each fund. A branch does not see it. */
    held: Record<string, Balances> | null;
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
    const funds = useFunds();
    const [moving, setMoving] = useState(false);
    const [cancelling, setCancelling] = useState<Transfer | null>(null);
    const typeName = (type: string) =>
        t(`finance.book.type.${type}` as TranslationKey);
    const query = { month, ...(fund ? { fund } : {}) };
    useRefresh(60000, [
        'entries',
        'opening',
        'closing',
        'received',
        'paid',
        'funds',
        'income',
        'spending',
        'transfers',
        'held',
    ]);

    function show(next: { month?: string; fund?: string }) {
        const chosen = { month, fund, ...next };
        router.get(
            index.url(),
            chosen.fund ? chosen : { month: chosen.month },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    }

    const split = (balances: Balances) => (
        <>
            {t('finance.method.cash')}: <Money value={balances.cash} />
            <br />
            {t('finance.method.bank')}: <Money value={balances.bank} />
        </>
    );

    return (
        <FinancePage
            title={t('finance.book.title')}
            hint={t('finance.book.description')}
            actions={
                <>
                    <Button onClick={() => setMoving(true)}>
                        <ArrowLeftRight aria-hidden="true" />
                        {t('finance.book.transfer')}
                    </Button>
                    <MoreMenu
                        items={[
                            {
                                label: t('finance.print'),
                                icon: Printer,
                                print: true,
                                file: print.url({ query }),
                            },
                            {
                                label: t('finance.download'),
                                icon: Download,
                                file: exportMethod.url({ query }),
                            },
                        ]}
                    />
                </>
            }
        >
            <Head title={t('finance.book.title')} />

            <div className="flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between">
                <MonthPicker
                    value={month}
                    onChange={(next) => show({ month: next })}
                />
                <SelectBox
                    label={t('finance.fundLabel')}
                    all={t('finance.allFunds')}
                    value={fund}
                    options={funds.options(kinds)}
                    onChange={(kind) => show({ fund: kind })}
                />
            </div>

            <Stats>
                {opening && (
                    <Stat
                        icon={Flag}
                        label={t('finance.book.atStart')}
                        value={<Money value={opening.cash + opening.bank} />}
                        hint={split(opening)}
                    />
                )}
                <Stat
                    icon={ArrowDownLeft}
                    label={t('finance.book.moneyIn')}
                    value={<Money value={props.received} />}
                    tone="good"
                    hint={monthName(month, locale)}
                />
                <Stat
                    icon={ArrowUpRight}
                    label={t('finance.book.moneyOut')}
                    value={<Money value={props.paid} />}
                    hint={monthName(month, locale)}
                />
                {closing && (
                    <Stat
                        icon={Landmark}
                        label={t('finance.book.atEnd')}
                        value={<Money value={closing.cash + closing.bank} />}
                        hint={split(closing)}
                    />
                )}
            </Stats>
            <p className="text-sm text-muted-foreground">
                {t(closing ? 'finance.book.auto' : 'finance.book.branchOnly')}
            </p>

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
                                cell: (row) => funds.name(row.kind),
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
                    tone="good"
                    rows={props.income.map((row) => ({
                        key: `${row.type}-${row.fund}`,
                        name: typeName(row.type),
                        hint: funds.name(row.fund),
                        amount: row.amount,
                    }))}
                />
                <Summary
                    title={t('finance.book.moneyOut')}
                    tone="bad"
                    rows={props.spending.map((row) => ({
                        key: `${row.type}-${row.category}`,
                        name: row.category ? row.category : typeName(row.type),
                        amount: row.amount,
                    }))}
                />
            </div>

            {entries.data.length === 0 ? (
                <Empty
                    icon={BookOpen}
                    title={t('finance.book.empty')}
                    text={t('finance.book.auto')}
                >
                    <Button asChild variant="outline">
                        <Link href={donations.url()}>
                            {t('finance.donations.title')}
                        </Link>
                    </Button>
                    <Button asChild variant="outline">
                        <Link href={expenses.url()}>
                            {t('finance.expenses.title')}
                        </Link>
                    </Button>
                </Empty>
            ) : (
                <Panel title={t('finance.book.daily')}>
                    <Table
                        wide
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
                                cell: (entry) => (
                                    <span className="whitespace-nowrap">
                                        {formatDate(entry.date, locale)}
                                    </span>
                                ),
                            },
                            {
                                label: t('finance.method'),
                                cell: (entry) => (
                                    <>
                                        {t(`finance.method.${entry.channel}`)}
                                        <p className="text-xs text-muted-foreground">
                                            {funds.name(entry.fund)}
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
                    <Pager links={entries.links} />
                </Panel>
            )}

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
                                    <p className="text-xs break-words text-muted-foreground">
                                        <bdi>
                                            {[
                                                formatDate(
                                                    transfer.date,
                                                    locale,
                                                ),
                                                funds.name(transfer.fund),
                                                transfer.reference,
                                                transfer.by,
                                                transfer.cancelReason,
                                            ]
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </bdi>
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
                <TransferForm
                    kinds={kinds}
                    held={props.held}
                    onClose={() => setMoving(false)}
                />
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
        </FinancePage>
    );
}

function Summary({
    title,
    tone,
    rows,
}: {
    title: string;
    tone: 'good' | 'bad';
    rows: { key: string; name: string; hint?: string; amount: number }[];
}) {
    const { t } = useI18n();

    return (
        <Panel title={title}>
            {rows.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    {t('finance.book.nothing')}
                </p>
            ) : (
                <Shares
                    label={title}
                    rows={rows.toSorted((a, b) => b.amount - a.amount)}
                    tone={tone}
                />
            )}
        </Panel>
    );
}

function TransferForm({
    kinds,
    held,
    onClose,
}: {
    kinds: string[];
    held: Record<string, Balances> | null;
    onClose: () => void;
}) {
    const { t } = useI18n();
    const money = useMoney();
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
    const inHand = held?.[form.fund]?.[form.source];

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
                <Field
                    label={t('finance.amount')}
                    error={errors.amount}
                    hint={
                        inHand === undefined
                            ? undefined
                            : t('finance.book.held', { amount: money(inHand) })
                    }
                >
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
                    onChange={(event) => set({ reference: event.target.value })}
                />
            </Field>
            <p role="status" className="text-sm text-danger-ink empty:hidden">
                {inHand !== undefined && Number(form.amount) > inHand
                    ? t('finance.book.tooMuch')
                    : ''}
            </p>
            <FormButtons
                label={t('finance.saveChanges')}
                processing={processing}
                onCancel={onClose}
            />
        </FormDialog>
    );
}

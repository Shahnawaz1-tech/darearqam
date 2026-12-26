import { Head, router } from '@inertiajs/react';
import {
    CalendarDays,
    Copy,
    Download,
    HandHeart,
    History,
    Lock,
    PencilLine,
    Plus,
    Printer,
    ReceiptText,
    Scale,
    Wallet,
    XCircle,
} from 'lucide-react';
import { useState } from 'react';
import { Empty } from '@/components/academics/empty';
import { RowMenu } from '@/components/academics/row-menu';
import {
    Field,
    FormButtons,
    Pager,
    type Option,
    type Paginated,
} from '@/components/classwork/shared';
import { formatDate, inputClass } from '@/components/exams/shared';
import {
    CancelDialog,
    FormDialog,
    useErrors,
} from '@/components/finance/dialogs';
import {
    ClearFilters,
    FilterCard,
    FinancePage,
    MonthPicker,
    SearchBox,
    SelectBox,
    asOptions,
    used,
    useFilters,
    useFunds,
} from '@/components/finance/page';
import {
    AmountInput,
    MethodSelect,
    Money,
    Panel,
    Pill,
    Stat,
    Stats,
    Table,
    newKey,
    today,
    useMoney,
    useMoneySave,
    type Method,
} from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { useRefresh } from '@/hooks/use-refresh';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import {
    cancel,
    exportMethod,
    index,
    receipt,
    store,
    update,
} from '@/routes/admin/donations';
import { update as saveOpening } from '@/routes/admin/donations/opening';

type Row = {
    id: number;
    number: string;
    date: string;
    donor: string | null;
    phone: string | null;
    amount: number;
    fund: string;
    method: Method;
    reference: string | null;
    note: string | null;
    branch: string | null;
    branchId: number | null;
    by: string | null;
    cancelled: boolean;
    cancelledBy: string | null;
    cancelReason: string | null;
    canCancel: boolean;
};
type Fund = {
    kind: string;
    balance: number;
    openingCash: number;
    openingBank: number;
    locked: boolean;
};
type Filters = {
    search: string;
    fund: string;
    month: string;
    branch_id: string;
};
type Props = {
    rows: Paginated<Row>;
    total: number;
    count: number;
    months: { current: number; previous: number };
    filters: Filters;
    funds: Fund[] | null;
    kinds: string[];
    branches: Option[];
    canOpen: boolean;
};
/** An earlier donation to begin from, on its own day or on today. */
type Start = { row: Row; date?: string };
type Asking =
    | { what: 'add'; start?: Start }
    | { what: 'change'; row: Row }
    | { what: 'opening'; fund: Fund }
    | { what: 'cancel'; row: Row; again: boolean };

const NOTHING = { search: '', fund: '', month: '', branch_id: '' };

export default function Donations({
    rows,
    total,
    count,
    months,
    filters,
    funds,
    kinds,
    branches,
    canOpen,
}: Props) {
    const { t, n, locale } = useI18n();
    const money = useMoney();
    const fund = useFunds();
    const { chosen, loading, apply, type } = useFilters(index.url(), filters);
    const [asking, setAsking] = useState<Asking | null>(null);
    const close = () => setAsking(null);
    const filtered = Object.values(filters).some(Boolean);
    const inHand = funds?.reduce((sum, row) => sum + row.balance, 0);
    useRefresh(60000, ['rows', 'total', 'count', 'months', 'funds']);

    return (
        <FinancePage
            title={t('finance.donations.title')}
            hint={t('finance.donations.description')}
            actions={
                <>
                    <Button onClick={() => setAsking({ what: 'add' })}>
                        <Plus aria-hidden="true" />
                        {t('finance.donations.add')}
                    </Button>
                    <Button asChild variant="outline">
                        <a href={exportMethod.url({ query: used(filters) })}>
                            <Download aria-hidden="true" />
                            {t('finance.download')}
                        </a>
                    </Button>
                </>
            }
        >
            <Head title={t('finance.donations.title')} />

            {funds && (
                <Panel
                    title={t('finance.donations.funds')}
                    hint={t('finance.donations.fundsHint')}
                >
                    <ul className="grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
                        {funds.map((row) => (
                            <li
                                key={row.kind}
                                className="flex min-w-0 flex-col gap-1 rounded-xl border border-border p-3"
                            >
                                <p className="text-sm text-muted-foreground">
                                    {fund.name(row.kind)}
                                </p>
                                <p
                                    className={`text-xl font-bold ${row.balance < 0 ? 'text-danger-ink' : ''}`}
                                >
                                    <Money value={row.balance} />
                                </p>
                                {row.balance < 0 && (
                                    <p className="text-xs text-danger-ink">
                                        {t('finance.donations.below')}
                                    </p>
                                )}
                                {row.locked && (
                                    <p className="flex items-start gap-1 text-xs text-warning-ink">
                                        <Lock
                                            className="mt-0.5 size-3.5 shrink-0"
                                            aria-hidden="true"
                                        />
                                        {t('finance.donations.locked')}
                                    </p>
                                )}
                                {canOpen && (
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        className="mt-auto self-start"
                                        onClick={() =>
                                            setAsking({
                                                what: 'opening',
                                                fund: row,
                                            })
                                        }
                                    >
                                        {t('finance.donations.opening')}
                                    </Button>
                                )}
                            </li>
                        ))}
                    </ul>
                </Panel>
            )}

            <MonthPicker
                optional
                value={chosen.month}
                onChange={(month) => apply({ month })}
            />

            <Stats>
                <Stat
                    icon={Scale}
                    label={t(
                        filtered
                            ? 'finance.expenses.totalShown'
                            : 'finance.donations.total',
                    )}
                    value={<Money value={total} />}
                    hint={t('finance.entries', { count: n(count) })}
                />
                <Stat
                    icon={CalendarDays}
                    label={t('finance.thisMonth')}
                    value={<Money value={months.current} />}
                    hint={t('finance.lastMonth', {
                        amount: money(months.previous),
                    })}
                />
                <Stat
                    icon={History}
                    label={t('finance.average')}
                    value={
                        <Money
                            value={count > 0 ? Math.round(total / count) : 0}
                        />
                    }
                />
                {inHand !== undefined && (
                    <Stat
                        icon={Wallet}
                        label={t('finance.donations.inHand')}
                        value={<Money value={inHand} />}
                        hint={t('finance.donations.inHandHint')}
                    />
                )}
            </Stats>

            <FilterCard loading={loading}>
                <div className="flex flex-col gap-2 sm:flex-row sm:flex-wrap">
                    <SearchBox
                        value={chosen.search}
                        placeholder={t('finance.donations.searchHint')}
                        onType={type}
                    />
                    <SelectBox
                        label={t('finance.fundLabel')}
                        all={t('finance.allFunds')}
                        value={chosen.fund}
                        options={fund.options(kinds)}
                        onChange={(kind) => apply({ fund: kind })}
                    />
                    {branches.length > 0 && (
                        <SelectBox
                            label={t('finance.branch')}
                            all={t('finance.allBranches')}
                            value={chosen.branch_id}
                            options={asOptions(branches)}
                            onChange={(branch_id) => apply({ branch_id })}
                        />
                    )}
                    {filtered && (
                        <ClearFilters onClear={() => apply(NOTHING)} />
                    )}
                </div>
            </FilterCard>

            {rows.data.length === 0 ? (
                <Empty
                    icon={HandHeart}
                    title={t(
                        filtered
                            ? 'finance.noMatches'
                            : 'finance.donations.empty',
                    )}
                    text={t(
                        filtered
                            ? 'finance.noMatchesHint'
                            : 'finance.donations.emptyHint',
                    )}
                >
                    {filtered ? (
                        <Button
                            variant="outline"
                            onClick={() => apply(NOTHING)}
                        >
                            {t('finance.clear')}
                        </Button>
                    ) : (
                        <Button onClick={() => setAsking({ what: 'add' })}>
                            <Plus aria-hidden="true" />
                            {t('finance.donations.add')}
                        </Button>
                    )}
                </Empty>
            ) : (
                <Table
                    wide
                    label={t('finance.donations.title')}
                    rows={rows.data}
                    faded={(row) => row.cancelled}
                    columns={[
                        {
                            label: t('finance.donations.donor'),
                            main: true,
                            cell: (row) => (
                                <>
                                    <bdi className="font-semibold break-words">
                                        {row.donor ??
                                            t('finance.donations.anonymous')}
                                    </bdi>{' '}
                                    {row.cancelled && (
                                        <Pill tone="quiet">
                                            {t('finance.status.cancelled')}
                                        </Pill>
                                    )}
                                    <p className="text-xs font-normal text-muted-foreground">
                                        <bdi dir="ltr">{row.number}</bdi>
                                        {row.phone && (
                                            <>
                                                {' · '}
                                                <bdi dir="ltr">{row.phone}</bdi>
                                            </>
                                        )}
                                        {row.branch && (
                                            <>
                                                {' · '}
                                                <bdi>{row.branch}</bdi>
                                            </>
                                        )}
                                    </p>
                                    {row.note && (
                                        <p className="text-xs font-normal break-words text-muted-foreground">
                                            <bdi>{row.note}</bdi>
                                        </p>
                                    )}
                                    {row.cancelled && (
                                        <p className="text-xs font-normal text-muted-foreground">
                                            <bdi>{row.cancelledBy}</bdi>:{' '}
                                            <bdi>{row.cancelReason}</bdi>
                                        </p>
                                    )}
                                </>
                            ),
                        },
                        {
                            label: t('finance.date'),
                            cell: (row) => (
                                <span className="whitespace-nowrap">
                                    {formatDate(row.date, locale)}
                                </span>
                            ),
                        },
                        {
                            label: t('finance.fundLabel'),
                            cell: (row) => (
                                <>
                                    {fund.name(row.fund)}
                                    <p className="text-xs text-muted-foreground">
                                        {t(`finance.method.${row.method}`)}
                                    </p>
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
                    actions={(row) => (
                        <>
                            <Button asChild size="sm" variant="outline">
                                <a
                                    href={receipt.url(row.id)}
                                    target="_blank"
                                    rel="noreferrer"
                                >
                                    <Printer aria-hidden="true" />
                                    {t('finance.receipt')}
                                </a>
                            </Button>
                            <RowMenu
                                name={row.number}
                                items={[
                                    !row.cancelled && {
                                        label: t('finance.expenses.change'),
                                        icon: PencilLine,
                                        onSelect: () =>
                                            setAsking({ what: 'change', row }),
                                    },
                                    {
                                        label: t(
                                            row.cancelled
                                                ? 'finance.again'
                                                : 'finance.similar',
                                        ),
                                        icon: Copy,
                                        onSelect: () =>
                                            setAsking({
                                                what: 'add',
                                                start: {
                                                    row,
                                                    date: row.cancelled
                                                        ? row.date
                                                        : undefined,
                                                },
                                            }),
                                    },
                                    row.canCancel && {
                                        label: t('finance.fixAmount'),
                                        icon: ReceiptText,
                                        onSelect: () =>
                                            setAsking({
                                                what: 'cancel',
                                                row,
                                                again: true,
                                            }),
                                    },
                                    row.canCancel && {
                                        label: t('finance.cancelEntry'),
                                        icon: XCircle,
                                        destructive: true,
                                        onSelect: () =>
                                            setAsking({
                                                what: 'cancel',
                                                row,
                                                again: false,
                                            }),
                                    },
                                ]}
                            />
                        </>
                    )}
                />
            )}
            <Pager links={rows.links} />

            {asking?.what === 'add' && (
                <DonationForm
                    start={asking.start}
                    kinds={kinds}
                    branches={branches}
                    onClose={close}
                />
            )}
            {asking?.what === 'change' && (
                <DonationForm
                    row={asking.row}
                    kinds={kinds}
                    branches={branches}
                    onClose={close}
                />
            )}
            {asking?.what === 'opening' && (
                <OpeningForm fund={asking.fund} onClose={close} />
            )}
            {asking?.what === 'cancel' && (
                <CancelDialog
                    url={cancel.url(asking.row.id)}
                    title={t(
                        asking.again
                            ? 'finance.fixAmount'
                            : 'finance.cancelEntry',
                    )}
                    text={t(
                        asking.again
                            ? 'finance.fixAmountHint'
                            : 'finance.cancelEntryHint',
                        { number: asking.row.number },
                    )}
                    action={t(
                        asking.again
                            ? 'finance.fixAmountGo'
                            : 'finance.cancelEntry',
                    )}
                    onClose={close}
                    onDone={
                        asking.again
                            ? () =>
                                  setAsking({
                                      what: 'add',
                                      start: {
                                          row: asking.row,
                                          date: asking.row.date,
                                      },
                                  })
                            : undefined
                    }
                />
            )}
        </FinancePage>
    );
}

function DonationForm({
    row,
    start,
    kinds,
    branches,
    onClose,
}: {
    /** The donation whose details are changed; without it a new one is received. */
    row?: Row;
    /** What a new one begins with. */
    start?: Start;
    kinds: string[];
    branches: Option[];
    onClose: () => void;
}) {
    const { t } = useI18n();
    const errors = useErrors();
    const { processing, options } = useMoneySave();
    const from = row ?? start?.row;
    const [form, setForm] = useState({
        fund: start?.row.fund ?? 'atiyat',
        received_on: start?.date ?? today(),
        amount: start ? String(start.row.amount) : '',
        method: start?.row.method ?? ('cash' as string),
        donor_name: from?.donor ?? '',
        donor_phone: from?.phone ?? '',
        reference: row?.reference ?? '',
        note: from?.note ?? '',
        branch_id: String(start?.row.branchId ?? ''),
        request_key: newKey(),
    });
    const set = (change: Partial<typeof form>) =>
        setForm((current) => ({ ...current, ...change }));

    return (
        <FormDialog
            title={t(row ? 'finance.expenses.change' : 'finance.donations.add')}
            text={
                row
                    ? t('finance.expenses.changeHint')
                    : start && t('finance.againHint')
            }
            onClose={onClose}
            onSubmit={() =>
                row
                    ? router.put(
                          update.url(row.id),
                          {
                              donor_name: form.donor_name,
                              donor_phone: form.donor_phone,
                              reference: form.reference,
                              note: form.note,
                          },
                          options(onClose),
                      )
                    : router.post(store.url(), form, options(onClose))
            }
        >
            <div className="grid gap-3 sm:grid-cols-2">
                {!row && (
                    <>
                        <Field
                            label={t('finance.fundLabel')}
                            error={errors.fund}
                        >
                            <select
                                className={inputClass}
                                value={form.fund}
                                onChange={(event) =>
                                    set({ fund: event.target.value })
                                }
                            >
                                {kinds.map((fund) => (
                                    <option key={fund} value={fund}>
                                        {t(
                                            `finance.fund.${fund}` as TranslationKey,
                                        )}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <Field
                            label={t('finance.amount')}
                            error={errors.amount}
                        >
                            <AmountInput
                                value={form.amount}
                                invalid={Boolean(errors.amount)}
                                onChange={(amount) => set({ amount })}
                            />
                        </Field>
                        <Field
                            label={t('finance.date')}
                            error={errors.received_on}
                        >
                            <input
                                type="date"
                                required
                                max={today()}
                                className={inputClass}
                                value={form.received_on}
                                onChange={(event) =>
                                    set({ received_on: event.target.value })
                                }
                            />
                        </Field>
                        <Field
                            label={t('finance.method')}
                            error={errors.method}
                        >
                            <MethodSelect
                                value={form.method}
                                onChange={(method) => set({ method })}
                            />
                        </Field>
                    </>
                )}
                <Field
                    label={t('finance.donations.donor')}
                    hint={t('finance.donations.donorHint')}
                    error={errors.donor_name}
                >
                    <input
                        className={inputClass}
                        maxLength={120}
                        value={form.donor_name}
                        onChange={(event) =>
                            set({ donor_name: event.target.value })
                        }
                    />
                </Field>
                <Field
                    label={t('finance.donations.phone')}
                    error={errors.donor_phone}
                >
                    <input
                        type="tel"
                        dir="ltr"
                        className={`${inputClass} text-start`}
                        maxLength={32}
                        value={form.donor_phone}
                        onChange={(event) =>
                            set({ donor_phone: event.target.value })
                        }
                    />
                </Field>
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
                {!row && branches.length > 0 && (
                    <Field label={t('finance.branch')} error={errors.branch_id}>
                        <select
                            className={inputClass}
                            value={form.branch_id}
                            onChange={(event) =>
                                set({ branch_id: event.target.value })
                            }
                        >
                            <option value="">
                                {t('finance.wholeMadrasa')}
                            </option>
                            {branches.map((item) => (
                                <option key={item.id} value={item.id}>
                                    {item.name}
                                </option>
                            ))}
                        </select>
                    </Field>
                )}
            </div>
            <Field label={t('finance.note')} error={errors.note}>
                <input
                    className={inputClass}
                    maxLength={255}
                    value={form.note}
                    onChange={(event) => set({ note: event.target.value })}
                />
            </Field>
            <FormButtons
                label={t(
                    row ? 'finance.saveChanges' : 'finance.donations.save',
                )}
                processing={processing}
                onCancel={onClose}
            />
        </FormDialog>
    );
}

function OpeningForm({ fund, onClose }: { fund: Fund; onClose: () => void }) {
    const { t } = useI18n();
    const errors = useErrors();
    const { processing, options } = useMoneySave();
    const [cash, setCash] = useState(String(fund.openingCash));
    const [bank, setBank] = useState(String(fund.openingBank));

    return (
        <FormDialog
            title={t('finance.donations.opening')}
            text={t('finance.donations.openingHint', {
                fund: t(`finance.fund.${fund.kind}` as TranslationKey),
            })}
            onClose={onClose}
            onSubmit={() =>
                router.put(
                    saveOpening.url(),
                    {
                        fund: fund.kind,
                        opening_cash: cash,
                        opening_bank: bank,
                    },
                    options(onClose),
                )
            }
        >
            <div className="grid gap-3 sm:grid-cols-2">
                <Field
                    label={t('finance.donations.inCash')}
                    error={errors.opening_cash}
                >
                    <AmountInput min={0} value={cash} onChange={setCash} />
                </Field>
                <Field
                    label={t('finance.donations.inBank')}
                    error={errors.opening_bank}
                >
                    <AmountInput min={0} value={bank} onChange={setBank} />
                </Field>
            </div>
            <FormButtons
                label={t('finance.saveChanges')}
                processing={processing}
                onCancel={onClose}
            />
        </FormDialog>
    );
}

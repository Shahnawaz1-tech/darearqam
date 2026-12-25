import { Head, router } from '@inertiajs/react';
import {
    CalendarDays,
    Copy,
    Download,
    History,
    Paperclip,
    PencilLine,
    Plus,
    Printer,
    ReceiptText,
    Scale,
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
    MoreMenu,
    SearchBox,
    SelectBox,
    Shares,
    asOptions,
    openTab,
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
    bill,
    cancel,
    exportMethod,
    index,
    print,
    store,
    update,
} from '@/routes/admin/expenses';

type Row = {
    id: number;
    number: string;
    date: string;
    category: string;
    payee: string | null;
    description: string;
    amount: number;
    fund: string;
    method: Method;
    reference: string | null;
    branch: string | null;
    branchId: number | null;
    hasBill: boolean;
    by: string | null;
    cancelled: boolean;
    cancelledBy: string | null;
    cancelReason: string | null;
    canCancel: boolean;
};
type Filters = {
    search: string;
    category: string;
    fund: string;
    month: string;
    branch_id: string;
};
type Props = {
    rows: Paginated<Row>;
    total: number;
    count: number;
    byCategory: { category: string; entries: number; amount: number }[];
    months: { current: number; previous: number };
    filters: Filters;
    categories: string[];
    suggestions: string[];
    funds: string[];
    branches: Option[];
};
/** An earlier entry to begin from, on its own day or on today. */
type Start = { row: Row; date?: string };
type Asking =
    | { what: 'add'; start?: Start }
    | { what: 'change'; row: Row }
    | { what: 'cancel'; row: Row; again: boolean };

const NOTHING = {
    search: '',
    category: '',
    fund: '',
    month: '',
    branch_id: '',
};

export default function Expenses({
    rows,
    total,
    count,
    byCategory,
    months,
    filters,
    categories,
    suggestions,
    funds,
    branches,
}: Props) {
    const { t, n, locale } = useI18n();
    const money = useMoney();
    const fund = useFunds();
    const { chosen, loading, apply, type } = useFilters(index.url(), filters);
    const [asking, setAsking] = useState<Asking | null>(null);
    const close = () => setAsking(null);
    const filtered = Object.values(filters).some(Boolean);
    const offered = [...new Set([...categories, ...suggestions])];
    useRefresh(60000, ['rows', 'total', 'count', 'byCategory', 'months']);

    return (
        <FinancePage
            title={t('finance.expenses.title')}
            hint={t('finance.expenses.description')}
            actions={
                <>
                    <Button onClick={() => setAsking({ what: 'add' })}>
                        <Plus aria-hidden="true" />
                        {t('finance.expenses.add')}
                    </Button>
                    <MoreMenu
                        items={[
                            {
                                label: t('finance.print'),
                                icon: Printer,
                                print: true,
                                file: print.url({ query: used(filters) }),
                            },
                            {
                                label: t('finance.download'),
                                icon: Download,
                                file: exportMethod.url({
                                    query: used(filters),
                                }),
                            },
                        ]}
                    />
                </>
            }
        >
            <Head title={t('finance.expenses.title')} />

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
                            : 'finance.expenses.total',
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
                    icon={ReceiptText}
                    label={t('finance.expenses.largest')}
                    value={
                        byCategory[0] ? (
                            <bdi>{byCategory[0].category}</bdi>
                        ) : (
                            '—'
                        )
                    }
                    hint={byCategory[0] && money(byCategory[0].amount)}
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
            </Stats>

            <FilterCard loading={loading}>
                <div className="flex flex-col gap-2 sm:flex-row sm:flex-wrap">
                    <SearchBox
                        value={chosen.search}
                        placeholder={t('finance.expenses.searchHint')}
                        onType={type}
                    />
                    <SelectBox
                        label={t('finance.category')}
                        all={t('finance.allCategories')}
                        value={chosen.category}
                        options={categories.map((category) => ({
                            value: category,
                            label: category,
                        }))}
                        onChange={(category) => apply({ category })}
                    />
                    <SelectBox
                        label={t('finance.fundLabel')}
                        all={t('finance.allFunds')}
                        value={chosen.fund}
                        options={fund.options(funds)}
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

            {byCategory.length > 1 && (
                <Panel
                    title={t('finance.expenses.byCategory')}
                    hint={t('finance.expenses.byCategoryHint')}
                >
                    <div className="lg:columns-2">
                        <Shares
                            label={t('finance.expenses.byCategory')}
                            rows={byCategory.map((row) => ({
                                key: row.category,
                                name: row.category,
                                hint: t('finance.entries', {
                                    count: n(row.entries),
                                }),
                                amount: row.amount,
                                onOpen: () => apply({ category: row.category }),
                            }))}
                        />
                    </div>
                </Panel>
            )}

            {rows.data.length === 0 ? (
                <Empty
                    icon={ReceiptText}
                    title={t(
                        filtered
                            ? 'finance.noMatches'
                            : 'finance.expenses.empty',
                    )}
                    text={t(
                        filtered
                            ? 'finance.noMatchesHint'
                            : 'finance.expenses.emptyHint',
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
                            {t('finance.expenses.add')}
                        </Button>
                    )}
                </Empty>
            ) : (
                <Table
                    wide
                    label={t('finance.expenses.title')}
                    rows={rows.data}
                    faded={(row) => row.cancelled}
                    columns={[
                        {
                            label: t('finance.details'),
                            main: true,
                            cell: (row) => (
                                <>
                                    <bdi className="font-semibold break-words">
                                        {row.description}
                                    </bdi>{' '}
                                    {row.cancelled && (
                                        <Pill tone="quiet">
                                            {t('finance.status.cancelled')}
                                        </Pill>
                                    )}
                                    <p className="text-xs font-normal text-muted-foreground">
                                        <bdi dir="ltr">{row.number}</bdi>
                                        {row.payee && (
                                            <>
                                                {' · '}
                                                <bdi>{row.payee}</bdi>
                                            </>
                                        )}
                                        {row.branch && (
                                            <>
                                                {' · '}
                                                <bdi>{row.branch}</bdi>
                                            </>
                                        )}
                                    </p>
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
                            label: t('finance.category'),
                            cell: (row) => <bdi>{row.category}</bdi>,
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
                            {row.cancelled ? (
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() =>
                                        setAsking({
                                            what: 'add',
                                            start: { row, date: row.date },
                                        })
                                    }
                                >
                                    {t('finance.again')}
                                </Button>
                            ) : (
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() =>
                                        setAsking({ what: 'change', row })
                                    }
                                >
                                    <PencilLine aria-hidden="true" />
                                    {t('finance.setup.change')}
                                </Button>
                            )}
                            <RowMenu
                                name={row.number}
                                items={[
                                    row.hasBill && {
                                        label: t('finance.expenses.photo'),
                                        icon: Paperclip,
                                        onSelect: openTab(bill.url(row.id)),
                                    },
                                    !row.cancelled && {
                                        label: t('finance.similar'),
                                        icon: Copy,
                                        onSelect: () =>
                                            setAsking({
                                                what: 'add',
                                                start: { row },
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
                <ExpenseForm
                    start={asking.start}
                    offered={offered}
                    funds={funds}
                    branches={branches}
                    onClose={close}
                />
            )}
            {asking?.what === 'change' && (
                <ExpenseForm
                    row={asking.row}
                    offered={offered}
                    funds={funds}
                    branches={branches}
                    onClose={close}
                />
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

function ExpenseForm({
    row,
    start,
    offered,
    funds,
    branches,
    onClose,
}: {
    /** The entry whose words are changed; without it a new one is made. */
    row?: Row;
    /** What a new one begins with. */
    start?: Start;
    offered: string[];
    funds: string[];
    branches: Option[];
    onClose: () => void;
}) {
    const { t } = useI18n();
    const errors = useErrors();
    const { processing, options } = useMoneySave();
    const from = row ?? start?.row;
    const [form, setForm] = useState({
        spent_on: start?.date ?? today(),
        category: from?.category ?? '',
        payee: from?.payee ?? '',
        description: from?.description ?? '',
        amount: start ? String(start.row.amount) : '',
        fund:
            start && funds.includes(start.row.fund)
                ? start.row.fund
                : 'general',
        method: start?.row.method ?? ('cash' as string),
        reference: row?.reference ?? '',
        branch_id: String(start?.row.branchId ?? ''),
        bill: null as File | null,
        request_key: newKey(),
    });
    const set = (change: Partial<typeof form>) =>
        setForm((current) => ({ ...current, ...change }));

    return (
        <FormDialog
            title={t(row ? 'finance.expenses.change' : 'finance.expenses.add')}
            text={
                row
                    ? t('finance.expenses.changeHint')
                    : start && t('finance.againHint')
            }
            onClose={onClose}
            onSubmit={() =>
                row
                    ? router.post(
                          update.url(row.id),
                          {
                              category: form.category,
                              payee: form.payee,
                              description: form.description,
                              reference: form.reference,
                              bill: form.bill,
                          },
                          options(onClose),
                      )
                    : router.post(store.url(), form, options(onClose))
            }
        >
            <Field
                label={t('finance.expenses.what')}
                error={errors.description}
                needed
            >
                <input
                    className={inputClass}
                    required
                    maxLength={255}
                    value={form.description}
                    onChange={(event) =>
                        set({ description: event.target.value })
                    }
                />
            </Field>
            <div className="grid gap-3 sm:grid-cols-2">
                <Field label={t('finance.category')} error={errors.category}>
                    <input
                        className={inputClass}
                        required
                        maxLength={60}
                        list="expense-categories"
                        value={form.category}
                        onChange={(event) =>
                            set({ category: event.target.value })
                        }
                    />
                    <datalist id="expense-categories">
                        {offered.map((category) => (
                            <option key={category} value={category} />
                        ))}
                    </datalist>
                </Field>
                <Field label={t('finance.paidTo')} error={errors.payee}>
                    <input
                        className={inputClass}
                        maxLength={120}
                        value={form.payee}
                        onChange={(event) => set({ payee: event.target.value })}
                    />
                </Field>
                {!row && (
                    <>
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
                            error={errors.spent_on}
                        >
                            <input
                                type="date"
                                required
                                max={today()}
                                className={inputClass}
                                value={form.spent_on}
                                onChange={(event) =>
                                    set({ spent_on: event.target.value })
                                }
                            />
                        </Field>
                        <Field
                            label={t('finance.fundLabel')}
                            error={errors.fund}
                            hint={t('finance.expenses.fundHint')}
                        >
                            <select
                                className={inputClass}
                                value={form.fund}
                                onChange={(event) =>
                                    set({ fund: event.target.value })
                                }
                            >
                                {funds.map((fund) => (
                                    <option key={fund} value={fund}>
                                        {t(
                                            `finance.fund.${fund}` as TranslationKey,
                                        )}
                                    </option>
                                ))}
                            </select>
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
                        {branches.length > 0 && (
                            <Field
                                label={t('finance.branch')}
                                error={errors.branch_id}
                            >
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
                    </>
                )}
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
            </div>
            <Field
                label={t('finance.expenses.photoLabel')}
                hint={t('finance.expenses.photoHint')}
                error={errors.bill}
            >
                <input
                    type="file"
                    accept="image/jpeg,image/png,image/webp,application/pdf"
                    className="w-full text-sm file:me-3 file:rounded-md file:border-0 file:bg-muted file:px-3 file:py-2"
                    onChange={(event) =>
                        set({ bill: event.target.files?.[0] ?? null })
                    }
                />
            </Field>
            <FormButtons
                label={t(row ? 'finance.saveChanges' : 'finance.expenses.save')}
                processing={processing}
                onCancel={onClose}
            />
        </FormDialog>
    );
}

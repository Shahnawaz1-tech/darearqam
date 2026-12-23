import { Head, router } from '@inertiajs/react';
import { Download, Paperclip, Plus, Printer } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import {
    EmptyCard,
    Field,
    FormButtons,
    Pager,
    type Option,
    type Paginated,
} from '@/components/classwork/shared';
import { cardClass, formatDate, inputClass } from '@/components/exams/shared';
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
    Stat,
    Stats,
    Table,
    newKey,
    today,
    useMoneySave,
    type Method,
} from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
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
    filters: Filters;
    categories: string[];
    suggestions: string[];
    funds: string[];
    branches: Option[];
};

const used = (filters: Filters) =>
    Object.fromEntries(
        Object.entries(filters).filter(([, value]) => value !== ''),
    );

export default function Expenses({
    rows,
    total,
    filters,
    categories,
    suggestions,
    funds,
    branches,
}: Props) {
    const { t, locale } = useI18n();
    const [draft, setDraft] = useState(filters);
    const [editing, setEditing] = useState<Row | 'new' | null>(null);
    const [cancelling, setCancelling] = useState<Row | null>(null);
    const filtered = Object.values(filters).some(Boolean);
    const fundName = (fund: string) =>
        t(`finance.fund.${fund}` as TranslationKey);
    const offered = [...new Set([...categories, ...suggestions])];

    function apply(next: Filters) {
        setDraft(next);
        router.get(index.url(), used(next), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    }

    return (
        <AdminPageContent>
            <Head title={t('finance.expenses.title')} />
            <AdminPageHeader
                title={t('finance.expenses.title')}
                description={t('finance.expenses.description')}
                actions={
                    <>
                        <Button onClick={() => setEditing('new')}>
                            <Plus className="size-4" />
                            {t('finance.expenses.add')}
                        </Button>
                        <Button asChild variant="outline">
                            <a
                                href={print.url({ query: used(filters) })}
                                target="_blank"
                                rel="noreferrer"
                            >
                                <Printer className="size-4" />
                                {t('finance.print')}
                            </a>
                        </Button>
                        <Button asChild variant="outline">
                            <a
                                href={exportMethod.url({
                                    query: used(filters),
                                })}
                            >
                                <Download className="size-4" />
                                {t('finance.download')}
                            </a>
                        </Button>
                    </>
                }
            />

            <Stats>
                <Stat
                    label={t(
                        filtered
                            ? 'finance.expenses.totalShown'
                            : 'finance.expenses.total',
                    )}
                    value={<Money value={total} />}
                />
            </Stats>

            <form
                onSubmit={(event: FormEvent) => {
                    event.preventDefault();
                    apply(draft);
                }}
                className={`${cardClass} grid items-end gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6`}
            >
                <Field label={t('finance.search')}>
                    <input
                        type="search"
                        maxLength={100}
                        className={inputClass}
                        placeholder={t('finance.expenses.searchHint')}
                        value={draft.search}
                        onChange={(event) =>
                            setDraft({ ...draft, search: event.target.value })
                        }
                    />
                </Field>
                <Field label={t('finance.month')}>
                    <input
                        type="month"
                        className={inputClass}
                        value={draft.month}
                        onChange={(event) =>
                            apply({ ...draft, month: event.target.value })
                        }
                    />
                </Field>
                <Field label={t('finance.category')}>
                    <select
                        className={inputClass}
                        value={draft.category}
                        onChange={(event) =>
                            apply({ ...draft, category: event.target.value })
                        }
                    >
                        <option value="">{t('finance.all')}</option>
                        {categories.map((category) => (
                            <option key={category} value={category}>
                                {category}
                            </option>
                        ))}
                    </select>
                </Field>
                <Field label={t('finance.fundLabel')}>
                    <select
                        className={inputClass}
                        value={draft.fund}
                        onChange={(event) =>
                            apply({ ...draft, fund: event.target.value })
                        }
                    >
                        <option value="">{t('finance.all')}</option>
                        {funds.map((fund) => (
                            <option key={fund} value={fund}>
                                {fundName(fund)}
                            </option>
                        ))}
                    </select>
                </Field>
                {branches.length > 0 && (
                    <Field label={t('finance.branch')}>
                        <select
                            className={inputClass}
                            value={draft.branch_id}
                            onChange={(event) =>
                                apply({
                                    ...draft,
                                    branch_id: event.target.value,
                                })
                            }
                        >
                            <option value="">{t('finance.all')}</option>
                            {branches.map((item) => (
                                <option key={item.id} value={item.id}>
                                    {item.name}
                                </option>
                            ))}
                        </select>
                    </Field>
                )}
                <div>
                    <Button type="submit">{t('finance.show')}</Button>
                </div>
            </form>

            {rows.data.length === 0 ? (
                <EmptyCard>
                    {t(
                        filtered
                            ? 'finance.noMatches'
                            : 'finance.expenses.empty',
                    )}
                </EmptyCard>
            ) : (
                <Table
                    label={t('finance.expenses.title')}
                    rows={rows.data}
                    faded={(row) => row.cancelled}
                    columns={[
                        {
                            label: t('finance.details'),
                            main: true,
                            cell: (row) => (
                                <>
                                    <bdi className="break-words">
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
                            cell: (row) => formatDate(row.date, locale),
                        },
                        {
                            label: t('finance.category'),
                            cell: (row) => <bdi>{row.category}</bdi>,
                        },
                        {
                            label: t('finance.fundLabel'),
                            cell: (row) => (
                                <>
                                    {fundName(row.fund)}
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
                            {row.hasBill && (
                                <Button asChild size="sm" variant="outline">
                                    <a href={bill.url(row.id)}>
                                        <Paperclip className="size-4" />
                                        {t('finance.expenses.photo')}
                                    </a>
                                </Button>
                            )}
                            {!row.cancelled && (
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() => setEditing(row)}
                                >
                                    {t('finance.setup.change')}
                                </Button>
                            )}
                            {row.canCancel && (
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() => setCancelling(row)}
                                >
                                    {t('finance.cancelEntry')}
                                </Button>
                            )}
                        </>
                    )}
                />
            )}
            <Pager links={rows.links} />

            {editing && (
                <ExpenseForm
                    row={editing === 'new' ? undefined : editing}
                    offered={offered}
                    funds={funds}
                    branches={branches}
                    onClose={() => setEditing(null)}
                />
            )}
            {cancelling && (
                <CancelDialog
                    url={cancel.url(cancelling.id)}
                    title={t('finance.cancelEntry')}
                    text={t('finance.cancelEntryHint', {
                        number: cancelling.number,
                    })}
                    action={t('finance.cancelEntry')}
                    onClose={() => setCancelling(null)}
                />
            )}
        </AdminPageContent>
    );
}

function ExpenseForm({
    row,
    offered,
    funds,
    branches,
    onClose,
}: {
    row?: Row;
    offered: string[];
    funds: string[];
    branches: Option[];
    onClose: () => void;
}) {
    const { t } = useI18n();
    const errors = useErrors();
    const { processing, options } = useMoneySave();
    const [form, setForm] = useState({
        spent_on: today(),
        category: row?.category ?? '',
        payee: row?.payee ?? '',
        description: row?.description ?? '',
        amount: '',
        fund: 'general',
        method: 'cash',
        reference: row?.reference ?? '',
        branch_id: '',
        bill: null as File | null,
        request_key: newKey(),
    });
    const set = (change: Partial<typeof form>) =>
        setForm((current) => ({ ...current, ...change }));

    return (
        <FormDialog
            title={t(row ? 'finance.expenses.change' : 'finance.expenses.add')}
            text={row ? t('finance.expenses.changeHint') : undefined}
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

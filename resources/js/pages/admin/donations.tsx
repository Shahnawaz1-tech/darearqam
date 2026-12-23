import { Head, router } from '@inertiajs/react';
import { Download, Lock, Plus, Printer } from 'lucide-react';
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
    Panel,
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
    cancel,
    exportMethod,
    index,
    receipt,
    store,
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
    filters: Filters;
    funds: Fund[] | null;
    kinds: string[];
    branches: Option[];
    canOpen: boolean;
};

const used = (filters: Filters) =>
    Object.fromEntries(
        Object.entries(filters).filter(([, value]) => value !== ''),
    );

export default function Donations({
    rows,
    total,
    filters,
    funds,
    kinds,
    branches,
    canOpen,
}: Props) {
    const { t, locale } = useI18n();
    const [draft, setDraft] = useState(filters);
    const [adding, setAdding] = useState(false);
    const [opening, setOpening] = useState<Fund | null>(null);
    const [cancelling, setCancelling] = useState<Row | null>(null);
    const filtered = Object.values(filters).some(Boolean);
    const fundName = (fund: string) =>
        t(`finance.fund.${fund}` as TranslationKey);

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
            <Head title={t('finance.donations.title')} />
            <AdminPageHeader
                title={t('finance.donations.title')}
                description={t('finance.donations.description')}
                actions={
                    <>
                        <Button onClick={() => setAdding(true)}>
                            <Plus className="size-4" />
                            {t('finance.donations.add')}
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

            {funds && (
                <Panel
                    title={t('finance.donations.funds')}
                    hint={t('finance.donations.fundsHint')}
                >
                    <ul className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        {funds.map((fund) => (
                            <li
                                key={fund.kind}
                                className="flex min-w-0 flex-col gap-1 rounded-xl border border-border p-3"
                            >
                                <p className="text-sm text-muted-foreground">
                                    {fundName(fund.kind)}
                                </p>
                                <p className="text-xl font-bold">
                                    <Money value={fund.balance} />
                                </p>
                                {fund.locked && (
                                    <p className="flex items-center gap-1 text-xs text-warning-ink">
                                        <Lock
                                            className="size-3.5"
                                            aria-hidden
                                        />
                                        {t('finance.donations.locked')}
                                    </p>
                                )}
                                {canOpen && (
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        className="self-start"
                                        onClick={() => setOpening(fund)}
                                    >
                                        {t('finance.donations.opening')}
                                    </Button>
                                )}
                            </li>
                        ))}
                    </ul>
                </Panel>
            )}

            <Stats>
                <Stat
                    label={t(
                        filtered
                            ? 'finance.expenses.totalShown'
                            : 'finance.donations.total',
                    )}
                    value={<Money value={total} />}
                />
            </Stats>

            <form
                onSubmit={(event: FormEvent) => {
                    event.preventDefault();
                    apply(draft);
                }}
                className={`${cardClass} grid items-end gap-3 sm:grid-cols-2 lg:grid-cols-5`}
            >
                <Field label={t('finance.search')}>
                    <input
                        type="search"
                        maxLength={100}
                        className={inputClass}
                        placeholder={t('finance.donations.searchHint')}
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
                <Field label={t('finance.fundLabel')}>
                    <select
                        className={inputClass}
                        value={draft.fund}
                        onChange={(event) =>
                            apply({ ...draft, fund: event.target.value })
                        }
                    >
                        <option value="">{t('finance.all')}</option>
                        {kinds.map((fund) => (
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
                            : 'finance.donations.empty',
                    )}
                </EmptyCard>
            ) : (
                <Table
                    label={t('finance.donations.title')}
                    rows={rows.data}
                    faded={(row) => row.cancelled}
                    columns={[
                        {
                            label: t('finance.donations.donor'),
                            main: true,
                            cell: (row) => (
                                <>
                                    <bdi className="break-words">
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
                            <Button asChild size="sm" variant="outline">
                                <a
                                    href={receipt.url(row.id)}
                                    target="_blank"
                                    rel="noreferrer"
                                >
                                    <Printer className="size-4" />
                                    {t('finance.receipt')}
                                </a>
                            </Button>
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

            {adding && (
                <DonationForm
                    kinds={kinds}
                    branches={branches}
                    onClose={() => setAdding(false)}
                />
            )}
            {opening && (
                <OpeningForm fund={opening} onClose={() => setOpening(null)} />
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

function DonationForm({
    kinds,
    branches,
    onClose,
}: {
    kinds: string[];
    branches: Option[];
    onClose: () => void;
}) {
    const { t } = useI18n();
    const errors = useErrors();
    const { processing, options } = useMoneySave();
    const [form, setForm] = useState({
        fund: 'atiyat',
        received_on: today(),
        amount: '',
        method: 'cash',
        donor_name: '',
        donor_phone: '',
        reference: '',
        note: '',
        branch_id: '',
        request_key: newKey(),
    });
    const set = (change: Partial<typeof form>) =>
        setForm((current) => ({ ...current, ...change }));

    return (
        <FormDialog
            title={t('finance.donations.add')}
            onClose={onClose}
            onSubmit={() => router.post(store.url(), form, options(onClose))}
        >
            <div className="grid gap-3 sm:grid-cols-2">
                <Field label={t('finance.fundLabel')} error={errors.fund}>
                    <select
                        className={inputClass}
                        value={form.fund}
                        onChange={(event) => set({ fund: event.target.value })}
                    >
                        {kinds.map((fund) => (
                            <option key={fund} value={fund}>
                                {t(`finance.fund.${fund}` as TranslationKey)}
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
                <Field label={t('finance.date')} error={errors.received_on}>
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
                <Field label={t('finance.method')} error={errors.method}>
                    <MethodSelect
                        value={form.method}
                        onChange={(method) => set({ method })}
                    />
                </Field>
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
                {branches.length > 0 && (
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
                label={t('finance.donations.save')}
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

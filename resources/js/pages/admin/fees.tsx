import { Head, Link, router } from '@inertiajs/react';
import {
    Download,
    FilePlus2,
    ListX,
    Plus,
    Printer,
    Settings2,
} from 'lucide-react';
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
import {
    StudentPicker,
    type StudentChoice,
} from '@/components/classwork/student-picker';
import { cardClass, formatDate, inputClass } from '@/components/exams/shared';
import {
    MakeChallans,
    PrintChallans,
    type ChallanPlan,
} from '@/components/finance/challans';
import {
    FormDialog,
    PaymentDialog,
    useErrors,
} from '@/components/finance/dialogs';
import {
    AmountInput,
    BillPill,
    Money,
    Stat,
    Stats,
    Table,
    monthName,
    useMoneySave,
    type BillStatus,
} from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import { exportMethod, index, setup, show, store } from '@/routes/admin/fees';
import { index as defaulters } from '@/routes/admin/fees/defaulters';
import { store as collect } from '@/routes/admin/fees/payments';

export type BillRow = {
    id: number;
    number: string;
    title: string;
    month: string | null;
    dueDate: string | null;
    total: number;
    paid: number;
    balance: number;
    status: BillStatus;
    late: boolean;
    student: {
        id: number;
        name: string;
        father: string | null;
        number: string | null;
        class: string | null;
    } | null;
};
type Filters = {
    search: string;
    status: string;
    month: string;
    class_id: string;
    branch_id: string;
    doubles: string;
};
type Props = {
    bills: Paginated<BillRow>;
    summary: {
        billed: number;
        paid: number;
        owed: number;
        lateBills: number;
        lateAmount: number;
    };
    doubles: number;
    filters: Filters;
    classes: Option[];
    branches: Option[];
    students?: StudentChoice[];
    plan?: ChallanPlan;
    dueDay: number;
};

const STATUSES = [
    'open',
    'overdue',
    'pending',
    'partial',
    'paid',
    'waived',
    'cancelled',
] as const;
const NO_FILTERS: Filters = {
    search: '',
    status: '',
    month: '',
    class_id: '',
    branch_id: '',
    doubles: '',
};
const used = (filters: Filters) =>
    Object.fromEntries(
        Object.entries(filters).filter(([, value]) => value !== ''),
    );

export default function Fees({
    bills,
    summary,
    doubles,
    filters,
    classes,
    branches,
    students,
    plan,
    dueDay,
}: Props) {
    const { t, n, locale } = useI18n();
    const [draft, setDraft] = useState(filters);
    const [paying, setPaying] = useState<BillRow | null>(null);
    const [adding, setAdding] = useState(false);
    const [challans, setChallans] = useState<'make' | 'print' | null>(null);
    const filtered = Object.values(filters).some(Boolean);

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
            <Head title={t('finance.bills.title')} />
            <AdminPageHeader
                title={t('finance.bills.title')}
                description={t('finance.bills.description')}
                actions={
                    <>
                        <Button onClick={() => setChallans('make')}>
                            <FilePlus2 className="size-4" />
                            {t('finance.challans.make')}
                        </Button>
                        <Button
                            variant="outline"
                            onClick={() => setChallans('print')}
                        >
                            <Printer className="size-4" />
                            {t('finance.challans.print')}
                        </Button>
                        <Button variant="outline" asChild>
                            <Link href={defaulters.url()}>
                                <ListX className="size-4" />
                                {t('finance.owed.title')}
                            </Link>
                        </Button>
                        <Button variant="outline" asChild>
                            <Link href={setup.url()}>
                                <Settings2 className="size-4" />
                                {t('finance.setup.title')}
                            </Link>
                        </Button>
                        <Button variant="outline" asChild>
                            <a
                                href={exportMethod.url({
                                    query: used(filters),
                                })}
                            >
                                <Download className="size-4" />
                                {t('finance.download')}
                            </a>
                        </Button>
                        <Button
                            variant="outline"
                            onClick={() => setAdding(true)}
                        >
                            <Plus className="size-4" />
                            {t('finance.bills.add')}
                        </Button>
                    </>
                }
            />

            {doubles > 0 && filters.doubles === '' && (
                <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-warning-border bg-warning-soft p-4 text-sm text-warning-ink">
                    <p>{t('finance.bills.doubles', { count: n(doubles) })}</p>
                    <Button
                        size="sm"
                        variant="outline"
                        onClick={() => apply({ ...NO_FILTERS, doubles: '1' })}
                    >
                        {t('finance.bills.showDoubles')}
                    </Button>
                </div>
            )}

            <Stats>
                <Stat
                    label={t('finance.billed')}
                    value={<Money value={summary.billed} />}
                />
                <Stat
                    label={t('finance.received')}
                    value={<Money value={summary.paid} />}
                    tone="good"
                />
                <Stat
                    label={t('finance.left')}
                    value={<Money value={summary.owed} />}
                />
                <Stat
                    label={t('finance.late')}
                    value={<Money value={summary.lateAmount} />}
                    hint={t('finance.lateBills', {
                        count: n(summary.lateBills),
                    })}
                    tone={summary.lateAmount > 0 ? 'bad' : 'plain'}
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
                        placeholder={t('finance.searchHint')}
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
                <Field label={t('finance.statusLabel')}>
                    <select
                        className={inputClass}
                        value={draft.status}
                        onChange={(event) =>
                            apply({ ...draft, status: event.target.value })
                        }
                    >
                        <option value="">{t('finance.all')}</option>
                        {STATUSES.map((status) => (
                            <option key={status} value={status}>
                                {t(`finance.status.${status}`)}
                            </option>
                        ))}
                    </select>
                </Field>
                <Field label={t('classwork.class')}>
                    <select
                        className={inputClass}
                        value={draft.class_id}
                        onChange={(event) =>
                            apply({ ...draft, class_id: event.target.value })
                        }
                    >
                        <option value="">{t('finance.all')}</option>
                        {classes.map((item) => (
                            <option key={item.id} value={item.id}>
                                {item.name}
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
                <div className="flex flex-wrap gap-2">
                    <Button type="submit">{t('finance.show')}</Button>
                    {filtered && (
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => apply(NO_FILTERS)}
                        >
                            {t('finance.clear')}
                        </Button>
                    )}
                </div>
            </form>

            {bills.data.length === 0 ? (
                <EmptyCard>
                    {t(filtered ? 'finance.noMatches' : 'finance.bills.empty')}
                </EmptyCard>
            ) : (
                <Table
                    label={t('finance.bills.title')}
                    rows={bills.data}
                    faded={(bill) => bill.status === 'cancelled'}
                    columns={[
                        {
                            label: t('classwork.student'),
                            main: true,
                            cell: (bill) => (
                                <>
                                    <Link
                                        href={show.url(bill.id)}
                                        className="font-medium underline-offset-4 hover:underline"
                                    >
                                        <bdi>{bill.student?.name}</bdi>
                                    </Link>
                                    <p className="text-xs font-normal text-muted-foreground">
                                        <bdi>
                                            {[
                                                bill.student?.father,
                                                bill.student?.class,
                                                bill.student?.number,
                                            ]
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </bdi>
                                    </p>
                                </>
                            ),
                        },
                        {
                            label: t('finance.bill'),
                            cell: (bill) => (
                                <>
                                    <bdi>{bill.title}</bdi>
                                    <p className="text-xs text-muted-foreground">
                                        <bdi dir="ltr">{bill.number}</bdi>
                                        {bill.month &&
                                            ` · ${monthName(bill.month, locale)}`}
                                    </p>
                                </>
                            ),
                        },
                        {
                            label: t('finance.dueDate'),
                            cell: (bill) => formatDate(bill.dueDate, locale),
                        },
                        {
                            label: t('finance.total'),
                            amount: true,
                            cell: (bill) => <Money value={bill.total} />,
                        },
                        {
                            label: t('finance.paid'),
                            amount: true,
                            cell: (bill) => <Money value={bill.paid} />,
                        },
                        {
                            label: t('finance.left'),
                            amount: true,
                            cell: (bill) => (
                                <Money
                                    value={bill.balance}
                                    className="font-semibold"
                                />
                            ),
                        },
                        {
                            label: t('finance.statusLabel'),
                            cell: (bill) => (
                                <BillPill
                                    status={bill.status}
                                    late={bill.late}
                                />
                            ),
                        },
                    ]}
                    actions={(bill) => (
                        <>
                            {bill.balance > 0 && (
                                <Button
                                    size="sm"
                                    onClick={() => setPaying(bill)}
                                >
                                    {t('finance.takePayment')}
                                </Button>
                            )}
                            <Button size="sm" variant="outline" asChild>
                                <Link href={show.url(bill.id)}>
                                    {t('finance.open')}
                                </Link>
                            </Button>
                        </>
                    )}
                />
            )}
            <Pager links={bills.links} />

            {paying && (
                <PaymentDialog
                    url={collect.url(paying.id)}
                    name={paying.student?.name ?? ''}
                    owed={paying.balance}
                    onClose={() => setPaying(null)}
                />
            )}
            {challans === 'make' && (
                <MakeChallans
                    plan={plan}
                    dueDay={dueDay}
                    classes={classes}
                    branches={branches}
                    onClose={() => setChallans(null)}
                />
            )}
            {challans === 'print' && (
                <PrintChallans
                    month={filters.month}
                    classes={classes}
                    branches={branches}
                    onClose={() => setChallans(null)}
                />
            )}
            {adding && (
                <AddBill
                    classes={classes}
                    students={students}
                    onClose={() => setAdding(false)}
                />
            )}
        </AdminPageContent>
    );
}

function AddBill({
    classes,
    students,
    onClose,
}: {
    classes: Option[];
    students?: StudentChoice[];
    onClose: () => void;
}) {
    const { t } = useI18n();
    const errors = useErrors();
    const { processing, options } = useMoneySave();
    const [form, setForm] = useState({
        student_id: '',
        title: '',
        amount: '',
        due_date: '',
        month: '',
        note: '',
    });
    const set = (change: Partial<typeof form>) =>
        setForm((current) => ({ ...current, ...change }));

    return (
        <FormDialog
            title={t('finance.bills.add')}
            text={t('finance.bills.addHint')}
            onClose={onClose}
            onSubmit={() => router.post(store.url(), form, options(onClose))}
        >
            <StudentPicker
                classes={classes}
                students={students}
                value={form.student_id}
                error={errors.student_id}
                onChange={(student_id) => set({ student_id })}
            />
            <Field label={t('finance.bills.what')} error={errors.title}>
                <input
                    className={inputClass}
                    required
                    maxLength={100}
                    placeholder={t('finance.bills.whatHint')}
                    value={form.title}
                    onChange={(event) => set({ title: event.target.value })}
                />
            </Field>
            <div className="grid gap-3 sm:grid-cols-2">
                <Field label={t('finance.amount')} error={errors.amount}>
                    <AmountInput
                        value={form.amount}
                        invalid={Boolean(errors.amount)}
                        onChange={(amount) => set({ amount })}
                    />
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
            <Field
                label={t('finance.bills.forMonth')}
                hint={t('finance.bills.forMonthHint')}
                error={errors.month}
            >
                <input
                    type="month"
                    className={inputClass}
                    value={form.month}
                    onChange={(event) => set({ month: event.target.value })}
                />
            </Field>
            <Field label={t('finance.note')} error={errors.note}>
                <input
                    className={inputClass}
                    maxLength={500}
                    value={form.note}
                    onChange={(event) => set({ note: event.target.value })}
                />
            </Field>
            <FormButtons
                label={t('finance.bills.save')}
                processing={processing}
                onCancel={onClose}
            />
        </FormDialog>
    );
}

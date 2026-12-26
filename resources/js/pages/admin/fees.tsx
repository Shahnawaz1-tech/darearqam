import { Head, Link } from '@inertiajs/react';
import {
    CalendarClock,
    CheckCircle2,
    Download,
    Eye,
    FilePlus2,
    FileText,
    GraduationCap,
    HandCoins,
    Pencil,
    Printer,
    ReceiptText,
    Settings2,
    Users,
    Wallet,
    XCircle,
} from 'lucide-react';
import { useState } from 'react';
import { Empty } from '@/components/academics/empty';
import { RowMenu } from '@/components/academics/row-menu';
import {
    Pager,
    type Option,
    type Paginated,
} from '@/components/classwork/shared';
import type { StudentChoice } from '@/components/classwork/student-picker';
import { Bar, formatDate, percent } from '@/components/exams/shared';
import { AddBill, CorrectBill, type BillRow } from '@/components/finance/bills';
import {
    MakeChallans,
    PrintChallans,
    type ChallanPlan,
} from '@/components/finance/challans';
import {
    AmountReasonDialog,
    CancelDialog,
    PaymentDialog,
} from '@/components/finance/dialogs';
import {
    Choices,
    ClearFilters,
    FilterCard,
    FinancePage,
    MonthPicker,
    MoreMenu,
    SearchBox,
    SelectBox,
    asOptions,
    openTab,
    used,
    useFilters,
} from '@/components/finance/page';
import {
    BillPill,
    Money,
    Stat,
    Stats,
    Table,
    monthName,
    useMoney,
} from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { useRefresh } from '@/hooks/use-refresh';
import { useI18n } from '@/lib/i18n';
import { print as printChallan } from '@/routes/admin/documents/fee-vouchers';
import { cancel, exportMethod, index, setup, show } from '@/routes/admin/fees';
import { store as giveDiscount } from '@/routes/admin/fees/discounts';
import { store as collect } from '@/routes/admin/fees/payments';

type Filters = {
    search: string;
    status: string;
    month: string;
    class_id: string;
    branch_id: string;
    doubles: string;
};
type ClassRow = {
    id: number;
    name: string | null;
    bills: number;
    paidBills: number;
    billed: number;
    paid: number;
    left: number;
    late: number;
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
    counts: Record<string, number>;
    today: { amount: number; receipts: number };
    view: '' | 'classes';
    byClass: ClassRow[] | null;
    doubles: number;
    filters: Filters;
    classes: Option[];
    branches: Option[];
    canApprove: boolean;
    students?: StudentChoice[];
    plan?: ChallanPlan;
    dueDay: number;
};

const STATUSES = [
    '',
    'open',
    'overdue',
    'partial',
    'paid',
    'waived',
    'cancelled',
] as const;
const NOTHING = {
    search: '',
    status: '',
    month: '',
    class_id: '',
    branch_id: '',
    doubles: '',
};

type Asking = {
    what: 'pay' | 'correct' | 'takeOff' | 'cancel';
    bill: BillRow;
};

export default function Fees({
    bills,
    summary,
    counts,
    today,
    view,
    byClass,
    doubles,
    filters,
    classes,
    branches,
    canApprove,
    students,
    plan,
    dueDay,
}: Props) {
    const { t, n, locale } = useI18n();
    const money = useMoney();
    const { chosen, loading, apply, type } = useFilters(index.url(), {
        ...filters,
        view: view as string,
    });
    const [asking, setAsking] = useState<Asking | null>(null);
    const close = () => setAsking(null);
    const [open, setOpen] = useState<'make' | 'print' | 'extra' | null>(null);
    const filtered = Object.values(filters).some(Boolean);
    const collected = percent(summary.paid, summary.billed);
    useRefresh(60000, [
        'bills',
        'summary',
        'counts',
        'today',
        'byClass',
        'doubles',
    ]);

    return (
        <FinancePage
            title={t('finance.bills.title')}
            hint={t('finance.bills.description')}
            actions={
                <>
                    <Button onClick={() => setOpen('make')}>
                        <FilePlus2 aria-hidden="true" />
                        {t('finance.challans.make')}
                    </Button>
                    <Button variant="outline" onClick={() => setOpen('print')}>
                        <Printer aria-hidden="true" />
                        {t('finance.challans.print')}
                    </Button>
                    <MoreMenu
                        items={[
                            {
                                label: t('finance.bills.add'),
                                icon: ReceiptText,
                                onSelect: () => setOpen('extra'),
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
            <Head title={t('finance.bills.title')} />

            {doubles > 0 && filters.doubles === '' && (
                <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-warning-border bg-warning-soft p-4 text-sm text-warning-ink">
                    <p>{t('finance.bills.doubles', { count: n(doubles) })}</p>
                    <Button
                        size="sm"
                        variant="outline"
                        onClick={() =>
                            apply({ ...NOTHING, doubles: '1', view: '' })
                        }
                    >
                        {t('finance.bills.showDoubles')}
                    </Button>
                </div>
            )}

            <div className="flex flex-wrap items-center justify-between gap-3">
                <MonthPicker
                    optional
                    ahead={2}
                    value={chosen.month}
                    onChange={(month) => apply({ month })}
                />
                <Choices
                    label={t('finance.bills.view')}
                    value={view}
                    options={[
                        { value: '', label: t('finance.bills.viewBills') },
                        {
                            value: 'classes',
                            label: t('finance.bills.viewClasses'),
                        },
                    ]}
                    onChange={(next) => apply({ view: next })}
                />
            </div>

            <Stats>
                <Stat
                    icon={FileText}
                    label={t('finance.billed')}
                    value={<Money value={summary.billed} />}
                    hint={
                        filters.month
                            ? monthName(filters.month, locale)
                            : t('finance.allMonths')
                    }
                />
                <Stat
                    icon={HandCoins}
                    label={t('finance.received')}
                    value={<Money value={summary.paid} />}
                    tone="good"
                    bar={collected}
                    hint={
                        <>
                            {t('finance.collected', {
                                percent: n(collected),
                            })}
                            <br />
                            {t('finance.today', {
                                amount: money(today.amount),
                            })}
                        </>
                    }
                />
                <Stat
                    icon={Wallet}
                    label={t('finance.left')}
                    value={<Money value={summary.owed} />}
                    hint={t('finance.entries', { count: n(counts.open) })}
                />
                <Stat
                    icon={CalendarClock}
                    label={t('finance.late')}
                    value={<Money value={summary.lateAmount} />}
                    hint={t('finance.lateBills', {
                        count: n(summary.lateBills),
                    })}
                    tone={summary.lateAmount > 0 ? 'bad' : 'plain'}
                />
            </Stats>

            <FilterCard loading={loading}>
                {view === '' && (
                    <Choices
                        label={t('finance.statusLabel')}
                        value={chosen.status}
                        options={STATUSES.map((status) => ({
                            value: status as string,
                            label:
                                status === ''
                                    ? t('finance.all')
                                    : t(`finance.status.${status}`),
                            count: counts[status || 'all'],
                        }))}
                        onChange={(status) => apply({ status })}
                    />
                )}
                <div className="flex flex-col gap-2 sm:flex-row sm:flex-wrap">
                    <SearchBox
                        value={chosen.search}
                        placeholder={t('finance.searchHint')}
                        onType={type}
                    />
                    <SelectBox
                        label={t('classwork.class')}
                        all={t('finance.setup.allClasses')}
                        value={chosen.class_id}
                        options={asOptions(classes)}
                        onChange={(class_id) => apply({ class_id })}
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

            {view === 'classes' ? (
                <ByClass
                    rows={byClass ?? []}
                    onOpen={(row) =>
                        apply({
                            view: '',
                            class_id: String(row.id),
                            status: row.left > 0 ? 'open' : '',
                        })
                    }
                />
            ) : bills.data.length === 0 ? (
                filtered ? (
                    <Empty
                        icon={FileText}
                        title={t('finance.noMatches')}
                        text={t('finance.noMatchesHint')}
                    >
                        <Button
                            variant="outline"
                            onClick={() => apply(NOTHING)}
                        >
                            {t('finance.clear')}
                        </Button>
                    </Empty>
                ) : (
                    <Empty
                        icon={FileText}
                        title={t('finance.bills.empty')}
                        text={t('finance.bills.emptyHint')}
                    >
                        <Button onClick={() => setOpen('make')}>
                            <FilePlus2 aria-hidden="true" />
                            {t('finance.challans.make')}
                        </Button>
                        <Button asChild variant="outline">
                            <Link href={setup.url()}>
                                <Settings2 aria-hidden="true" />
                                {t('finance.setup.title')}
                            </Link>
                        </Button>
                    </Empty>
                )
            ) : (
                <Table
                    wide
                    label={t('finance.bills.title')}
                    rows={bills.data}
                    faded={(bill) => bill.status === 'cancelled'}
                    columns={[
                        {
                            label: t('classwork.student'),
                            main: true,
                            cell: (bill) => (
                                <Link
                                    href={show.url(bill.id)}
                                    className="group block min-w-40"
                                >
                                    <bdi className="font-semibold group-hover:underline">
                                        {bill.student?.name}
                                    </bdi>
                                    <span className="block text-xs font-normal text-muted-foreground">
                                        <bdi>
                                            {[
                                                bill.student?.father,
                                                bill.student?.class,
                                                bill.student?.number,
                                            ]
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </bdi>
                                    </span>
                                </Link>
                            ),
                        },
                        {
                            label: t('finance.bill'),
                            cell: (bill) => (
                                <>
                                    <bdi>{bill.title}</bdi>
                                    <span className="block text-xs text-muted-foreground">
                                        <bdi dir="ltr">{bill.number}</bdi>
                                    </span>
                                </>
                            ),
                        },
                        {
                            label: t('finance.dueDate'),
                            cell: (bill) => (
                                <span className="whitespace-nowrap">
                                    {formatDate(bill.dueDate, locale)}
                                </span>
                            ),
                        },
                        {
                            label: t('finance.total'),
                            amount: true,
                            cell: (bill) => <Money value={bill.total} />,
                        },
                        {
                            label: t('finance.paid'),
                            amount: true,
                            cell: (bill) => (
                                <Money
                                    value={bill.paid}
                                    className={
                                        bill.paid > 0
                                            ? 'text-success-ink'
                                            : 'text-muted-foreground'
                                    }
                                />
                            ),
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
                    actions={(bill) => {
                        const live = bill.status !== 'cancelled';

                        return (
                            <>
                                {bill.balance > 0 ? (
                                    <Button
                                        size="sm"
                                        onClick={() =>
                                            setAsking({ what: 'pay', bill })
                                        }
                                    >
                                        {t('finance.takePayment')}
                                    </Button>
                                ) : (
                                    <Button size="sm" variant="outline" asChild>
                                        <Link href={show.url(bill.id)}>
                                            {t('finance.open')}
                                        </Link>
                                    </Button>
                                )}
                                <RowMenu
                                    name={`${bill.student?.name ?? ''} ${bill.number}`}
                                    items={[
                                        {
                                            label: t('finance.bills.openBill'),
                                            icon: Eye,
                                            href: show.url(bill.id),
                                        },
                                        {
                                            label: t('finance.printChallan'),
                                            icon: Printer,
                                            onSelect: openTab(
                                                printChallan.url(bill.id),
                                            ),
                                        },
                                        live && {
                                            label: t('finance.bills.correct'),
                                            icon: Pencil,
                                            onSelect: () =>
                                                setAsking({
                                                    what: 'correct',
                                                    bill,
                                                }),
                                        },
                                        canApprove &&
                                            bill.balance > 0 && {
                                                label: t(
                                                    'finance.bills.takeOff',
                                                ),
                                                icon: HandCoins,
                                                onSelect: () =>
                                                    setAsking({
                                                        what: 'takeOff',
                                                        bill,
                                                    }),
                                            },
                                        canApprove &&
                                            live &&
                                            bill.paid === 0 && {
                                                label: t(
                                                    'finance.bills.cancel',
                                                ),
                                                icon: XCircle,
                                                destructive: true,
                                                onSelect: () =>
                                                    setAsking({
                                                        what: 'cancel',
                                                        bill,
                                                    }),
                                            },
                                    ]}
                                />
                            </>
                        );
                    }}
                />
            )}
            {view === '' && <Pager links={bills.links} />}

            {asking?.what === 'pay' && (
                <PaymentDialog
                    url={collect.url(asking.bill.id)}
                    name={asking.bill.student?.name ?? ''}
                    owed={asking.bill.balance}
                    onClose={close}
                />
            )}
            {asking?.what === 'correct' && (
                <CorrectBill
                    bill={asking.bill}
                    canApprove={canApprove}
                    onClose={close}
                />
            )}
            {asking?.what === 'takeOff' && (
                <AmountReasonDialog
                    url={giveDiscount.url(asking.bill.id)}
                    title={`${t('finance.bills.takeOff')}: ${asking.bill.student?.name ?? ''}`}
                    text={t('finance.bills.takeOffHint', {
                        amount: money(asking.bill.balance),
                    })}
                    action={t('finance.bills.takeOff')}
                    max={asking.bill.balance}
                    onClose={close}
                />
            )}
            {asking?.what === 'cancel' && (
                <CancelDialog
                    url={cancel.url(asking.bill.id)}
                    title={`${t('finance.bills.cancel')}: ${asking.bill.student?.name ?? ''}`}
                    text={t('finance.bills.cancelHint')}
                    action={t('finance.bills.cancel')}
                    onClose={close}
                />
            )}
            {open === 'make' && (
                <MakeChallans
                    plan={plan}
                    dueDay={dueDay}
                    classes={classes}
                    branches={branches}
                    onClose={() => setOpen(null)}
                />
            )}
            {open === 'print' && (
                <PrintChallans
                    month={filters.month}
                    classes={classes}
                    branches={branches}
                    onClose={() => setOpen(null)}
                />
            )}
            {open === 'extra' && (
                <AddBill
                    classes={classes}
                    students={students}
                    onClose={() => setOpen(null)}
                />
            )}
        </FinancePage>
    );
}

/** How far each class is with paying, the one with most left first. */
function ByClass({
    rows,
    onOpen,
}: {
    rows: ClassRow[];
    onOpen: (row: ClassRow) => void;
}) {
    const { t, n } = useI18n();
    if (rows.length === 0) {
        return (
            <Empty
                icon={GraduationCap}
                title={t('finance.bills.noneForChoice')}
                text={t('finance.noMatchesHint')}
            />
        );
    }

    return (
        <Table
            label={t('finance.bills.viewClasses')}
            rows={rows}
            columns={[
                {
                    label: t('classwork.class'),
                    main: true,
                    cell: (row) => (
                        <bdi className="font-semibold">
                            {row.name ?? t('finance.bills.noClass')}
                        </bdi>
                    ),
                },
                {
                    label: t('finance.bills.viewBills'),
                    cell: (row) => (
                        <div className="min-w-32 space-y-1.5">
                            <span className="flex items-center gap-1 text-xs">
                                {row.paidBills === row.bills && (
                                    <CheckCircle2
                                        className="size-3.5 text-success-ink"
                                        aria-hidden="true"
                                    />
                                )}
                                {t('finance.bills.paidOf', {
                                    paid: n(row.paidBills),
                                    total: n(row.bills),
                                })}
                            </span>
                            <Bar
                                value={percent(row.paid, row.billed)}
                                tone="good"
                            />
                        </div>
                    ),
                },
                {
                    label: t('finance.billed'),
                    amount: true,
                    cell: (row) => <Money value={row.billed} />,
                },
                {
                    label: t('finance.received'),
                    amount: true,
                    cell: (row) => <Money value={row.paid} />,
                },
                {
                    label: t('finance.left'),
                    amount: true,
                    cell: (row) => (
                        <Money value={row.left} className="font-semibold" />
                    ),
                },
                {
                    label: t('finance.late'),
                    amount: true,
                    cell: (row) => (
                        <Money
                            value={row.late}
                            className={row.late > 0 ? 'text-danger-ink' : ''}
                        />
                    ),
                },
            ]}
            actions={(row) =>
                row.id > 0 && (
                    <Button
                        size="sm"
                        variant="outline"
                        onClick={() => onOpen(row)}
                    >
                        <Users aria-hidden="true" />
                        {t('finance.bills.showClass')}
                    </Button>
                )
            }
        />
    );
}

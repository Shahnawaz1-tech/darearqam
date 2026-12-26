import { Head, usePage } from '@inertiajs/react';
import {
    CalendarClock,
    CheckCircle2,
    Download,
    FileText,
    Phone,
    Printer,
    Users,
    Wallet,
} from 'lucide-react';
import { useState } from 'react';
import { Empty } from '@/components/academics/empty';
import { RowMenu } from '@/components/academics/row-menu';
import {
    Pager,
    type Option,
    type Paginated,
} from '@/components/classwork/shared';
import { formatDate, percent } from '@/components/exams/shared';
import { PaymentDialog } from '@/components/finance/dialogs';
import {
    Choices,
    ClearFilters,
    FilterCard,
    FinancePage,
    SearchBox,
    SelectBox,
    asOptions,
    used,
    useFilters,
} from '@/components/finance/page';
import {
    Money,
    Pill,
    Stat,
    Stats,
    Table,
    useMoney,
} from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { WhatsAppButton } from '@/components/whatsapp-button';
import { useRefresh } from '@/hooks/use-refresh';
import { useI18n } from '@/lib/i18n';
import { index } from '@/routes/admin/fees';
import {
    exportMethod,
    index as defaulters,
    print,
} from '@/routes/admin/fees/defaulters';
import { store as collect } from '@/routes/admin/fees/students/payments';

type Row = {
    id: number;
    name: string;
    father: string | null;
    number: string | null;
    class: string | null;
    contact: string | null;
    phone: string | null;
    whatsapp: string | null;
    left: boolean;
    bills: number;
    oldest: string | null;
    late: number;
    owed: number;
};
type Filters = {
    search: string;
    class_id: string;
    branch_id: string;
    show: string;
};
type Props = {
    rows: Paginated<Row>;
    totals: { students: number; owed: number; late: number };
    filters: Filters;
    classes: Option[];
    branches: Option[];
};

export default function FeeDefaulters({
    rows,
    totals,
    filters,
    classes,
    branches,
}: Props) {
    const { t, n, locale } = useI18n();
    const money = useMoney();
    const madrasa = usePage().props.tenancy?.current?.name ?? '';
    const { chosen, loading, apply, type } = useFilters(
        defaulters.url(),
        filters,
    );
    const [paying, setPaying] = useState<Row | null>(null);
    const filtered =
        filters.search !== '' ||
        filters.class_id !== '' ||
        filters.branch_id !== '';
    const clear = () => apply({ search: '', class_id: '', branch_id: '' });
    useRefresh(60000, ['rows', 'totals']);

    return (
        <FinancePage
            title={t('finance.owed.title')}
            hint={t('finance.owed.description')}
            actions={
                <>
                    <Button asChild variant="outline">
                        <a
                            href={print.url({ query: used(filters) })}
                            target="_blank"
                            rel="noreferrer"
                        >
                            <Printer aria-hidden="true" />
                            {t('finance.print')}
                        </a>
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
            <Head title={t('finance.owed.title')} />

            <Stats>
                <Stat
                    icon={Users}
                    label={t('finance.owed.students')}
                    value={n(totals.students)}
                    hint={t(
                        filters.show === 'all'
                            ? 'finance.owed.everyone'
                            : 'finance.owed.onlyLate',
                    )}
                />
                <Stat
                    icon={Wallet}
                    label={t('finance.left')}
                    value={<Money value={totals.owed} />}
                />
                <Stat
                    icon={CalendarClock}
                    label={t('finance.late')}
                    value={<Money value={totals.late} />}
                    tone={totals.late > 0 ? 'bad' : 'plain'}
                    hint={t('finance.owed.latePart', {
                        percent: n(percent(totals.late, totals.owed)),
                    })}
                />
                <Stat
                    icon={FileText}
                    label={t('finance.owed.average')}
                    value={
                        <Money
                            value={
                                totals.students > 0
                                    ? Math.round(totals.owed / totals.students)
                                    : 0
                            }
                        />
                    }
                />
            </Stats>

            <FilterCard loading={loading}>
                <Choices
                    label={t('finance.owed.show')}
                    value={chosen.show}
                    options={[
                        { value: '', label: t('finance.owed.onlyLate') },
                        { value: 'all', label: t('finance.owed.everyone') },
                    ]}
                    onChange={(show) => apply({ show })}
                />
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
                    {filtered && <ClearFilters onClear={clear} />}
                </div>
            </FilterCard>

            {rows.data.length === 0 ? (
                <Empty
                    icon={CheckCircle2}
                    title={t('finance.owed.none')}
                    text={
                        filters.show === ''
                            ? t('finance.owed.noneLate')
                            : undefined
                    }
                >
                    {filtered && (
                        <Button variant="outline" onClick={clear}>
                            {t('finance.clear')}
                        </Button>
                    )}
                    {filters.show === '' && (
                        <Button
                            variant="outline"
                            onClick={() => apply({ show: 'all' })}
                        >
                            {t('finance.owed.everyone')}
                        </Button>
                    )}
                </Empty>
            ) : (
                <Table
                    wide
                    label={t('finance.owed.title')}
                    rows={rows.data}
                    columns={[
                        {
                            label: t('classwork.student'),
                            main: true,
                            cell: (row) => (
                                <>
                                    <bdi className="font-semibold">
                                        {row.name}
                                    </bdi>{' '}
                                    {row.left && (
                                        <Pill tone="quiet">
                                            {t('finance.owed.left')}
                                        </Pill>
                                    )}
                                    <p className="text-xs font-normal text-muted-foreground">
                                        <bdi>
                                            {[row.father, row.class, row.number]
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </bdi>
                                    </p>
                                </>
                            ),
                        },
                        {
                            label: t('finance.owed.contact'),
                            cell: (row) =>
                                row.phone ? (
                                    <>
                                        <a
                                            href={`tel:${row.phone}`}
                                            className="inline-flex items-center gap-1 underline-offset-4 hover:underline"
                                        >
                                            <Phone
                                                className="size-3.5"
                                                aria-hidden="true"
                                            />
                                            <bdi dir="ltr">{row.phone}</bdi>
                                        </a>
                                        <p className="text-xs text-muted-foreground">
                                            <bdi>{row.contact}</bdi>
                                        </p>
                                    </>
                                ) : (
                                    '—'
                                ),
                        },
                        {
                            label: t('finance.owed.bills'),
                            cell: (row) => (
                                <>
                                    {n(row.bills)}
                                    {row.oldest && (
                                        <p className="text-xs text-muted-foreground">
                                            {t('finance.owed.since', {
                                                date: formatDate(
                                                    row.oldest,
                                                    locale,
                                                ),
                                            })}
                                        </p>
                                    )}
                                </>
                            ),
                        },
                        {
                            label: t('finance.late'),
                            amount: true,
                            cell: (row) => (
                                <Money
                                    value={row.late}
                                    className={
                                        row.late > 0 ? 'text-danger-ink' : ''
                                    }
                                />
                            ),
                        },
                        {
                            label: t('finance.left'),
                            amount: true,
                            cell: (row) => (
                                <Money
                                    value={row.owed}
                                    className="font-semibold"
                                />
                            ),
                        },
                    ]}
                    actions={(row) => (
                        <>
                            <Button size="sm" onClick={() => setPaying(row)}>
                                {t('finance.takePayment')}
                            </Button>
                            {row.whatsapp && (
                                <WhatsAppButton
                                    number={row.whatsapp}
                                    name={row.name}
                                    message={t('whatsapp.fee', {
                                        madrasa,
                                        student: row.name,
                                        amount: money(row.owed),
                                    })}
                                />
                            )}
                            <RowMenu
                                name={row.name}
                                items={[
                                    {
                                        label: t('finance.owed.seeBills'),
                                        icon: FileText,
                                        href: index.url({
                                            query: {
                                                search: row.number ?? row.name,
                                                status: 'open',
                                            },
                                        }),
                                    },
                                ]}
                            />
                        </>
                    )}
                />
            )}
            <Pager links={rows.links} />

            {paying && (
                <PaymentDialog
                    url={collect.url(paying.id)}
                    name={paying.name}
                    owed={paying.owed}
                    oldestFirst
                    onClose={() => setPaying(null)}
                />
            )}
        </FinancePage>
    );
}

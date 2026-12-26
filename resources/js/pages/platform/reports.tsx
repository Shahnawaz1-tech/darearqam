import { Head, Link, router } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { Columns, formatMonth } from '@/components/admissions/charts';
import { Field, Pager, type Paginated } from '@/components/classwork/shared';
import { cardClass, inputClass } from '@/components/exams/shared';
import {
    Money,
    monthName,
    Panel,
    Stat,
    Stats,
    Table,
    useMoney,
    type Method,
} from '@/components/finance/shared';
import { PlatformPage } from '@/components/platform/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import { show } from '@/routes/platform/madrasas';
import { exportMethod, index } from '@/routes/platform/reports';

type Span = { from: string; to: string };

type Props = {
    filters: Span;
    /** The most months one report covers. */
    longest: number;
    totals: Record<'invoiced' | 'received' | 'refunded' | 'owed', number>;
    months: {
        month: string;
        invoiced: number;
        received: number;
        refunded: number;
    }[];
    /** Of today, whatever months are chosen. */
    recurring: {
        monthly: number;
        unpriced: number;
        plans: { plan: string | null; madrasas: number; monthly: number }[];
    };
    methods: { method: Method; received: number; refunded: number }[];
    madrasas: Paginated<{
        id: number;
        name: string | null;
        received: number;
        refunded: number;
        owed: number;
    }>;
};

export default function PlatformReports({
    filters,
    longest,
    totals,
    months,
    recurring,
    methods,
    madrasas,
}: Props) {
    const { t, n, locale } = useI18n();
    const money = useMoney();
    const [form, setForm] = useState(filters);
    const amount = (value: number) => <Money value={value} />;

    return (
        <>
            <Head title={t('platform.reports.title')} />
            <PlatformPage
                title={t('platform.reports.title')}
                description={t('platform.reports.description')}
                action={
                    <Button asChild variant="outline">
                        <a href={exportMethod.url({ query: filters })}>
                            <Download aria-hidden="true" />
                            {t('platform.reports.export')}
                        </a>
                    </Button>
                }
            >
                <form
                    onSubmit={(event: FormEvent) => {
                        event.preventDefault();
                        router.get(index.url(), form, {
                            preserveScroll: true,
                            replace: true,
                        });
                    }}
                    className={`${cardClass} grid items-end gap-3 sm:grid-cols-[auto_auto_auto_1fr]`}
                >
                    {(['from', 'to'] as const).map((side) => (
                        <Field
                            key={side}
                            label={t(
                                side === 'from'
                                    ? 'platform.reports.from'
                                    : 'platform.reports.to',
                            )}
                        >
                            <input
                                type="month"
                                required
                                min="2000-01"
                                className={inputClass}
                                value={form[side]}
                                onChange={(event) =>
                                    setForm({
                                        ...form,
                                        [side]: event.target.value,
                                    })
                                }
                            />
                        </Field>
                    ))}
                    <Button type="submit" className="h-10">
                        {t('platform.reports.show')}
                    </Button>
                    <p className="self-center text-xs text-muted-foreground">
                        {t('platform.reports.longest', { count: n(longest) })}
                    </p>
                </form>

                <Stats>
                    <Stat
                        label={t('platform.reports.net')}
                        value={amount(totals.received - totals.refunded)}
                        hint={t('platform.reports.netHint')}
                    />
                    <Stat
                        label={t('platform.reports.refunded')}
                        value={amount(totals.refunded)}
                    />
                    <Stat
                        label={t('platform.reports.invoiced')}
                        value={amount(totals.invoiced)}
                    />
                    <Stat
                        label={t('platform.reports.owed')}
                        value={amount(totals.owed)}
                        hint={t('platform.reports.owedHint')}
                    />
                </Stats>

                <Columns
                    title={t('platform.reports.byMonth')}
                    format={money}
                    points={months.map((row) => ({
                        key: row.month,
                        label: formatMonth(row.month, locale),
                        short: formatMonth(row.month, locale, 'short'),
                        total: row.received,
                    }))}
                />

                <Table
                    label={t('platform.reports.byMonth')}
                    rows={[...months]
                        .reverse()
                        .map((row) => ({ ...row, id: row.month }))}
                    columns={[
                        {
                            label: t('finance.month'),
                            main: true,
                            cell: (row) => monthName(row.month, locale),
                        },
                        {
                            label: t('platform.reports.invoiced'),
                            amount: true,
                            cell: (row) => amount(row.invoiced),
                        },
                        {
                            label: t('platform.reports.received'),
                            amount: true,
                            cell: (row) => amount(row.received),
                        },
                        {
                            label: t('platform.reports.refunded'),
                            amount: true,
                            cell: (row) => amount(row.refunded),
                        },
                        {
                            label: t('platform.reports.net'),
                            amount: true,
                            cell: (row) => (
                                <Money
                                    value={row.received - row.refunded}
                                    className="font-semibold"
                                />
                            ),
                        },
                    ]}
                />

                <div className="grid items-start gap-5 lg:grid-cols-2">
                    <Panel
                        title={t('platform.money.monthly')}
                        hint={t('platform.money.monthlyHint')}
                    >
                        <Unpriced count={recurring.unpriced} />
                        {recurring.plans.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                {t('platform.reports.noPlans')}
                            </p>
                        ) : (
                            <Table
                                label={t('platform.money.monthly')}
                                rows={recurring.plans.map((row, id) => ({
                                    ...row,
                                    id,
                                }))}
                                columns={[
                                    {
                                        label: t('platform.plan'),
                                        main: true,
                                        cell: (row) => <bdi>{row.plan}</bdi>,
                                    },
                                    {
                                        label: t('nav.madrasas'),
                                        amount: true,
                                        cell: (row) => n(row.madrasas),
                                    },
                                    {
                                        label: t('platform.reports.aMonth'),
                                        amount: true,
                                        cell: (row) => amount(row.monthly),
                                    },
                                ]}
                            />
                        )}
                    </Panel>

                    <Panel title={t('platform.reports.byMethod')}>
                        {methods.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                {t('platform.reports.nothing')}
                            </p>
                        ) : (
                            <Table
                                label={t('platform.reports.byMethod')}
                                rows={methods.map((row) => ({
                                    ...row,
                                    id: row.method,
                                }))}
                                columns={[
                                    {
                                        label: t('finance.method'),
                                        main: true,
                                        cell: (row) =>
                                            t(`finance.method.${row.method}`),
                                    },
                                    {
                                        label: t('platform.reports.received'),
                                        amount: true,
                                        cell: (row) => amount(row.received),
                                    },
                                    {
                                        label: t('platform.reports.refunded'),
                                        amount: true,
                                        cell: (row) => amount(row.refunded),
                                    },
                                ]}
                            />
                        )}
                    </Panel>
                </div>

                <Panel
                    title={t('platform.reports.byMadrasa')}
                    hint={t('platform.reports.byMadrasaHint')}
                >
                    {madrasas.data.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            {t('platform.reports.nothing')}
                        </p>
                    ) : (
                        <Table
                            label={t('platform.reports.byMadrasa')}
                            rows={madrasas.data}
                            columns={[
                                {
                                    label: t('platform.payments.madrasa'),
                                    main: true,
                                    cell: (row) => (
                                        <Link
                                            href={show(row.id)}
                                            className="break-words text-brand-ink underline"
                                        >
                                            <bdi>{row.name}</bdi>
                                        </Link>
                                    ),
                                },
                                {
                                    label: t('platform.reports.received'),
                                    amount: true,
                                    cell: (row) => amount(row.received),
                                },
                                {
                                    label: t('platform.reports.refunded'),
                                    amount: true,
                                    cell: (row) => amount(row.refunded),
                                },
                                {
                                    label: t('platform.reports.owed'),
                                    amount: true,
                                    cell: (row) => amount(row.owed),
                                },
                            ]}
                        />
                    )}
                    <Pager links={madrasas.links} />
                </Panel>
            </PlatformPage>
        </>
    );
}

/** A plan without a price is told, or the sum would look complete. */
function Unpriced({ count }: { count: number }) {
    const { t, n } = useI18n();

    return count === 0 ? null : (
        <p className="text-sm text-warning-ink">
            {t('platform.money.unpriced', { count: n(count) })}
        </p>
    );
}

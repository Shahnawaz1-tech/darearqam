import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowLeft, Download, Phone, Printer } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import {
    EmptyCard,
    Field,
    Pager,
    type Option,
    type Paginated,
} from '@/components/classwork/shared';
import { cardClass, formatDate, inputClass } from '@/components/exams/shared';
import { PaymentDialog } from '@/components/finance/dialogs';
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

const used = (filters: Filters) =>
    Object.fromEntries(
        Object.entries(filters).filter(([, value]) => value !== ''),
    );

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
    const [draft, setDraft] = useState(filters);
    const [paying, setPaying] = useState<Row | null>(null);

    function apply(next: Filters) {
        setDraft(next);
        router.get(defaulters.url(), used(next), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    }

    return (
        <AdminPageContent>
            <Head title={t('finance.owed.title')} />
            <Button asChild variant="ghost" size="sm" className="self-start">
                <Link href={index.url()}>
                    <ArrowLeft className="size-4 rtl:rotate-180" />
                    {t('finance.bills.title')}
                </Link>
            </Button>
            <AdminPageHeader
                title={t('finance.owed.title')}
                description={t('finance.owed.description')}
                actions={
                    <>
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
                    label={t('finance.owed.students')}
                    value={n(totals.students)}
                />
                <Stat
                    label={t('finance.left')}
                    value={<Money value={totals.owed} />}
                />
                <Stat
                    label={t('finance.late')}
                    value={<Money value={totals.late} />}
                    tone={totals.late > 0 ? 'bad' : 'plain'}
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
                        placeholder={t('finance.searchHint')}
                        value={draft.search}
                        onChange={(event) =>
                            setDraft({ ...draft, search: event.target.value })
                        }
                    />
                </Field>
                <Field label={t('finance.owed.show')}>
                    <select
                        className={inputClass}
                        value={draft.show}
                        onChange={(event) =>
                            apply({ ...draft, show: event.target.value })
                        }
                    >
                        <option value="">{t('finance.owed.onlyLate')}</option>
                        <option value="all">
                            {t('finance.owed.everyone')}
                        </option>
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
                <div>
                    <Button type="submit">{t('finance.show')}</Button>
                </div>
            </form>

            {rows.data.length === 0 ? (
                <EmptyCard>{t('finance.owed.none')}</EmptyCard>
            ) : (
                <Table
                    label={t('finance.owed.title')}
                    rows={rows.data}
                    columns={[
                        {
                            label: t('classwork.student'),
                            main: true,
                            cell: (row) => (
                                <>
                                    <bdi className="font-medium">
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
                                                aria-hidden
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
                            <Button size="sm" onClick={() => setPaying(row)}>
                                {t('finance.takePayment')}
                            </Button>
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
        </AdminPageContent>
    );
}

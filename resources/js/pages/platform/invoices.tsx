import { Head, router } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import {
    EmptyCard,
    Field,
    Pager,
    type Paginated,
} from '@/components/classwork/shared';
import { cardClass, inputClass } from '@/components/exams/shared';
import { Money, Stat, Stats } from '@/components/finance/shared';
import { InvoiceTable, type PlanInvoice } from '@/components/platform/invoices';
import { PlatformPage } from '@/components/platform/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import { index } from '@/routes/platform/invoices';

const STATUSES = ['open', 'late', 'paid', 'cancelled'] as const;

type Filters = { search: string; status: '' | (typeof STATUSES)[number] };

type Props = {
    rows: Paginated<PlanInvoice>;
    owed: number;
    late: number;
    filters: Filters;
};

export default function PlanInvoices({ rows, owed, late, filters }: Props) {
    const { t } = useI18n();
    const [search, setSearch] = useState(filters.search);
    const filtered = filters.search !== '' || filters.status !== '';
    const words = {
        open: t('finance.status.open'),
        late: t('finance.status.overdue'),
        paid: t('finance.status.paid'),
        cancelled: t('finance.status.cancelled'),
    };

    function apply(status: string) {
        router.get(
            index.url(),
            Object.fromEntries(
                Object.entries({ search, status }).filter(
                    ([, value]) => value !== '',
                ),
            ),
            { preserveState: true, preserveScroll: true, replace: true },
        );
    }

    return (
        <>
            <Head title={t('platform.invoices.title')} />
            <PlatformPage
                title={t('platform.invoices.title')}
                description={t('platform.invoices.description')}
            >
                <Stats>
                    <Stat
                        label={t('platform.invoices.owed')}
                        value={<Money value={owed} />}
                    />
                    <Stat
                        label={t('platform.invoices.late')}
                        value={<Money value={late} />}
                        tone={late > 0 ? 'bad' : 'plain'}
                    />
                </Stats>

                <form
                    onSubmit={(event: FormEvent) => {
                        event.preventDefault();
                        apply(filters.status);
                    }}
                    className={`${cardClass} grid items-end gap-3 sm:grid-cols-[1fr_auto_auto]`}
                >
                    <Field label={t('platform.invoices.search')}>
                        <input
                            type="search"
                            maxLength={100}
                            className={inputClass}
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                        />
                    </Field>
                    <Field label={t('finance.statusLabel')}>
                        <select
                            className={inputClass}
                            value={filters.status}
                            onChange={(event) => apply(event.target.value)}
                        >
                            <option value="">{t('madrasa.all')}</option>
                            {STATUSES.map((status) => (
                                <option key={status} value={status}>
                                    {words[status]}
                                </option>
                            ))}
                        </select>
                    </Field>
                    <Button type="submit" className="h-10">
                        {t('platform.searchButton')}
                    </Button>
                </form>

                {rows.data.length === 0 ? (
                    <EmptyCard>
                        {t(
                            filtered
                                ? 'finance.noMatches'
                                : 'platform.invoices.emptyAll',
                        )}
                    </EmptyCard>
                ) : (
                    <InvoiceTable rows={rows.data} />
                )}
                <Pager links={rows.links} />
            </PlatformPage>
        </>
    );
}

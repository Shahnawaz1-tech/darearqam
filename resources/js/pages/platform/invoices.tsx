import { Head } from '@inertiajs/react';
import {
    EmptyCard,
    Pager,
    type Paginated,
} from '@/components/classwork/shared';
import {
    ClearFilters,
    FilterCard,
    SearchBox,
    SelectBox,
    useFilters,
} from '@/components/finance/page';
import { Money, Stat, Stats } from '@/components/finance/shared';
import { InvoiceTable, type PlanInvoice } from '@/components/platform/invoices';
import { PlatformPage } from '@/components/platform/shared';
import { useRefresh } from '@/hooks/use-refresh';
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
    const list = useFilters(index.url(), filters);
    const filtered = filters.search !== '' || filters.status !== '';
    const words = {
        open: t('finance.status.open'),
        late: t('finance.status.overdue'),
        paid: t('finance.status.paid'),
        cancelled: t('finance.status.cancelled'),
    };

    useRefresh(60000, ['rows', 'owed', 'late']);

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

                <FilterCard loading={list.loading}>
                    <div className="flex flex-col gap-2 sm:flex-row sm:flex-wrap">
                        <SearchBox
                            value={list.chosen.search}
                            placeholder={t('platform.invoices.search')}
                            onType={list.type}
                        />
                        <SelectBox
                            label={t('finance.statusLabel')}
                            all={t('platform.allStatuses')}
                            value={list.chosen.status}
                            options={STATUSES.map((status) => ({
                                value: status,
                                label: words[status],
                            }))}
                            onChange={(status) =>
                                list.apply({
                                    status: status as Filters['status'],
                                })
                            }
                        />
                        {filtered && (
                            <ClearFilters
                                onClear={() =>
                                    list.apply({ search: '', status: '' })
                                }
                            />
                        )}
                    </div>
                </FilterCard>

                {rows.data.length === 0 ? (
                    <EmptyCard>
                        {t(
                            filtered
                                ? 'finance.noMatches'
                                : 'platform.invoices.emptyAll',
                        )}
                    </EmptyCard>
                ) : (
                    <div
                        aria-busy={list.loading}
                        className={`transition-opacity ${list.loading ? 'opacity-60' : ''}`}
                    >
                        <InvoiceTable rows={rows.data} />
                    </div>
                )}
                <Pager links={rows.links} />
            </PlatformPage>
        </>
    );
}

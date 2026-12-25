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
import { PaymentTable, type PlanPayment } from '@/components/platform/payments';
import { PlatformPage } from '@/components/platform/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import { index } from '@/routes/platform/payments';

type Filters = { search: string; month: string };

type Props = {
    rows: Paginated<PlanPayment>;
    total: number;
    filters: Filters;
};

export default function PlanPayments({ rows, total, filters }: Props) {
    const { t } = useI18n();
    const [search, setSearch] = useState(filters.search);
    const filtered = filters.search !== '' || filters.month !== '';

    function apply(changes: Partial<Filters>) {
        router.get(
            index.url(),
            Object.fromEntries(
                Object.entries({ ...filters, search, ...changes }).filter(
                    ([, value]) => value !== '',
                ),
            ),
            { preserveState: true, preserveScroll: true, replace: true },
        );
    }

    return (
        <>
            <Head title={t('platform.payments.title')} />
            <PlatformPage
                title={t('platform.payments.title')}
                description={t('platform.payments.description')}
            >
                <Stats>
                    <Stat
                        label={t(
                            filtered
                                ? 'finance.expenses.totalShown'
                                : 'platform.payments.received',
                        )}
                        value={<Money value={total} />}
                    />
                </Stats>

                <form
                    onSubmit={(event: FormEvent) => {
                        event.preventDefault();
                        apply({});
                    }}
                    className={`${cardClass} grid items-end gap-3 sm:grid-cols-[1fr_auto_auto]`}
                >
                    <Field label={t('platform.payments.search')}>
                        <input
                            type="search"
                            maxLength={100}
                            className={inputClass}
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                        />
                    </Field>
                    <Field label={t('finance.month')}>
                        <input
                            type="month"
                            className={inputClass}
                            value={filters.month}
                            onChange={(event) =>
                                apply({ month: event.target.value })
                            }
                        />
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
                                : 'platform.payments.emptyAll',
                        )}
                    </EmptyCard>
                ) : (
                    <PaymentTable rows={rows.data} />
                )}
                <Pager links={rows.links} />
            </PlatformPage>
        </>
    );
}

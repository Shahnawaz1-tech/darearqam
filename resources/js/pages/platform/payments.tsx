import { Head, Link, usePage } from '@inertiajs/react';
import { Landmark } from 'lucide-react';
import {
    EmptyCard,
    Pager,
    type Paginated,
} from '@/components/classwork/shared';
import { inputClass } from '@/components/exams/shared';
import {
    ClearFilters,
    FilterCard,
    SearchBox,
    SelectBox,
    useFilters,
} from '@/components/finance/page';
import { Money, Stat, Stats } from '@/components/finance/shared';
import { PaymentTable, type PlanPayment } from '@/components/platform/payments';
import { PlatformPage } from '@/components/platform/shared';
import { Button } from '@/components/ui/button';
import { useRefresh } from '@/hooks/use-refresh';
import { useI18n } from '@/lib/i18n';
import type { TranslationKey } from '@/lib/i18n';
import { index as accounts } from '@/routes/platform/accounts';
import { index } from '@/routes/platform/payments';

const STATES = ['waiting', 'verified', 'refused', 'cancelled'] as const;

type Filters = {
    search: string;
    month: string;
    state: '' | (typeof STATES)[number];
};

type Props = {
    rows: Paginated<PlanPayment>;
    total: number;
    /** Payments sent by madrasas that nobody has checked yet. */
    waiting: number;
    filters: Filters;
};

export default function PlanPayments({ rows, total, waiting, filters }: Props) {
    const { t, n } = useI18n();
    const isOwner = usePage().props.auth.can['platform.manage'] === true;
    const list = useFilters(index.url(), filters);
    const filtered =
        filters.search !== '' || filters.month !== '' || filters.state !== '';
    // A madrasa can send a payment at any moment.
    useRefresh(60000, ['rows', 'total', 'waiting']);

    return (
        <>
            <Head title={t('platform.payments.title')} />
            <PlatformPage
                title={t('platform.payments.title')}
                description={t('platform.payments.description')}
                action={
                    isOwner && (
                        <Button asChild variant="outline">
                            <Link href={accounts()}>
                                <Landmark aria-hidden="true" />
                                {t('platform.accounts.title')}
                            </Link>
                        </Button>
                    )
                }
            >
                <Stats>
                    <Stat
                        label={t(
                            filtered
                                ? 'finance.expenses.totalShown'
                                : 'platform.payments.received',
                        )}
                        value={<Money value={total} />}
                        hint={t('platform.payments.receivedHint')}
                    />
                    <Stat
                        label={t('platform.payments.state.waiting')}
                        value={n(waiting)}
                        hint={
                            waiting > 0 &&
                            filters.state !== 'waiting' && (
                                <button
                                    type="button"
                                    className="min-h-6 font-medium text-brand-ink underline underline-offset-2 focus-visible:outline-2 focus-visible:outline-ring"
                                    onClick={() =>
                                        list.apply({
                                            search: '',
                                            month: '',
                                            state: 'waiting',
                                        })
                                    }
                                >
                                    {t('platform.payments.showWaiting')}
                                </button>
                            )
                        }
                    />
                </Stats>

                <FilterCard loading={list.loading}>
                    <div className="flex flex-col gap-2 sm:flex-row sm:flex-wrap">
                        <SearchBox
                            value={list.chosen.search}
                            placeholder={t('platform.payments.search')}
                            onType={list.type}
                        />
                        <input
                            type="month"
                            min="2000-01"
                            className={`${inputClass} sm:!w-44`}
                            aria-label={t('finance.month')}
                            value={list.chosen.month}
                            onChange={(event) =>
                                list.later({ month: event.target.value })
                            }
                        />
                        <SelectBox
                            label={t('finance.statusLabel')}
                            all={t('platform.allStatuses')}
                            value={list.chosen.state}
                            options={STATES.map((state) => ({
                                value: state,
                                label: t(
                                    (state === 'cancelled'
                                        ? 'finance.status.cancelled'
                                        : `platform.payments.state.${state}`) as TranslationKey,
                                ),
                            }))}
                            onChange={(state) =>
                                list.apply({ state: state as Filters['state'] })
                            }
                        />
                        {filtered && (
                            <ClearFilters
                                onClear={() =>
                                    list.apply({
                                        search: '',
                                        month: '',
                                        state: '',
                                    })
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
                                : 'platform.payments.emptyAll',
                        )}
                    </EmptyCard>
                ) : (
                    <div
                        aria-busy={list.loading}
                        className={`transition-opacity ${list.loading ? 'opacity-60' : ''}`}
                    >
                        <PaymentTable rows={rows.data} />
                    </div>
                )}
                <Pager links={rows.links} />
            </PlatformPage>
        </>
    );
}

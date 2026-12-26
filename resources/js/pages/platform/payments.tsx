import { Head, Link, router, usePage } from '@inertiajs/react';
import { Landmark } from 'lucide-react';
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
    const [search, setSearch] = useState(filters.search);
    const filtered =
        filters.search !== '' || filters.month !== '' || filters.state !== '';

    function apply(changes: Partial<Record<keyof Filters, string>>) {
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
                                    onClick={() => {
                                        setSearch('');
                                        apply({
                                            search: '',
                                            month: '',
                                            state: 'waiting',
                                        });
                                    }}
                                >
                                    {t('platform.payments.showWaiting')}
                                </button>
                            )
                        }
                    />
                </Stats>

                <form
                    onSubmit={(event: FormEvent) => {
                        event.preventDefault();
                        apply({});
                    }}
                    className={`${cardClass} grid items-end gap-3 sm:grid-cols-2 lg:grid-cols-[1fr_auto_auto_auto]`}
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
                    <Field label={t('finance.statusLabel')}>
                        <select
                            className={inputClass}
                            value={filters.state}
                            onChange={(event) =>
                                apply({ state: event.target.value })
                            }
                        >
                            <option value="">{t('madrasa.all')}</option>
                            {STATES.map((state) => (
                                <option key={state} value={state}>
                                    {t(
                                        (state === 'cancelled'
                                            ? 'finance.status.cancelled'
                                            : `platform.payments.state.${state}`) as TranslationKey,
                                    )}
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

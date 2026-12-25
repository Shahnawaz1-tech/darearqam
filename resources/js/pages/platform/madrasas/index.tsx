import { Head, Link, router } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import type { Option, Paginated } from '@/components/classwork/shared';
import { EmptyCard, Pager } from '@/components/classwork/shared';
import { cardClass, formatDate, inputClass } from '@/components/exams/shared';
import type { MadrasaSummary } from '@/components/platform/shared';
import {
    PlatformPage,
    StateBadge,
    usePlanName,
} from '@/components/platform/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import type { TranslationKey } from '@/lib/i18n';
import { index, show } from '@/routes/platform/madrasas';

type Filters = { search: string; status: string; plan: string };

type Props = {
    madrasas: Paginated<
        MadrasaSummary & { students: number; branches: number }
    >;
    filters: Filters;
    plans: Option[];
};

export default function Madrasas({ madrasas, filters, plans }: Props) {
    const { t, locale } = useI18n();
    const planName = usePlanName();
    const [search, setSearch] = useState(filters.search);
    const filtered = Object.values(filters).some((value) => value !== '');

    function apply(changes: Partial<Filters>) {
        const next = { ...filters, search, ...changes };
        router.get(
            index.url(),
            Object.fromEntries(
                Object.entries(next).filter(([, value]) => value !== ''),
            ),
            { preserveState: true, preserveScroll: true, replace: true },
        );
    }

    return (
        <>
            <Head title={t('nav.madrasas')} />
            <PlatformPage
                title={t('nav.madrasas')}
                description={t('platform.madrasas.description')}
            >
                <form
                    onSubmit={(event: FormEvent) => {
                        event.preventDefault();
                        apply({});
                    }}
                    className="grid gap-2 sm:grid-cols-[1fr_auto_auto_auto]"
                >
                    <input
                        type="search"
                        value={search}
                        onChange={(event) => setSearch(event.target.value)}
                        aria-label={t('platform.madrasas.search')}
                        placeholder={t('platform.madrasas.search')}
                        className={inputClass}
                    />
                    <select
                        value={filters.status}
                        onChange={(event) =>
                            apply({ status: event.target.value })
                        }
                        aria-label={t('platform.status')}
                        className={inputClass}
                    >
                        <option value="">{t('platform.allStatuses')}</option>
                        {['pending', 'active', 'suspended', 'rejected'].map(
                            (status) => (
                                <option key={status} value={status}>
                                    {t(
                                        `platform.state.${status}` as TranslationKey,
                                    )}
                                </option>
                            ),
                        )}
                    </select>
                    <select
                        value={filters.plan}
                        onChange={(event) =>
                            apply({ plan: event.target.value })
                        }
                        aria-label={t('platform.plan')}
                        className={inputClass}
                    >
                        <option value="">{t('platform.allPlans')}</option>
                        {plans.map((plan) => (
                            <option key={plan.id} value={plan.id}>
                                {plan.name}
                            </option>
                        ))}
                    </select>
                    <Button type="submit" className="h-10">
                        {t('platform.searchButton')}
                    </Button>
                </form>

                {madrasas.data.length === 0 ? (
                    <EmptyCard>
                        {t(
                            filtered
                                ? 'platform.madrasas.noMatch'
                                : 'platform.madrasas.empty',
                        )}
                    </EmptyCard>
                ) : (
                    <ul className="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                        {madrasas.data.map((item) => (
                            <li key={item.id}>
                                <Link
                                    href={show(item.id)}
                                    className={`${cardClass} block h-full hover:border-border-strong focus-visible:outline-2 focus-visible:outline-ring`}
                                >
                                    <span className="flex items-start justify-between gap-2">
                                        <span className="min-w-0 font-semibold break-words">
                                            {item.name}
                                        </span>
                                        <StateBadge state={item.state} />
                                    </span>
                                    {item.city && (
                                        <span className="block text-sm text-muted-foreground">
                                            {item.city}
                                        </span>
                                    )}
                                    <dl className="mt-3 grid grid-cols-2 gap-2 text-sm sm:grid-cols-4">
                                        <div>
                                            <dt className="text-xs text-muted-foreground">
                                                {t('platform.plan')}
                                            </dt>
                                            <dd className="break-words">
                                                {planName(item)}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt className="text-xs text-muted-foreground">
                                                {t('platform.students')}
                                            </dt>
                                            <dd>
                                                <bdi dir="ltr">
                                                    {item.students}
                                                    {item.student_limit !==
                                                        null &&
                                                        ` / ${item.student_limit}`}
                                                </bdi>
                                            </dd>
                                        </div>
                                        <div>
                                            <dt className="text-xs text-muted-foreground">
                                                {t('platform.usage.branches')}
                                            </dt>
                                            <dd>{item.branches}</dd>
                                        </div>
                                        <div>
                                            <dt className="text-xs text-muted-foreground">
                                                {t('platform.endsOn')}
                                            </dt>
                                            <dd>
                                                {formatDate(
                                                    item.ends_on,
                                                    locale,
                                                )}
                                            </dd>
                                        </div>
                                    </dl>
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
                <Pager links={madrasas.links} />
            </PlatformPage>
        </>
    );
}

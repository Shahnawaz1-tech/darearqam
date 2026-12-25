import { Head, Link } from '@inertiajs/react';
import { StudentBars } from '@/components/academics/bars';
import { Columns, formatMonth } from '@/components/admissions/charts';
import { cardClass, formatDate } from '@/components/exams/shared';
import type { MadrasaState } from '@/components/platform/shared';
import {
    PlatformPage,
    StateBadge,
    usePlanName,
} from '@/components/platform/shared';
import { useI18n } from '@/lib/i18n';
import type { TranslationKey } from '@/lib/i18n';
import { index as demoRequests } from '@/routes/platform/demo-requests';
import { index, show } from '@/routes/platform/madrasas';

type Count =
    | 'pending'
    | 'active'
    | 'suspended'
    | 'branches'
    | 'students'
    | 'requests';

type Usage = {
    id: number;
    name: string;
    students: number;
    limit: number | null;
};

type Props = {
    counts: Record<Count, number>;
    waiting: {
        id: number;
        name: string;
        city: string | null;
        date: string | null;
    }[];
    ending: {
        id: number;
        name: string;
        state: MadrasaState;
        trial: boolean;
        date: string | null;
    }[];
    joined: { month: string; total: number }[];
    largest: Usage[];
    nearLimit: Usage[];
    plans: {
        id: number | null;
        plan: string | null;
        trial: boolean;
        madrasas: number;
    }[];
};

const CARDS: { key: Count; href?: string }[] = [
    { key: 'pending', href: index.url({ query: { status: 'pending' } }) },
    { key: 'active', href: index.url({ query: { status: 'active' } }) },
    { key: 'suspended', href: index.url({ query: { status: 'suspended' } }) },
    { key: 'branches' },
    { key: 'students' },
    { key: 'requests', href: demoRequests.url() },
];

/** Madrasas with their students, and their limit where they have one. */
function UsageBars({ rows, empty }: { rows: Usage[]; empty: string }) {
    return (
        <StudentBars
            rows={rows.map((row) => ({
                id: row.id,
                name: row.name,
                href: show.url(row.id),
                students: row.students,
                capacity: row.limit,
            }))}
            empty={empty}
        />
    );
}

export default function Overview({
    counts,
    waiting,
    ending,
    joined,
    largest,
    nearLimit,
    plans,
}: Props) {
    const { t, n, locale } = useI18n();
    const planName = usePlanName();

    return (
        <>
            <Head title={t('nav.platformHome')} />
            <PlatformPage
                title={t('nav.platformHome')}
                description={t('platform.home.description')}
            >
                <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-6">
                    {CARDS.map(({ key, href }) => {
                        const body = (
                            <>
                                <span className="block text-2xl font-bold">
                                    {n(counts[key])}
                                </span>
                                <span className="text-sm text-muted-foreground">
                                    {t(
                                        `platform.count.${key}` as TranslationKey,
                                    )}
                                </span>
                            </>
                        );

                        return (
                            <li key={key}>
                                {href ? (
                                    <Link
                                        href={href}
                                        className={`${cardClass} block h-full hover:border-border-strong focus-visible:outline-2 focus-visible:outline-ring`}
                                    >
                                        {body}
                                    </Link>
                                ) : (
                                    <div className={`${cardClass} h-full`}>
                                        {body}
                                    </div>
                                )}
                            </li>
                        );
                    })}
                </ul>

                <div className="grid gap-4 lg:grid-cols-2">
                    <section className={cardClass}>
                        <h2 className="font-semibold">
                            {t('platform.home.waiting')}
                        </h2>
                        {waiting.length === 0 && (
                            <p className="mt-2 text-sm text-muted-foreground">
                                {t('platform.home.noWaiting')}
                            </p>
                        )}
                        <ul className="mt-2 divide-y divide-border">
                            {waiting.map((item) => (
                                <li key={item.id}>
                                    <Link
                                        href={show(item.id)}
                                        className="flex flex-wrap items-center justify-between gap-2 py-3 text-sm hover:underline"
                                    >
                                        <span className="min-w-0 font-medium break-words">
                                            {item.name}
                                            {item.city && ` · ${item.city}`}
                                        </span>
                                        <span className="text-muted-foreground">
                                            {formatDate(item.date, locale)}
                                        </span>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </section>

                    <section className={cardClass}>
                        <h2 className="font-semibold">
                            {t('platform.home.ending')}
                        </h2>
                        {ending.length === 0 && (
                            <p className="mt-2 text-sm text-muted-foreground">
                                {t('platform.home.noEnding')}
                            </p>
                        )}
                        <ul className="mt-2 divide-y divide-border">
                            {ending.map((item) => (
                                <li key={item.id}>
                                    <Link
                                        href={show(item.id)}
                                        className="flex flex-wrap items-center justify-between gap-2 py-3 text-sm hover:underline"
                                    >
                                        <span className="min-w-0 font-medium break-words">
                                            {item.name}
                                        </span>
                                        <span className="flex items-center gap-2 text-muted-foreground">
                                            {formatDate(item.date, locale)}
                                            <StateBadge state={item.state} />
                                        </span>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </section>

                    <Columns
                        title={t('platform.home.joined')}
                        points={joined.map((point) => ({
                            key: point.month,
                            label: formatMonth(point.month, locale),
                            short: formatMonth(point.month, locale, 'short'),
                            total: point.total,
                        }))}
                    />

                    <section className={cardClass}>
                        <h2 className="mb-3 font-semibold">
                            {t('platform.home.largest')}
                        </h2>
                        <UsageBars
                            rows={largest}
                            empty={t('platform.home.noStudents')}
                        />
                    </section>

                    <section className={cardClass}>
                        <h2 className="mb-3 font-semibold">
                            {t('platform.home.nearLimit')}
                        </h2>
                        {nearLimit.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                {t('platform.home.noNearLimit')}
                            </p>
                        ) : (
                            <ul className="divide-y divide-border">
                                {nearLimit.map((item) => (
                                    <li key={item.id}>
                                        <Link
                                            href={show(item.id)}
                                            className="flex items-center justify-between gap-2 py-3 text-sm hover:underline"
                                        >
                                            <span className="min-w-0 font-medium break-words">
                                                {item.name}
                                            </span>
                                            <bdi
                                                dir="ltr"
                                                className="whitespace-nowrap text-muted-foreground tabular-nums"
                                            >
                                                {n(item.students)} /{' '}
                                                {n(item.limit ?? 0)}
                                            </bdi>
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>

                    <section className={cardClass}>
                        <h2 className="mb-3 font-semibold">
                            {t('platform.home.byPlan')}
                        </h2>
                        {plans.length === 0 && (
                            <p className="text-sm text-muted-foreground">
                                {t('platform.home.noActive')}
                            </p>
                        )}
                        <dl className="divide-y divide-border text-sm">
                            {plans.map((item) => (
                                <div
                                    key={
                                        item.id ??
                                        (item.trial ? 'trial' : 'none')
                                    }
                                    className="flex items-center justify-between gap-2 py-3"
                                >
                                    <dt className="min-w-0 font-medium break-words">
                                        {planName(item)}
                                    </dt>
                                    <dd className="text-muted-foreground tabular-nums">
                                        {n(item.madrasas)}
                                    </dd>
                                </div>
                            ))}
                        </dl>
                    </section>
                </div>
            </PlatformPage>
        </>
    );
}

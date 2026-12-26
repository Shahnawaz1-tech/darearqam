import { Head, Link, usePage } from '@inertiajs/react';
import {
    Building2,
    CirclePause,
    GitBranch,
    GraduationCap,
    Hourglass,
    Inbox,
    Plus,
    Receipt,
    ServerCrash,
    type LucideIcon,
} from 'lucide-react';
import { StudentBars } from '@/components/academics/bars';
import { StatCard, type StatTone } from '@/components/admin/stat-card';
import { Columns, formatMonth } from '@/components/admissions/charts';
import { cardClass, formatDate } from '@/components/exams/shared';
import { Money, Pill, Stat, Stats } from '@/components/finance/shared';
import { LogList, type LogEntry } from '@/components/platform/history';
import type { MadrasaState } from '@/components/platform/shared';
import {
    fileSize,
    PlatformPage,
    StateBadge,
    usePlanName,
} from '@/components/platform/shared';
import { TwoFactorNotice } from '@/components/platform/two-factor-notice';
import { Button } from '@/components/ui/button';
import { useRefresh } from '@/hooks/use-refresh';
import { useI18n } from '@/lib/i18n';
import type { TranslationKey } from '@/lib/i18n';
import { activity, server } from '@/routes/platform';
import { index as demoRequests } from '@/routes/platform/demo-requests';
import { create, index, show } from '@/routes/platform/madrasas';
import { index as planPayments } from '@/routes/platform/payments';
import { index as reports } from '@/routes/platform/reports';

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
    /** Demo requests are left out for someone who does not answer them. */
    counts: Partial<Record<Count, number>>;
    /** Payments sent by madrasas that nobody has checked yet. */
    payments: number;
    /** Null for someone who does not deal with money. */
    money: {
        /** What the running plans bring in a month. */
        monthly: number;
        /** Plans that run without a price written down. */
        unpriced: number;
        /** This month, without what was paid back. */
        received: number;
        owed: number;
        late: number;
    } | null;
    /** The last steps of everyone, only for the owner. */
    recent: LogEntry[] | null;
    /** What must be put right on the server. Zero for everyone but the owner. */
    serverProblems: number;
    needsTwoFactor: boolean;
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
        cancelled: boolean;
    }[];
    joined: { month: string; total: number }[];
    largest: Usage[];
    /** Files in bytes. */
    nearLimit: {
        id: number;
        name: string;
        kind: 'student' | 'storage';
        used: number;
        limit: number;
    }[];
    plans: {
        id: number | null;
        plan: string | null;
        trial: boolean;
        madrasas: number;
    }[];
};

const CARDS: {
    key: Count;
    icon: LucideIcon;
    tone: StatTone;
    href?: string;
}[] = [
    {
        key: 'pending',
        icon: Hourglass,
        tone: 'warning',
        href: index.url({ query: { status: 'pending' } }),
    },
    {
        key: 'active',
        icon: Building2,
        tone: 'success',
        href: index.url({ query: { status: 'active' } }),
    },
    {
        key: 'suspended',
        icon: CirclePause,
        tone: 'danger',
        href: index.url({ query: { status: 'suspended' } }),
    },
    { key: 'branches', icon: GitBranch, tone: 'iris' },
    { key: 'students', icon: GraduationCap, tone: 'brand' },
    {
        key: 'requests',
        icon: Inbox,
        tone: 'info',
        href: demoRequests.url(),
    },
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
    payments,
    money,
    recent,
    serverProblems,
    needsTwoFactor,
    waiting,
    ending,
    joined,
    largest,
    nearLimit,
    plans,
}: Props) {
    const { t, n, locale } = useI18n();
    const { can } = usePage().props.auth;
    const planName = usePlanName();
    useRefresh(60000, [
        'counts',
        'payments',
        'money',
        'recent',
        'serverProblems',
        'waiting',
        'ending',
        'joined',
        'largest',
        'nearLimit',
        'plans',
    ]);

    return (
        <>
            <Head title={t('nav.platformHome')} />
            <PlatformPage
                title={t('nav.platformHome')}
                description={t('platform.home.description')}
                action={
                    can['platform.manage'] && (
                        <Button asChild>
                            <Link href={create()}>
                                <Plus aria-hidden="true" />
                                {t('platform.register.title')}
                            </Link>
                        </Button>
                    )
                }
            >
                {needsTwoFactor && (
                    <TwoFactorNotice text={t('platform.home.twoFactor')} />
                )}
                {serverProblems > 0 && (
                    <Link
                        href={server()}
                        className="flex items-center gap-3 rounded-2xl border border-danger-border bg-danger-soft p-4 text-sm font-medium text-danger-ink underline-offset-2 hover:underline focus-visible:outline-2 focus-visible:outline-ring"
                    >
                        <ServerCrash
                            className="size-5 shrink-0"
                            aria-hidden="true"
                        />
                        {t('platform.home.server', {
                            count: n(serverProblems),
                        })}
                    </Link>
                )}
                {payments > 0 && (
                    <Link
                        href={planPayments({ query: { state: 'waiting' } })}
                        className="flex items-center gap-3 rounded-2xl border border-info-border bg-info-soft p-4 text-sm font-medium text-info-ink underline-offset-2 hover:underline focus-visible:outline-2 focus-visible:outline-ring"
                    >
                        <Receipt
                            className="size-5 shrink-0"
                            aria-hidden="true"
                        />
                        {t('platform.home.payments', { count: n(payments) })}
                    </Link>
                )}
                <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3 2xl:grid-cols-6">
                    {CARDS.filter(({ key }) => key in counts).map(
                        ({ key, ...card }) => (
                            <li key={key} className="*:h-full">
                                <StatCard
                                    {...card}
                                    label={t(
                                        `platform.count.${key}` as TranslationKey,
                                    )}
                                    value={n(counts[key] ?? 0)}
                                />
                            </li>
                        ),
                    )}
                </ul>

                {money && (
                    <section aria-labelledby="money" className="grid gap-3">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <h2 id="money" className="font-semibold">
                                {t('platform.money.title')}
                            </h2>
                            <Link
                                href={reports()}
                                className="py-1 text-sm font-medium text-brand-ink underline-offset-4 hover:underline"
                            >
                                {t('platform.reports.title')}
                            </Link>
                        </div>
                        <Stats>
                            <Stat
                                label={t('platform.money.monthly')}
                                value={<Money value={money.monthly} />}
                                hint={
                                    money.unpriced > 0
                                        ? t('platform.money.unpriced', {
                                              count: n(money.unpriced),
                                          })
                                        : t('platform.money.monthlyHint')
                                }
                            />
                            <Stat
                                label={t('platform.money.received')}
                                value={<Money value={money.received} />}
                                hint={t('platform.money.receivedHint')}
                            />
                            <Stat
                                label={t('platform.invoices.owed')}
                                value={<Money value={money.owed} />}
                            />
                            <Stat
                                label={t('platform.invoices.late')}
                                value={<Money value={money.late} />}
                                tone={money.late > 0 ? 'bad' : 'plain'}
                            />
                        </Stats>
                    </section>
                )}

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
                                        <span className="flex flex-wrap items-center gap-2 text-muted-foreground">
                                            {formatDate(item.date, locale)}
                                            {item.cancelled && (
                                                <Pill tone="bad">
                                                    {t(
                                                        'platform.period.cancelled',
                                                    )}
                                                </Pill>
                                            )}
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
                                    <li key={`${item.id} ${item.kind}`}>
                                        <Link
                                            href={show(item.id)}
                                            className="flex items-center justify-between gap-2 py-3 text-sm hover:underline"
                                        >
                                            <span className="min-w-0 break-words">
                                                <span className="font-medium">
                                                    {item.name}
                                                </span>
                                                <span className="block text-xs text-muted-foreground">
                                                    {t(
                                                        item.kind === 'storage'
                                                            ? 'platform.usage.storage'
                                                            : 'platform.usage.students',
                                                    )}
                                                </span>
                                            </span>
                                            <bdi
                                                dir="ltr"
                                                className="whitespace-nowrap text-muted-foreground tabular-nums"
                                            >
                                                {item.kind === 'storage'
                                                    ? `${fileSize(item.used, locale)} / ${fileSize(item.limit, locale)}`
                                                    : `${n(item.used)} / ${n(item.limit)}`}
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

                {recent && recent.length > 0 && (
                    <section className={cardClass}>
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <h2 className="font-semibold">
                                {t('platform.home.recent')}
                            </h2>
                            <Link
                                href={activity()}
                                className="py-1 text-sm font-medium text-brand-ink underline-offset-4 hover:underline"
                            >
                                {t('platform.home.allActivity')}
                            </Link>
                        </div>
                        <LogList entries={recent} />
                    </section>
                )}
            </PlatformPage>
        </>
    );
}

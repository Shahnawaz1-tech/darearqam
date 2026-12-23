import { Head, Link } from '@inertiajs/react';
import { cardClass, formatDate } from '@/components/exams/shared';
import type { MadrasaState } from '@/components/platform/shared';
import { PlatformPage, StateBadge } from '@/components/platform/shared';
import { useI18n } from '@/lib/i18n';
import type { TranslationKey } from '@/lib/i18n';
import { index as demoRequests } from '@/routes/platform/demo-requests';
import { index, show } from '@/routes/platform/madrasas';

type Count = 'pending' | 'active' | 'suspended' | 'students' | 'requests';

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
};

const CARDS: { key: Count; href?: string }[] = [
    { key: 'pending', href: index.url({ query: { status: 'pending' } }) },
    { key: 'active', href: index.url({ query: { status: 'active' } }) },
    { key: 'suspended', href: index.url({ query: { status: 'suspended' } }) },
    { key: 'students' },
    { key: 'requests', href: demoRequests.url() },
];

export default function Overview({ counts, waiting, ending }: Props) {
    const { t, locale } = useI18n();

    return (
        <>
            <Head title={t('nav.platformHome')} />
            <PlatformPage
                title={t('nav.platformHome')}
                description={t('platform.home.description')}
            >
                <ul className="grid grid-cols-2 gap-3 lg:grid-cols-5">
                    {CARDS.map(({ key, href }) => {
                        const body = (
                            <>
                                <span className="block text-2xl font-bold">
                                    {counts[key]}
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
                </div>
            </PlatformPage>
        </>
    );
}

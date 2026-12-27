import { Head, router } from '@inertiajs/react';
import {
    CircleAlert,
    CircleCheck,
    RefreshCw,
    TriangleAlert,
    type LucideIcon,
} from 'lucide-react';
import { useState } from 'react';
import { cardClass } from '@/components/exams/shared';
import { BackupList, type Backups } from '@/components/platform/backups';
import {
    ServerAlerts,
    type ServerFailures,
} from '@/components/platform/server-alerts';
import { PlatformPage } from '@/components/platform/shared';
import { Button } from '@/components/ui/button';
import { useRefresh } from '@/hooks/use-refresh';
import { useI18n, type TranslationKey } from '@/lib/i18n';

type State = 'good' | 'look' | 'bad';

type Item = {
    group: 'safety' | 'work' | 'data';
    key: string;
    state: State;
    title: string;
    text: string;
};

const LOOKS: Record<State, { icon: LucideIcon; ink: string; pill: string }> = {
    good: {
        icon: CircleCheck,
        ink: 'text-success-ink',
        pill: 'bg-success-soft text-success-ink',
    },
    look: {
        icon: TriangleAlert,
        ink: 'text-warning-ink',
        pill: 'bg-warning-soft text-warning-ink',
    },
    bad: {
        icon: CircleAlert,
        ink: 'text-danger-ink',
        pill: 'bg-danger-soft text-danger-ink',
    },
};

const GROUPS = ['safety', 'work', 'data'] as const;

export default function PlatformServer({
    items,
    rehearsal,
    backups,
    testEmail,
    failures,
}: {
    items: Item[];
    /** A developer's computer: the list shows what a public server would need. */
    rehearsal: boolean;
    backups: Backups;
    testEmail: string | null;
    failures: ServerFailures;
}) {
    const { t, n } = useI18n();
    const [asking, setAsking] = useState(false);
    useRefresh(60000, ['items', 'backups', 'failures']);

    const count = (state: State) =>
        items.filter((item) => item.state === state).length;
    const worst: State =
        count('bad') > 0 ? 'bad' : count('look') > 0 ? 'look' : 'good';
    const { icon: Icon } = LOOKS[worst];

    return (
        <>
            <Head title={t('platform.server.title')} />
            <PlatformPage
                title={t('platform.server.title')}
                description={t('platform.server.description')}
                action={
                    <Button
                        variant="outline"
                        disabled={asking}
                        onClick={() =>
                            router.reload({
                                only: ['items', 'backups', 'failures'],
                                onStart: () => setAsking(true),
                                onFinish: () => setAsking(false),
                            })
                        }
                    >
                        <RefreshCw
                            aria-hidden="true"
                            className={asking ? 'animate-spin' : ''}
                        />
                        {t('platform.server.again')}
                    </Button>
                }
            >
                {rehearsal && (
                    <p className="rounded-2xl border border-info-border bg-info-soft p-4 text-sm text-info-ink">
                        {t('platform.server.rehearsal')}
                    </p>
                )}
                <p
                    role="status"
                    className={`flex items-start gap-3 rounded-2xl p-4 text-sm font-medium ${LOOKS[worst].pill}`}
                >
                    <Icon className="size-5 shrink-0" aria-hidden="true" />
                    {t(`platform.server.sum.${worst}` as TranslationKey, {
                        count: n(count(worst)),
                    })}
                </p>
                <div className="grid items-start gap-5 xl:grid-cols-3">
                    {GROUPS.map((group) => (
                        <section
                            key={group}
                            aria-labelledby={group}
                            className={`${cardClass} min-w-0`}
                        >
                            <h2 id={group} className="font-semibold">
                                {t(
                                    `platform.server.group.${group}` as TranslationKey,
                                )}
                            </h2>
                            <ul className="mt-2 divide-y divide-border">
                                {items
                                    .filter((item) => item.group === group)
                                    .map((item) => (
                                        <ServerItem
                                            key={item.key}
                                            item={item}
                                        />
                                    ))}
                            </ul>
                        </section>
                    ))}
                </div>
                <ServerAlerts testEmail={testEmail} failures={failures} />
                <BackupList backups={backups} />
            </PlatformPage>
        </>
    );
}

function ServerItem({ item }: { item: Item }) {
    const { t } = useI18n();
    const { icon: Icon, ink, pill } = LOOKS[item.state];

    return (
        <li className="flex items-start gap-3 py-3">
            <Icon
                className={`mt-0.5 size-5 shrink-0 ${ink}`}
                aria-hidden="true"
            />
            <div className="min-w-0 flex-1">
                <div className="flex flex-wrap items-center gap-x-2 gap-y-1">
                    <h3 className="text-sm font-medium">{item.title}</h3>
                    <span
                        className={`rounded-full px-2 py-0.5 text-xs font-medium ${pill}`}
                    >
                        {t(
                            `platform.server.state.${item.state}` as TranslationKey,
                        )}
                    </span>
                </div>
                <p className="mt-1 text-sm break-words text-muted-foreground">
                    {item.text}
                </p>
            </div>
        </li>
    );
}

import { Link } from '@inertiajs/react';
import { useState } from 'react';
import { Meter, StatusPill } from '@/components/miqdar/shared';
import type { Status } from '@/components/miqdar/types';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';

const SHOWN = 6;

/** One bar a row, all from 0 to 100, with the mark where the plan expects it. */
export function CoverageBars({
    rows,
    empty,
}: {
    rows: {
        key: string | number;
        name: string;
        note?: string;
        href: string;
        percent: number | null;
        planned: number | null;
        status: Status;
    }[];
    empty: string;
}) {
    const { t, n } = useI18n();
    const [all, setAll] = useState(false);
    if (rows.length === 0)
        return <p className="text-sm text-muted-foreground">{empty}</p>;

    return (
        <>
            <ul className="grid gap-4 text-sm">
                {(all ? rows : rows.slice(0, SHOWN)).map((row) => (
                    <li key={row.key}>
                        <div className="mb-1 flex flex-wrap items-center justify-between gap-2">
                            <span className="min-w-0 break-words">
                                <Link
                                    href={row.href}
                                    className="font-medium underline-offset-4 hover:underline focus-visible:underline"
                                >
                                    <bdi>{row.name}</bdi>
                                </Link>
                                {row.note && (
                                    <span className="text-muted-foreground">
                                        {' · '}
                                        {row.note}
                                    </span>
                                )}
                            </span>
                            <StatusPill status={row.status} />
                        </div>
                        <Meter
                            wide
                            percent={row.percent}
                            planned={row.planned}
                        />
                    </li>
                ))}
            </ul>
            {rows.length > SHOWN && (
                <Button
                    size="sm"
                    variant="ghost"
                    className="w-fit"
                    aria-expanded={all}
                    onClick={() => setAll(!all)}
                >
                    {all
                        ? t('academics.showFewer')
                        : t('academics.showAll', { count: n(rows.length) })}
                </Button>
            )}
        </>
    );
}

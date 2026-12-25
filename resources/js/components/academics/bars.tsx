import { Link } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';

const SHOWN = 8;

/**
 * Students in each place, one bar a row, all on the same scale. The numbers
 * stand beside the bars, so nothing depends on seeing the length or colour.
 */
export function StudentBars({
    rows,
    empty,
}: {
    rows: {
        id: number;
        name: string;
        note?: string | null;
        href?: string;
        students: number;
        capacity?: number | null;
    }[];
    empty: string;
}) {
    const { t, n } = useI18n();
    const [all, setAll] = useState(false);
    if (rows.length === 0)
        return <p className="text-sm text-muted-foreground">{empty}</p>;
    const sorted = [...rows].sort((a, b) => b.students - a.students);
    const highest = Math.max(1, sorted[0].students);

    return (
        <>
            <ul className="grid gap-3 text-sm">
                {(all ? sorted : sorted.slice(0, SHOWN)).map((row) => (
                    <li key={row.id}>
                        <div className="mb-1 flex items-baseline justify-between gap-3">
                            <span className="min-w-0 break-words">
                                {row.href ? (
                                    <Link
                                        href={row.href}
                                        className="font-medium underline-offset-4 hover:underline focus-visible:underline"
                                    >
                                        <bdi>{row.name}</bdi>
                                    </Link>
                                ) : (
                                    <bdi className="font-medium">
                                        {row.name}
                                    </bdi>
                                )}
                                {row.note && (
                                    <span className="text-muted-foreground">
                                        {' '}
                                        · <bdi>{row.note}</bdi>
                                    </span>
                                )}
                            </span>
                            {/* Without its own direction, "64 / 200" turns around in Urdu. */}
                            <bdi
                                dir="ltr"
                                className="whitespace-nowrap text-muted-foreground tabular-nums"
                            >
                                {row.capacity
                                    ? t('academics.ofSeats', {
                                          students: n(row.students),
                                          capacity: n(row.capacity),
                                      })
                                    : n(row.students)}
                            </bdi>
                        </div>
                        <span
                            aria-hidden="true"
                            className="block h-2.5 rounded-e-sm bg-chart-1"
                            style={{
                                width: `${(row.students / highest) * 100}%`,
                                minWidth: row.students > 0 ? 2 : 0,
                            }}
                        />
                    </li>
                ))}
            </ul>
            {sorted.length > SHOWN && (
                <Button
                    size="sm"
                    variant="ghost"
                    className="w-fit"
                    aria-expanded={all}
                    onClick={() => setAll(!all)}
                >
                    {all
                        ? t('academics.showFewer')
                        : t('academics.showAll', { count: n(sorted.length) })}
                </Button>
            )}
        </>
    );
}

import { useState, type KeyboardEvent, type PointerEvent } from 'react';
import { formatDate } from '@/components/exams/shared';
import { useWords } from '@/components/miqdar/words';
import { useI18n } from '@/lib/i18n';

export type Point = {
    date: string;
    actual: number | null;
    planned: number | null;
};

const WIDTH = 720;
const HEIGHT = 260;
const LEFT = 8;
const RIGHT = 8;
const TOP = 12;
const BOTTOM = 8;

/**
 * Taught against planned over the session. Time runs from left to right in
 * every language, as on the printed reports. The same numbers are in the
 * table below the chart.
 */
export function CoverageLine({ points }: { points: Point[] }) {
    const { t, locale, dir } = useI18n();
    const words = useWords();
    const [at, setAt] = useState<number | null>(null);
    const first = new Date(points[0].date).getTime();
    const span = Math.max(
        1,
        new Date(points[points.length - 1].date).getTime() - first,
    );
    const x = (point: Point) =>
        LEFT +
        ((new Date(point.date).getTime() - first) / span) *
            (WIDTH - LEFT - RIGHT);
    const y = (value: number) =>
        TOP + (1 - value / 100) * (HEIGHT - TOP - BOTTOM);
    const line = (which: 'actual' | 'planned') => {
        let pen = 'M';

        return points
            .map((point) => {
                const value = point[which];
                if (value === null) {
                    pen = 'M';
                    return '';
                }
                const step = `${pen}${x(point).toFixed(1)} ${y(value).toFixed(1)}`;
                pen = 'L';
                return step;
            })
            .join('');
    };
    const hasPlan = points.some((point) => point.planned !== null);
    const shown = at === null ? null : points[at];
    const near = (event: PointerEvent<HTMLDivElement>) => {
        const box = event.currentTarget.getBoundingClientRect();
        const wanted = ((event.clientX - box.left) / box.width) * WIDTH;
        setAt(
            points.reduce(
                (best, point, index) =>
                    Math.abs(x(point) - wanted) <
                    Math.abs(x(points[best]) - wanted)
                        ? index
                        : best,
                0,
            ),
        );
    };
    const step = (event: KeyboardEvent) => {
        const move = { ArrowLeft: -1, ArrowRight: 1 }[event.key];
        if (move === undefined) return;
        event.preventDefault();
        setAt((now) =>
            Math.max(
                0,
                Math.min(points.length - 1, (now ?? points.length) + move),
            ),
        );
    };

    return (
        <figure className="grid gap-3">
            <ul className="flex flex-wrap gap-x-5 gap-y-1 text-sm">
                <li className="flex items-center gap-2">
                    <span
                        aria-hidden="true"
                        className="h-0.5 w-6 rounded-full bg-chart-1"
                    />
                    {t('miqdar.taughtLine')}
                </li>
                {hasPlan && (
                    <li className="flex items-center gap-2">
                        <span
                            aria-hidden="true"
                            className="w-6 border-t-2 border-dashed border-muted-foreground"
                        />
                        {t('miqdar.plannedLine')}
                    </li>
                )}
            </ul>
            <div dir="ltr" className="flex gap-2">
                <div
                    aria-hidden="true"
                    className="relative h-56 w-10 shrink-0 text-end text-xs text-muted-foreground tabular-nums sm:h-64"
                >
                    {[100, 75, 50, 25, 0].map((value) => (
                        <span
                            key={value}
                            className="absolute end-0 -translate-y-1/2"
                            style={{ top: `${(y(value) / HEIGHT) * 100}%` }}
                        >
                            {value}%
                        </span>
                    ))}
                </div>
                <div className="min-w-0 flex-1">
                    <div
                        role="img"
                        tabIndex={0}
                        aria-label={t('miqdar.chartLabel', {
                            percent: words.percent(
                                points[points.length - 1].actual,
                            ),
                            date: formatDate(
                                points[points.length - 1].date,
                                locale,
                            ),
                        })}
                        className="relative rounded-md outline-none focus-visible:ring-2 focus-visible:ring-ring/40"
                        onPointerMove={near}
                        onPointerDown={near}
                        onPointerLeave={() => setAt(null)}
                        onBlur={() => setAt(null)}
                        onKeyDown={step}
                    >
                        <svg
                            viewBox={`0 0 ${WIDTH} ${HEIGHT}`}
                            preserveAspectRatio="none"
                            className="block h-56 w-full sm:h-64"
                        >
                            {[0, 25, 50, 75, 100].map((value) => (
                                <line
                                    key={value}
                                    x1={0}
                                    x2={WIDTH}
                                    y1={y(value)}
                                    y2={y(value)}
                                    className="stroke-border"
                                    vectorEffect="non-scaling-stroke"
                                />
                            ))}
                            {hasPlan && (
                                <path
                                    d={line('planned')}
                                    fill="none"
                                    strokeWidth={1.5}
                                    strokeDasharray="6 4"
                                    className="stroke-muted-foreground"
                                    vectorEffect="non-scaling-stroke"
                                />
                            )}
                            <path
                                d={line('actual')}
                                fill="none"
                                strokeWidth={2}
                                strokeLinejoin="round"
                                strokeLinecap="round"
                                className="stroke-chart-1"
                                vectorEffect="non-scaling-stroke"
                            />
                            {shown && (
                                <line
                                    x1={x(shown)}
                                    x2={x(shown)}
                                    y1={TOP}
                                    y2={HEIGHT - BOTTOM}
                                    className="stroke-muted-foreground"
                                    vectorEffect="non-scaling-stroke"
                                />
                            )}
                        </svg>
                        {/* Dots in HTML, because the drawing above is stretched. */}
                        {[shown ?? points[points.length - 1]].map(
                            (point) =>
                                point.actual !== null && (
                                    <span
                                        key="dot"
                                        aria-hidden="true"
                                        className="absolute size-2.5 -translate-x-1/2 -translate-y-1/2 rounded-full bg-chart-1 ring-2 ring-card"
                                        style={{
                                            left: `${(x(point) / WIDTH) * 100}%`,
                                            top: `${(y(point.actual) / HEIGHT) * 100}%`,
                                        }}
                                    />
                                ),
                        )}
                        {shown && (
                            <div
                                role="status"
                                dir={dir}
                                className="pointer-events-none absolute top-0 z-10 w-max max-w-44 rounded-lg border border-border bg-card px-3 py-2 text-xs shadow-md"
                                style={
                                    x(shown) > WIDTH / 2
                                        ? {
                                              right: `calc(${100 - (x(shown) / WIDTH) * 100}% + 10px)`,
                                          }
                                        : {
                                              left: `calc(${(x(shown) / WIDTH) * 100}% + 10px)`,
                                          }
                                }
                            >
                                <p className="text-muted-foreground">
                                    {formatDate(shown.date, locale)}
                                </p>
                                <p>
                                    <bdi className="font-semibold tabular-nums">
                                        {words.percent(shown.actual)}
                                    </bdi>{' '}
                                    <span className="text-muted-foreground">
                                        {t('miqdar.taughtLine')}
                                    </span>
                                </p>
                                {hasPlan && (
                                    <p>
                                        <bdi className="font-semibold tabular-nums">
                                            {words.percent(shown.planned)}
                                        </bdi>{' '}
                                        <span className="text-muted-foreground">
                                            {t('miqdar.plannedLine')}
                                        </span>
                                    </p>
                                )}
                            </div>
                        )}
                    </div>
                    <div
                        aria-hidden="true"
                        className="mt-1 flex justify-between text-xs text-muted-foreground"
                    >
                        <bdi>{formatDate(points[0].date, locale)}</bdi>
                        <bdi>
                            {formatDate(points[points.length - 1].date, locale)}
                        </bdi>
                    </div>
                </div>
            </div>
            <details className="text-sm">
                <summary className="w-fit cursor-pointer font-medium">
                    {t('miqdar.asTable')}
                </summary>
                <div className="mt-2 max-h-72 overflow-auto">
                    <table className="w-full max-w-md">
                        <thead className="text-xs text-muted-foreground">
                            <tr>
                                <th className="py-1.5 text-start font-medium">
                                    {t('miqdar.date')}
                                </th>
                                <th className="py-1.5 text-end font-medium">
                                    {t('miqdar.taughtLine')}
                                </th>
                                <th className="py-1.5 text-end font-medium">
                                    {t('miqdar.plannedLine')}
                                </th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-border tabular-nums">
                            {points.map((point) => (
                                <tr key={point.date}>
                                    <td className="py-1.5">
                                        {formatDate(point.date, locale)}
                                    </td>
                                    <td className="py-1.5 text-end">
                                        <bdi>{words.percent(point.actual)}</bdi>
                                    </td>
                                    <td className="py-1.5 text-end">
                                        <bdi>
                                            {words.percent(point.planned)}
                                        </bdi>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </details>
        </figure>
    );
}

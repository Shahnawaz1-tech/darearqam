import { useState } from 'react';
import { useAttendanceWords } from '@/components/attendance/shared';
import type { Counts } from '@/components/attendance/types';
import { useI18n } from '@/lib/i18n';

export type Point = Omit<Counts, 'people' | 'expected' | 'unmarked'> & {
    period: string;
};

/**
 * Attendance in percent, one column per day or month, always from 0 to 100.
 * Days without records are not drawn. The table below holds every number.
 */
export function RateChart({
    points,
    label,
    name,
    empty,
}: {
    points: Point[];
    label: string;
    /** How a day or month is written. */
    name: (period: string) => string;
    empty: string;
}) {
    const { t, n } = useI18n();
    const words = useAttendanceWords();
    const [at, setAt] = useState<string | null>(null);
    const drawn = points.filter((point) => point.percentage !== null);
    if (drawn.length === 0)
        return <p className="text-sm text-muted-foreground">{empty}</p>;
    const shown =
        drawn.find((point) => point.period === at) ?? drawn[drawn.length - 1];
    const many = drawn.length > 12;

    return (
        <figure className="grid gap-2">
            <p className="text-sm" aria-live="polite">
                <span className="text-2xl font-bold tabular-nums">
                    {words.percent(shown.percentage)}
                </span>{' '}
                <span className="text-muted-foreground">
                    {name(shown.period)} ·{' '}
                    {t('attendance.pointDetail', {
                        absent: n(shown.absent),
                        late: n(shown.late),
                        marked: n(shown.marked),
                    })}
                </span>
            </p>
            <div className="flex gap-2">
                <div
                    aria-hidden="true"
                    className="flex h-40 flex-col justify-between text-end text-[11px] leading-none text-muted-foreground tabular-nums"
                >
                    <span>{words.percent(100)}</span>
                    <span>{words.percent(50)}</span>
                    <span>{words.percent(0)}</span>
                </div>
                <div className="relative min-w-0 flex-1">
                    <div
                        aria-hidden="true"
                        className="absolute inset-0 flex h-40 flex-col justify-between"
                    >
                        <span className="border-t border-border" />
                        <span className="border-t border-border" />
                        <span className="border-t border-border-strong" />
                    </div>
                    <div
                        role="group"
                        aria-label={label}
                        className={`relative flex h-40 items-end ${many ? 'gap-0.5' : 'gap-3'}`}
                    >
                        {drawn.map((point) => (
                            <button
                                key={point.period}
                                type="button"
                                aria-label={`${name(point.period)}: ${words.percent(point.percentage)}`}
                                onMouseEnter={() => setAt(point.period)}
                                onFocus={() => setAt(point.period)}
                                onClick={() => setAt(point.period)}
                                className="group flex h-full min-w-0 flex-1 items-end justify-center focus-visible:outline-2 focus-visible:outline-brand"
                            >
                                <span
                                    className={`block w-full max-w-6 rounded-t-sm bg-chart-1 transition-opacity ${point.period === shown.period ? '' : 'opacity-55 group-hover:opacity-100'}`}
                                    style={{
                                        height: `${Math.max(point.percentage ?? 0, 1)}%`,
                                    }}
                                />
                            </button>
                        ))}
                    </div>
                    <div className="mt-1 flex justify-between gap-2 text-xs text-muted-foreground">
                        <span>{name(drawn[0].period)}</span>
                        {drawn.length > 1 && (
                            <span>{name(drawn[drawn.length - 1].period)}</span>
                        )}
                    </div>
                </div>
            </div>
            <details className="text-sm">
                <summary className="w-fit cursor-pointer font-medium text-brand-ink">
                    {t('attendance.asTable')}
                </summary>
                <div className="mt-2 max-h-64 overflow-auto rounded-lg border border-border">
                    <table className="w-full text-xs">
                        <thead className="sticky top-0 bg-muted">
                            <tr>
                                {[
                                    t('attendance.date'),
                                    t('attendance.rate'),
                                    words.status('present'),
                                    words.status('late'),
                                    words.status('half_day'),
                                    words.status('absent'),
                                    words.status('leave'),
                                    words.status('excused'),
                                ].map((heading, index) => (
                                    <th
                                        key={heading}
                                        scope="col"
                                        className={`px-2 py-1.5 font-medium ${index === 0 ? 'text-start' : 'text-end'}`}
                                    >
                                        {heading}
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-border">
                            {points.map((point) => (
                                <tr key={point.period}>
                                    <th
                                        scope="row"
                                        className="px-2 py-1.5 text-start font-normal whitespace-nowrap"
                                    >
                                        {name(point.period)}
                                    </th>
                                    <td className="px-2 py-1.5 text-end tabular-nums">
                                        {words.percent(point.percentage)}
                                    </td>
                                    {[
                                        point.present,
                                        point.late,
                                        point.half_day,
                                        point.absent,
                                        point.leave,
                                        point.excused,
                                    ].map((value, index) => (
                                        <td
                                            key={index}
                                            className="px-2 py-1.5 text-end tabular-nums"
                                        >
                                            {n(value)}
                                        </td>
                                    ))}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </details>
        </figure>
    );
}

/** Attendance of each class or section, all on the same scale. */
export function RateBars({
    rows,
    empty,
}: {
    rows: (Counts & { id: number; name: string; note?: string | null })[];
    empty: string;
}) {
    const { t, n } = useI18n();
    const words = useAttendanceWords();
    if (rows.length === 0)
        return <p className="text-sm text-muted-foreground">{empty}</p>;

    return (
        <ul className="grid max-h-[28rem] gap-3 overflow-y-auto pe-1 text-sm">
            {rows.map((row) => (
                <li key={row.id}>
                    <div className="mb-1 flex flex-wrap items-baseline justify-between gap-x-3">
                        <span className="min-w-0 break-words">
                            <bdi className="font-medium">{row.name}</bdi>
                            {row.note && (
                                <span className="text-muted-foreground">
                                    {' · '}
                                    <bdi>{row.note}</bdi>
                                </span>
                            )}
                        </span>
                        <span className="font-semibold tabular-nums">
                            {words.percent(row.percentage)}
                        </span>
                    </div>
                    <span
                        aria-hidden="true"
                        className="block h-2 rounded-sm bg-subtle"
                    >
                        <span
                            className="block h-2 rounded-e-sm bg-chart-1"
                            style={{ width: `${row.percentage ?? 0}%` }}
                        />
                    </span>
                    <p className="mt-1 text-xs text-muted-foreground">
                        {t('attendance.barDetail', {
                            absent: n(row.absent),
                            late: n(row.late),
                            unmarked: n(row.unmarked),
                            students: n(row.people),
                        })}
                    </p>
                </li>
            ))}
        </ul>
    );
}

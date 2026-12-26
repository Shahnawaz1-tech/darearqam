import { useState, type KeyboardEvent, type ReactNode } from 'react';
import { cardClass } from '@/components/exams/shared';
import { useI18n } from '@/lib/i18n';

export type Tally = {
    /** Null: not chosen on the application. */
    label: string | null;
    received: number;
    waiting: number;
    approved: number;
    rejected: number;
    enrolled: number;
    rate: number | null;
};

/** "2026-09" as a month in the reader's language. */
export function formatMonth(
    key: string,
    locale: string,
    style: 'long' | 'short' = 'long',
): string {
    return new Intl.DateTimeFormat(locale === 'en' ? 'en-PK' : `${locale}-PK`, {
        month: style,
        ...(style === 'long' ? { year: 'numeric' } : {}),
        numberingSystem: 'latn',
    }).format(new Date(`${key}-01T00:00:00`));
}

/** The smallest round number at or above the highest bar, that two steps divide evenly. */
function roof(highest: number): number {
    if (highest <= 2) return 2;
    const size = 10 ** Math.floor(Math.log10(highest));

    return (
        [1, 2, 4, 5, 10]
            .map((step) => step * size)
            .find((step) => step >= highest && step % 2 === 0) ?? highest * 2
    );
}

/** Applications over time, one column a day or month. */
export function Columns({
    title,
    actions,
    points,
    format,
}: {
    title: string;
    /** Beside the title: another view of the same figures. */
    actions?: ReactNode;
    points: { key: string; label: string; short: string; total: number }[];
    /** How a figure is written, when it is not a plain count. */
    format?: (total: number) => string;
}) {
    const { t, n } = useI18n();
    const written = format ?? String;
    const [at, setAt] = useState<number | null>(null);
    const total = points.reduce((sum, point) => sum + point.total, 0);
    const top = roof(Math.max(...points.map((point) => point.total), 0));
    const shown = at === null ? null : (points[at] ?? null);
    // About six labels, however many columns there are.
    const every = Math.ceil(points.length / 6);

    function onKeyDown(event: KeyboardEvent) {
        const step =
            event.key === 'ArrowRight' ? 1 : event.key === 'ArrowLeft' ? -1 : 0;
        if (step === 0) return;
        event.preventDefault();
        setAt(
            Math.min(
                points.length - 1,
                Math.max(0, (at ?? points.length - 1) + step),
            ),
        );
    }

    return (
        <section className={`${cardClass} min-w-0`}>
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="min-w-0">
                    <h2 className="font-semibold">{title}</h2>
                    <p
                        className="text-sm text-muted-foreground"
                        aria-live="polite"
                    >
                        {shown
                            ? t('admissions.onDay', {
                                  total: written(shown.total),
                                  day: shown.label,
                              })
                            : t('admissions.inAll', { total: written(total) })}
                    </p>
                </div>
                {actions}
            </div>
            {/* Time runs from left to right in every language here, as in the other charts. */}
            <div dir="ltr" className="mt-4 flex gap-2">
                <div className="flex h-44 shrink-0 flex-col justify-between text-end text-xs text-muted-foreground tabular-nums">
                    {[top, top / 2, 0].map((step) => (
                        <span key={step} className="-my-2 leading-4">
                            {n(step)}
                        </span>
                    ))}
                </div>
                <div className="min-w-0 flex-1">
                    <div
                        role="img"
                        aria-label={`${title}. ${t('admissions.inAll', { total: written(total) })}`}
                        tabIndex={0}
                        onKeyDown={onKeyDown}
                        onFocus={() => setAt(at ?? points.length - 1)}
                        onBlur={() => setAt(null)}
                        onPointerLeave={() => setAt(null)}
                        className="relative flex h-44 rounded-sm outline-none focus-visible:ring-2 focus-visible:ring-ring/50"
                    >
                        {[0, 50, 100].map((height) => (
                            <span
                                key={height}
                                aria-hidden="true"
                                className="pointer-events-none absolute inset-x-0 border-t border-border"
                                style={{ bottom: `${height}%` }}
                            />
                        ))}
                        {points.map((point, index) => (
                            <span
                                key={point.key}
                                onPointerEnter={() => setAt(index)}
                                onPointerDown={() => setAt(index)}
                                className="relative flex h-full min-w-0 flex-1 items-end justify-center px-px"
                            >
                                <span
                                    className={`block w-full max-w-6 rounded-t bg-chart-1 transition-opacity motion-reduce:transition-none ${at !== null && at !== index ? 'opacity-45' : ''}`}
                                    style={{
                                        height: `${(point.total / top) * 100}%`,
                                        minHeight: point.total > 0 ? 2 : 0,
                                    }}
                                />
                            </span>
                        ))}
                    </div>
                    <div
                        aria-hidden="true"
                        className="mt-1 flex text-xs text-muted-foreground"
                    >
                        {points.map((point, index) => (
                            <span
                                key={point.key}
                                className="relative h-4 min-w-0 flex-1"
                            >
                                {(points.length - 1 - index) % every === 0 && (
                                    <span className="absolute left-1/2 -translate-x-1/2 whitespace-nowrap">
                                        {point.short}
                                    </span>
                                )}
                            </span>
                        ))}
                    </div>
                </div>
            </div>
            <details className="mt-3 text-sm">
                <summary className="min-h-8 cursor-pointer text-muted-foreground">
                    {t('admissions.asTable')}
                </summary>
                <div className="mt-2 max-h-64 overflow-y-auto">
                    <table className="w-full text-start">
                        <tbody>
                            {points.map((point) => (
                                <tr
                                    key={point.key}
                                    className="border-b border-border"
                                >
                                    <th
                                        scope="row"
                                        className="py-1.5 text-start font-normal"
                                    >
                                        {point.label}
                                    </th>
                                    <td className="py-1.5 text-end tabular-nums">
                                        {(format ?? n)(point.total)}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </details>
        </section>
    );
}

/** Applications by branch, program or session, the largest first. */
export function Bars({
    title,
    actions,
    rows,
}: {
    title: string;
    actions?: ReactNode;
    rows: Tally[];
}) {
    const { t, n } = useI18n();
    const highest = Math.max(...rows.map((row) => row.received), 1);
    // A long tail is in the table; eight bars are enough to compare.
    const shown = rows.slice(0, 8);

    return (
        <section className={`${cardClass} min-w-0`}>
            <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                <h2 className="font-semibold">{title}</h2>
                {actions}
            </div>
            {rows.length === 0 && (
                <p className="text-sm text-muted-foreground">
                    {t('admissions.nothing')}
                </p>
            )}
            {rows.length > 0 && (
                <ul className="grid gap-4 text-sm">
                    {shown.map((row, index) => (
                        <li key={index}>
                            <span className="mb-1.5 flex items-baseline justify-between gap-3">
                                <span className="min-w-0 font-medium break-words">
                                    <bdi>
                                        {row.label ?? t('admissions.notChosen')}
                                    </bdi>
                                </span>
                                <span className="font-semibold tabular-nums">
                                    {n(row.received)}
                                </span>
                            </span>
                            <span
                                aria-hidden="true"
                                className="block h-2 overflow-hidden rounded-full bg-subtle"
                            >
                                <span
                                    className="block h-full rounded-e-full bg-chart-1 transition-[width] duration-500 motion-reduce:transition-none"
                                    style={{
                                        width: `${(row.received / highest) * 100}%`,
                                        minWidth: 2,
                                    }}
                                />
                            </span>
                            <span className="mt-1.5 flex flex-wrap gap-x-3 text-xs text-muted-foreground">
                                {(
                                    [
                                        'waiting',
                                        'approved',
                                        'enrolled',
                                        'rejected',
                                    ] as const
                                )
                                    .filter((key) => row[key] > 0)
                                    .map((key) => (
                                        <span key={key}>
                                            {t(`admissions.${key}`)}:{' '}
                                            <span className="tabular-nums">
                                                {n(row[key])}
                                            </span>
                                        </span>
                                    ))}
                            </span>
                        </li>
                    ))}
                </ul>
            )}
            {rows.length > 0 && (
                <details className="mt-3 text-sm">
                    <summary className="min-h-8 cursor-pointer text-muted-foreground">
                        {t('admissions.asTable')}
                    </summary>
                    <TallyTable rows={rows} />
                </details>
            )}
        </section>
    );
}

export function TallyTable({
    rows,
    heading,
    name = (label) => label,
}: {
    rows: Tally[];
    heading?: string;
    name?: (label: string) => string;
}) {
    const { t, n } = useI18n();
    const columns = [
        'received',
        'waiting',
        'approved',
        'rejected',
        'enrolled',
        'rate',
    ] as const;

    return (
        <div className="overflow-x-auto">
            <table className="w-full min-w-md text-sm">
                <thead>
                    <tr className="border-b border-border text-muted-foreground">
                        <th className="py-2 pe-3 text-start font-medium">
                            {heading ?? ''}
                        </th>
                        {columns.map((column) => (
                            <th
                                key={column}
                                className="px-2 py-2 text-end font-medium"
                            >
                                {t(`admissions.${column}`)}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    {rows.map((row, index) => (
                        <tr key={index} className="border-b border-border">
                            <th
                                scope="row"
                                className="py-2 pe-3 text-start font-medium whitespace-nowrap"
                            >
                                {row.label
                                    ? name(row.label)
                                    : t('admissions.notChosen')}
                            </th>
                            {columns.map((column) => (
                                <td
                                    key={column}
                                    className="px-2 py-2 text-end tabular-nums"
                                >
                                    {column === 'rate'
                                        ? row.rate === null
                                            ? '—'
                                            : `${n(row.rate)}%`
                                        : n(row[column])}
                                </td>
                            ))}
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

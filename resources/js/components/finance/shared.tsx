import { Link } from '@inertiajs/react';
import { ArrowDown, ArrowUp, ArrowUpDown, type LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { toast } from 'sonner';
import { useSave } from '@/components/classwork/shared';
import { Bar, cardClass, inputClass } from '@/components/exams/shared';
import { useI18n, type TranslationKey } from '@/lib/i18n';

export const METHODS = ['cash', 'bank', 'mobile', 'card', 'other'] as const;
export type Method = (typeof METHODS)[number];

export type BillStatus =
    | 'pending'
    | 'partial'
    | 'paid'
    | 'waived'
    | 'cancelled';

/**
 * A key for one form, so the server saves it once however often it is sent.
 * crypto.randomUUID is missing on plain http sites; getRandomValues is not.
 */
export function newKey(): string {
    const bytes = crypto.getRandomValues(new Uint8Array(16));
    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;
    const hex = Array.from(bytes, (byte) => byte.toString(16).padStart(2, '0'));

    return [4, 6, 8, 10, 16]
        .map((end, index, ends) =>
            hex.slice(index === 0 ? 0 : ends[index - 1], end).join(''),
        )
        .join('-');
}

/** Today where the madrasa is, for date fields. The server checks it again. */
export function today(): string {
    return new Intl.DateTimeFormat('en-CA', {
        timeZone: 'Asia/Karachi',
    }).format(new Date());
}

export function useMoney() {
    const { t, n } = useI18n();

    // A minus sign stays before its number in right-to-left text.
    return (amount: number) =>
        t('finance.rupees', {
            amount:
                amount < 0 ? `\u2066−${n(Math.abs(amount))}\u2069` : n(amount),
        });
}

/** An amount that keeps its order inside right-to-left text. */
export function Money({
    value,
    className = '',
}: {
    value: number;
    className?: string;
}) {
    const money = useMoney();

    return (
        <bdi className={`whitespace-nowrap tabular-nums ${className}`}>
            {money(value)}
        </bdi>
    );
}

export function monthName(month: string | null, locale: string): string {
    if (!month) return '—';

    return new Intl.DateTimeFormat(locale === 'en' ? 'en-PK' : `${locale}-PK`, {
        month: 'long',
        year: 'numeric',
        numberingSystem: 'latn',
        calendar: 'gregory',
    }).format(new Date(`${month}-01T00:00:00`));
}

export function Pill({
    tone,
    children,
}: {
    tone: 'good' | 'wait' | 'bad' | 'info' | 'quiet';
    children: ReactNode;
}) {
    const tones = {
        good: 'bg-success-soft text-success-ink',
        wait: 'bg-warning-soft text-warning-ink',
        bad: 'bg-danger-soft text-danger-ink',
        info: 'bg-info-soft text-info-ink',
        quiet: 'bg-muted text-muted-foreground',
    };

    return (
        <span
            className={`inline-block rounded-md px-2 py-0.5 text-xs font-semibold whitespace-nowrap ${tones[tone]}`}
        >
            {children}
        </span>
    );
}

export function BillPill({
    status,
    late = false,
}: {
    status: BillStatus;
    late?: boolean;
}) {
    const { t } = useI18n();
    const tone = {
        pending: 'wait',
        partial: 'info',
        paid: 'good',
        waived: 'quiet',
        cancelled: 'quiet',
    } as const;

    return (
        <span className="inline-flex flex-wrap gap-1">
            <Pill tone={tone[status]}>
                {t(`finance.status.${status}` as TranslationKey)}
            </Pill>
            {late && <Pill tone="bad">{t('finance.late')}</Pill>}
        </span>
    );
}

export function Stats({ children }: { children: ReactNode }) {
    return (
        <dl className="grid grid-cols-2 gap-3 lg:grid-cols-4">{children}</dl>
    );
}

export function Stat({
    label,
    value,
    hint,
    tone = 'plain',
    icon: Icon,
    bar,
    href,
}: {
    label: string;
    value: ReactNode;
    hint?: ReactNode;
    tone?: 'plain' | 'good' | 'bad';
    icon?: LucideIcon;
    /** From 0 to 100. The hint says the same in words. */
    bar?: number;
    /** The page that explains the figure. The whole card opens it. */
    href?: string;
}) {
    const color = {
        plain: 'text-foreground',
        good: 'text-success-ink',
        bad: 'text-danger-ink',
    }[tone];

    return (
        <div
            data-slot="stat"
            className={`${cardClass} min-w-0 ${href ? 'relative transition-colors focus-within:outline-2 focus-within:outline-brand hover:bg-subtle' : ''}`}
        >
            <dt className="flex items-start justify-between gap-2 text-xs text-muted-foreground">
                {href ? (
                    <Link
                        href={href}
                        className="outline-none after:absolute after:inset-0"
                    >
                        {label}
                    </Link>
                ) : (
                    label
                )}
                {Icon && (
                    <Icon
                        className="size-4 shrink-0 text-brand-ink"
                        aria-hidden="true"
                    />
                )}
            </dt>
            <dd
                className={`mt-1 text-lg font-bold break-words sm:text-xl ${color}`}
            >
                {value}
            </dd>
            {bar !== undefined && (
                <dd className="mt-2 mb-1">
                    <Bar value={bar} tone={tone === 'bad' ? 'bad' : 'good'} />
                </dd>
            )}
            {hint && (
                <dd className="mt-0.5 text-xs text-muted-foreground">{hint}</dd>
            )}
        </div>
    );
}

export function Panel({
    title,
    hint,
    actions,
    children,
}: {
    title: string;
    hint?: string;
    actions?: ReactNode;
    children: ReactNode;
}) {
    return (
        <section className={`${cardClass} flex min-w-0 flex-col gap-3`}>
            <div className="flex flex-wrap items-start justify-between gap-2">
                <div className="min-w-0">
                    <h2 className="text-lg font-semibold">{title}</h2>
                    {hint && (
                        <p className="text-sm text-muted-foreground">{hint}</p>
                    )}
                </div>
                {actions && (
                    <div className="flex flex-wrap gap-2">{actions}</div>
                )}
            </div>
            {children}
        </section>
    );
}

export type Column<Row> = {
    label: string;
    cell: (row: Row) => ReactNode;
    /** Amounts line up at the end of the cell. */
    amount?: boolean;
    /** The heading of the card on a phone. */
    main?: boolean;
    /** The name the server knows it by, when the list can be put in its order. */
    sort?: string;
};

export type Sorting = {
    column: string;
    direction: string;
    onSort: (column: string, direction: 'asc' | 'desc') => void;
};

function SortButton({
    column,
    label,
    sorting,
}: {
    column: string;
    label: string;
    sorting: Sorting;
}) {
    const current = sorting.column === column;
    const down = sorting.direction === 'desc';
    const Icon = !current ? ArrowUpDown : down ? ArrowDown : ArrowUp;

    return (
        <button
            type="button"
            onClick={() =>
                sorting.onSort(column, current && !down ? 'desc' : 'asc')
            }
            className={`-mx-1.5 inline-flex items-center gap-1.5 rounded-md px-1.5 py-1 hover:bg-subtle hover:text-foreground focus-visible:outline-2 focus-visible:outline-ring ${current ? 'text-brand-ink' : ''}`}
        >
            {label}
            <Icon
                aria-hidden="true"
                className={`size-3.5 ${current ? '' : 'opacity-50'}`}
            />
        </button>
    );
}

/** A table on wide screens and one card per row on a phone. */
export function Table<Row extends { id: number | string }>({
    label,
    rows,
    columns,
    actions,
    faded,
    sorting,
    wide = false,
    corner = false,
    tableOnly = false,
}: {
    label: string;
    rows: Row[];
    columns: Column<Row>[];
    actions?: (row: Row) => ReactNode;
    /** Cancelled rows stay in the list, quietly. */
    faded?: (row: Row) => boolean;
    sorting?: Sorting;
    /** Needs more room than most: stays as cards on a tablet. */
    wide?: boolean;
    /** The actions are one small button, which on a card stands beside the heading. */
    corner?: boolean;
    /** Keep rows in a horizontally scrollable table at every screen width. */
    tableOnly?: boolean;
}) {
    const { t } = useI18n();
    const main = columns.find((column) => column.main) ?? columns[0];
    const dim = (row: Row) => (faded?.(row) ? 'opacity-60' : '');

    // Table or cards depends on the room here, not on the screen: the menu takes its share.
    return (
        <div className="@container min-w-0">
            <div
                className={`${cardClass} relative overflow-x-auto !p-0 ${tableOnly ? 'block' : wide ? 'hidden @4xl:block' : 'hidden @2xl:block'}`}
            >
                <table className="w-full text-sm">
                    <caption className="sr-only">{label}</caption>
                    <thead className="border-b border-border bg-muted/50 text-xs text-muted-foreground">
                        <tr>
                            {columns.map((column) => (
                                <th
                                    key={column.label}
                                    scope="col"
                                    aria-sort={
                                        sorting &&
                                        column.sort === sorting.column
                                            ? sorting.direction === 'desc'
                                                ? 'descending'
                                                : 'ascending'
                                            : undefined
                                    }
                                    className={`px-3 py-2.5 font-medium ${sorting ? 'whitespace-nowrap' : ''} ${column.amount ? 'text-end' : 'text-start'}`}
                                >
                                    {sorting && column.sort ? (
                                        <SortButton
                                            column={column.sort}
                                            label={column.label}
                                            sorting={sorting}
                                        />
                                    ) : (
                                        column.label
                                    )}
                                </th>
                            ))}
                            {actions && (
                                <th scope="col" className="px-3 py-2.5">
                                    <span className="sr-only">
                                        {t('finance.actions')}
                                    </span>
                                </th>
                            )}
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-border">
                        {rows.map((row) => (
                            <tr key={row.id} className={dim(row)}>
                                {columns.map((column) => (
                                    <td
                                        key={column.label}
                                        className={`px-3 py-2.5 align-top ${column.amount ? 'text-end' : ''}`}
                                    >
                                        {column.cell(row)}
                                    </td>
                                ))}
                                {actions && (
                                    <td className="px-3 py-2 align-top">
                                        <div className="flex flex-wrap justify-end gap-2">
                                            {actions(row)}
                                        </div>
                                    </td>
                                )}
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            {!tableOnly && <ul
                className={`grid gap-3 ${wide ? '@4xl:hidden' : '@2xl:hidden'}`}
                aria-label={label}
            >
                {rows.map((row) => (
                    <li
                        key={row.id}
                        className={`${cardClass} min-w-0 ${dim(row)}`}
                    >
                        <div className="flex items-start gap-2 font-semibold">
                            <div className="min-w-0 flex-1 break-words">
                                {main.cell(row)}
                            </div>
                            {corner && actions?.(row)}
                        </div>
                        <dl className="mt-2 grid grid-cols-2 gap-x-3 gap-y-2 text-sm">
                            {columns
                                .filter((column) => column !== main)
                                .map((column) => (
                                    <div key={column.label} className="min-w-0">
                                        <dt className="text-xs text-muted-foreground">
                                            {sorting && column.sort ? (
                                                <SortButton
                                                    column={column.sort}
                                                    label={column.label}
                                                    sorting={sorting}
                                                />
                                            ) : (
                                                column.label
                                            )}
                                        </dt>
                                        <dd className="break-words">
                                            {column.cell(row)}
                                        </dd>
                                    </div>
                                ))}
                        </dl>
                        {actions && !corner && (
                            <div className="mt-3 flex flex-wrap gap-2 empty:hidden">
                                {actions(row)}
                            </div>
                        )}
                    </li>
                ))}
            </ul>}
        </div>
    );
}

export function MethodSelect({
    value,
    onChange,
}: {
    value: string;
    onChange: (value: string) => void;
}) {
    const { t } = useI18n();

    return (
        <select
            className={inputClass}
            value={value}
            onChange={(event) => onChange(event.target.value)}
        >
            {METHODS.map((method) => (
                <option key={method} value={method}>
                    {t(`finance.method.${method}`)}
                </option>
            ))}
        </select>
    );
}

export function AmountInput({
    value,
    max,
    min = 1,
    required = true,
    invalid,
    onChange,
}: {
    value: string;
    max?: number;
    min?: number;
    required?: boolean;
    invalid?: boolean;
    onChange: (value: string) => void;
}) {
    return (
        <input
            type="number"
            inputMode="numeric"
            dir="ltr"
            min={min}
            max={max}
            step={1}
            required={required}
            aria-invalid={invalid}
            className={`${inputClass} text-start`}
            value={value}
            onChange={(event) => onChange(event.target.value)}
        />
    );
}

type Flash = { success?: string; receipt?: string };

/** Saves once, then offers the receipt that was just made. */
export function useMoneySave() {
    const { t } = useI18n();
    const { processing, options } = useSave();

    return {
        processing,
        options: (done?: () => void) => ({
            ...options(),
            onSuccess: (page: { props: Record<string, unknown> }) => {
                const flash = page.props.flash as Flash;
                const receipt = flash?.receipt;
                if (flash?.success) {
                    toast.success(
                        flash.success,
                        receipt
                            ? {
                                  duration: 12000,
                                  action: {
                                      label: t('finance.print'),
                                      onClick: () =>
                                          window.open(receipt, '_blank'),
                                  },
                              }
                            : undefined,
                    );
                }
                done?.();
            },
        }),
    };
}

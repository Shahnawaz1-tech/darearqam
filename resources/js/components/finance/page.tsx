import { Link, router, usePage } from '@inertiajs/react';
import {
    ChevronDown,
    ChevronLeft,
    ChevronRight,
    Search,
    X,
    type LucideIcon,
} from 'lucide-react';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import { Bar, cardClass, inputClass } from '@/components/exams/shared';
import { Money, today } from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import { index as cashBook } from '@/routes/admin/cash-book';
import { index as donations } from '@/routes/admin/donations';
import { index as expenses } from '@/routes/admin/expenses';
import { index as fees, setup } from '@/routes/admin/fees';
import { index as defaulters } from '@/routes/admin/fees/defaulters';
import { index as salaries } from '@/routes/admin/salaries';

/** The pages of the module, in the order of the side menu. */
const PAGES: {
    label: TranslationKey;
    href: string;
    needs: 'fees.view' | 'money.record';
    /** Pages below it that belong to it. */
    under?: string;
}[] = [
    { label: 'finance.setup.title', href: setup.url(), needs: 'fees.view' },
    {
        label: 'finance.bills.title',
        href: fees.url(),
        needs: 'fees.view',
        under: '/admin/fees/invoices/',
    },
    { label: 'finance.owed.title', href: defaulters.url(), needs: 'fees.view' },
    {
        label: 'finance.expenses.title',
        href: expenses.url(),
        needs: 'money.record',
    },
    {
        label: 'finance.salaries.title',
        href: salaries.url(),
        needs: 'money.record',
    },
    {
        label: 'finance.donations.title',
        href: donations.url(),
        needs: 'money.record',
    },
    {
        label: 'finance.book.title',
        href: cashBook.url(),
        needs: 'money.record',
    },
];

/** One finance page: the way to the others, a heading with its buttons, then the content. */
export function FinancePage({
    title,
    hint,
    actions,
    live = true,
    children,
}: {
    title: string;
    hint?: string;
    actions?: ReactNode;
    /** The page asks for new figures every minute. */
    live?: boolean;
    children: ReactNode;
}) {
    const { t } = useI18n();
    const { url, props } = usePage();
    const can = props.auth.can as Partial<Record<string, boolean>>;
    const path = url.split('?')[0];
    const current = useRef<HTMLAnchorElement>(null);

    // On a phone the open page may sit outside the row.
    useEffect(() => {
        const link = current.current;
        const row = link?.parentElement;
        if (link && row && row.scrollWidth > row.clientWidth) {
            link.scrollIntoView({ block: 'nearest', inline: 'center' });
        }
    }, [path]);

    return (
        <AdminPageContent className="finance-page space-y-4">
            <nav
                aria-label={t('nav.group.finance')}
                className="flex w-fit max-w-full gap-1 overflow-x-auto rounded-xl border border-border bg-card p-1 shadow-xs"
            >
                {PAGES.filter((page) => can[page.needs]).map((page) => {
                    const active =
                        path === page.href ||
                        (page.under !== undefined &&
                            path.startsWith(page.under));

                    return (
                        <Link
                            key={page.href}
                            href={page.href}
                            ref={active ? current : undefined}
                            aria-current={active ? 'page' : undefined}
                            className={`rounded-lg px-3.5 py-2 text-sm font-semibold whitespace-nowrap transition-colors ${active ? 'bg-brand text-white shadow-sm' : 'text-foreground-tertiary hover:bg-subtle hover:text-foreground'}`}
                        >
                            {t(page.label)}
                        </Link>
                    );
                })}
            </nav>
            <AdminPageHeader
                eyebrow={t('nav.group.finance')}
                title={title}
                description={hint}
                actions={actions}
            />
            {children}
            {live && (
                <p className="flex items-center justify-center gap-2 text-xs text-muted-foreground">
                    <span
                        aria-hidden="true"
                        className="size-2 rounded-full bg-success-ink"
                    />
                    {t('finance.live')}
                </p>
            )}
        </AdminPageContent>
    );
}

export type MoreItem = {
    label: string;
    icon: LucideIcon;
    /** A file to download, or with `print` a page for paper in its own tab. */
    file?: string;
    print?: boolean;
    onSelect?: () => void;
};

/** A print or a file in its own tab. */
export const openTab = (url: string) => () => {
    window.open(url, '_blank', 'noopener');
};

/** What is not needed every day, behind one button of the heading. */
export function MoreMenu({ items }: { items: (MoreItem | false)[] }) {
    const { t } = useI18n();
    const shown = items.filter((item) => item !== false);
    if (shown.length === 0) return null;

    return (
        <DropdownMenu modal={false}>
            <DropdownMenuTrigger asChild>
                <Button type="button" variant="outline">
                    {t('attendance.tab.more')}
                    <ChevronDown aria-hidden="true" />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="min-w-52">
                {shown.map((item) => (
                    <DropdownMenuItem
                        key={item.label}
                        asChild={item.file !== undefined}
                        onSelect={item.onSelect}
                    >
                        {item.file === undefined ? (
                            <>
                                <item.icon aria-hidden="true" />
                                {item.label}
                            </>
                        ) : (
                            <a
                                href={item.file}
                                target={item.print ? '_blank' : undefined}
                                rel="noreferrer"
                            >
                                <item.icon aria-hidden="true" />
                                {item.label}
                            </a>
                        )}
                    </DropdownMenuItem>
                ))}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

/** "2026-12" and so many months further. */
export function shiftMonth(month: string, by: number): string {
    const [year, number] = month.split('-').map(Number);
    const day = new Date(Date.UTC(year, number - 1 + by, 1));

    return day.toISOString().slice(0, 7);
}

/** The chosen month with a step to each side. */
export function MonthPicker({
    value,
    optional = false,
    ahead = 0,
    onChange,
}: {
    value: string;
    /** All months together is a choice too. */
    optional?: boolean;
    /** How many months after this one can be opened. */
    ahead?: number;
    onChange: (month: string) => void;
}) {
    const { t } = useI18n();
    const now = today().slice(0, 7);
    const last = shiftMonth(now, ahead);
    const step = (by: number, label: string) => {
        const Icon = by < 0 ? ChevronLeft : ChevronRight;

        return (
            <Button
                type="button"
                size="icon"
                variant="outline"
                aria-label={label}
                disabled={by > 0 && (value === '' || value >= last)}
                onClick={() =>
                    onChange(value === '' ? now : shiftMonth(value, by))
                }
            >
                <Icon className="rtl:rotate-180" aria-hidden="true" />
            </Button>
        );
    };

    return (
        <div
            role="group"
            aria-label={t('finance.month')}
            className="flex flex-wrap items-center gap-2"
        >
            {step(-1, t('finance.monthBefore'))}
            <span className="relative">
                <input
                    type="month"
                    aria-label={t('finance.month')}
                    className={`${inputClass} peer !w-44 ${value === '' ? 'text-transparent focus:text-foreground' : ''}`}
                    // Typing a year passes through years like 0002.
                    key={value}
                    defaultValue={value}
                    min="2000-01"
                    max={last}
                    onChange={(event) => {
                        const month = event.target.value;
                        if (
                            /^20\d{2}-\d{2}$/.test(month) &&
                            event.target.validity.valid
                        )
                            onChange(month);
                    }}
                />
                {value === '' && (
                    <span
                        aria-hidden="true"
                        className="pointer-events-none absolute inset-y-0 start-3 flex items-center text-sm peer-focus:hidden"
                    >
                        {t('finance.allMonths')}
                    </span>
                )}
            </span>
            {step(1, t('finance.monthAfter'))}
            {value !== now && (
                <Button
                    type="button"
                    size="sm"
                    variant="ghost"
                    onClick={() => onChange(now)}
                >
                    {t('finance.thisMonth')}
                </Button>
            )}
            {optional && value !== '' && (
                <Button
                    type="button"
                    size="sm"
                    variant="ghost"
                    onClick={() => onChange('')}
                >
                    {t('finance.allMonths')}
                </Button>
            )}
        </div>
    );
}

/** Only what is chosen goes into the address. */
export const used = (filters: Record<string, string>) =>
    Object.fromEntries(
        Object.entries(filters).filter(([, value]) => value !== ''),
    );

/**
 * The filters of a list. A choice applies at once and words a moment after the
 * last key, so nobody has to press a button.
 */
export function useFilters<F extends Record<string, string>>(
    url: string,
    filters: F,
) {
    const [chosen, setChosen] = useState(filters);
    const [loading, setLoading] = useState(false);
    const timer = useRef<ReturnType<typeof setTimeout> | undefined>(undefined);
    useEffect(() => () => clearTimeout(timer.current), []);

    function visit(next: F) {
        clearTimeout(timer.current);
        router.get(url, used(next), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            onStart: () => setLoading(true),
            onFinish: () => setLoading(false),
        });
    }

    /** For what is typed, such as words or a date: waits for the last key. */
    function later(change: Record<string, string>) {
        const next = { ...chosen, ...change };
        setChosen(next);
        clearTimeout(timer.current);
        timer.current = setTimeout(() => visit(next), 450);
    }

    return {
        chosen,
        loading,
        apply: (change: Partial<F>) => {
            const next = { ...chosen, ...change };
            setChosen(next);
            visit(next);
        },
        type: (search: string) => later({ search }),
        later,
    };
}

/** The box around the filters of a list. */
export function FilterCard({
    loading,
    children,
}: {
    loading: boolean;
    children: ReactNode;
}) {
    const { t } = useI18n();

    return (
        <section
            aria-label={t('admissions.filters')}
            aria-busy={loading}
            className={`${cardClass} flex flex-col gap-3 !p-3`}
        >
            {children}
        </section>
    );
}

export function SearchBox({
    value,
    placeholder,
    onType,
}: {
    value: string;
    placeholder: string;
    onType: (words: string) => void;
}) {
    const { t } = useI18n();

    return (
        <span className="relative block min-w-0 sm:min-w-56 sm:flex-1">
            <Search
                aria-hidden="true"
                className="pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"
            />
            <input
                type="search"
                dir="auto"
                maxLength={100}
                className={`${inputClass} !ps-9`}
                aria-label={t('finance.search')}
                placeholder={placeholder}
                value={value}
                onChange={(event) => onType(event.target.value)}
            />
        </span>
    );
}

export function SelectBox({
    label,
    all,
    value,
    options,
    onChange,
}: {
    label: string;
    /** The words for no choice, such as "All classes". */
    all: string;
    value: string;
    options: { value: string; label: string }[];
    onChange: (value: string) => void;
}) {
    return (
        <select
            className={`${inputClass} sm:!w-44`}
            aria-label={label}
            value={value}
            onChange={(event) => onChange(event.target.value)}
        >
            <option value="">{all}</option>
            {options.map((option) => (
                <option key={option.value} value={option.value}>
                    {option.label}
                </option>
            ))}
        </select>
    );
}

/** Funds by their names, as the choices of a list. */
export function useFunds() {
    const { t } = useI18n();
    const name = (fund: string) => t(`finance.fund.${fund}` as TranslationKey);

    return {
        name,
        options: (funds: string[]) =>
            funds.map((fund) => ({ value: fund, label: name(fund) })),
    };
}

export const asOptions = (list: { id: number; name: string }[]) =>
    list.map((item) => ({ value: String(item.id), label: item.name }));

export function ClearFilters({ onClear }: { onClear: () => void }) {
    const { t } = useI18n();

    return (
        <Button
            type="button"
            variant="ghost"
            className="h-10 self-start"
            onClick={onClear}
        >
            <X aria-hidden="true" />
            {t('finance.clear')}
        </Button>
    );
}

/** One of a few, side by side, with how many each has. */
export function Choices<Value extends string>({
    label,
    value,
    options,
    onChange,
}: {
    label: string;
    value: Value;
    options: { value: Value; label: string; count?: number }[];
    onChange: (value: Value) => void;
}) {
    const { n } = useI18n();

    return (
        <div role="group" aria-label={label} className="flex flex-wrap gap-1">
            {options.map((option) => {
                const on = option.value === value;

                return (
                    <button
                        key={option.value}
                        type="button"
                        aria-pressed={on}
                        onClick={() => onChange(option.value)}
                        className={`inline-flex min-h-9 items-center gap-2 rounded-xl px-3 text-sm font-semibold whitespace-nowrap transition-colors focus-visible:outline-2 focus-visible:outline-ring ${on ? 'bg-brand text-brand-foreground' : 'text-foreground-tertiary hover:bg-subtle'}`}
                    >
                        {option.label}
                        {option.count !== undefined && (
                            <span
                                className={`rounded-full px-1.5 text-xs tabular-nums ${on ? 'bg-white/20' : 'bg-subtle'}`}
                            >
                                {n(option.count)}
                            </span>
                        )}
                    </button>
                );
            })}
        </div>
    );
}

/** The open part of a page. The address remembers it, for reloading and after a save. */
export function usePart<Part extends string>(
    parts: readonly Part[],
): [Part, (part: Part) => void] {
    const { url } = usePage();
    const [path, query = ''] = url.split('?');
    const asked = new URLSearchParams(query).get('tab');
    const part = parts.find((item) => item === asked) ?? parts[0];

    return [
        part,
        (next) => {
            const address = new URLSearchParams(query);
            address.set('tab', next);
            router.replace({
                url: `${path}?${address.toString()}`,
                preserveState: true,
                preserveScroll: true,
            });
        },
    ];
}

/** The parts of one page, as a row under its heading. */
export function PartTabs<Part extends string>({
    label,
    value,
    parts,
    onChange,
}: {
    label: string;
    value: Part;
    parts: { key: Part; label: string; icon: LucideIcon; count?: number }[];
    onChange: (part: Part) => void;
}) {
    const { n } = useI18n();

    return (
        <nav
            aria-label={label}
            className="flex gap-1 overflow-x-auto overflow-y-hidden border-b border-border"
        >
            {parts.map((part) => {
                const on = part.key === value;

                return (
                    <button
                        key={part.key}
                        type="button"
                        aria-current={on ? 'true' : undefined}
                        onClick={() => onChange(part.key)}
                        className={`inline-flex min-h-11 shrink-0 items-center gap-2 border-b-2 px-3 text-sm font-semibold whitespace-nowrap transition-colors focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-ring ${on ? 'border-brand text-brand-ink' : 'border-transparent text-muted-foreground hover:text-foreground'}`}
                    >
                        <part.icon className="size-4" aria-hidden="true" />
                        {part.label}
                        {part.count !== undefined && (
                            <span className="rounded-full bg-subtle px-1.5 text-xs tabular-nums">
                                {n(part.count)}
                            </span>
                        )}
                    </button>
                );
            })}
        </nav>
    );
}

/** What each part of a total comes to, the length of its bar beside the largest. */
export function Shares({
    label,
    rows,
    tone = 'brand',
}: {
    label: string;
    rows: {
        key: string;
        name: string;
        hint?: string;
        amount: number;
        onOpen?: () => void;
    }[];
    tone?: 'brand' | 'good' | 'bad';
}) {
    const top = Math.max(1, ...rows.map((row) => row.amount));

    return (
        <ul aria-label={label} className="grid gap-1 text-sm">
            {rows.map((row) => {
                const inside = (
                    <>
                        <span className="flex items-baseline justify-between gap-3">
                            <span className="min-w-0 break-words">
                                <bdi className="font-medium">{row.name}</bdi>
                                {row.hint && (
                                    <span className="ms-2 text-xs text-muted-foreground">
                                        {row.hint}
                                    </span>
                                )}
                            </span>
                            <Money value={row.amount} />
                        </span>
                        <span className="mt-1.5 block">
                            <Bar
                                value={Math.round(
                                    (Math.max(0, row.amount) / top) * 100,
                                )}
                                tone={tone}
                            />
                        </span>
                    </>
                );

                return (
                    <li key={row.key}>
                        {row.onOpen ? (
                            <button
                                type="button"
                                onClick={row.onOpen}
                                className="block w-full rounded-lg px-2 py-2 text-start transition-colors hover:bg-subtle focus-visible:outline-2 focus-visible:outline-ring"
                            >
                                {inside}
                            </button>
                        ) : (
                            <div className="px-2 py-2">{inside}</div>
                        )}
                    </li>
                );
            })}
        </ul>
    );
}

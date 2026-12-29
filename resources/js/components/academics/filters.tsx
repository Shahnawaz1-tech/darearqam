import { router } from '@inertiajs/react';
import { Loader2, SlidersHorizontal } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { cardClass, inputClass } from '@/components/exams/shared';
import type { Sorting } from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';

export type FilterField = {
    name: string;
    label: string;
    options: { value: string | number; label: string }[];
    /** Filters that mean nothing any more once this one changes. */
    clears?: string[];
    /** One is always chosen, so there is no "All". */
    required?: boolean;
    /** What stands there while nothing is chosen, where that is not “All”. */
    empty?: string;
    /** A day instead of a list. */
    date?: boolean;
    /** Seldom needed: it waits behind “More filters” until it is used. */
    extra?: boolean;
};

/** The filters of a list as an address. The session is always named, because leaving it out means "the current one". */
const NAMED = ['academic_session_id', 'session'];

export const filterQuery = (values: Record<string, string>) =>
    Object.fromEntries(
        Object.entries(values).filter(
            ([name, value]) => value !== '' || NAMED.includes(name),
        ),
    );

export function tableSorting(
    url: string,
    filters: Record<string, string>,
    defaultColumn = 'name',
): Sorting {
    return {
        column: filters.sort || defaultColumn,
        direction: filters.direction || 'asc',
        onSort: (column, direction) =>
            router.get(
                url,
                filterQuery({ ...filters, sort: column, direction }),
                {
                    preserveState: true,
                    preserveScroll: true,
                    replace: true,
                },
            ),
    };
}

/**
 * One row of filters. A choice applies at once; words apply with the button.
 * The list is loaded again from the server, without leaving the page.
 */
export function Filters({
    url,
    values,
    fields,
    search,
    keep = {},
    pairs = false,
}: {
    url: string;
    values: Record<string, string>;
    fields: FilterField[];
    /** The label of the search box; none without it. */
    search?: string;
    /** Part of the address that is not a filter, such as the open view. */
    keep?: Record<string, string>;
    /** Two in a row on a phone, for a page with many filters. */
    pairs?: boolean;
}) {
    const { t, n } = useI18n();
    const [words, setWords] = useState(values.search ?? '');
    const [loading, setLoading] = useState(false);
    const offered = fields.filter(
        (field) => field.date || field.options.length > 0,
    );
    const extra = offered.filter((field) => field.extra);
    const extraUsed = extra.filter((field) => values[field.name]).length;
    const [more, setMore] = useState(extraUsed > 0);
    const apply = (change: Record<string, string>) =>
        router.get(
            url,
            filterQuery({ ...values, search: words, ...change, ...keep }),
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                onStart: () => setLoading(true),
                onFinish: () => setLoading(false),
            },
        );
    const names = [
        'search',
        ...fields.filter((field) => !field.required).map((field) => field.name),
    ];
    // Days are never empty, so they alone are nothing to reset.
    const used = names.some(
        (name) =>
            (values[name] ?? '') !== '' &&
            !fields.some((field) => field.name === name && field.date),
    );

    return (
        <form
            role="search"
            aria-label={t('admissions.filters')}
            aria-busy={loading}
            className={`${cardClass} grid items-end gap-3 sm:grid-cols-2 lg:grid-cols-4 ${pairs ? 'grid-cols-2' : ''}`}
            onSubmit={(event: FormEvent) => {
                event.preventDefault();
                apply({});
            }}
        >
            {search && (
                <label className="text-sm font-medium">
                    <span className="mb-1 block">{search}</span>
                    <input
                        type="search"
                        maxLength={100}
                        className={inputClass}
                        value={words}
                        onChange={(event) => setWords(event.target.value)}
                    />
                </label>
            )}
            {offered
                .filter((field) => more || !field.extra)
                .map((field) => (
                    <label
                        key={field.name}
                        className="min-w-0 text-sm font-medium"
                    >
                        <span className="mb-1 block">{field.label}</span>
                        {field.date ? (
                            <input
                                type="date"
                                className={inputClass}
                                // Typing a year passes through years like 0002.
                                key={values[field.name]}
                                defaultValue={values[field.name] ?? ''}
                                min="2000-01-01"
                                onChange={(event) => {
                                    if (
                                        event.target.value &&
                                        event.target.validity.valid
                                    )
                                        apply({
                                            [field.name]: event.target.value,
                                        });
                                }}
                            />
                        ) : (
                            <select
                                className={inputClass}
                                value={values[field.name] ?? ''}
                                onChange={(event) =>
                                    apply({
                                        ...Object.fromEntries(
                                            (field.clears ?? []).map((name) => [
                                                name,
                                                '',
                                            ]),
                                        ),
                                        [field.name]: event.target.value,
                                    })
                                }
                            >
                                {!field.required && (
                                    <option value="">
                                        {field.empty ?? t('applications.all')}
                                    </option>
                                )}
                                {field.options.map((option) => (
                                    <option
                                        key={option.value}
                                        value={option.value}
                                    >
                                        {option.label}
                                    </option>
                                ))}
                            </select>
                        )}
                    </label>
                ))}
            <div
                // Nothing to show is no reason for an empty row.
                className={
                    search || used || loading || extra.length > 0
                        ? `flex min-h-10 flex-wrap items-center gap-2 ${pairs ? 'col-span-2 sm:col-span-1' : ''}`
                        : 'sr-only'
                }
            >
                {search && (
                    <Button type="submit" variant="outline">
                        {t('admissions.find')}
                    </Button>
                )}
                {extra.length > 0 && (
                    <Button
                        type="button"
                        variant="ghost"
                        aria-expanded={more}
                        onClick={() => setMore(!more)}
                    >
                        <SlidersHorizontal aria-hidden="true" />
                        {t(
                            more
                                ? 'academics.fewerFilters'
                                : 'academics.moreFilters',
                        )}
                        {!more && extraUsed > 0 && ` (${n(extraUsed)})`}
                    </Button>
                )}
                {used && (
                    <Button
                        type="button"
                        variant="ghost"
                        onClick={() => {
                            setWords('');
                            apply(
                                Object.fromEntries(
                                    names.map((name) => [name, '']),
                                ),
                            );
                        }}
                    >
                        {t('applications.reset')}
                    </Button>
                )}
                <span role="status" className="text-sm text-muted-foreground">
                    {loading && (
                        <>
                            <Loader2
                                aria-hidden="true"
                                className="me-1 inline size-4 animate-spin"
                            />
                            {t('common.loading')}
                        </>
                    )}
                </span>
            </div>
        </form>
    );
}

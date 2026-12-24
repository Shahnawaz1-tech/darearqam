import { router } from '@inertiajs/react';
import { Loader2 } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { cardClass, inputClass } from '@/components/exams/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';

export type FilterField = {
    name: string;
    label: string;
    options: { value: string | number; label: string }[];
    /** Filters that mean nothing any more once this one changes. */
    clears?: string[];
};

/** The filters of a list as an address. The session is always named, because leaving it out means "the current one". */
export const filterQuery = (values: Record<string, string>) =>
    Object.fromEntries(
        Object.entries(values).filter(
            ([name, value]) => value !== '' || name === 'academic_session_id',
        ),
    );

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
}: {
    url: string;
    values: Record<string, string>;
    fields: FilterField[];
    /** The label of the search box; none without it. */
    search?: string;
    /** Part of the address that is not a filter, such as the open view. */
    keep?: Record<string, string>;
}) {
    const { t } = useI18n();
    const [words, setWords] = useState(values.search ?? '');
    const [loading, setLoading] = useState(false);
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
    const names = ['search', ...fields.map((field) => field.name)];
    const used = names.some((name) => (values[name] ?? '') !== '');

    return (
        <form
            role="search"
            aria-label={t('admissions.filters')}
            aria-busy={loading}
            className={`${cardClass} grid items-end gap-3 sm:grid-cols-2 lg:grid-cols-4`}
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
            {fields
                .filter((field) => field.options.length > 0)
                .map((field) => (
                    <label key={field.name} className="text-sm font-medium">
                        <span className="mb-1 block">{field.label}</span>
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
                            <option value="">{t('applications.all')}</option>
                            {field.options.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </select>
                    </label>
                ))}
            <div className="flex min-h-10 flex-wrap items-center gap-2">
                {search && (
                    <Button type="submit" variant="outline">
                        {t('admissions.find')}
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

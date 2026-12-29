import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { inputClass } from '@/components/exams/shared';
import { useI18n } from '@/lib/i18n';

export type HomeworkFilters = { search: string; status: string };
export type HomeworkPagination = {
    page: number;
    last: number;
    total: number;
    previous: string | null;
    next: string | null;
};

/** Shared controls for the student's and parent's homework history. */
export function HomeworkHistoryControls({
    filters,
    parent = false,
}: {
    filters: HomeworkFilters;
    parent?: boolean;
}) {
    const { t } = useI18n();
    const [search, setSearch] = useState(filters.search);
    const [status, setStatus] = useState(filters.status);

    function apply(nextStatus: string) {
        router.get(
            window.location.pathname,
            {
                ...(parent ? { view: 'studies' } : {}),
                hw_search: search.trim(),
                hw_status: nextStatus,
            },
            { preserveScroll: true, preserveState: false, replace: true },
        );
    }

    return (
        <div className="space-y-3">
            <form
                className="grid gap-2 sm:grid-cols-[minmax(0,1fr)_minmax(0,11rem)_auto]"
                onSubmit={(event) => {
                    event.preventDefault();
                    apply(status);
                }}
            >
                <input
                    type="search"
                    value={search}
                    onChange={(event) => setSearch(event.target.value)}
                    placeholder={t('homework.search')}
                    aria-label={t('homework.search')}
                    className={`${inputClass} min-w-0`}
                />
                <select
                    value={status}
                    aria-label={t('homework.filterStatus')}
                    className={inputClass}
                    onChange={(event) => {
                        setStatus(event.target.value);
                        apply(event.target.value);
                    }}
                >
                    <option value="">{t('homework.all')}</option>
                    <option value="pending">{t('parent.toDo')}</option>
                    <option value="overdue">{t('homework.past')}</option>
                    <option value="submitted">
                        {t('homework.status.submitted')}
                    </option>
                    <option value="late">{t('homework.status.late')}</option>
                    <option value="graded">
                        {t('homework.status.graded')}
                    </option>
                </select>
                <Button type="submit">{t('finance.search')}</Button>
            </form>
        </div>
    );
}

export function HomeworkPages({
    pagination,
}: {
    pagination: HomeworkPagination;
}) {
    const { t, n } = useI18n();
    if (pagination.last <= 1) return null;

    return (
        <nav
            aria-label={t('classwork.pages')}
            className="flex flex-wrap items-center justify-between gap-2 border-t border-border pt-3 text-sm text-muted-foreground"
        >
            {pagination.previous ? (
                <Button asChild variant="outline" size="sm">
                    <Link href={pagination.previous} preserveScroll>
                        {t('classwork.previous')}
                    </Link>
                </Button>
            ) : (
                <span />
            )}
            <span>
                {n(pagination.page)} / {n(pagination.last)}
            </span>
            {pagination.next ? (
                <Button asChild variant="outline" size="sm">
                    <Link href={pagination.next} preserveScroll>
                        {t('classwork.next')}
                    </Link>
                </Button>
            ) : (
                <span />
            )}
        </nav>
    );
}

import { Link, router } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { BookCard, EntryCard, Gallery } from '@/components/madrasa/cards';
import Chrome from '@/components/madrasa/chrome';
import PageHeader from '@/components/madrasa/page-header';
import type { Entry, Site } from '@/components/madrasa/types';
import { BTN_PRIMARY, FIELD, Tabs, useLabel } from '@/components/madrasa/ui';
import { useI18n } from '@/lib/i18n';

type Props = {
    site: Site;
    section:
        | 'departments'
        | 'news'
        | 'questions'
        | 'articles'
        | 'library'
        | 'gallery';
    items: {
        data: Entry[];
        current_page: number;
        last_page: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    categories: string[];
    filters: { q: string; category: string };
};

export default function MadrasaList({
    site,
    section,
    items,
    categories,
    filters,
}: Props) {
    const { t } = useI18n();
    const label = useLabel();
    const [term, setTerm] = useState(filters.q);
    const title = t(`madrasa.section.${section}`);

    const visit = (q: string, category: string) =>
        router.get(
            `${site.base}/${section}`,
            { ...(q ? { q } : {}), ...(category ? { category } : {}) },
            { preserveState: true, preserveScroll: true },
        );

    function submit(event: FormEvent) {
        event.preventDefault();
        visit(term.trim(), filters.category);
    }

    return (
        <Chrome site={site} title={title}>
            <PageHeader title={title} />
            <div className="mx-auto max-w-7xl px-4 py-10 sm:px-6 lg:px-8">
                <form
                    onSubmit={submit}
                    role="search"
                    className="mx-auto mb-6 flex max-w-xl gap-2"
                >
                    <input
                        type="search"
                        value={term}
                        onChange={(e) => setTerm(e.target.value)}
                        maxLength={80}
                        aria-label={t('madrasa.search')}
                        placeholder={t('madrasa.searchHint')}
                        className={FIELD}
                    />
                    <button type="submit" className={BTN_PRIMARY}>
                        {t('madrasa.search')}
                    </button>
                </form>
                {categories.length > 0 && (
                    <Tabs
                        value={filters.category}
                        onChange={(category) => visit(filters.q, category)}
                        options={[
                            { value: '', label: t('madrasa.all') },
                            ...categories.map((value) => ({
                                value,
                                label: label('category', value),
                            })),
                        ]}
                    />
                )}

                {items.data.length === 0 ? (
                    <p className="rounded-xl border border-dashed border-forest/25 p-12 text-center text-sage">
                        {t('madrasa.empty')}
                    </p>
                ) : section === 'gallery' ? (
                    <Gallery items={items.data} />
                ) : (
                    <div
                        className={`grid gap-6 ${section === 'library' ? 'grid-cols-2 lg:grid-cols-4' : 'sm:grid-cols-2 lg:grid-cols-3'}`}
                    >
                        {items.data.map((item) =>
                            section === 'library' ? (
                                <BookCard key={item.id} item={item} />
                            ) : (
                                <EntryCard
                                    key={item.id}
                                    item={item}
                                    section={section}
                                />
                            ),
                        )}
                    </div>
                )}

                {items.last_page > 1 && (
                    <nav
                        aria-label={t('madrasa.pages')}
                        className="mt-10 flex items-center justify-center gap-4"
                    >
                        {items.prev_page_url && (
                            <Link
                                href={items.prev_page_url}
                                className={BTN_PRIMARY}
                            >
                                {t('madrasa.previous')}
                            </Link>
                        )}
                        <span dir="ltr">
                            {items.current_page} / {items.last_page}
                        </span>
                        {items.next_page_url && (
                            <Link
                                href={items.next_page_url}
                                className={BTN_PRIMARY}
                            >
                                {t('madrasa.next')}
                            </Link>
                        )}
                    </nav>
                )}
            </div>
        </Chrome>
    );
}

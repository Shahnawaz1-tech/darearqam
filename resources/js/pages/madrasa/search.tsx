import { router } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { BookCard, EntryCard } from '@/components/madrasa/cards';
import Chrome from '@/components/madrasa/chrome';
import PageHeader from '@/components/madrasa/page-header';
import type { Entry, Site } from '@/components/madrasa/types';
import { BTN_PRIMARY, FIELD } from '@/components/madrasa/ui';
import { useI18n } from '@/lib/i18n';

type Section = 'departments' | 'news' | 'questions' | 'articles' | 'library';

export default function MadrasaSearch({
    site,
    q,
    results,
}: {
    site: Site;
    q: string;
    results: Partial<Record<Section, Entry[]>>;
}) {
    const { t } = useI18n();
    const [term, setTerm] = useState(q);
    const found = Object.entries(results) as [Section, Entry[]][];

    function submit(event: FormEvent) {
        event.preventDefault();
        router.get(
            `${site.base}/search`,
            { q: term.trim() },
            { preserveState: true },
        );
    }

    return (
        <Chrome site={site} title={t('madrasa.search')}>
            <PageHeader title={t('madrasa.search')} />
            <div className="mx-auto max-w-7xl px-4 py-10 sm:px-6 lg:px-8">
                <form
                    onSubmit={submit}
                    role="search"
                    className="mx-auto mb-10 flex max-w-xl gap-2"
                >
                    <input
                        type="search"
                        value={term}
                        onChange={(e) => setTerm(e.target.value)}
                        minLength={2}
                        maxLength={80}
                        required
                        aria-label={t('madrasa.search')}
                        placeholder={t('madrasa.searchHint')}
                        className={FIELD}
                    />
                    <button type="submit" className={BTN_PRIMARY}>
                        {t('madrasa.search')}
                    </button>
                </form>
                {q.length >= 2 && found.length === 0 && (
                    <p role="status" className="text-center text-sage">
                        {t('madrasa.noResults')}
                    </p>
                )}
                {found.map(([section, items]) => (
                    <section key={section} className="mb-12">
                        <h2 className="mb-5 text-2xl font-bold text-forest">
                            {t(`madrasa.section.${section}`)}
                        </h2>
                        <div className="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                            {items.map((item) =>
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
                    </section>
                ))}
            </div>
        </Chrome>
    );
}

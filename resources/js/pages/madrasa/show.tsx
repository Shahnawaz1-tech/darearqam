import { Link } from '@inertiajs/react';
import { BookActions } from '@/components/madrasa/cards';
import Chrome from '@/components/madrasa/chrome';
import PublicText from '@/components/madrasa/public-text';
import PageHeader from '@/components/madrasa/page-header';
import type { Entry, Site } from '@/components/madrasa/types';
import { BTN_OUTLINE, useDateFormat, useLabel } from '@/components/madrasa/ui';
import { useI18n } from '@/lib/i18n';

export default function MadrasaShow({
    site,
    section,
    item,
}: {
    site: Site;
    section: 'departments' | 'news' | 'questions' | 'articles' | 'library';
    item: Entry;
}) {
    const { t } = useI18n();
    const label = useLabel();
    const date = useDateFormat();
    const meta = [
        label('category', item.category),
        section === 'departments' ? '' : date(item.date),
        item.author,
        item.publication,
        item.duration && `${t('madrasa.duration')}: ${item.duration}`,
    ].filter(Boolean);

    return (
        <Chrome site={site} title={item.title}>
            <PageHeader
                title={item.title}
                parent={{
                    label: t(`madrasa.section.${section}`),
                    href: `/madrasa/${section}`,
                }}
            />
            <article className="mx-auto max-w-3xl px-4 py-10">
                {meta.length > 0 && (
                    <p className="mb-6 text-center text-sm text-sage">
                        {meta.join(' · ')}
                    </p>
                )}
                {item.image && (
                    <img
                        src={item.image}
                        alt={item.title}
                        className={`mx-auto mb-8 rounded-xl bg-ivory object-contain shadow-lg ${section === 'library' ? 'max-h-96' : 'w-full'}`}
                    />
                )}
                <PublicText className="text-lg" text={item.body || item.summary} />
                {section === 'library' && <BookActions item={item} />}
                {section === 'questions' && item.approved_by && (
                    <p className="mt-8 border-s-4 border-gold ps-4 font-semibold text-forest">
                        {t('madrasa.approvedBy')}: {item.approved_by}
                    </p>
                )}
                <div className="mt-10 text-center">
                    <Link href={`${site.base}/${section}`} className={BTN_OUTLINE}>
                        {t('madrasa.viewAll')}
                    </Link>
                </div>
            </article>
        </Chrome>
    );
}

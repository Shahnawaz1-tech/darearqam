import { Head, usePage } from '@inertiajs/react';
import {
    PublicFooter,
    PublicHeader,
    SkipLink,
} from '@/components/public/public-chrome';
import { useI18n } from '@/lib/i18n';
import type { SiteContent } from '@/types/site';

type Props = {
    document: 'privacy' | 'terms';
    site: SiteContent;
    hasSchoolWebsite: boolean;
};

/** Shows only text the platform administrator has entered; React escapes it. */
export default function Legal() {
    const { document, site, hasSchoolWebsite } = usePage<Props>().props;
    const { t, locale } = useI18n();
    const texts = site[document];
    const body = texts[locale] || texts.en || texts.ur || texts.ar;

    return (
        <>
            <Head title={t(`site.legal.${document}`)} />
            <div className="public-site min-h-svh bg-page text-foreground">
                <SkipLink />
                <PublicHeader hasSchoolWebsite={hasSchoolWebsite} />
                <main
                    id="content"
                    className="mx-auto max-w-3xl px-4 py-12 sm:px-6"
                >
                    <h1 className="text-3xl font-bold text-foreground">
                        {t(`site.legal.${document}`)}
                    </h1>
                    {!texts[locale] && (
                        <p className="mt-3 text-sm text-muted-foreground">
                            {t('site.legal.fallback')}
                        </p>
                    )}
                    <div
                        dir="auto"
                        className="mt-6 leading-relaxed break-words whitespace-pre-line"
                    >
                        {body}
                    </div>
                </main>
                <PublicFooter site={site} hasSchoolWebsite={hasSchoolWebsite} />
            </div>
        </>
    );
}

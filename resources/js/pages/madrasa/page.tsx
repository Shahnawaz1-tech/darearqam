import Chrome from '@/components/madrasa/chrome';
import ContactBlock from '@/components/madrasa/contact';
import PublicText from '@/components/madrasa/public-text';
import PageHeader from '@/components/madrasa/page-header';
import { AboutBlock } from '@/components/madrasa/sections';
import type { About, Site } from '@/components/madrasa/types';
import { BTN_OUTLINE, BTN_PRIMARY, SmartLink } from '@/components/madrasa/ui';
import { useI18n } from '@/lib/i18n';

type Props = {
    site: Site;
    page:
        | 'about'
        | 'contact'
        | 'admissions'
        | 'academics'
        | 'privacy'
        | 'terms';
    about: About | null;
    body: string;
};

export default function MadrasaPage({ site, page, about, body }: Props) {
    const { t } = useI18n();
    const title = t(`madrasa.page.${page}`);

    return (
        <Chrome site={site} title={title}>
            <PageHeader title={title} />
            <div className="mx-auto max-w-7xl px-4 py-12 sm:px-6 lg:px-8">
                {page === 'admissions' && (
                    <div className="mb-10 flex flex-wrap justify-center gap-3">
                        {site.apply && (
                            <SmartLink
                                href="/madrasa/apply"
                                className={BTN_PRIMARY}
                            >
                                {t('apply.title')}
                            </SmartLink>
                        )}
                        <SmartLink
                            href="/madrasa/apply/status"
                            className={BTN_OUTLINE}
                        >
                            {t('apply.check')}
                        </SmartLink>
                    </div>
                )}
                {about && <AboutBlock about={about} full />}
                {body && (
                    <PublicText className="mx-auto max-w-3xl text-lg" text={body} />
                )}
                {!about && !body && page !== 'contact' && !site.apply && (
                    <p className="text-center text-sage">
                        {t('madrasa.comingSoon')}
                    </p>
                )}
                {(page === 'contact' || page === 'admissions') && (
                    <div className={page === 'admissions' ? 'mt-12' : ''}>
                        <ContactBlock site={site} />
                    </div>
                )}
            </div>
        </Chrome>
    );
}

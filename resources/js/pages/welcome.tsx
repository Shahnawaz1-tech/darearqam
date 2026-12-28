import { usePage } from '@inertiajs/react';
import Chrome from '@/components/madrasa/chrome';
import HomeSections from '@/components/madrasa/sections';
import type { Holder, HomeSection } from '@/components/madrasa/sections';
import type { Site } from '@/components/madrasa/types';
import { useI18n } from '@/lib/i18n';

type Props = { site: Site; sections: HomeSection[]; positionHolders: Holder[] };

export default function Welcome() {
    const { site, sections, positionHolders } = usePage<Props>().props;
    const { t } = useI18n();

    return (
        <Chrome site={site} title={site.metaTitle || undefined}>
            {!site.configured && (
                <p className="bg-ivory px-4 py-16 text-center text-lg">
                    {t('madrasa.unavailable')}
                </p>
            )}
            <HomeSections
                sections={sections}
                site={site}
                holders={positionHolders}
            />
        </Chrome>
    );
}

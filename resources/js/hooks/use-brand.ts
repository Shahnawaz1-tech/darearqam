import { usePage } from '@inertiajs/react';
import { useI18n } from '@/lib/i18n';
import type { TranslationKey } from '@/lib/i18n';

/**
 * Whose pages these are: the open madrasa's, or the platform's own. The
 * platform is not one of the madrasas, also for someone who belongs to one.
 */
export function useBrand() {
    const { t } = useI18n();
    const { url, props } = usePage();
    const { current } = props.tenancy;

    if (
        props.auth.can?.['platform.view'] === true &&
        (url.startsWith('/platform') || current === null)
    ) {
        return {
            platform: true,
            name: t('platform.brand'),
            role: t(
                props.auth.can['platform.manage']
                    ? 'profile.role.platform'
                    : 'profile.role.platformStaff',
            ),
        };
    }

    return {
        platform: false,
        name: current?.name ?? props.madrasaHost?.name ?? t('brand.name'),
        role: current
            ? t(`role.${current.role}` as TranslationKey)
            : t('brand.place'),
    };
}

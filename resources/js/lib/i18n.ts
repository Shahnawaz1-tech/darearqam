import { router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import i18n from '@/i18n';
import { useAppLocale } from '@/hooks/use-app-locale';
import english from '@/i18n/locales/en.json';
import type { AppLocale } from '@/hooks/use-app-locale';
import { update as updateLocale } from '@/actions/App/Http/Controllers/LocaleController';

export type Locale = AppLocale;
export type TranslationKey = keyof typeof english;

export const LOCALES: {
    value: Locale;
    label: string;
    native: string;
}[] = [
    { value: 'en', label: 'English', native: 'English' },
    { value: 'ur', label: 'Urdu', native: 'اردو' },
    { value: 'ar', label: 'Arabic', native: 'العربية' },
];

export function translate(
    locale: Locale,
    key: TranslationKey,
    params?: Record<string, string | number>,
): string {
    return String(i18n.t(key, { lng: locale, ...params }));
}

export function useI18n() {
    const { t: translateKey } = useTranslation();
    const { locale } = useAppLocale();

    return {
        locale,
        dir: (locale === 'en' ? 'ltr' : 'rtl') as 'rtl' | 'ltr',
        isRtl: locale !== 'en',
        setLocale: (nextLocale: Locale) => {
            router.post(
                updateLocale.url(),
                { locale: nextLocale },
                { preserveScroll: true },
            );
        },
        t: (
            key: TranslationKey,
            params?: Record<string, string | number>,
        ) => String(translateKey(key, params ?? {})),
        n: (value: number) =>
            new Intl.NumberFormat(
                locale === 'en' ? 'en-PK' : `${locale}-PK`,
                { numberingSystem: 'latn' },
            ).format(value),
    };
}

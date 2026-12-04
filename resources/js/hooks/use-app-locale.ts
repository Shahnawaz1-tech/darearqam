import { useEffect } from 'react';
import { usePage } from '@inertiajs/react';
import i18n from '@/i18n';

export type AppLocale = 'en' | 'ur' | 'ar';

interface LocalePageProps extends Record<string, unknown> {
    locale: AppLocale;
    direction: 'ltr' | 'rtl';
}

export function useAppLocale(): LocalePageProps {
    const { locale, direction } = usePage<LocalePageProps>().props;

    useEffect(() => {
        document.documentElement.lang = locale;
        document.documentElement.dir = direction;
        void i18n.changeLanguage(locale);
    }, [direction, locale]);

    return { locale, direction };
}

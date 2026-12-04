import { useEffect } from 'react';
import { useTranslation } from 'react-i18next';
import { usePage } from '@inertiajs/react';

export type AppLocale = 'en' | 'ur' | 'ar';

interface LocaleProps extends Record<string, unknown> {
    locale?: {
        current: AppLocale;
        direction: 'ltr' | 'rtl';
        supported: AppLocale[];
    };
}

export function useAppLocale() {
    const { i18n } = useTranslation();
    const page = usePage<LocaleProps>();
    const locale = page.props.locale?.current ?? 'en';
    const direction = page.props.locale?.direction ?? (locale === 'en' ? 'ltr' : 'rtl');

    useEffect(() => {
        void i18n.changeLanguage(locale);
        document.documentElement.lang = locale;
        document.documentElement.dir = direction;
        localStorage.setItem('locale', locale);
        localStorage.setItem('lang', locale);
        document.documentElement.dataset.locale = locale;
    }, [direction, i18n, locale]);

    return { locale, direction, supportedLocales: page.props.locale?.supported ?? ['en', 'ur', 'ar'] };
}

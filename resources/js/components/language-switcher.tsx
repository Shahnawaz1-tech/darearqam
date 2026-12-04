import { LOCALES, useI18n, type Locale } from '@/lib/i18n';

function isLocale(value: string): value is Locale {
    return LOCALES.some((locale) => locale.value === value);
}

export default function LanguageSwitcher() {
    const { locale, setLocale, t } = useI18n();

    return (
        <select
            aria-label={t('header.language')}
            value={locale}
            onChange={(event) => {
                const nextLocale = event.currentTarget.value;
                if (isLocale(nextLocale)) {
                    setLocale(nextLocale);
                }
            }}
            className="h-8 max-w-24 rounded-xl border border-border bg-card px-2 text-xs font-semibold text-foreground"
        >
            {LOCALES.map(({ value, native }) => (
                <option key={value} value={value}>
                    {native}
                </option>
            ))}
        </select>
    );
}

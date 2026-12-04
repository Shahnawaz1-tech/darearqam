import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useAppLocale, type AppLocale } from '@/hooks/use-app-locale';

export function LanguageSwitcher({ compact = true }: { compact?: boolean }) {
    const { t } = useTranslation();
    const { locale, supportedLocales } = useAppLocale();
    const [pending, setPending] = useState(false);

    async function switchLocale(nextLocale: AppLocale) {
        if (nextLocale === locale || pending) return;
        setPending(true);

        const csrfToken = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content;
        try {
            const response = await fetch('/locale', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    ...(csrfToken ? { 'X-CSRF-TOKEN': csrfToken } : {}),
                },
                body: JSON.stringify({ locale: nextLocale }),
            });
            if (!response.ok) throw new Error('Unable to switch language');

            await import('@/i18n').then(({ default: i18n }) => i18n.changeLanguage(nextLocale));
            document.documentElement.lang = nextLocale;
            document.documentElement.dir = nextLocale === 'en' ? 'ltr' : 'rtl';
            localStorage.setItem('locale', nextLocale);
            localStorage.setItem('lang', nextLocale);
            window.location.reload();
        } finally {
            setPending(false);
        }
    }

    if (compact) {
        return (
            <select
                aria-label={t('locale.language')}
                value={locale}
                disabled={pending}
                onChange={(event) => void switchLocale(event.target.value as AppLocale)}
                className="h-8 rounded-xl border border-border bg-card px-2 text-xs font-bold text-foreground-tertiary"
            >
                {supportedLocales.map((code) => (
                    <option key={code} value={code}>
                        {code === 'en' ? t('locale.english') : code === 'ur' ? t('locale.urdu') : t('locale.arabic')}
                    </option>
                ))}
            </select>
        );
    }

    return (
        <div className="flex flex-wrap gap-2" role="group" aria-label={t('locale.language')}>
            {supportedLocales.map((code) => (
                <button
                    key={code}
                    type="button"
                    disabled={pending}
                    onClick={() => void switchLocale(code)}
                    className={`rounded-lg border px-3 py-1.5 text-sm ${locale === code ? 'border-brand bg-brand text-white' : 'border-border bg-card'}`}
                >
                    {code === 'en' ? t('locale.english') : code === 'ur' ? t('locale.urdu') : t('locale.arabic')}
                </button>
            ))}
        </div>
    );
}

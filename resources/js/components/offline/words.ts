import { useTranslation } from 'react-i18next';
import type { TranslationKey } from '@/lib/i18n';
import { statusWordKey } from '@/lib/status-words';

/** The words of the offline register. It has no page of the server around it, so the language is that of the copy. */
export function useOfflineWords(timezone?: string) {
    const { t: translate, i18n } = useTranslation();
    const tag = i18n.language === 'en' ? 'en-PK' : `${i18n.language}-PK`;
    const t = (key: TranslationKey, params?: Record<string, string | number>) =>
        String(translate(key, params ?? {}));

    return {
        t,
        n: (value: number) =>
            new Intl.NumberFormat(tag, { numberingSystem: 'latn' }).format(
                value,
            ),
        /** A stored word, such as a status or a role. */
        word: (value: string) => {
            const key = statusWordKey(value);

            return key ? t(key) : value.replace(/_/g, ' ');
        },
        time: (iso: string) =>
            new Intl.DateTimeFormat(tag, {
                timeZone: timezone,
                dateStyle: 'medium',
                timeStyle: 'short',
                numberingSystem: 'latn',
            }).format(new Date(iso)),
        /** "4 Jan" */
        dayOfMonth: (date: string) =>
            new Intl.DateTimeFormat(tag, {
                day: 'numeric',
                month: 'short',
                numberingSystem: 'latn',
                calendar: 'gregory',
                timeZone: 'UTC',
            }).format(new Date(`${date}T00:00:00Z`)),
        /** "Mon, 4 Jan" */
        day: (date: string) =>
            new Intl.DateTimeFormat(tag, {
                weekday: 'short',
                day: 'numeric',
                month: 'short',
                numberingSystem: 'latn',
                calendar: 'gregory',
                timeZone: 'UTC',
            }).format(new Date(`${date}T00:00:00Z`)),
    };
}

export type OfflineWords = ReturnType<typeof useOfflineWords>;

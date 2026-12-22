import type { AppLocale } from '@/hooks/use-app-locale';

export type Localised = Record<AppLocale, string>;

/** Editable public website content, from App\Services\SiteContent. */
export type SiteContent = {
    hero_title: Localised;
    hero_subtitle: Localised;
    primary_cta: Localised;
    secondary_cta: Localised;
    announcement: Localised;
    contact_address: Localised;
    footer_text: Localised;
    privacy: Localised;
    terms: Localised;
    announcement_enabled: boolean;
    contact_email: string;
    contact_phone: string;
    features: { key: string; visible: boolean }[];
};

import type { TranslationKey } from '@/lib/i18n';

const KNOWN = [
    'no_account',
    'no_contact',
    'no_guardian',
    'no_channel',
    'not_set_up',
    'not_reached',
    'switched_off',
    'madrasa_closed',
] as const;

/** Why a message did not go out, in words. What a provider answered stays as it is. */
export function why(t: (key: TranslationKey) => string, detail: string) {
    const known = KNOWN.find((code) => code === detail);

    return known ? t(`attendanceAlerts.why.${known}`) : detail;
}

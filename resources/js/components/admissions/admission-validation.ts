/** Accept the digit forms commonly used in Urdu and Arabic keyboards. */
const englishDigits = (value: string) =>
    value
        .replace(/[۰-۹]/g, (digit) => String(digit.charCodeAt(0) - 0x06f0))
        .replace(/[٠-٩]/g, (digit) => String(digit.charCodeAt(0) - 0x0660));

export const digits = (value: string) => englishDigits(value).replace(/\D+/g, '');

/** Match the telephone formats accepted by ApplicationRules::phone. */
export function validPhone(value: string): boolean {
    const number = englishDigits(value);
    const length = digits(number).length;

    return /^\+?[0-9 ()\-]+$/.test(number) && length >= 7 && length <= 15;
}

/** The calendar day at the madrasa, independent of the device timezone. */
export function madrasaDay(now: Date, timezone: string): string {
    const parts = new Intl.DateTimeFormat('en', {
        timeZone: timezone,
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
        numberingSystem: 'latn',
    }).formatToParts(now);
    const part = (type: Intl.DateTimeFormatPartTypes) =>
        parts.find((item) => item.type === type)?.value ?? '';

    return `${part('year')}-${part('month')}-${part('day')}`;
}

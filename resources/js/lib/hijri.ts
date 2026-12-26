/** A day of the Islamic calendar. Months run from 1 (Muharram) to 12 (Dhul-Hijjah). */
export type HijriDay = { year: number; month: number; day: number };

const DAY = 86_400_000;
const at = (date: string) => Date.parse(`${date}T00:00:00Z`);
const iso = (time: number) => new Date(time).toISOString().slice(0, 10);
const calendar = 'islamic-umalqura';
const numbers = new Intl.DateTimeFormat(`en-u-ca-${calendar}-nu-latn`, {
    day: 'numeric',
    month: 'numeric',
    year: 'numeric',
    timeZone: 'UTC',
});

/**
 * The Islamic day of a date such as 2027-03-09. It is calculated; the moon
 * decides the real one, so a madrasa can set how many days it differs.
 */
export function toHijri(date: string, offset = 0): HijriDay {
    const parts = numbers.formatToParts(new Date(at(date) + offset * DAY));
    const part = (type: string) =>
        Number(parts.find((item) => item.type === type)?.value);

    return { year: part('year'), month: part('month'), day: part('day') };
}

/** The date of an Islamic day. A 30th in a month of 29 days is its last day. */
export function toGregorian(
    { year, month, day }: HijriDay,
    offset = 0,
): string {
    // The civil Islamic calendar is never more than a few days away.
    const near =
        (Math.floor((11 * year + 3) / 30) +
            354 * year +
            30 * month -
            Math.floor((month - 1) / 2) +
            1948440 -
            385 -
            2440587) *
        DAY;
    for (let shift = -5; shift <= 5; shift++) {
        const first = iso(near + shift * DAY);
        const found = toHijri(first);
        if (found.year === year && found.month === month && found.day === 1) {
            const last = toHijri(iso(at(first) + 29 * DAY)).day === 30;

            return iso(
                at(first) + (Math.min(day, last ? 30 : 29) - 1 - offset) * DAY,
            );
        }
    }

    throw new RangeError(`No Islamic month ${month}/${year}`);
}

export const monthStart = (year: number, month: number, offset = 0): string =>
    toGregorian({ year, month, day: 1 }, offset);

/** The last day of an Islamic month, the 29th or the 30th. */
export const monthEnd = (year: number, month: number, offset = 0): string =>
    toGregorian({ year, month, day: 30 }, offset);

export const monthLength = (year: number, month: number): number =>
    toHijri(monthEnd(year, month)).day;

const tag = (locale: string) => `${locale}-PK-u-ca-${calendar}-nu-latn`;

/** The names of the twelve months in the language of the page. */
export function hijriMonths(locale: string): string[] {
    const name = new Intl.DateTimeFormat(tag(locale), {
        month: 'long',
        timeZone: 'UTC',
    });

    return Array.from({ length: 12 }, (_, index) =>
        name.format(at(toGregorian({ year: 1448, month: index + 1, day: 15 }))),
    );
}

/** An Islamic day in words, such as 1 Shawwal 1448 AH. */
export const formatHijri = (date: string, locale: string, offset = 0): string =>
    new Intl.DateTimeFormat(tag(locale), {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
        timeZone: 'UTC',
    }).format(at(date) + offset * DAY);

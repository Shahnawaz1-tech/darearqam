import { addDays, daysIn, isDate } from '@/components/academics/session-dates';
import { monthEnd, monthStart, toHijri } from '@/lib/hijri';

/** The kinds of year a session can be, and the Islamic months they run between. */
export const YEAR_KINDS = {
    /** After Ramadan until the examinations of Shaban. */
    madrasa: { from: 10, until: 8 },
    calendar: { from: 1, until: 12 },
} as const;
export type YearKind = keyof typeof YEAR_KINDS;

export type SessionYear = {
    /** The Islamic year in which it begins. */
    year: number;
    name: string;
    starts_at: string;
    ends_at: string;
};
export type Known = {
    name: string;
    starts_at: string | null;
    ends_at: string | null;
};

export function sessionYear(
    kind: YearKind,
    year: number,
    offset = 0,
): SessionYear {
    const { from, until } = YEAR_KINDS[kind];
    const last = until < from ? year + 1 : year;

    return {
        year,
        name: last === year ? `${year} AH` : `${year}-${last} AH`,
        starts_at: monthStart(year, from, offset),
        ends_at: monthEnd(last, until, offset),
    };
}

/** The year that runs today, or the next one when today is between two years. */
export function runningYear(kind: YearKind, today: string, offset = 0): number {
    const { year } = toHijri(today, offset);

    return sessionYear(kind, year - 1, offset).ends_at >= today
        ? year - 1
        : year;
}

/** The kind and year that these dates are exactly, if they are one. */
export function yearOf(
    starts: string,
    ends: string,
    offset = 0,
): { kind: YearKind; year: number } | null {
    if (!isDate(starts) || !isDate(ends)) return null;
    const { year } = toHijri(starts, offset);
    const kind = (Object.keys(YEAR_KINDS) as YearKind[]).find((name) => {
        const whole = sessionYear(name, year, offset);

        return whole.starts_at === starts && whole.ends_at === ends;
    });

    return kind ? { kind, year } : null;
}

const overlap = (a: Known, b: Known): number => {
    if (!a.starts_at || !a.ends_at || !b.starts_at || !b.ends_at) return 0;
    const from = a.starts_at > b.starts_at ? a.starts_at : b.starts_at;
    const until = a.ends_at < b.ends_at ? a.ends_at : b.ends_at;

    return until < from ? 0 : daysIn(from, until);
};
const years = (name: string) => (name.match(/\d{4}/g) ?? []).join('-');

/** A session that is already this year: the same years in its name, or most of the days. */
export const takenBy = <Session extends Known>(
    year: Known,
    sessions: Session[],
): Session | undefined =>
    sessions.find(
        (session) =>
            years(session.name) === years(year.name) ||
            overlap(session, year) >
                daysIn(year.starts_at ?? '', year.ends_at ?? '') / 2,
    );

/** Other sessions on the same days. That is allowed, but seldom meant. */
export const overlapping = <Session extends Known>(
    period: Known,
    sessions: Session[],
): Session[] => sessions.filter((session) => overlap(session, period) > 0);

/** From the first day of study to the end of that Islamic month. */
export function firstMonth(
    starts: string,
    offset = 0,
): { admissions_open_at: string; admissions_close_at: string } {
    const { year, month, day } = toHijri(starts, offset);
    const end = monthEnd(year, month, offset);

    return {
        admissions_open_at: starts,
        // A year that begins in the last days of a month takes the next one too.
        admissions_close_at:
            day > 20 ? monthEnd(...following(year, month), offset) : end,
    };
}

const following = (year: number, month: number): [number, number] =>
    month === 12 ? [year + 1, 1] : [year, month + 1];

/** How much of a session is over on a day, in whole percent. */
export function sessionProgress(
    starts: string,
    ends: string,
    today: string,
): { share: number; gone: number; left: number } {
    const whole = daysIn(starts, ends);
    const gone = Math.min(
        whole,
        Math.max(0, daysIn(starts, addDays(today, -1))),
    );

    return {
        share: Math.round((gone / whole) * 100),
        gone,
        left: whole - gone,
    };
}

export type SessionDates = {
    starts_at: string;
    ends_at: string;
    admissions_open_at: string;
    admissions_close_at: string;
};
export type DateKey = keyof SessionDates;
export type SessionUse = 'current' | 'open' | 'off';

const DAY = 86_400_000;
const at = (date: string) => Date.parse(`${date}T00:00:00Z`);
const iso = (time: number) => new Date(time).toISOString().slice(0, 10);

/** Half-typed years such as 0202 are not a date yet. */
export const isDate = (date: string) => date >= '1900';

export const addDays = (date: string, days: number) =>
    iso(at(date) + days * DAY);

/** Days of a period, the first and the last one counted. */
export const daysIn = (from: string, until: string) =>
    Math.round((at(until) - at(from)) / DAY) + 1;

/** The last day of a year that begins on this day. */
export function yearFrom(date: string): string {
    const next = new Date(at(date));
    next.setUTCFullYear(next.getUTCFullYear() + 1);

    return addDays(iso(next.getTime()), -1);
}

/** What the server would refuse, said while the dates are being chosen. */
export function dateProblems(
    dates: SessionDates,
): Partial<
    Record<DateKey, 'endsBeforeStart' | 'closesBeforeOpens' | 'afterEnd'>
> {
    const { starts_at, ends_at, admissions_open_at, admissions_close_at } =
        dates;
    const late = (date: string) =>
        isDate(ends_at) && isDate(date) && date > ends_at;

    return {
        ...(isDate(starts_at) &&
            isDate(ends_at) &&
            ends_at < starts_at && { ends_at: 'endsBeforeStart' }),
        ...(late(admissions_open_at) && { admissions_open_at: 'afterEnd' }),
        ...(late(admissions_close_at) && { admissions_close_at: 'afterEnd' }),
        ...(isDate(admissions_open_at) &&
            isDate(admissions_close_at) &&
            admissions_close_at < admissions_open_at && {
                admissions_close_at: 'closesBeforeOpens',
            }),
    };
}

/** The same answer as AcademicSession::operationalStatus() for an open session. */
export function sessionStatus(
    use: SessionUse,
    dates: SessionDates,
    today: string,
): 'inactive' | 'upcoming' | 'ended' | 'active' {
    if (use === 'off') return 'inactive';
    if (isDate(dates.starts_at) && today < dates.starts_at) return 'upcoming';
    if (isDate(dates.ends_at) && today > dates.ends_at) return 'ended';

    return 'active';
}

/** The same answer as AcademicSession::admissionsAreOpen(), with the reason. */
export function admissionState(
    use: SessionUse,
    { admissions_open_at: open, admissions_close_at: close }: SessionDates,
    today: string,
): 'off' | 'always' | 'later' | 'over' | 'today' {
    if (use === 'off') return 'off';
    if (!isDate(open) && !isDate(close)) return 'always';
    if (isDate(open) && today < open) return 'later';
    if (isDate(close) && today > close) return 'over';

    return 'today';
}

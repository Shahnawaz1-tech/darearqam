import { describe, expect, test } from 'vite-plus/test';
import {
    firstMonth,
    overlapping,
    runningYear,
    sessionProgress,
    sessionYear,
    takenBy,
    yearOf,
} from '@/components/academics/session-year';
import {
    formatHijri,
    hijriMonths,
    monthEnd,
    monthLength,
    monthStart,
    toGregorian,
    toHijri,
} from '@/lib/hijri';

describe('the Islamic calendar', () => {
    test('a date and its Islamic day lead to each other', () => {
        expect(toHijri('2027-03-09')).toEqual({
            year: 1448,
            month: 10,
            day: 1,
        });
        expect(toGregorian({ year: 1448, month: 10, day: 1 })).toBe(
            '2027-03-09',
        );
    });

    test('every month from 1440 to 1470 begins on a first and ends before the next', () => {
        for (let year = 1440; year <= 1470; year++)
            for (let month = 1; month <= 12; month++) {
                expect(toHijri(monthStart(year, month))).toEqual({
                    year,
                    month,
                    day: 1,
                });
                const next =
                    month === 12
                        ? monthStart(year + 1, 1)
                        : monthStart(year, month + 1);
                const end = monthEnd(year, month);
                expect(end < next).toBe(true);
                expect(Date.parse(next) - Date.parse(end)).toBe(86_400_000);
                expect([29, 30]).toContain(monthLength(year, month));
            }
    });

    test('where the moon is seen a day later, every date moves with it', () => {
        expect(monthStart(1448, 10, -1)).toBe('2027-03-10');
        expect(toHijri('2027-03-10', -1)).toEqual({
            year: 1448,
            month: 10,
            day: 1,
        });
        expect(monthEnd(1448, 9, -1)).toBe('2027-03-09');
    });

    test('months and days are named in the language of the page', () => {
        expect(hijriMonths('en')[9]).toBe('Shawwal');
        expect(hijriMonths('ur')[9]).toBe('شوال');
        expect(new Set(hijriMonths('ar')).size).toBe(12);
        expect(formatHijri('2027-03-09', 'en')).toBe('1 Shawwal 1448 AH');
    });
});

describe('the year of a session', () => {
    test('a madrasa year runs from Shawwal to the end of Shaban', () => {
        const year = sessionYear('madrasa', 1448);
        expect(year.name).toBe('1448-1449 AH');
        expect(toHijri(year.starts_at)).toEqual({
            year: 1448,
            month: 10,
            day: 1,
        });
        expect(toHijri(year.ends_at)).toMatchObject({ year: 1449, month: 8 });
        expect(year.ends_at).toBe(monthEnd(1449, 8));
    });

    test('an Islamic year has one year in its name', () => {
        const year = sessionYear('calendar', 1449);
        expect(year.name).toBe('1449 AH');
        expect(toHijri(year.ends_at)).toMatchObject({ year: 1449, month: 12 });
    });

    test('the running year is offered first, in Ramadan the coming one', () => {
        expect(runningYear('madrasa', '2026-12-25')).toBe(1447);
        expect(runningYear('madrasa', monthEnd(1448, 8))).toBe(1447);
        expect(runningYear('madrasa', monthStart(1448, 9))).toBe(1448);
        expect(runningYear('calendar', '2026-12-25')).toBe(1448);
    });

    test('saved dates are recognised only when they are the whole year', () => {
        const { starts_at, ends_at } = sessionYear('madrasa', 1448, -1);
        expect(yearOf(starts_at, ends_at, -1)).toEqual({
            kind: 'madrasa',
            year: 1448,
        });
        expect(yearOf('2027-02-01', '2028-01-31')).toBeNull();
        expect(yearOf('', '')).toBeNull();
    });

    test('a year that is there already is found by its name or by its days', () => {
        const old = {
            name: '1448–1449 AH',
            starts_at: '2027-02-01',
            ends_at: '2028-01-31',
        };
        expect(takenBy(sessionYear('madrasa', 1448), [old])).toBe(old);
        expect(takenBy(sessionYear('madrasa', 1447), [old])).toBeUndefined();
        expect(
            takenBy(sessionYear('madrasa', 1448), [{ ...old, name: 'New' }]),
        ).toBeDefined();
        // Six days at the edge are worth a word, but the year is still free.
        expect(overlapping(sessionYear('madrasa', 1447), [old])).toEqual([old]);
    });

    test('the first month of admissions is the month in which study begins', () => {
        expect(firstMonth(monthStart(1448, 10))).toEqual({
            admissions_open_at: monthStart(1448, 10),
            admissions_close_at: monthEnd(1448, 10),
        });
        const late = toGregorian({ year: 1448, month: 12, day: 28 });
        expect(firstMonth(late).admissions_close_at).toBe(monthEnd(1449, 1));
    });

    test('progress counts the days that are over', () => {
        expect(
            sessionProgress('2027-01-01', '2027-01-10', '2026-12-01'),
        ).toEqual({ share: 0, gone: 0, left: 10 });
        expect(
            sessionProgress('2027-01-01', '2027-01-10', '2027-01-06'),
        ).toEqual({ share: 50, gone: 5, left: 5 });
        expect(
            sessionProgress('2027-01-01', '2027-01-10', '2027-03-01'),
        ).toEqual({ share: 100, gone: 10, left: 0 });
    });
});

import { describe, expect, test } from 'vite-plus/test';
import { lastDay, monthsLater } from '@/components/platform/shared';

describe('periods of a plan', () => {
    test('a period ends the day before the same day of a later month', () => {
        expect(lastDay('2026-12-26', 1)).toBe('2027-01-25');
        expect(lastDay('2027-01-01', 12)).toBe('2027-12-31');
        expect(lastDay('2026-12-26', 6)).toBe('2027-06-25');
    });

    test('a shorter month and a leap year keep their own last day', () => {
        expect(monthsLater('2027-01-31', 1)).toBe('2027-02-28');
        expect(monthsLater('2027-12-31', 2)).toBe('2028-02-29');
        expect(lastDay('2028-02-29', 12)).toBe('2029-02-27');
        expect(lastDay('2027-02-01', 1)).toBe('2027-02-28');
    });

    test('periods that follow each other leave no gap and no overlap', () => {
        const first = lastDay('2027-03-15', 3);
        const next = new Date(`${first}T00:00:00Z`);
        next.setUTCDate(next.getUTCDate() + 1);
        expect(next.toISOString().slice(0, 10)).toBe('2027-06-15');
    });
});

import { describe, expect, test } from 'vite-plus/test';
import {
    admissionState,
    dateProblems,
    daysIn,
    sessionStatus,
    yearFrom,
} from '@/components/academics/session-dates';

const dates = {
    starts_at: '2027-01-01',
    ends_at: '2028-01-15',
    admissions_open_at: '2027-01-19',
    admissions_close_at: '2027-03-12',
};
const none = {
    starts_at: '',
    ends_at: '',
    admissions_open_at: '',
    admissions_close_at: '',
};

test('a period counts its first and its last day', () => {
    expect(daysIn('2027-01-01', '2027-01-01')).toBe(1);
    expect(daysIn('2027-01-01', '2028-01-15')).toBe(380);
});

test('one full year ends the day before the same date', () => {
    expect(yearFrom('2027-04-01')).toBe('2028-03-31');
    expect(yearFrom('2028-02-29')).toBe('2029-02-28');
});

describe('dates the server would refuse', () => {
    test('good, missing and half-typed dates are left alone', () => {
        expect(dateProblems(dates)).toEqual({});
        expect(dateProblems(none)).toEqual({});
        expect(dateProblems({ ...dates, ends_at: '0202-01-01' })).toEqual({});
    });

    test('each wrong order is told at its own field', () => {
        expect(
            dateProblems({
                ...none,
                starts_at: '2027-02-01',
                ends_at: '2027-01-01',
            }),
        ).toEqual({ ends_at: 'endsBeforeStart' });
        expect(
            dateProblems({ ...dates, admissions_close_at: '2027-01-18' }),
        ).toEqual({ admissions_close_at: 'closesBeforeOpens' });
        expect(
            dateProblems({ ...dates, admissions_close_at: '2028-01-16' }),
        ).toEqual({ admissions_close_at: 'afterEnd' });
    });

    test('admissions may open before the first day of study', () => {
        expect(
            dateProblems({ ...dates, admissions_open_at: '2026-11-01' }),
        ).toEqual({});
    });
});

test('the state follows the dates, both of them included', () => {
    const status = (today: string) => sessionStatus('current', dates, today);

    expect(status('2026-12-31')).toBe('upcoming');
    expect(status('2027-01-01')).toBe('active');
    expect(status('2028-01-15')).toBe('active');
    expect(status('2028-01-16')).toBe('ended');
    expect(sessionStatus('off', dates, '2027-06-01')).toBe('inactive');
});

test('admissions follow their own dates', () => {
    const state = (today: string) => admissionState('open', dates, today);

    expect(state('2027-01-18')).toBe('later');
    expect(state('2027-01-19')).toBe('today');
    expect(state('2027-03-12')).toBe('today');
    expect(state('2027-03-13')).toBe('over');
    expect(admissionState('open', none, '2027-06-01')).toBe('always');
    expect(admissionState('off', dates, '2027-02-01')).toBe('off');
});

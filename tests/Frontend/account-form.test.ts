import { describe, expect, test } from 'vite-plus/test';
import { makePassword } from '@/components/admin/account-form';

describe('the temporary password', () => {
    const made = Array.from({ length: 300 }, () => makePassword());

    test('passes the strictest rule of the server', () => {
        for (const password of made) {
            expect(password).toHaveLength(12);
            for (const kind of [/[A-Z]/, /[a-z]/, /\d/, /[^A-Za-z\d]/])
                expect(password).toMatch(kind);
        }
    });

    test('has no letters that are mistaken for others on paper', () => {
        expect(made.join('')).not.toMatch(/[0O1lI]/);
    });

    test('is another one each time, and not in a fixed order', () => {
        expect(new Set(made).size).toBe(made.length);
        expect(made.some((password) => !/^[A-Z]/.test(password))).toBe(true);
    });
});

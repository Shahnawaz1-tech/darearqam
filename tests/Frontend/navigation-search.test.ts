import { describe, expect, test } from 'vite-plus/test';
import en from '@/i18n/locales/en.json';
import ur from '@/i18n/locales/ur.json';
import type { TranslationKey } from '@/lib/i18n';
import { buildNavigation } from '@/lib/navigation';
import { highlight, searchNavigation } from '@/lib/navigation-search';
import { can, type Role } from './roles';

const words = { en, ur } as Record<'en' | 'ur', Record<string, string>>;
const search = (
    query: string,
    role: Role = 'owner',
    locale: 'en' | 'ur' = 'en',
) =>
    Object.fromEntries(
        searchNavigation(
            buildNavigation(can(role)),
            query,
            (label: TranslationKey) => [words[locale][label], words.en[label]],
        ).map((group) => [group.key, group.items.map(({ key }) => key)]),
    );

describe('search in the menu', () => {
    test('keeps the group of what it finds', () => {
        expect(search('id card')).toEqual({ documents: ['id-cards'] });
        expect(search('  ID   CARDS ')).toEqual({ documents: ['id-cards'] });
    });

    test('a group that fits is shown whole', () => {
        const { documents } = search('documents');

        expect(documents).toContain('id-cards');
        expect(documents).toContain('result-cards');
    });

    test('finds Urdu words, also typed with Arabic letters', () => {
        const label = words.ur['nav.documents.idCards'];

        expect(search(label, 'owner', 'ur').documents).toContain('id-cards');
        // An Arabic keyboard writes ي and ك for ی and ک.
        const arabic = label.replaceAll('ی', 'ي').replaceAll('ک', 'ك');
        expect(arabic).not.toBe(label);
        expect(search(arabic, 'owner', 'ur').documents).toContain('id-cards');
    });

    test('finds English words while the app is in Urdu', () => {
        expect(search('id card', 'owner', 'ur')).toEqual({
            documents: ['id-cards'],
        });
    });

    test('never names a page the person may not open', () => {
        expect(search('id card', 'accountant')).toEqual({});
        expect(search('users', 'student')).toEqual({});
        expect(search('id card', 'student')).toEqual({
            account: ['student-id-card'],
        });
    });

    test('no words is the whole menu, wrong words are nothing', () => {
        expect(Object.keys(search('   ')).length).toBe(
            buildNavigation(can('owner')).length,
        );
        expect(search('zzzz')).toEqual({});
        expect(search('.*(')).toEqual({});
    });
});

describe('the marked letters', () => {
    test('are the ones that fit, and no letter is lost', () => {
        const pieces = highlight('Student ID cards', 'id card');

        expect(pieces.map(({ text }) => text).join('')).toBe(
            'Student ID cards',
        );
        expect(
            pieces.filter(({ hit }) => hit).map(({ text }) => text),
        ).toContain('ID');
        expect(highlight('Fees', 'zzz').some(({ hit }) => hit)).toBe(false);
    });
});

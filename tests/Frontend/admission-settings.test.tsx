import type { ReactNode } from 'react';
import { renderToString } from 'react-dom/server';
import { describe, expect, test, vi } from 'vite-plus/test';
import {
    differs,
    SettingsPage,
    ThreeTexts,
} from '@/components/admissions/settings/shared';
import english from '@/i18n/locales/en.json';

vi.mock('@inertiajs/react', () => ({
    usePage: () => ({ props: { locale: 'en' } }),
    router: {},
    Link: ({ children }: { children: ReactNode }) => <a>{children}</a>,
}));

const draw = (
    value: Parameters<typeof ThreeTexts>[0]['value'],
    canEdit = true,
) =>
    renderToString(
        <SettingsPage value={{ canEdit, mark: () => {} }}>
            <ThreeTexts
                label="Rules"
                max={100}
                value={value}
                onChange={() => {}}
            />
        </SettingsPage>,
    );
const ticks = (html: string) =>
    html.split(english['admissionSetup.written']).length - 1;

describe('a text in three languages', () => {
    test('only a language with words counts as written', () => {
        // The server keeps an empty language as null.
        expect(ticks(draw({ en: null, ur: null, ar: null }))).toBe(0);
        expect(ticks(draw({ en: 'Be on time', ur: '', ar: null }))).toBe(1);
    });

    test('a reader sees what is written, or that nothing is', () => {
        expect(draw({ en: null, ur: null, ar: null }, false)).toContain(
            english['admissionSetup.nothingWritten'],
        );
        expect(
            draw({ en: null, ur: 'وقت پر آئیں', ar: null }, false),
        ).toContain('وقت پر آئیں');
    });
});

test('typing something and taking it away again is no change', () => {
    expect(
        differs(
            { min: null, text: { en: null } },
            { min: '', text: { en: '' } },
        ),
    ).toBe(false);
    expect(differs({ min: null }, { min: 0 })).toBe(true);
    expect(differs({ on: false }, { on: null })).toBe(true);
});

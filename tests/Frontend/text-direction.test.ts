import { expect, test } from 'vite-plus/test';

import { directionOf } from '@/lib/utils';

test('a sentence keeps the direction of the page when it starts with a name of the other script', () => {
    expect(directionOf('عبدالرحمان was late 3 times.', false)).toBe('ltr');
    expect(directionOf('Ahmad آج غیر حاضر ہے۔', true)).toBe('rtl');
});

test('a text wholly in the other script goes its own way', () => {
    expect(directionOf('ہفتہ وار ٹیسٹ', false)).toBe('auto');
    expect(directionOf('Weekly test', true)).toBe('auto');
});

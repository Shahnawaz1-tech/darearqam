import { expect, test } from 'vite-plus/test';
import { columnWidths } from '@/components/id-cards/card-image';

const total = (widths: number[]) =>
    widths.reduce((sum, width) => sum + width, 0);

test('a long number on the card gets the room it needs', () => {
    // An admission number, a roll number and a session, in hundredths of the card.
    const widths = columnWidths([25, 15, 11], 57);

    expect(widths).toEqual([27, 17, 13]);
    expect(total(widths)).toBeCloseTo(57);
});

test('numbers that do not fit together share what there is', () => {
    const widths = columnWidths([60, 30, 30], 60);

    expect(widths).toEqual([30, 15, 15]);
});

test('a card with one number uses the whole row', () => {
    expect(columnWidths([20], 62)).toEqual([62]);
});

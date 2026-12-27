import type { CardType } from '@/components/id-cards/card-text';

/**
 * The colours of a card, the same on the screen, on paper and in the picture.
 * Students and staff differ, so the gate can tell a card from a distance.
 */
export const CARD_COLORS: Record<
    CardType,
    Record<'deep' | 'light' | 'soft' | 'line' | 'tint', string>
> = {
    student: {
        deep: '#43194f',
        light: '#7f3f8f',
        soft: '#6b5673',
        line: '#dccfe1',
        tint: '#f5eff7',
    },
    staff: {
        deep: '#0d3f32',
        light: '#23795c',
        soft: '#4b665c',
        line: '#cbdcd4',
        tint: '#edf5f1',
    },
};

export const GOLD = '#d6ae55';
export const INK = '#231c27';

/** One tile of the eight-pointed star pattern, 64 units wide and high. */
export const STAR_TILE =
    'M18 18h28v28H18zM32 12l20 20-20 20-20-20zM0 32h12M52 32h12M32 0v12M32 52v12';

export const starPattern = `url("data:image/svg+xml,${encodeURIComponent(
    `<svg xmlns="http://www.w3.org/2000/svg" width="64" height="64" viewBox="0 0 64 64" fill="none" stroke="#fff" stroke-opacity=".14"><path d="${STAR_TILE}"/></svg>`,
)}")`;

/** Sizes in hundredths of the card's width: long words get smaller letters, so that two lines hold them. */
export const nameSize = (name: string) =>
    name.length > 28 ? 3.1 : name.length > 18 ? 3.9 : 4.5;

export const valueSize = (value: string) => (value.length > 16 ? 2.3 : 2.7);

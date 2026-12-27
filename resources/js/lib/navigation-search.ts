import type { TranslationKey } from '@/lib/i18n';
import type { NavGroup } from '@/lib/navigation';

/** Vowel marks, the stretching line and invisible joiners: nobody types them. */
const MARK =
    /[\u0300-\u036f\u0610-\u061a\u064b-\u065f\u0670\u06d6-\u06ed\u0640\u200b-\u200f]/;

/** Letters that differ between an Arabic and an Urdu keyboard. */
const SAME: Record<string, string> = {
    ي: 'ی',
    ى: 'ی',
    ك: 'ک',
    ة: 'ہ',
    ه: 'ہ',
    ھ: 'ہ',
    ۃ: 'ہ',
};

/** The text as it is compared, and where each of its letters stands in the original. */
function fold(text: string): { plain: string; from: number[] } {
    let plain = '';
    const from: number[] = [];
    let index = 0;

    for (const letter of text) {
        for (const part of letter.normalize('NFD').toLowerCase()) {
            if (!MARK.test(part)) {
                const same = SAME[part] ?? part;
                plain += same;
                for (let unit = 0; unit < same.length; unit++) from.push(index);
            }
        }
        index += letter.length;
    }

    return { plain, from };
}

function wordsOf(query: string): string[] {
    return fold(query).plain.split(/\s+/).filter(Boolean);
}

/**
 * The menu cut down to what fits the words, still in its groups. It can only
 * return links it was given, so a page the person may not open never appears.
 *
 * @param names every wording of a label that should be found
 */
export function searchNavigation(
    groups: NavGroup[],
    query: string,
    names: (label: TranslationKey) => string[],
): NavGroup[] {
    const words = wordsOf(query);
    if (words.length === 0) return groups;

    const fits = (label: TranslationKey) =>
        names(label).some((name) => {
            const { plain } = fold(name);

            return words.every((word) => plain.includes(word));
        });

    return groups
        .map((group) =>
            fits(group.label)
                ? group
                : {
                      ...group,
                      items: group.items.filter((item) => fits(item.label)),
                  },
        )
        .filter((group) => group.items.length > 0);
}

/** The text in pieces, with the parts that fit the search marked. */
export function highlight(
    text: string,
    query: string,
): { text: string; hit: boolean }[] {
    const { plain, from } = fold(text);
    const hits = Array.from({ length: text.length }, () => false);

    for (const word of wordsOf(query)) {
        for (
            let at = plain.indexOf(word);
            at !== -1;
            at = plain.indexOf(word, at + word.length)
        ) {
            // Up to the next letter, so a vowel mark stays with its own letter.
            const end = from[at + word.length] ?? text.length;
            hits.fill(true, from[at], end);
        }
    }

    const pieces: { text: string; hit: boolean }[] = [];
    for (let index = 0; index < text.length; index++) {
        const last = pieces.at(-1);
        if (last && last.hit === hits[index]) last.text += text[index];
        else pieces.push({ text: text[index], hit: hits[index] });
    }

    return pieces;
}

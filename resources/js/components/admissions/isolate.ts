/**
 * Keeps a time, a number or an English name whole inside an Urdu or Arabic
 * line, where it would otherwise change places with its neighbours.
 */
export const isolate = (part: string | number | boolean | null | undefined) =>
    `\u2068${part}\u2069`;

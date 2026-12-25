import { usePoll } from '@inertiajs/react';

type Options = Parameters<typeof usePoll>[2];

/**
 * Keeps a page up to date. The header tells the server that this only reads:
 * otherwise it could use up the answer to something saved at the same moment.
 */
export function useRefresh(every: number, only: string[], options?: Options) {
    return usePoll(every, { only, headers: { 'X-Refresh': '1' } }, options);
}

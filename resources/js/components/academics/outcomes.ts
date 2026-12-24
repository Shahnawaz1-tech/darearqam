/** What can happen to a student at the end of a session, and the word the history uses for it. */
export const OUTCOMES = ['promote', 'repeat', 'complete', 'withdraw'] as const;
export type Outcome = (typeof OUTCOMES)[number];

export const KIND_OF: Record<Outcome, string> = {
    promote: 'promoted',
    repeat: 'repeated',
    complete: 'completed',
    withdraw: 'withdrawn',
};

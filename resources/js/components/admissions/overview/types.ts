import type { Tally } from '@/components/admissions/charts';
import type { ApplicationRow } from '@/components/admissions/types';

export type Count =
    | 'total'
    | 'open'
    | 'new'
    | 'review'
    | 'documents'
    | 'assessment'
    | 'interview'
    | 'approved'
    | 'rejected'
    | 'enrolled';
export type Task = {
    key:
        | 'new'
        | 'papers'
        | 'late_results'
        | 'today'
        | 'to_enroll'
        | 'to_confirm';
    total: number;
};
export type Upcoming = {
    id: number;
    kind: 'test' | 'interview';
    name: string | null;
    application_id: number;
    student: string | null;
    date: string;
    time: string | null;
    place: string | null;
    examiner: string | null;
};
export type Season = {
    name: string;
    hijri: string | null;
    opens: string | null;
    closes: string | null;
    open: boolean;
    /** Null while closed, and when no last day is set. */
    days_left: number | null;
};
export type Figures = {
    counted_at: string;
    /** The madrasa's day, not the reader's. */
    today: string;
    cards: Record<Count, number> & { rate: number | null };
    waiting: Task[];
    upcoming: Upcoming[];
    recent: ApplicationRow[];
    by: Record<'branch' | 'program' | 'session', Tally[]>;
    daily: { key: string; total: number }[];
    monthly: { key: string; total: number }[];
};

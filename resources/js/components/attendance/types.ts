import type { Option } from '@/components/classwork/shared';

export const STATUSES = [
    'present',
    'absent',
    'late',
    'half_day',
    'leave',
    'excused',
] as const;
export type Status = (typeof STATUSES)[number];

/** How a saved status looks. */
export const COLORS: Record<Status, string> = {
    present: 'bg-success-soft text-success-ink',
    absent: 'bg-danger-soft text-danger-ink',
    late: 'bg-warning-soft text-warning-ink',
    half_day: 'bg-info-soft text-info-ink',
    leave: 'bg-iris-soft text-iris-ink',
    excused: 'bg-muted text-foreground-secondary',
};

/** The same status as the chosen button of a register. */
export const CHOSEN: Record<Status, string> = {
    present: 'border-emerald-700 bg-emerald-700 text-white',
    absent: 'border-rose-700 bg-rose-700 text-white',
    late: 'border-amber-500 bg-amber-400 text-amber-950',
    half_day: 'border-sky-700 bg-sky-700 text-white',
    leave: 'border-violet-700 bg-violet-700 text-white',
    excused: 'border-slate-600 bg-slate-600 text-white',
};

export type Session = {
    key: string;
    name: string;
    starts: string | null;
    ends: string | null;
    /** The classes that take part; none means all of them. */
    class_ids: number[];
};

export type ClassChoice = Option & {
    session_ids: number[];
    department_id: number | null;
    branch_id: number | null;
    is_active: boolean;
    sections: Option[];
};

export type Choices = {
    sessions: Option[];
    departments: Option[];
    branches: Option[];
    classes: ClassChoice[];
    teachers: Option[];
    staff: Option[];
};

export type FilterValues = {
    year: string;
    department: string;
    branch: string;
    class: string;
    section: string;
    session: string;
    teacher: string;
    staff: string;
    student: string;
    search: string;
    from: string;
    to: string;
};

export type Counts = {
    people: number;
    expected: number;
    marked: number;
    unmarked: number;
    present: number;
    absent: number;
    late: number;
    half_day: number;
    leave: number;
    excused: number;
    percentage: number | null;
};

/** A class or section with the state of its register. */
export type Place = {
    class_id: number;
    class: string;
    section_id: number | null;
    section: string | null;
    students: number;
    marked: number;
    state: 'none' | 'partial' | 'marked' | 'submitted';
    by: string | null;
    at: string | null;
    is_late: boolean;
};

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

/** The statuses of a normal day; the others wait behind the arrow of a row. */
export const COMMON: Status[] = ['present', 'absent', 'late', 'leave'];

/** The same status as a part of a bar. */
export const BARS: Record<Status, string> = {
    present: 'bg-emerald-600',
    late: 'bg-amber-400',
    half_day: 'bg-sky-600',
    absent: 'bg-rose-600',
    leave: 'bg-violet-500',
    excused: 'bg-slate-400',
};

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
    /** The classes that take part; none of both means everybody. */
    class_ids: number[];
    /** Single sections of other classes, and which classes those are. */
    section_ids: number[];
    section_classes: number[];
};

/** Whether a class, or one of its sections, has this session. */
export function takesPart(
    session: Pick<Session, 'class_ids'> &
        Partial<Pick<Session, 'section_ids' | 'section_classes'>>,
    classId: number,
    sectionId: number | null = null,
): boolean {
    const sections = session.section_ids ?? [];

    return (
        (session.class_ids.length === 0 && sections.length === 0) ||
        session.class_ids.includes(classId) ||
        (sectionId === null
            ? (session.section_classes ?? []).includes(classId)
            : sections.includes(sectionId))
    );
}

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
    status?: string;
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
    /** The time to hand it in has passed. */
    is_overdue?: boolean;
    /** How often the teacher was reminded of it, and when last. */
    reminders?: number;
    reminded_at?: string | null;
};

/** One session of a day, over the classes that are shown. */
export type DaySession = {
    key: string;
    /** Registers, and those that are not complete. */
    places: number;
    open: number;
    students: number;
    marked: number;
    counts: Partial<Record<Status, number>>;
    percentage: number | null;
};

import type { Option } from '@/components/classwork/shared';

export type Status =
    | 'behind'
    | 'on_track'
    | 'ahead'
    | 'completed'
    | 'not_started'
    | 'no_dates'
    | 'not_ready';

/** In the order lists show them: what needs attention first. */
export const STATUSES: Status[] = [
    'behind',
    'on_track',
    'ahead',
    'completed',
    'not_started',
    'no_dates',
    'not_ready',
];

export type TopicCount = {
    total: number;
    completed: number;
    remaining: number;
    late: number;
};

/** An amount of one unit. Units are never added to each other. */
export type Total = {
    measure: string;
    unit_label: string | null;
    planned: number;
    done: number;
    remaining: number;
};

export type TopicRef = {
    id: number;
    title: string;
    path: string[];
    percent: number;
    planned_from: string | null;
    planned_to: string | null;
};

/** A class with its subject and syllabus, or one section of it. */
export type TrackRow = {
    key: string;
    assignment_id: number;
    section_id: number | null;
    class_id: number;
    class: string;
    section: string | null;
    subject_id: number;
    subject: string;
    syllabus_id: number;
    syllabus: string;
    program: string;
    program_name: string | null;
    version: number | null;
    session: string;
    is_open: boolean;
    percent: number;
    planned_percent: number | null;
    difference: number | null;
    status: Status;
    totals: Total[];
    topics: TopicCount;
    current: TopicRef | null;
    last_completed: TopicRef | null;
    next: TopicRef | null;
    starts_on: string | null;
    target_on: string | null;
    estimated_on: string | null;
    last_taught_on: string | null;
    lessons: number;
    periods: number;
    minutes: number;
    teachers: string[];
};

export type TopicRow = {
    id: number;
    number: string;
    title: string;
    path: string[];
    measure: string;
    unit_label: string | null;
    quantity: number;
    first_unit: number;
    done: number;
    remaining: number;
    next_from: number;
    percent: number;
    status: 'completed' | 'partial' | 'pending';
    is_late: boolean;
    planned_from: string | null;
    planned_to: string | null;
    periods: number | null;
    last_on: string | null;
    completed_on: string | null;
};

/** Several syllabi together: a class, a subject or a teacher. */
export type GroupRow = {
    key: string | number;
    percent: number | null;
    planned_percent: number | null;
    difference: number | null;
    status: Status;
    statuses: Record<Status, number>;
    topics: TopicCount;
};
export type ClassRow = GroupRow & {
    class_id: number;
    section_id: number | null;
    class: string;
    section: string | null;
    department: string | null;
    subjects: number;
};
export type SubjectRow = GroupRow & {
    subject_id: number;
    subject: string;
    classes: number;
};
export type TeacherRow = GroupRow & {
    teacher_id: number;
    teacher: string;
    classes: number;
    lessons: number;
    days: number;
    periods: number;
    minutes: number;
};
export type Summary = {
    keys: string[];
    percent: number | null;
    planned: number | null;
    difference: number | null;
    status: Status;
    statuses: Record<Status, number>;
    topics: TopicCount;
};

export type Entry = {
    id: number;
    taught_on: string;
    class: string;
    subject: string;
    topic: string;
    measure: string;
    unit_label: string | null;
    from: number | null;
    to: number | null;
    part: number | null;
    quantity: number;
    kind: string;
    counts: boolean;
    teacher: string | null;
    periods: number | null;
    minutes: number | null;
    reference: string | null;
    quality: string | null;
    remarks: string | null;
    is_cancelled: boolean;
    void_reason: string | null;
};

export type Plan = {
    id: number;
    track: string;
    class: string;
    subject: string;
    item_id: number;
    topic: string;
    planned_on: string;
    first_planned_on: string | null;
    teacher: string | null;
    periods: number | null;
    quantity: number | null;
    measure: string;
    unit_label: string | null;
    note: string | null;
    status: 'planned' | 'taught' | 'missed';
    missed_reason: string | null;
    missed_note: string | null;
};

type ChangeValue = string | number | boolean | null;

export type Change = {
    id: number;
    type: string;
    action: string;
    title: string;
    by: string | null;
    at: string | null;
    reason: string | null;
    old: Record<string, ChangeValue> | null;
    new: Record<string, ChangeValue> | null;
};

export type FilterValues = {
    session: string;
    department: string;
    branch: string;
    class: string;
    section: string;
    subject: string;
    teacher: string;
    status: string;
    from: string;
    to: string;
};

export type Choices = {
    sessions: Option[];
    departments: Option[];
    branches: Option[];
    classes: {
        id: number;
        name: string;
        department_id: number | null;
        sections: Option[];
    }[];
    subjects: {
        id: number;
        name: string;
        class_ids: number[];
        /** Classes keep their own subject records; these have the same name. */
        ids: number[];
    }[];
    teachers: Option[];
};

export type RecordStatus = 'active' | 'inactive' | 'archived';

export type SessionOption = {
    id: number;
    name: string;
    is_current: boolean;
    is_active: boolean;
};

export type SectionOption = {
    id: number;
    name: string;
    is_active: boolean;
    /** Null: no limit. */
    seats: number | null;
};

export type ClassOption = {
    id: number;
    name: string;
    session_ids: number[];
    /** Named only when the class is not of the current session. */
    other_session: string | null;
    department_id: number | null;
    branch_id: number | null;
    is_active: boolean;
    seats: number | null;
    sections: SectionOption[];
};

export type TeacherOption = {
    id: number;
    name: string;
    branch_id: number | null;
};

export type Place = {
    session: string | null;
    class: string | null;
    section: string | null;
};

export type Placement = {
    id: number;
    kind: string;
    student_id: number;
    student: string | null;
    number: string | null;
    from: Place | null;
    to: Place | null;
    on: string;
    reason: string | null;
    by: string | null;
};

export type Assignment = {
    id: number;
    teacher: string | null;
    role: string;
    class_id: number;
    class: string | null;
    section: string | null;
    subject: string | null;
    /** Unknown for a role that is older than the history. */
    from: string | null;
    until: string | null;
};

export type Activity = {
    id: number;
    action: string;
    type: string;
    title: string;
    by: string | null;
    at: string | null;
};

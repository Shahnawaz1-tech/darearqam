import type { ApplicationStatus } from './status-badge';

export type ApplicationRow = {
    id: number;
    number: string | null;
    student: string | null;
    father: string | null;
    phone: string | null;
    department: string | null;
    branch: string | null;
    status: ApplicationStatus;
    channel: 'online' | 'office';
    sent_at: string | null;
};
export type PaperFile = {
    id: number;
    file: string;
    size_kb: number;
    status: string;
    remarks: string | null;
    checked_by: string | null;
    checked_at: string | null;
    sent_at: string | null;
};
export type PaperRow = {
    key: string;
    type_id: number | null;
    field_key: string | null;
    name: string;
    required: boolean;
    status: string;
    current: PaperFile | null;
    older: PaperFile[];
};
type Meeting = {
    id: number;
    date: string;
    time: string | null;
    place: string | null;
    examiner_id: number | null;
    examiner: string | null;
    status: 'scheduled' | 'completed' | 'missed' | 'cancelled';
    remarks: string | null;
};
export type Assessment = Meeting & {
    name: string;
    category: string;
    instructions: string | null;
    total: number;
    passing: number;
    criteria: { name: string; marks: number }[];
    scores: number[] | null;
    marks: number | null;
    passed: boolean | null;
};
export type Interview = Meeting & {
    student_attended: boolean | null;
    parent_attended: boolean | null;
    recommendation: string | null;
};
export type MeetingKind = 'assessments' | 'interviews';
export type Planning = {
    templates: { id: number; name: string; total: number; passing: number }[];
    examiners: { id: number; name: string }[];
    today: string;
    assessment_place: string | null;
    interview_place: string | null;
};
export type Lookalike = {
    /** 0: a student of another branch, not described here. */
    id: number;
    name: string;
    father: string | null;
    number: string | null;
    class: string | null;
    status: string;
    same_b_form: boolean;
    can_return: boolean;
};
export type Fee = {
    student_id: number;
    month: string;
    plan: {
        total: number;
        off: number;
        already: number;
        heads: { name: string; amount: number }[];
    };
    bills: {
        id: number;
        number: string;
        title: string;
        amount: number;
        paid: number;
        balance: number;
        status: string;
        late: boolean;
        dueDate: string | null;
        receipts: { number: string; amount: number; paidOn: string }[];
    }[];
    settled: boolean;
    required: boolean;
    due_day: number | null;
    can_approve: boolean;
    concession: {
        kind: 'full' | 'percent' | 'amount';
        value: number;
        applies_to: 'monthly' | 'all';
        reason: string;
    } | null;
};
export type SentMessage = {
    id: number;
    event: string;
    channel: 'email' | 'whatsapp' | 'sms';
    to: string | null;
    body: string;
    status: 'queued' | 'sent' | 'failed' | 'skipped';
    error: string | null;
    at: string | null;
    can_retry: boolean;
};
export type HistoryEntry = {
    id: number;
    action: string;
    by: string | null;
    from: string | null;
    to: string | null;
    changed: string[];
    details: Record<string, string | number | boolean | null> | null;
    remarks: string | null;
    at: string | null;
};
export type Application = ApplicationRow & {
    source: string | null;
    session: string | null;
    message: string | null;
    confirmed_at: string | null;
    inquiry: string | null;
    sections: {
        key: string;
        title: string | null;
        answers: {
            key: string;
            label: string | null;
            type: string;
            value: string | number | boolean;
            choice: string | null;
        }[];
    }[];
    documents: PaperRow[];
    assessments: Assessment[];
    interviews: Interview[];
    messages: SentMessage[];
    history: HistoryEntry[];
    /** The student made from it, once accepted. */
    record: { id: number; waiting: boolean; archived: boolean } | null;
};
export type Move =
    | 'under_review'
    | 'documents_incomplete'
    | 'correction_requested'
    | 'rejected';
export type Steps = {
    moves: Move[];
    accept: boolean;
    missing: string[];
    plan: boolean;
    correct: boolean;
    confirm: boolean;
};

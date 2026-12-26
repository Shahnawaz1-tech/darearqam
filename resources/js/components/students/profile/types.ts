import type {
    ClassOption,
    Placement,
    SessionOption,
} from '@/components/academics/types';
import type { Counts } from '@/components/attendance/types';
import type { Point } from '@/components/attendance/rate-chart';
import type { Remark } from '@/components/classwork/remark-list';
import type { Summary } from '@/components/exams/shared';
import type { BillStatus, Method } from '@/components/finance/shared';

export type Tab =
    | 'overview'
    | 'details'
    | 'academic'
    | 'attendance'
    | 'fees'
    | 'results'
    | 'hifz'
    | 'homework'
    | 'documents'
    | 'logins'
    | 'activity';

export type Can = {
    update: boolean;
    archive: boolean;
    move: boolean;
    fees: boolean;
    hifz: boolean;
};

export type Student = {
    id: number;
    name: string;
    name_ur: string | null;
    photo: string | null;
    status: string;
    admission_number: string | null;
    roll_number: string | null;
    registration_number: string | null;
    class: string | null;
    section: string | null;
    session: string | null;
    branch: string | null;
    teacher: string | null;
    admission_date: string | null;
    date_of_leaving: string | null;
    father_name: string | null;
    date_of_birth: string | null;
    age: number | null;
    gender: string | null;
    phone: string | null;
    city: string | null;
};

export type Guardian = {
    /** Null for an older record that names the guardian on the student only. */
    id: number | null;
    name: string | null;
    relationship: string | null;
    phone: string | null;
    whatsapp: string | null;
    email: string | null;
    address: string | null;
    cnic?: string | null;
    occupation: string | null;
    emergency_contact: string | null;
    is_primary: boolean;
    attendance_alerts: boolean;
    fee_alerts: boolean;
};

export type Attention = {
    key:
        | 'pending'
        | 'absent'
        | 'late_fees'
        | 'class'
        | 'phone'
        | 'birth'
        | 'photo'
        | 'documents';
    /** Null: it is put right on the student's form. */
    tab: Tab | null;
    count: number;
};

export type Event = {
    id: string;
    /** What was done, or null when the status changed. */
    action: string | null;
    detail: string | null;
    from: string | null;
    to: string | null;
    reason: string | null;
    by: string | null;
    at: string | null;
};

export type FeeTotals = {
    billed: number;
    paid: number;
    owed: number;
    late: number;
    late_amount: number;
    next: { title: string; due: string | null; left: number } | null;
};

export type HifzBrief = {
    hifz: boolean;
    nazra: boolean;
    paras: number;
    completed_on: string | null;
    dastarbandi_on: string | null;
};

export type Total = Counts & { since: string | null };

export type Overview = {
    attendance: Total;
    months: Point[];
    fees: FeeTotals;
    exam: (Summary & { title: string; date: string | null }) | null;
    hifz: HifzBrief;
    attention: Attention[];
    recent: Event[];
};

export type Personal = Record<
    | 'mother_name'
    | 'blood_group'
    | 'nationality'
    | 'religion'
    | 'b_form'
    | 'distinguishing_mark'
    | 'email'
    | 'emergency_contact'
    | 'address'
    | 'district'
    | 'province'
    | 'country'
    | 'wifaq_registration_number'
    | 'department'
    | 'study_program'
    | 'previous_school'
    | 'previous_class'
    | 'academic_qualification'
    | 'leaving_reason',
    string | null
>;

export type Details = { personal: Personal; guardians: Guardian[] };

export type Enrollment = {
    id: number;
    session: string | null;
    class: string | null;
    section: string | null;
    status: string;
    from: string;
    until: string | null;
};

export type Move = {
    classes: ClassOption[];
    sessions: SessionOption[];
    branch_id: number | null;
    may_override: boolean;
};

export type Academic = {
    enrollments: Enrollment[];
    history: Placement[];
    move: Move | null;
};

export type AttendanceRecord = {
    id: number;
    date: string;
    session: string;
    status: string;
    note: string | null;
    check_in: string | null;
    check_out: string | null;
    by: string | null;
};

export type Attendance = {
    month: string;
    today: string;
    total: Total;
    months: Point[];
    summary: Counts;
    records: AttendanceRecord[];
    changes: {
        id: number;
        date: string;
        session: string;
        from: string | null;
        to: string;
        reason: string | null;
        by: string | null;
        at: string | null;
    }[];
};

export type Fees = {
    totals: FeeTotals;
    bills: {
        id: number;
        number: string;
        title: string;
        total: number;
        paid: number;
        left: number;
        status: BillStatus;
        late: boolean;
        due: string | null;
    }[];
    payments: {
        id: number;
        receipt: string;
        bill: string | null;
        amount: number;
        reversed: number;
        method: Method;
        on: string;
        print: string;
    }[];
};

export type Exam = {
    id: number;
    title: string;
    type: string;
    date: string | null;
    published: boolean;
    summary: Summary | null;
    subjects: {
        result_id: number | null;
        subject: string;
        obtained: number | null;
        total: number;
        passing: number;
        grade: string | null;
        absent: boolean;
        passed: boolean;
    }[];
    print: string | null;
};

export type HifzLog = {
    id: number;
    date: string;
    type: string;
    para: number | null;
    page_from: number | null;
    page_to: number | null;
    line_from: number | null;
    line_to: number | null;
    total_lines: number | null;
    mistakes: number;
    prompts: number;
    status: string;
    not_done_reason: string | null;
    para_completed: boolean;
    surah: string | null;
    ayat_from: string | null;
    ayat_to: string | null;
    from_ref: string | null;
    to_ref: string | null;
    remarks: string | null;
    grade: string | null;
    teacher: string | null;
};

export type Hifz = HifzBrief & {
    started: string | null;
    level: string | null;
    before: string | null;
    teacher: { id: number; name: string | null } | null;
    done_paras: number[];
    logs: HifzLog[];
    months: {
        id: number;
        month: string;
        sabaq_count: number;
        sabqi_count: number;
        manzil_count: number;
        excellent_count: number;
        good_count: number;
        needs_work_count: number;
        completed_paras: number;
    }[];
    teachers: { id: number; name: string }[];
    lines_per_page: number;
    today: string;
};

export type Homework = {
    id: number;
    title: string;
    subject: string | null;
    due: string | null;
    status: 'pending' | 'submitted' | 'late' | 'graded';
    overdue: boolean;
    marks: number | null;
    total: number | null;
    feedback: string | null;
    url: string;
};

export type Documents = {
    files: {
        id: number;
        type: string;
        title: string;
        mime_type: string | null;
        file_size: number | null;
        url: string;
        uploaded_by: string | null;
        created_at: string | null;
    }[];
    papers: Record<
        | 'has_two_photos'
        | 'has_b_form_copy'
        | 'has_father_cnic_copy'
        | 'has_previous_certificate',
        boolean
    >;
    certificates: {
        id: number;
        title: string;
        number: string;
        on: string | null;
        print: string;
    }[];
};

export type Activity = { items: Event[]; remarks: Remark[] };

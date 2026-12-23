import admissionEn from '@/i18n/locales/en.json';
import admissionUr from '@/i18n/locales/ur.json';
import admissionAr from '@/i18n/locales/ar.json';

export interface ClassOption {
    id: number;
    name: string;
    is_active: boolean;
    students_count: number;
    active_students_count: number;
    capacity: number | null;
    available_capacity: number | null;
    academic_session_id: number | null;
    academic_session_ids: number[];
    session: string;
    subjects: { id: number; name: string }[];
}

export interface AcademicSessionOption {
    id: number;
    name: string;
    code: string;
    is_current: boolean;
}

export interface SectionOption { id: number; name: string; class_id: number; branch_id: number | null; capacity: number | null; active_students_count: number }

export interface BranchOption { id: number; name: string }

export interface TeacherOption { id: number; name: string; class_ids: number[] }

export interface StudentFormData {
    name: string;
    father_name: string;
    class_id: string;
    roll_number: string;
    gender: string;
    status: string;
    admission_date: string;
    session: string;
    academic_session_id: string;
    branch_id: string;
    section_id: string;
    assigned_teacher_id: string;
    date_of_birth: string;
    phone: string;
    email: string;
    address: string;
    previous_school: string;
    requested_class: string;
    admission_approved: string;
    mother_name: string;
    b_form: string;
    distinguishing_mark: string;
    study_program: string;
    department: string;
    previous_class: string;
    academic_qualification: string;
    city: string;
    district: string;
    has_two_photos: string;
    has_b_form_copy: string;
    has_father_cnic_copy: string;
    has_previous_certificate: string;
    monthly_fee: string;
    parent_declaration_accepted: string;
    parent_signature_name: string;
    declaration_date: string;
    admission_approved_by: string;
    madrasa_stamp_present: string;
    guardian_name: string;
    guardian_relationship: string;
    guardian_phone: string;
    guardian_email: string;
    guardian_address: string;
    emergency_contact: string;
    guardian_whatsapp: string;
    can_receive_attendance_alerts: string;
    guardian_cnic: string;
    guardian_occupation: string;
    create_student_account: string;
    create_parent_account: string;
    capacity_override: string;
}

export interface FormErrors {
    [key: string]: string | undefined;
    name?: string;
    father_name?: string;
    class_id?: string;
    roll_number?: string;
    gender?: string;
    status?: string;
    admission_date?: string;
    session?: string;
    academic_session_id?: string;
}

export type StudentSelectField =
    | 'gender'
    | 'guardian_relationship'
    | 'class_id'
    | 'section_id'
    | 'branch_id'
    | 'assigned_teacher_id'
    | 'status'
    | 'requested_class'
    | 'academic_session_id';

export function formatDigits(value: string, pattern: number[]): string {
    const digits = value.replace(/\D/g, '');
    let offset = 0;
    return pattern.map((length) => {
        const part = digits.slice(offset, offset + length);
        offset += length;
        return part;
    }).filter(Boolean).join('-');
}

export function maskPhone(value: string): string {
    const digits = value.replace(/\D/g, '').slice(0, 12);
    if (digits.startsWith('92')) {
        return `+${digits.slice(0, 2)}${digits.slice(2, 5)}${digits.length > 5 ? '-' : ''}${digits.slice(5)}`;
    }
    return digits.length <= 4 ? digits : `${digits.slice(0, 4)}-${digits.slice(4, 11)}`;
}

export type AdmissionLang = 'en' | 'ur' | 'ar';

export function admissionText(locale: AdmissionLang, key: string): string {
    const dictionaries: Record<AdmissionLang, Record<string, unknown>> = { en: admissionEn, ur: admissionUr, ar: admissionAr };
    const value = dictionaries[locale]['admission.form.' + key];
    return typeof value === 'string' ? value : key;
}

const admissionCopyKeys = ["title","titleEn","bismillah","madrasa","academicYear","admissionNumber","admissionDate","section1","section2","section3","section4","section5","section6","section7","studentName","fatherName","dob","age","gender","male","female","bform","mark","mobile","requestedClass","department","previousSchool","previousClass","qualification","address","city","district","emergency","save","cancel"] as const;
export const admissionCopy = Object.fromEntries(
    (['en', 'ur', 'ar'] as const).map((locale) => [locale,
        Object.fromEntries(admissionCopyKeys.map((key) => [key, admissionText(locale, 'copy.' + key)])),
    ]),
) as Record<AdmissionLang, Record<(typeof admissionCopyKeys)[number], string>>;

export const emptyForm: StudentFormData = {
    name: '',
    father_name: '',
    class_id: '',
    roll_number: '',
    gender: '',
    status: 'active',
    admission_date: '',
    session: '',
    academic_session_id: '',
    branch_id: '',
    section_id: '',
    assigned_teacher_id: '',
    date_of_birth: '',
    phone: '',
    email: '',
    address: '',
    previous_school: '',
    requested_class: '',
    admission_approved: '',
    mother_name: '',
    b_form: '',
    distinguishing_mark: '',
    study_program: '',
    department: '',
    previous_class: '',
    academic_qualification: '',
    city: '',
    district: '',
    has_two_photos: '0',
    has_b_form_copy: '0',
    has_father_cnic_copy: '0',
    has_previous_certificate: '0',
    monthly_fee: '',
    parent_declaration_accepted: '0',
    parent_signature_name: '',
    declaration_date: '',
    admission_approved_by: '',
    madrasa_stamp_present: '0',
    guardian_name: '',
    guardian_relationship: 'Father',
    guardian_phone: '',
    guardian_email: '',
    guardian_address: '',
    emergency_contact: '',
    guardian_whatsapp: '',
    can_receive_attendance_alerts: '0',
    guardian_cnic: '',
    guardian_occupation: '',
    create_student_account: '1',
    create_parent_account: '',
    capacity_override: '0',
};

/** Rotating accent per class card. Theme tokens only, so both modes stay readable. */
export const classAccents = [
    { tile: 'bg-success-soft text-success-ink', bar: 'bg-success-ink' },
    { tile: 'bg-info-soft text-info-ink', bar: 'bg-info-ink' },
    { tile: 'bg-iris-soft text-iris-ink', bar: 'bg-iris-ink' },
    { tile: 'bg-warning-soft text-warning-ink', bar: 'bg-warning-ink' },
    { tile: 'bg-danger-soft text-danger-ink', bar: 'bg-danger-ink' },
] as const;


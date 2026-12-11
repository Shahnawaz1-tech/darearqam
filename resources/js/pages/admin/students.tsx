import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    Check,
    ChevronLeft,
    ChevronRight,
    GraduationCap,
    Loader2,
    PlusCircle,
    Search,
    Trash2,
    UserPen,
    UserPlus,
    UsersRound,
    X,
} from 'lucide-react';
import React, { useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { toast } from 'sonner';
import { EmptyState } from '@/components/ui/empty-state';
import {
    destroy,
    index,
    restore,
    store,
    update,
} from '@/actions/App/Http/Controllers/Admin/StudentController';
import { show } from '@/actions/App/Http/Controllers/Admin/StudentProfileController';
import { bulkPromote } from '@/actions/App/Http/Controllers/Admin/StudentEnrollmentController';
import { useSidebar } from '@/components/ui/sidebar';
import { MobileStudents } from '@/components/mobile/screens/MobileStudents';
import { useIsMobile } from '@/hooks/use-mobile';
import { useAppLocale } from '@/hooks/use-app-locale';

// ─── Types ────────────────────────────────────────────────────────────────────

interface Student {
    id: number;
    name: string;
    father_name: string | null;
    date_of_birth?: string | null;
    phone?: string | null;
    address?: string | null;
    previous_school?: string | null;
    requested_class?: string | null;
    admission_approved?: boolean | null;
    mother_name?: string | null;
    b_form?: string | null;
    distinguishing_mark?: string | null;
    study_program?: string | null;
    previous_class?: string | null;
    academic_qualification?: string | null;
    city?: string | null;
    district?: string | null;
    has_two_photos?: boolean;
    has_b_form_copy?: boolean;
    has_father_cnic_copy?: boolean;
    has_previous_certificate?: boolean;
    monthly_fee?: string | null;
    parent_declaration_accepted?: boolean;
    parent_signature_name?: string | null;
    declaration_date?: string | null;
    admission_approved_by?: string | null;
    madrasa_stamp_present?: boolean;
    student_login?: { email: string; active: boolean } | null;
    parent_login?: { email: string; active: boolean } | null;
    roll_number: string | null;
    admission_number: string | null;
    gender: string;
    status: string;
    class: { id: number; name: string } | null;
    admitted_at: string | null;
    deleted_at: string | null;
    photo_url: string | null;
}

interface ClassOption {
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

interface StudentOverview {
    total_students: number;
    active_students: number;
}

interface AcademicSessionOption {
    id: number;
    name: string;
    code: string;
    is_current: boolean;
}
interface SectionOption { id: number; name: string; class_id: number; branch_id: number | null; capacity: number | null; active_students_count: number }
interface BranchOption { id: number; name: string }
interface TeacherOption { id: number; name: string; class_ids: number[] }

interface PaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

interface PaginatedStudents {
    data: Student[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    links: PaginationLink[];
}

interface Filters {
    search?: string;
    class_id?: string;
    status?: string;
    gender?: string;
    academic_year?: string;
    hifz?: string;
    trashed?: string;
    branch_id?: string;
    section_id?: string;
    academic_session_id?: string;
}

interface BulkPromotionForm {
    class_id: string;
    academic_session_id: string;
    section_id: string;
    started_at: string;
    capacity_override: boolean;
}

interface Props extends Record<string, unknown> {
    students: PaginatedStudents;
    classes: ClassOption[];
    academicSessions: AcademicSessionOption[];
    currentAcademicSessionId: number | null;
    admissionReady: boolean;
    branches: BranchOption[];
    sections: SectionOption[];
    teachers: TeacherOption[];
    overview: StudentOverview;
    filters: Filters;
    canManageStudents: boolean;
    canOverrideCapacity: boolean;
    admissionStudent: (StudentFormData & { id: number; admission_number: string | null }) | null;
}

interface StudentFormData {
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

type StudentSelectField =
    | 'gender'
    | 'class_id'
    | 'section_id'
    | 'branch_id'
    | 'assigned_teacher_id'
    | 'status'
    | 'requested_class'
    | 'academic_session_id';

interface FormErrors {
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

// ─── Constants ────────────────────────────────────────────────────────────────

const statusBadge: Record<string, string> = {
    active: 'bg-success-soft text-success-ink',
    pending_admission: 'bg-warning-soft text-warning-ink',
    inactive: 'bg-subtle text-foreground-tertiary',
    suspended: 'bg-warning-soft text-warning-ink',
    transferred: 'bg-iris-soft text-iris-ink',
    graduated: 'bg-info-soft text-info-ink',
    dropped: 'bg-danger-soft text-danger-ink',
    withdrawn: 'bg-danger-soft text-danger-ink',
};

function formatDigits(value: string, pattern: number[]): string {
    const digits = value.replace(/\D/g, '');
    let offset = 0;
    return pattern.map((length) => {
        const part = digits.slice(offset, offset + length);
        offset += length;
        return part;
    }).filter(Boolean).join('-');
}

function maskPhone(value: string): string {
    const digits = value.replace(/\D/g, '').slice(0, 12);
    if (digits.startsWith('92')) {
        return `+${digits.slice(0, 2)}${digits.slice(2, 5)}${digits.length > 5 ? '-' : ''}${digits.slice(5)}`;
    }
    return digits.length <= 4 ? digits : `${digits.slice(0, 4)}-${digits.slice(4, 11)}`;
}

type AdmissionLang = 'en' | 'ur' | 'ar';

const admissionCopy = {
        ur: {
            title: 'طالب علم کا داخلہ فارم',
            titleEn: 'Student Admission Form',
            bismillah: 'بِسْمِ اللَّهِ الرَّحْمَٰنِ الرَّحِيمِ',
            madrasa: 'مدرسہ دارِ ارقم',
            academicYear: 'تعلیمی سال',
            admissionNumber: 'داخلہ نمبر',
            admissionDate: 'داخلہ کی تاریخ',
            section1: 'طالب علم کی ذاتی معلومات',
            section2: 'تعلیمی معلومات',
            section3: 'والدین / سرپرست کی معلومات',
            section4: 'رہائشی معلومات',
            section5: 'ضروری دستاویزات',
            section6: 'والدین کا اقرار نامہ',
            section7: 'صرف مدرسہ انتظامیہ کے لیے',
            studentName: 'طالب علم کا نام',
            fatherName: 'والد کا نام',
            dob: 'تاریخ پیدائش',
            age: 'عمر',
            gender: 'جنس',
            male: 'لڑکا',
            female: 'لڑکی',
            bform: 'ب فارم نمبر',
            mark: 'شناختی نشان',
            mobile: 'والد کا موبائل',
            requestedClass: 'مطلوبہ کلاس',
            department: 'مطلوبہ شعبہ',
            previousSchool: 'سابقہ مدرسہ / اسکول',
            previousClass: 'سابقہ جماعت',
            qualification: 'تعلیمی قابلیت',
            address: 'مکمل گھر کا پتہ',
            city: 'شہر / گاؤں',
            district: 'ضلع',
            emergency: 'ہنگامی رابطہ',
            save: 'داخلہ محفوظ کریں',
            cancel: 'Cancel',
        },
        en: {
            title: 'Student Admission Form',
            titleEn: 'Student Admission Form',
            bismillah: 'In the Name of Allah, the Most Merciful',
            madrasa: 'Madrasa Dar-e-Arqam',
            academicYear: 'Academic year',
            admissionNumber: 'Admission number',
            admissionDate: 'Admission date',
            section1: 'Student personal information',
            section2: 'Academic information',
            section3: 'Parent / guardian information',
            section4: 'Residential information',
            section5: 'Required documents',
            section6: 'Parent declaration',
            section7: 'Administration use only',
            studentName: 'Student name',
            fatherName: "Father's name",
            dob: 'Date of birth',
            age: 'Age',
            gender: 'Gender',
            male: 'Male',
            female: 'Female',
            bform: 'B-Form number',
            mark: 'Distinguishing mark',
            mobile: "Father's mobile",
            requestedClass: 'Requested class',
            department: 'Requested department',
            previousSchool: 'Previous school',
            previousClass: 'Previous class',
            qualification: 'Academic qualification',
            address: 'Full home address',
            city: 'City / village',
            district: 'District',
            emergency: 'Emergency contact',
            save: 'Save admission',
            cancel: 'Cancel',
        },
        ar: {
            title: 'نموذج قبول الطالب',
            titleEn: 'Student Admission Form',
            bismillah: 'بِسْمِ اللَّهِ الرَّحْمَٰنِ الرَّحِيمِ',
            madrasa: 'مدرسة دار الأرقم',
            academicYear: 'السنة الدراسية',
            admissionNumber: 'رقم القبول',
            admissionDate: 'تاريخ القبول',
            section1: 'المعلومات الشخصية للطالب',
            section2: 'المعلومات الأكاديمية',
            section3: 'معلومات ولي الأمر',
            section4: 'معلومات السكن',
            section5: 'الوثائق المطلوبة',
            section6: 'إقرار ولي الأمر',
            section7: 'للاستخدام الإداري فقط',
            studentName: 'اسم الطالب',
            fatherName: 'اسم الأب',
            dob: 'تاريخ الميلاد',
            age: 'العمر',
            gender: 'الجنس',
            male: 'ذكر',
            female: 'أنثى',
            bform: 'رقم نموذج الأسرة',
            mark: 'علامة مميزة',
            mobile: 'هاتف الأب',
            requestedClass: 'الصف المطلوب',
            department: 'القسم المطلوب',
            previousSchool: 'المدرسة السابقة',
            previousClass: 'الصف السابق',
            qualification: 'المؤهل الدراسي',
            address: 'عنوان المنزل الكامل',
            city: 'المدينة / القرية',
            district: 'المنطقة',
            emergency: 'جهة اتصال للطوارئ',
            save: 'حفظ القبول',
            cancel: 'إلغاء',
        },
    } as const;

const emptyForm: StudentFormData = {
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
const classAccents = [
    { tile: 'bg-success-soft text-success-ink', bar: 'bg-success-ink' },
    { tile: 'bg-info-soft text-info-ink', bar: 'bg-info-ink' },
    { tile: 'bg-iris-soft text-iris-ink', bar: 'bg-iris-ink' },
    { tile: 'bg-warning-soft text-warning-ink', bar: 'bg-warning-ink' },
    { tile: 'bg-danger-soft text-danger-ink', bar: 'bg-danger-ink' },
] as const;

// ─── Helpers ──────────────────────────────────────────────────────────────────

function shortDate(iso: string | null): string {
    if (!iso) return '—';
    return new Date(iso).toLocaleDateString('en-GB', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
    });
}

function formDataFromStudent(s: Student): StudentFormData {
    return {
        ...emptyForm,
        name: s.name,
        father_name: s.father_name ?? '',
        date_of_birth: s.date_of_birth ?? '',
        phone: s.phone ?? '',
        address: s.address ?? '',
        previous_school: s.previous_school ?? '',
        requested_class: s.requested_class ?? '',
        admission_approved: s.admission_approved === null || s.admission_approved === undefined ? '' : s.admission_approved ? '1' : '0',
        mother_name: s.mother_name ?? '',
        b_form: s.b_form ?? '',
        distinguishing_mark: s.distinguishing_mark ?? '',
        study_program: s.study_program ?? '',
        previous_class: s.previous_class ?? '',
        academic_qualification: s.academic_qualification ?? '',
        city: s.city ?? '',
        district: s.district ?? '',
        has_two_photos: s.has_two_photos ? '1' : '0',
        has_b_form_copy: s.has_b_form_copy ? '1' : '0',
        has_father_cnic_copy: s.has_father_cnic_copy ? '1' : '0',
        has_previous_certificate: s.has_previous_certificate ? '1' : '0',
        monthly_fee: s.monthly_fee ?? '',
        parent_declaration_accepted: s.parent_declaration_accepted ? '1' : '0',
        parent_signature_name: s.parent_signature_name ?? '',
        declaration_date: s.declaration_date ?? '',
        admission_approved_by: s.admission_approved_by ?? '',
        madrasa_stamp_present: s.madrasa_stamp_present ? '1' : '0',
        class_id: s.class?.id.toString() ?? '',
        roll_number: s.roll_number ?? '',
        gender: s.gender,
        status: s.status,
        admission_date: s.admitted_at ? s.admitted_at.split('T')[0] : '',
        session: '',
        academic_session_id: '',
    };
}

// ─── Form fields ──────────────────────────────────────────────────────────────

function QuickStudentFormFields({
    data,
    errors,
    classes,
    branches,
    sections,
    teachers,
    onChange,
}: {
    data: StudentFormData;
    errors: FormErrors;
    classes: ClassOption[];
    branches: BranchOption[];
    sections: SectionOption[];
    teachers: TeacherOption[];
    onChange: (key: keyof StudentFormData, value: string) => void;
}) {
    const selectedClass = classes.find((item) => String(item.id) === data.class_id);
    const eligibleSections = sections.filter(
        (section) =>
            String(section.class_id) === data.class_id &&
            (!section.branch_id || String(section.branch_id) === data.branch_id),
    );
    const field = (key: keyof StudentFormData) => ({
        value: data[key],
        onChange: (
            event: React.ChangeEvent<HTMLInputElement | HTMLSelectElement>,
        ) => {
            const value = event.target.value;
            onChange(key, value);

            if (key === 'class_id') {
                const nextClass = classes.find((item) => String(item.id) === value);
                const nextSections = sections.filter(
                    (section) =>
                        String(section.class_id) === value &&
                        (!section.branch_id || String(section.branch_id) === data.branch_id),
                );
                onChange(
                    'academic_session_id',
                    nextClass?.academic_session_id ? String(nextClass.academic_session_id) : '',
                );
                onChange('session', nextClass?.session ?? '');
                onChange('section_id', nextSections.length === 1 ? String(nextSections[0].id) : '');
            }

            if (key === 'branch_id') {
                const nextSections = sections.filter(
                    (section) =>
                        String(section.class_id) === data.class_id &&
                        (!section.branch_id || String(section.branch_id) === value),
                );
                onChange('section_id', nextSections.length === 1 ? String(nextSections[0].id) : '');
            }
        },
    });

    return (
        <div className="space-y-5">
            <section className="space-y-3 rounded-xl border border-border bg-card p-4 sm:p-5">
                <div>
                    <h3 className="font-semibold text-foreground">Student details</h3>
                    <p className="text-sm text-muted-foreground">Basic information for the student record.</p>
                </div>
                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <div className="sm:col-span-2 lg:col-span-3">
                        <label className="mb-1.5 block text-sm font-medium">Student name <span className="text-destructive">*</span></label>
                        <Input autoFocus required maxLength={100} placeholder="Enter student's full name" {...field('name')} />
                        <InputError message={errors.name} className="mt-1" />
                    </div>
                    <div>
                        <label className="mb-1.5 block text-sm font-medium">Gender <span className="text-destructive">*</span></label>
                        <select required className="h-10 w-full rounded-md border border-input bg-background px-3 text-sm" {...field('gender')}>
                            <option value="">Select gender</option>
                            <option value="male">Boy</option>
                            <option value="female">Girl</option>
                            <option value="other">Other</option>
                        </select>
                        <InputError message={errors.gender} className="mt-1" />
                    </div>
                    <div>
                        <label className="mb-1.5 block text-sm font-medium">Date of birth</label>
                        <Input type="date" max={new Date().toISOString().slice(0, 10)} {...field('date_of_birth')} />
                        <InputError message={errors.date_of_birth} className="mt-1" />
                    </div>
                    <div>
                        <label className="mb-1.5 block text-sm font-medium">Father&apos;s name</label>
                        <Input maxLength={100} placeholder="Father's full name" {...field('father_name')} />
                        <InputError message={errors.father_name} className="mt-1" />
                    </div>
                    <div>
                        <label className="mb-1.5 block text-sm font-medium">Phone number</label>
                        <Input type="tel" maxLength={32} placeholder="Student or family phone" {...field('phone')} />
                        <InputError message={errors.phone} className="mt-1" />
                    </div>
                </div>
            </section>

            <section className="space-y-3 rounded-xl border border-border bg-card p-4 sm:p-5">
                <div>
                    <h3 className="font-semibold text-foreground">Class & placement</h3>
                    <p className="text-sm text-muted-foreground">Choose the student&apos;s class and admission status.</p>
                </div>
                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <div>
                        <label className="mb-1.5 block text-sm font-medium">Class</label>
                        <select className="h-10 w-full rounded-md border border-input bg-background px-3 text-sm" {...field('class_id')}>
                            <option value="">No class assigned</option>
                            {classes.map((item) => <option key={item.id} value={item.id} disabled={!item.is_active}>{item.name}{item.is_active ? '' : ' (Inactive)'}</option>)}
                        </select>
                        <InputError message={errors.class_id} className="mt-1" />
                    </div>
                    <div>
                        <label className="mb-1.5 block text-sm font-medium">Section</label>
                        <select className="h-10 w-full rounded-md border border-input bg-background px-3 text-sm" disabled={!data.class_id} {...field('section_id')}>
                            <option value="">No section assigned</option>
                            {eligibleSections.map((section) => <option key={section.id} value={section.id}>{section.name}</option>)}
                        </select>
                        <InputError message={errors.section_id} className="mt-1" />
                    </div>
                    <div>
                        <label className="mb-1.5 block text-sm font-medium">Branch</label>
                        <select className="h-10 w-full rounded-md border border-input bg-background px-3 text-sm" {...field('branch_id')}>
                            <option value="">Main / unassigned</option>
                            {branches.map((branch) => <option key={branch.id} value={branch.id}>{branch.name}</option>)}
                        </select>
                        <InputError message={errors.branch_id} className="mt-1" />
                    </div>
                    <div>
                        <label className="mb-1.5 block text-sm font-medium">Assigned teacher</label>
                        <select className="h-10 w-full rounded-md border border-input bg-background px-3 text-sm" disabled={!data.class_id} {...field('assigned_teacher_id')}>
                            <option value="">No teacher assigned</option>
                            {teachers.filter((teacher) => teacher.class_ids.includes(Number(data.class_id))).map((teacher) => <option key={teacher.id} value={teacher.id}>{teacher.name}</option>)}
                        </select>
                        <InputError message={errors.assigned_teacher_id} className="mt-1" />
                    </div>
                    <div>
                        <label className="mb-1.5 block text-sm font-medium">Status <span className="text-destructive">*</span></label>
                        <select required className="h-10 w-full rounded-md border border-input bg-background px-3 text-sm" {...field('status')}>
                            <option value="active">Active</option>
                            <option value="pending_admission">Pending admission</option>
                            <option value="inactive">Inactive</option>
                            <option value="suspended">Suspended</option>
                            <option value="transferred">Transferred</option>
                            <option value="graduated">Graduated</option>
                            <option value="withdrawn">Withdrawn</option>
                        </select>
                        <InputError message={errors.status} className="mt-1" />
                    </div>
                    <div>
                        <label className="mb-1.5 block text-sm font-medium">Monthly fee</label>
                        <Input type="number" min="0" max="999999.99" step="0.01" placeholder="0.00" {...field('monthly_fee')} />
                        <InputError message={errors.monthly_fee} className="mt-1" />
                    </div>
                    {selectedClass && <p className="text-sm text-muted-foreground sm:col-span-2">Academic session: <span className="font-medium text-foreground">{selectedClass.session || 'Not set'}</span></p>}
                </div>
            </section>

            <section className="space-y-3 rounded-xl border border-border bg-card p-4 sm:p-5">
                <div>
                    <h3 className="font-semibold text-foreground">Parent / guardian</h3>
                    <p className="text-sm text-muted-foreground">Contact details used for communication and parent access.</p>
                </div>
                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <div>
                        <label className="mb-1.5 block text-sm font-medium">Mother&apos;s name</label>
                        <Input maxLength={100} {...field('mother_name')} />
                    </div>
                    <div>
                        <label className="mb-1.5 block text-sm font-medium">Guardian&apos;s name</label>
                        <Input maxLength={100} {...field('guardian_name')} />
                    </div>
                    <div>
                        <label className="mb-1.5 block text-sm font-medium">Relationship</label>
                        <Input maxLength={50} placeholder="e.g. Father, Mother" {...field('guardian_relationship')} />
                    </div>
                    <div>
                        <label className="mb-1.5 block text-sm font-medium">Guardian phone</label>
                        <Input type="tel" maxLength={32} {...field('guardian_phone')} />
                        <InputError message={errors.guardian_phone} className="mt-1" />
                    </div>
                    <div>
                        <label className="mb-1.5 block text-sm font-medium">B-Form number</label>
                        <Input maxLength={20} {...field('b_form')} />
                        <InputError message={errors.b_form} className="mt-1" />
                    </div>
                    <div>
                        <label className="mb-1.5 block text-sm font-medium">Emergency contact</label>
                        <Input type="tel" maxLength={32} {...field('emergency_contact')} />
                        <InputError message={errors.emergency_contact} className="mt-1" />
                    </div>
                    <div className="sm:col-span-2 lg:col-span-3">
                        <label className="mb-1.5 block text-sm font-medium">Home address</label>
                        <textarea maxLength={1000} className="min-h-20 w-full rounded-md border border-input bg-background px-3 py-2 text-sm placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-[3px] focus-visible:outline-none" placeholder="Street, area, city" value={data.address} onChange={(event) => onChange('address', event.target.value)} />
                        <InputError message={errors.address} className="mt-1" />
                    </div>
                </div>
            </section>
        </div>
    );
}

function StudentFormFields({
    data,
    errors,
    classes,
    academicSessions,
    currentAcademicSessionId,
    canOverrideCapacity,
    branches,
    sections,
    teachers,
    onChange,
    photoFile,
    onPhotoSelect,
    admissionNumber,
    className = 'grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4',
    lang = 'en',
}: {
    data: StudentFormData;
    errors: FormErrors;
    classes: ClassOption[];
    academicSessions: AcademicSessionOption[];
    currentAcademicSessionId: number | null;
    canOverrideCapacity: boolean;
    branches: BranchOption[];
    sections: SectionOption[];
    teachers: TeacherOption[];
    onChange: (key: keyof StudentFormData, value: string) => void;
    photoFile?: File | null;
    onPhotoSelect?: (file: File | null) => void;
    admissionNumber?: string | null;
    className?: string;
    lang?: AdmissionLang;
}) {
    const selectedClass = classes.find((item) => String(item.id) === data.class_id);
    const selectedSection = sections.find((section) => String(section.id) === data.section_id);
    const eligibleSections = sections.filter(
        (section) =>
            String(section.class_id) === data.class_id &&
            (!section.branch_id || String(section.branch_id) === data.branch_id),
    );
    const copy = admissionCopy[lang];
    const changeField = (key: keyof StudentFormData, value: string) => {
        onChange(key, value);
        if (key === 'class_id') {
            const selected = classes.find((item) => String(item.id) === value);
            const eligibleSections = sections.filter((section) => String(section.class_id) === value && (!section.branch_id || String(section.branch_id) === data.branch_id));
            const sessionId = selected?.academic_session_ids.includes(currentAcademicSessionId ?? -1)
                ? String(currentAcademicSessionId)
                : selected?.academic_session_id ? String(selected.academic_session_id) : '';
            onChange('academic_session_id', sessionId);
            onChange('session', selected?.session ?? '');
            onChange('section_id', eligibleSections.length === 1 ? String(eligibleSections[0].id) : '');
        }
        if (key === 'branch_id') {
            const eligibleSections = sections.filter((section) => String(section.class_id) === data.class_id && (!section.branch_id || String(section.branch_id) === value));
            onChange('section_id', eligibleSections.length === 1 ? String(eligibleSections[0].id) : '');
        }
    };
    function field(
        key: StudentSelectField,
    ): React.SelectHTMLAttributes<HTMLSelectElement> & { value: string };
    function field(
        key: keyof StudentFormData,
    ): React.InputHTMLAttributes<HTMLInputElement> & { value: string };
    function field(key: keyof StudentFormData):
        | (React.SelectHTMLAttributes<HTMLSelectElement> & { value: string })
        | (React.InputHTMLAttributes<HTMLInputElement> & { value: string }) {
        return {
            name: key,
            value: data[key],
            onChange: (
                e: React.ChangeEvent<HTMLInputElement | HTMLSelectElement>,
            ) => {
            if (['phone', 'guardian_phone', 'guardian_whatsapp', 'emergency_contact'].includes(key)) {
                changeField(key, maskPhone(e.target.value));
                return;
            }
            if (key === 'b_form' || key === 'guardian_cnic') {
                changeField(key, formatDigits(e.target.value, [5, 7, 1]));
                return;
            }
            changeField(key, e.target.value);
            },
            ...(['phone', 'guardian_phone', 'guardian_whatsapp', 'emergency_contact'].includes(key)
                ? { inputMode: 'tel' as const, maxLength: 16, pattern: '(?:\\+92|0)3\\d{2}-?\\d{7}' }
                : {}),
            ...(key === 'b_form' || key === 'guardian_cnic'
                ? { inputMode: 'numeric' as const, maxLength: 15, pattern: '\\d{5}-\\d{7}-\\d' }
                : {}),
            ...(key === 'guardian_email' || key === 'email'
                ? { maxLength: 150 }
                : {}),
        };
    }
    const [photoPreview, setPhotoPreview] = useState<string | null>(null);
    useEffect(() => {
        if (!photoFile) {
            setPhotoPreview(null);
            return;
        }
        const preview = URL.createObjectURL(photoFile);
        setPhotoPreview(preview);
        return () => URL.revokeObjectURL(preview);
    }, [photoFile]);

    const studyPrograms = lang === 'ur'
        ? ['ناظرہ قرآن', 'حفظ القرآن', 'تجوید و قرأت', 'درسِ نظامی', 'دیگر']
        : ['Nazra Quran', 'Hifz-ul-Quran', 'Tajweed & Qiraat', 'Dars-e-Nizami', 'Other'];
    const otherProgram = lang === 'ur' ? 'دیگر' : 'Other';

    return (
        <div className="space-y-5">
            <section className="space-y-4 rounded-xl border border-border bg-card p-4 sm:p-5">
                <div>
                    <h3 className="font-semibold text-foreground">{copy.section1}</h3>
                    <p className="text-sm text-muted-foreground">Basic information needed to create the student record.</p>
                </div>
                <div className={className}>
                    <div><label className="mb-1.5 block text-sm font-medium">{copy.studentName} *</label><Input required maxLength={100} placeholder={copy.studentName} {...field('name')} /><InputError message={errors.name} className="mt-1" /></div>
                    <div><label className="mb-1.5 block text-sm font-medium">{copy.fatherName} *</label><Input required maxLength={100} {...field('father_name')} /><InputError message={errors.father_name} className="mt-1" /></div>
                    <div><label className="mb-1.5 block text-sm font-medium">{copy.dob} *</label><Input required type="date" max={new Date().toISOString().slice(0, 10)} {...field('date_of_birth')} /><InputError message={errors.date_of_birth} className="mt-1" /></div>
                    <div>
                        <span className="mb-1.5 block text-sm font-medium">{copy.gender} *</span>
                        <div className="flex gap-4 pt-2">
                            <label className="flex items-center gap-2 text-sm"><input required type="radio" name="gender" value="male" className="accent-brand" checked={data.gender === 'male'} onChange={() => changeField('gender', 'male')} />{copy.male}</label>
                            <label className="flex items-center gap-2 text-sm"><input type="radio" name="gender" value="female" className="accent-brand" checked={data.gender === 'female'} onChange={() => changeField('gender', 'female')} />{copy.female}</label>
                        </div>
                        <InputError message={errors.gender} className="mt-1" />
                    </div>
                    <div><label className="mb-1.5 block text-sm font-medium">{copy.bform}</label><Input {...field('b_form')} /><InputError message={errors.b_form} className="mt-1" /></div>
                    <div><label className="mb-1.5 block text-sm font-medium">{copy.mobile} *</label><Input required type="tel" {...field('phone')} /><InputError message={errors.phone} className="mt-1" /></div>
                    {onPhotoSelect && <div className="sm:col-span-2 lg:col-span-3"><label className="mb-1.5 block text-sm font-medium">{lang === 'ur' ? 'طالب علم کی تصویر' : 'Student photo'}</label><Input id="student-photo" name="photo" type="file" accept="image/jpeg,image/png,image/webp" onChange={(event) => onPhotoSelect(event.target.files?.[0] ?? null)} /><p className="mt-1 text-xs text-muted-foreground">Optional. JPG, PNG or WebP, up to 2 MB.</p>{photoPreview && <img src={photoPreview} alt="Selected student photo" className="mt-2 size-20 rounded-md border border-border object-cover" />}</div>}
                    <div><label className="mb-1.5 block text-sm font-medium">{copy.admissionDate} *</label><Input required type="date" {...field('admission_date')} /><InputError message={errors.admission_date} className="mt-1" /></div>
                </div>
            </section>
            <section className="space-y-4 rounded-xl border border-border bg-card p-4 sm:p-5">
                <div>
                    <h3 className="font-semibold text-foreground">{copy.section3}</h3>
                    <p className="text-sm text-muted-foreground">Add guardian and emergency contact information.</p>
                </div>
                <div className={className}>
                    <div><label className="mb-1.5 block text-sm font-medium">{lang === 'ur' ? 'والدہ کا نام' : "Mother's name"}</label><Input maxLength={100} {...field('mother_name')} /></div>
                    <div><label className="mb-1.5 block text-sm font-medium">{lang === 'ur' ? 'سرپرست کا نام' : 'Guardian name'}</label><Input maxLength={100} {...field('guardian_name')} /></div>
                    <div><label className="mb-1.5 block text-sm font-medium">{lang === 'ur' ? 'سرپرست سے رشتہ' : 'Relationship'}</label><Input maxLength={50} {...field('guardian_relationship')} /></div>
                    <div><label className="mb-1.5 block text-sm font-medium">{lang === 'ur' ? 'سرپرست کا رابطہ' : 'Guardian contact'}</label><Input type="tel" {...field('guardian_phone')} /><InputError message={errors.guardian_phone} className="mt-1" /></div>
                    <div><label className="mb-1.5 block text-sm font-medium">Guardian WhatsApp</label><Input type="tel" {...field('guardian_whatsapp')} /><InputError message={errors.guardian_whatsapp} className="mt-1" /></div>
                    <label className="flex items-start gap-2 text-sm sm:col-span-2">
                        <input type="checkbox" name="can_receive_attendance_alerts" value="1" checked={data.can_receive_attendance_alerts === '1'} onChange={(event) => changeField('can_receive_attendance_alerts', event.target.checked ? '1' : '0')} className="mt-0.5 accent-brand" />
                        <span>Parent agrees to receive attendance alerts by WhatsApp or SMS.</span>
                    </label>
                    <div><label className="mb-1.5 block text-sm font-medium">{lang === 'ur' ? 'ہنگامی رابطہ' : 'Emergency contact'} *</label><Input required type="tel" {...field('emergency_contact')} /><InputError message={errors.emergency_contact} className="mt-1" /></div>
                    <div><label className="mb-1.5 block text-sm font-medium">{lang === 'ur' ? 'سرپرست کا ای میل' : 'Guardian email'}</label><Input type="email" {...field('guardian_email')} /><InputError message={errors.guardian_email} className="mt-1" /></div>
                    <div><label className="mb-1.5 block text-sm font-medium">{lang === 'ur' ? 'والد کا شناختی کارڈ' : "Father's CNIC"}</label><Input {...field('guardian_cnic')} /><InputError message={errors.guardian_cnic} className="mt-1" /></div>
                    <div><label className="mb-1.5 block text-sm font-medium">{lang === 'ur' ? 'والد کا پیشہ' : "Father's occupation"}</label><Input maxLength={120} {...field('guardian_occupation')} /></div>
                    <div className="sm:col-span-2 lg:col-span-3"><label className="mb-1.5 block text-sm font-medium">{copy.address} *</label><textarea name="address" required maxLength={1000} className="min-h-24 w-full rounded-md border border-input bg-background px-3 py-2 text-sm placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-[3px] focus-visible:outline-none" value={data.address} onChange={(event) => changeField('address', event.target.value)} /><InputError message={errors.address} className="mt-1" /></div>
                    <div><label className="mb-1.5 block text-sm font-medium">{copy.city}</label><Input maxLength={80} {...field('city')} /></div>
                    <div><label className="mb-1.5 block text-sm font-medium">{copy.district}</label><Input maxLength={80} {...field('district')} /></div>
                </div>
            </section>
            <section className="space-y-4 rounded-xl border border-border bg-card p-4 sm:p-5">
                <div>
                    <h3 className="font-semibold text-foreground">{copy.section2}</h3>
                    <p className="text-sm text-muted-foreground">Select an active class to enroll this student.</p>
                </div>
                <div className={className}>
                    <div><label className="mb-1.5 block text-sm font-medium">{copy.requestedClass}</label><select className="h-10 w-full rounded-md border border-input bg-background px-3 text-sm" {...field('requested_class')}><option value="">— Select —</option>{classes.map((item) => <option key={item.id} value={item.name} disabled={!item.is_active}>{item.name}{item.is_active ? '' : ' (Inactive)'}</option>)}</select><InputError message={errors.requested_class} className="mt-1" /></div>
                    <div><label className="mb-1.5 block text-sm font-medium">{lang === 'ur' ? 'داخلہ کلاس' : 'Class'} *</label><select name="class_id" required className="h-10 w-full rounded-md border border-input bg-background px-3 text-sm" value={data.class_id} onChange={(event) => changeField('class_id', event.target.value)}><option value="">— Select a class —</option>{classes.map((item) => <option key={item.id} value={item.id} disabled={!item.is_active}>{item.name}</option>)}</select><InputError message={errors.class_id} className="mt-1" /></div>
                    <div><label className="mb-1.5 block text-sm font-medium">{lang === 'ur' ? 'برانچ' : 'Branch'}</label><select className="h-10 w-full rounded-md border border-input bg-background px-3 text-sm" {...field('branch_id')}><option value="">Main / unassigned</option>{branches.map((branch) => <option key={branch.id} value={branch.id}>{branch.name}</option>)}</select><InputError message={errors.branch_id} className="mt-1" /></div>
                    <div><label className="mb-1.5 block text-sm font-medium">{lang === 'ur' ? 'سیکشن' : 'Section'}{eligibleSections.length > 0 ? ' *' : ''}</label><select required={eligibleSections.length > 0} className="h-10 w-full rounded-md border border-input bg-background px-3 text-sm" disabled={!data.class_id} {...field('section_id')}><option value="">Select a section</option>{eligibleSections.map((section) => <option key={section.id} value={section.id}>{section.name}{section.capacity === null ? '' : ` · ${section.active_students_count}/${section.capacity}`}</option>)}</select><InputError message={errors.section_id} className="mt-1" /></div>
                    <div><label className="mb-1.5 block text-sm font-medium">{lang === 'ur' ? 'تعلیمی سیشن' : 'Academic session'} *</label><select required {...field('academic_session_id')} className="h-10 w-full rounded-md border border-input bg-background px-3 text-sm"><option value="">Select session</option>{academicSessions.filter((session) => !selectedClass || selectedClass.academic_session_ids.length === 0 || selectedClass.academic_session_ids.includes(session.id)).map((session) => <option key={session.id} value={session.id}>{session.name}{session.is_current ? ' (Current)' : ''}</option>)}</select><InputError message={errors.academic_session_id} className="mt-1" /></div>
                    <div><label className="mb-1.5 block text-sm font-medium">{lang === 'ur' ? 'مقرر کردہ استاد' : 'Assigned teacher'}</label><select className="h-10 w-full rounded-md border border-input bg-background px-3 text-sm" disabled={!data.class_id} {...field('assigned_teacher_id')}><option value="">No teacher assigned</option>{teachers.filter((teacher) => teacher.class_ids.includes(Number(data.class_id))).map((teacher) => <option key={teacher.id} value={teacher.id}>{teacher.name}</option>)}</select><InputError message={errors.assigned_teacher_id} className="mt-1" /></div>
                    {selectedClass && <p className="text-sm text-muted-foreground sm:col-span-2 lg:col-span-3">Class capacity: {selectedClass.capacity === null ? 'Unlimited' : `${selectedClass.active_students_count} / ${selectedClass.capacity} active students`}{selectedSection && selectedSection.capacity !== null ? ` · Section capacity: ${selectedSection.capacity}` : ''}</p>}
                    {canOverrideCapacity && <label className="flex items-start gap-2 text-sm sm:col-span-2 lg:col-span-3"><input type="checkbox" name="capacity_override" value="1" checked={data.capacity_override === '1'} onChange={(event) => changeField('capacity_override', event.target.checked ? '1' : '0')} className="mt-0.5 accent-brand" /><span><span className="block font-medium">Allow capacity override</span><span className="text-xs text-muted-foreground">Only a madrasa administrator can authorize enrollment beyond class or section capacity.</span><InputError message={errors.capacity_override} className="mt-1" /></span></label>}
                    <div><label className="mb-1.5 block text-sm font-medium">{copy.department}</label><select name="study_program" className="h-10 w-full rounded-md border border-input bg-background px-3 text-sm" value={data.study_program} onChange={(event) => changeField('study_program', event.target.value)}><option value="">{lang === 'ur' ? 'منتخب کریں' : 'Select program'}</option>{studyPrograms.map((program) => <option key={program} value={program}>{program}</option>)}</select></div>
                    {(data.study_program === otherProgram || (lang === 'ur' && data.study_program.startsWith(otherProgram))) && <div><label className="mb-1.5 block text-sm font-medium">{lang === 'ur' ? 'دیگر شعبہ' : 'Other department'}</label><Input maxLength={100} {...field('department')} /></div>}
                    <div><label className="mb-1.5 block text-sm font-medium">{copy.previousSchool}</label><Input maxLength={150} {...field('previous_school')} /></div>
                    <div><label className="mb-1.5 block text-sm font-medium">{copy.previousClass}</label><Input maxLength={100} {...field('previous_class')} /></div>
                    <div><label className="mb-1.5 block text-sm font-medium">{copy.qualification}</label><Input maxLength={150} {...field('academic_qualification')} /></div>
                    <div><label className="mb-1.5 block text-sm font-medium">{lang === 'ur' ? 'ماہانہ فیس' : 'Monthly fee'}</label><Input type="number" min="0" step="0.01" {...field('monthly_fee')} /><InputError message={errors.monthly_fee} className="mt-1" /></div>
                    <div><label className="mb-1.5 block text-sm font-medium">{copy.admissionNumber}</label><Input readOnly value={admissionNumber || 'Generated when saved'} /></div>
                </div>
            </section>
            <section className="space-y-4 rounded-xl border border-border bg-card p-4 sm:p-5">
                <div>
                    <h3 className="font-semibold text-foreground">{copy.section6}</h3>
                    <p className="text-sm text-muted-foreground" dir="auto">{lang === 'ur'
                        ? 'میں تصدیق کرتا/کرتی ہوں کہ اس فارم میں دی گئی معلومات درست ہیں۔'
                        : "I confirm that the information provided in this form is correct."}</p>
                </div>
                <label className="flex items-start gap-2 text-sm"><input type="checkbox" name="parent_declaration_accepted" value="1" required className="mt-1 accent-brand" checked={data.parent_declaration_accepted === '1'} onChange={(event) => changeField('parent_declaration_accepted', event.target.checked ? '1' : '0')} />{lang === 'ur' ? 'میں اس اقرار نامہ سے متفق ہوں' : 'I agree with this declaration'} *</label>
                <InputError message={errors.parent_declaration_accepted} />
                <div className="grid gap-4 sm:grid-cols-2">
                    <div><label className="mb-1.5 block text-sm font-medium">{lang === 'ur' ? 'والد / سرپرست کے دستخط (نام)' : 'Parent signature (name)'}</label><Input maxLength={100} {...field('parent_signature_name')} /></div>
                    <div><label className="mb-1.5 block text-sm font-medium">{lang === 'ur' ? 'اقرار نامہ کی تاریخ' : 'Declaration date'}</label><Input type="date" {...field('declaration_date')} /></div>
                </div>
            </section>
        </div>
    );
}

// ─── Page ─────────────────────────────────────────────────────────────────────

function StudentsDesktop({
    students,
    classes,
    academicSessions,
    currentAcademicSessionId,
    admissionReady,
    branches,
    sections,
    teachers,
    overview,
    filters,
    canManageStudents,
    canOverrideCapacity,
    admissionStudent,
}: Props) {
    const { url } = usePage();
    const admissionMode = new URL(url, typeof window === 'undefined' ? 'http://localhost' : window.location.origin).pathname === '/admin/admission';
    const { locale } = useAppLocale();
    const { t } = useTranslation();
    const admissionLang: AdmissionLang = locale;
    const { state: sidebarState } = useSidebar();
    const isMobile = useIsMobile();
    // Dialog content is portaled to document.body, outside the sidebar CSS variable scope.
    const admissionLeft = isMobile ? '0px' : sidebarState === 'collapsed' ? '3rem' : '16rem';
    // Add form state
    const [showAdd, setShowAdd] = useState(admissionMode);
    const [addData, setAddData] = useState<StudentFormData>(() =>
        admissionStudent ?? (admissionMode ? { ...emptyForm, create_student_account: '0' } : emptyForm),
    );
    const [addErrors, setAddErrors] = useState<FormErrors>({});
    const [addProcessing, setAddProcessing] = useState(false);
    const [addPhoto, setAddPhoto] = useState<File | null>(null);

    useEffect(() => {
        if (admissionMode) {
            if (admissionStudent) {
                const { id: _studentId, ...studentData } = admissionStudent;
                setAddData({ ...emptyForm, ...studentData, create_student_account: '0' });
                setAddErrors({});
                setShowAdd(true);
            } else {
                openAdd();
            }
        } else {
            setShowAdd(false);
        }
    }, [admissionMode, admissionStudent?.id]);

    // Edit state — keyed by student id
    const [editingId, setEditingId] = useState<number | null>(null);
    const [editData, setEditData] = useState<StudentFormData>(emptyForm);
    const [editErrors, setEditErrors] = useState<FormErrors>({});
    const [editProcessing, setEditProcessing] = useState(false);

    // Filter state (controlled locally, applied on change)
    const [search, setSearch] = useState(filters.search ?? '');
    const [classId, setClassId] = useState(filters.class_id ?? '');
    const [branchId, setBranchId] = useState(filters.branch_id ?? '');
    const [sectionId, setSectionId] = useState(filters.section_id ?? '');
    const [sessionId, setSessionId] = useState(filters.academic_session_id ?? '');
    const [status, setStatus] = useState(filters.status ?? '');
    const [trashed, setTrashed] = useState(filters.trashed ?? '0');
    const [selectedIds, setSelectedIds] = useState<number[]>([]);
    const [bulkDialogOpen, setBulkDialogOpen] = useState(false);
    const [bulkForm, setBulkForm] = useState<BulkPromotionForm>({
        class_id: '',
        academic_session_id: '',
        section_id: '',
        started_at: '',
        capacity_override: false,
    });
    const [bulkErrors, setBulkErrors] = useState<Record<string, string>>({});
    const [bulkProcessing, setBulkProcessing] = useState(false);
    const [credentialFlash, setCredentialFlash] = useState<{ student: string; emails: string[]; failed: string[] } | null>(null);

    useEffect(() => router.on('flash', (event) => {
        const data = (event as CustomEvent).detail?.flash?.admissionAccountSetupSent;
        if (data) setCredentialFlash(data);
    }), []);

    // ── Filter helpers ──────────────────────────────────────────────────────

    function applyFilters(overrides: Partial<Filters> = {}) {
        const params: Filters = {
            search: search || undefined,
            class_id: classId || undefined,
            branch_id: branchId || undefined,
            section_id: sectionId || undefined,
            academic_session_id: sessionId || undefined,
            status: status || undefined,
            trashed: trashed === '1' ? '1' : undefined,
            ...overrides,
        };
        // Remove empty keys
        const clean: Record<string, string> = {};
        Object.entries(params).forEach(([k, v]) => {
            if (v !== undefined && v !== '') clean[k] = v;
        });
        router.get(index['/admin/students'].url(), clean, { preserveState: true, replace: true });
    }

    function handleSearchChange(e: React.ChangeEvent<HTMLInputElement>) {
        setSearch(e.target.value);
    }

    function handleSearchKey(e: React.KeyboardEvent<HTMLInputElement>) {
        if (e.key === 'Enter') applyFilters({ search: search || undefined });
    }

    function handleClassChange(e: React.ChangeEvent<HTMLSelectElement>) {
        const val = e.target.value;
        setClassId(val);
        applyFilters({ class_id: val || undefined });
    }

    function selectClass(id: string) {
        setClassId(id);
        applyFilters({ class_id: id || undefined });
    }

    function handleStatusChange(e: React.ChangeEvent<HTMLSelectElement>) {
        const val = e.target.value;
        setStatus(val);
        applyFilters({ status: val || undefined });
    }

    function clearFilters() {
        setSearch('');
        setClassId('');
        setBranchId('');
        setSectionId('');
        setSessionId('');
        setStatus('');
        setTrashed('0');
        router.get(index['/admin/students'].url(), {}, { preserveState: true, replace: true });
    }

    function toggleSelected(id: number) {
        setSelectedIds((ids) =>
            ids.includes(id)
                ? ids.filter((selectedId) => selectedId !== id)
                : [...ids, id],
        );
    }

    function openBulkPromotion() {
        if (selectedIds.length === 0) return;
        const session = academicSessions.find((item) => item.id === currentAcademicSessionId);
        const targetClass = classes.find((item) =>
            item.is_active &&
            (item.academic_session_ids.length === 0 ||
                item.academic_session_ids.includes(session?.id ?? -1)),
        );
        setBulkForm({
            class_id: targetClass ? String(targetClass.id) : '',
            academic_session_id: targetClass && session ? String(session.id) : '',
            section_id: '',
            started_at: '',
            capacity_override: false,
        });
        setBulkErrors({});
        setBulkDialogOpen(true);
    }

    function submitBulkPromotion(event: React.FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (selectedIds.length === 0) return;
        setBulkProcessing(true);
        router.post(
            bulkPromote.url(),
            {
                student_ids: selectedIds,
                ...bulkForm,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setSelectedIds([]);
                    setBulkDialogOpen(false);
                    toast.success('Bulk promotion completed. Already-enrolled students are skipped.');
                },
                onError: (validation: Record<string, string>) =>
                    setBulkErrors(validation),
                onFinish: () => setBulkProcessing(false),
            },
        );
    }

    const bulkTargetClass = classes.find((item) => String(item.id) === bulkForm.class_id);
    const bulkTargetSection = sections.find((item) => String(item.id) === bulkForm.section_id);
    const bulkSessions = academicSessions.filter((session) =>
        !bulkTargetClass ||
        bulkTargetClass.academic_session_ids.length === 0 ||
        bulkTargetClass.academic_session_ids.includes(session.id),
    );
    const bulkSections = sections.filter((section) =>
        section.class_id === Number(bulkForm.class_id),
    );
    const targetAtCapacity =
        (bulkTargetClass !== undefined &&
            bulkTargetClass.capacity !== null &&
            bulkTargetClass.active_students_count + selectedIds.length > bulkTargetClass.capacity) ||
        (bulkTargetSection !== undefined &&
            bulkTargetSection.capacity !== null &&
            bulkTargetSection.active_students_count + selectedIds.length > bulkTargetSection.capacity);

    const hasFilters = search || classId || branchId || sectionId || sessionId || status || trashed === '1';

    const groupedStudents = new Map<number | null, Student[]>();
    students.data.forEach((student) => {
        const key = student.class?.id ?? null;
        groupedStudents.set(key, [
            ...(groupedStudents.get(key) ?? []),
            student,
        ]);
    });

    const studentGroups: Array<{
        id: number | string;
        name: string;
        students: Student[];
    }> = [];

    classes.forEach((classOption) => {
        const classStudents = groupedStudents.get(classOption.id);
        if (classStudents?.length) {
            studentGroups.push({
                id: classOption.id,
                name: classOption.name,
                students: classStudents,
            });
        }
    });

    const unassignedStudents = groupedStudents.get(null);
    if (unassignedStudents?.length) {
        studentGroups.push({
            id: 'unassigned',
            name: 'Unassigned',
            students: unassignedStudents,
        });
    }

    // ── Add form ────────────────────────────────────────────────────────────

    function openAdd() {
        // Pre-select the class being browsed: the most likely target.
        const selectedClass = classes.find((item) => String(item.id) === classId);
        const branch = branches.length === 1 ? String(branches[0].id) : '';
        const eligibleSections = sections.filter((section) => String(section.class_id) === classId && (!section.branch_id || String(section.branch_id) === branch));
        const today = new Date();
        const todayIso = `${today.getFullYear()}-${String(today.getMonth() + 1).padStart(2, '0')}-${String(today.getDate()).padStart(2, '0')}`;
        setAddData({ ...emptyForm, admission_date: todayIso, declaration_date: todayIso, create_student_account: admissionMode ? '0' : emptyForm.create_student_account, requested_class: selectedClass?.name ?? '', class_id: classId, branch_id: branch, roll_number: '', academic_session_id: currentAcademicSessionId ? String(currentAcademicSessionId) : '', session: '', section_id: eligibleSections.length === 1 ? String(eligibleSections[0].id) : '' });
        setAddErrors({});
        setShowAdd(true);
    }

    function closeAdd() {
        setShowAdd(false);
        setAddData(emptyForm);
        setAddPhoto(null);
        setAddErrors({});
    }

    function handleAddField(key: keyof StudentFormData, value: string) {
        setAddData((prev) => ({ ...prev, [key]: value }));
    }

    function submitAdd(e: React.FormEvent) {
        e.preventDefault();
        setAddProcessing(true);
        const payload = new FormData();
        const formData = admissionMode
            ? { ...addData, create_student_account: '0' }
            : addData;
        Object.entries(formData).forEach(([key, value]) => payload.append(key, value));
        if (admissionMode) payload.append('admission_mode', '1');
        if (addPhoto) payload.append('photo', addPhoto);
        if (admissionStudent) payload.append('_method', 'patch');
        router.post(admissionStudent ? update.url({ student: admissionStudent.id }) : store.url(), payload, {
            preserveScroll: true,
            onSuccess: () => {
                const name = addData.name.trim();
                closeAdd();
                toast.success(admissionStudent ? `${name || 'Student'} admission updated.` : `${name || 'Student'} added successfully.`);
            },
            onError: (errs) => setAddErrors(errs as FormErrors),
            onFinish: () => setAddProcessing(false),
        });
    }

    // ── Edit form ───────────────────────────────────────────────────────────

    function startEdit(student: Student) {
        router.visit(`/admin/students/${student.id}/edit`);
    }

    function cancelEdit() {
        setEditingId(null);
        setEditErrors({});
    }

    function handleEditField(key: keyof StudentFormData, value: string) {
        setEditData((prev) => ({ ...prev, [key]: value }));
    }

    function submitEdit(e: React.FormEvent, id: number) {
        e.preventDefault();
        setEditProcessing(true);
        router.patch(
            update.url({ student: id }),
            editData as unknown as Record<string, string>,
            {
                onSuccess: () => {
                    setEditingId(null);
                    setEditErrors({});
                },
                onError: (errs) => setEditErrors(errs as FormErrors),
                onFinish: () => setEditProcessing(false),
            },
        );
    }

    // ── Delete ──────────────────────────────────────────────────────────────

    function deleteStudent(id: number, name: string) {
        if (
            !window.confirm(
                `Archive student "${name}"? You can restore this record later.`,
            )
        )
            return;
        router.delete(destroy.url({ student: id }));
    }

    function restoreStudent(id: number) {
        router.post(restore.url({ student: id }));
    }

    function accountAction(student: Student, account: 'student' | 'parent', action: 'enable' | 'disable' | 'reset') {
        const label = account === 'student' ? 'student' : 'parent';
        if (!window.confirm(action === 'reset' ? `Email a secure password reset link to the ${label}?` : `${action === 'disable' ? 'Disable' : 'Enable'} the ${label} login?`)) return;
        router.post(`/admin/students/${student.id}/account`, { account, action });
    }

    // ── Pagination ──────────────────────────────────────────────────────────

    function goToPage(url: string | null) {
        if (!url) return;
        router.get(url, {}, { preserveState: true, replace: true });
    }

    // ─── Render ──────────────────────────────────────────────────────────────

    return (
        <>
            <Head title={url.split('?')[0] === '/admin/admission' ? 'Admission' : 'Students'} />
            <main className="flex min-h-[calc(100svh-72px)] flex-col gap-5 bg-page p-3 sm:p-5 lg:p-7">
                {/* ── Page header ──────────────────────────────────────────── */}
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div className="flex items-center gap-3">
                        <h1 className="text-xl font-semibold text-brand-ink sm:text-2xl">
                            Students
                        </h1>
                        <div className="flex items-center gap-2 rounded-full bg-brand/10 px-3 py-1 text-sm font-semibold text-brand-ink">
                            <span>{overview.total_students}</span>
                            <span className="text-xs font-medium text-brand-ink/70">
                                · {overview.active_students} active
                            </span>
                        </div>
                    </div>
                    <div className="flex gap-2">
                        {canManageStudents && selectedIds.length > 0 && (
                            <Button
                                type="button"
                                variant="outline"
                                onClick={openBulkPromotion}
                            >
                                Promote {selectedIds.length} selected
                            </Button>
                        )}
                        {canManageStudents && (
                            <Button
                                type="button"
                                onClick={openAdd}
                                className="bg-brand text-white shadow-sm hover:bg-brand-hover"
                            >
                                <PlusCircle
                                    className="size-4"
                                    aria-hidden="true"
                                />
                                Add Student
                            </Button>
                        )}
                    </div>
                </div>

                {/* ── Class overview ──────────────────────────────────────── */}
                <section className="space-y-3">
                    <div className="flex flex-wrap items-end justify-between gap-2">
                        <div>
                            <h2 className="text-sm font-semibold text-brand-ink">
                                Browse by class
                            </h2>
                            <p className="text-xs text-muted-foreground">
                                Choose a class to narrow the student list.
                            </p>
                        </div>
                        <span className="text-xs text-muted-foreground">
                            {classes.length} classes
                        </span>
                    </div>

                    <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-6">
                        {/* Featured "All classes" card spans two columns */}
                        <button
                            type="button"
                            aria-pressed={!classId}
                            onClick={() => selectClass('')}
                            className={`group relative col-span-2 overflow-hidden rounded-2xl bg-gradient-to-br from-brand to-brand-hover p-4 text-left text-white shadow-sm transition-all duration-200 hover:-translate-y-0.5 hover:shadow-lg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand ${
                                !classId
                                    ? 'ring-2 ring-brand ring-offset-2 ring-offset-page'
                                    : ''
                            }`}
                        >
                            <span
                                aria-hidden="true"
                                className="pointer-events-none absolute -top-10 -right-8 size-32 rounded-full bg-white/10"
                            />
                            <span
                                aria-hidden="true"
                                className="pointer-events-none absolute -right-2 -bottom-14 size-28 rounded-full bg-white/5"
                            />
                            <div className="relative flex items-start justify-between gap-3">
                                <div className="flex items-center gap-3">
                                    <span className="flex size-10 items-center justify-center rounded-xl bg-white/15 backdrop-blur-sm">
                                        <UsersRound
                                            className="size-5"
                                            aria-hidden="true"
                                        />
                                    </span>
                                    <div>
                                        <p className="text-sm font-semibold">
                                            All Classes
                                        </p>
                                        <p className="text-xs text-white/75">
                                            {classes.length} classes
                                        </p>
                                    </div>
                                </div>
                                {!classId && (
                                    <span className="flex items-center gap-1 rounded-full bg-white/20 px-2 py-0.5 text-[10px] font-semibold">
                                        <Check
                                            className="size-3"
                                            aria-hidden="true"
                                        />
                                        Viewing
                                    </span>
                                )}
                            </div>
                            <div className="relative mt-4 flex items-end justify-between gap-3">
                                <div>
                                    <p className="text-3xl leading-none font-bold">
                                        {overview.total_students}
                                    </p>
                                    <p className="mt-1 text-xs text-white/75">
                                        total students
                                    </p>
                                </div>
                                <div className="text-right">
                                    <p className="text-lg leading-none font-semibold">
                                        {overview.active_students}
                                    </p>
                                    <p className="mt-1 text-xs text-white/75">
                                        active
                                    </p>
                                </div>
                            </div>
                            <div className="relative mt-3 h-1.5 overflow-hidden rounded-full bg-white/20">
                                <div
                                    className="h-full rounded-full bg-white"
                                    style={{
                                        width: `${overview.total_students > 0 ? Math.round((overview.active_students / overview.total_students) * 100) : 0}%`,
                                    }}
                                />
                            </div>
                        </button>

                        {classes.map((classOption, i) => {
                            const selected = classId === String(classOption.id);
                            const accent = classAccents[i % classAccents.length];
                            const activePct =
                                classOption.students_count > 0
                                    ? Math.round(
                                          (classOption.active_students_count /
                                              classOption.students_count) *
                                              100,
                                      )
                                    : 0;

                            return (
                                <button
                                    key={classOption.id}
                                    type="button"
                                    aria-pressed={selected}
                                    title={classOption.name}
                                    onClick={() =>
                                        selectClass(String(classOption.id))
                                    }
                                    className={`group relative flex flex-col rounded-2xl border bg-card p-3.5 text-left shadow-xs transition-all duration-200 hover:-translate-y-0.5 hover:shadow-md focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand ${
                                        selected
                                            ? 'border-brand ring-2 ring-brand/30'
                                            : 'border-border hover:border-brand/40'
                                    } ${classOption.is_active ? '' : 'opacity-70'}`}
                                >
                                    <div className="flex items-start justify-between gap-2">
                                        <span
                                            className={`flex size-9 shrink-0 items-center justify-center rounded-xl ${accent.tile}`}
                                        >
                                            <GraduationCap
                                                className="size-4.5"
                                                aria-hidden="true"
                                            />
                                        </span>
                                        {selected ? (
                                            <span className="flex size-5 items-center justify-center rounded-full bg-brand text-white">
                                                <Check
                                                    className="size-3"
                                                    aria-hidden="true"
                                                />
                                            </span>
                                        ) : (
                                            !classOption.is_active && (
                                                <span className="rounded-full bg-subtle px-1.5 py-0.5 text-[10px] font-semibold text-muted-foreground">
                                                    Inactive
                                                </span>
                                            )
                                        )}
                                    </div>
                                    <p className="mt-3 line-clamp-1 text-sm font-semibold text-foreground">
                                        <bdi>{classOption.name}</bdi>
                                    </p>
                                    <div className="mt-1 flex items-baseline gap-1.5">
                                        <span className="text-2xl leading-none font-bold text-foreground">
                                            {classOption.students_count}
                                        </span>
                                        <span className="text-xs text-muted-foreground">
                                            students
                                        </span>
                                    </div>
                                    <div className="mt-auto pt-3">
                                        <div className="h-1.5 overflow-hidden rounded-full bg-subtle">
                                            <div
                                                className={`h-full rounded-full ${accent.bar}`}
                                                style={{ width: `${activePct}%` }}
                                            />
                                        </div>
                                        <p className="mt-1.5 text-[11px] text-muted-foreground">
                                            {classOption.active_students_count}{' '}
                                            active · {activePct}%
                                        </p>
                                    </div>
                                </button>
                            );
                        })}
                    </div>
                </section>

                {/* ── Add student modal ─────────────────────────────────────── */}
                <Dialog
                    open={bulkDialogOpen}
                    onOpenChange={(open) => {
                        if (!bulkProcessing) setBulkDialogOpen(open);
                    }}
                >
                    <DialogContent className="rounded-2xl border-border bg-card sm:max-w-xl">
                        <DialogHeader>
                            <DialogTitle>Review bulk promotion</DialogTitle>
                            <DialogDescription>
                                Promote {selectedIds.length} selected students. Students already enrolled in this class and session will be skipped.
                            </DialogDescription>
                        </DialogHeader>
                        <form onSubmit={submitBulkPromotion} className="grid gap-4 sm:grid-cols-2">
                            <label className="grid gap-1.5 text-sm font-medium">
                                Target class
                                <select
                                    required
                                    value={bulkForm.class_id}
                                    onChange={(event) => {
                                        const classId = event.target.value;
                                        const target = classes.find((item) => String(item.id) === classId);
                                        const availableSessions = academicSessions.filter((session) =>
                                            !target ||
                                            target.academic_session_ids.length === 0 ||
                                            target.academic_session_ids.includes(session.id),
                                        );
                                        setBulkForm((current) => ({
                                            ...current,
                                            class_id: classId,
                                            academic_session_id: availableSessions.some((session) => String(session.id) === current.academic_session_id)
                                                ? current.academic_session_id
                                                : '',
                                            section_id: '',
                                        }));
                                        setBulkErrors({});
                                    }}
                                    className="h-10 rounded-md border border-input bg-background px-3 text-sm"
                                >
                                    <option value="">Select class</option>
                                    {classes.filter((item) => item.is_active).map((item) => (
                                        <option key={item.id} value={item.id}>
                                            {item.name} — {item.session} · {item.capacity === null ? 'Unlimited' : `${item.active_students_count}/${item.capacity}`}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={bulkErrors.class_id} />
                            </label>
                            <label className="grid gap-1.5 text-sm font-medium">
                                Academic session
                                <select
                                    required
                                    value={bulkForm.academic_session_id}
                                    onChange={(event) => setBulkForm((current) => ({
                                        ...current,
                                        academic_session_id: event.target.value,
                                    }))}
                                    className="h-10 rounded-md border border-input bg-background px-3 text-sm"
                                >
                                    <option value="">Select session</option>
                                    {bulkSessions.map((session) => (
                                        <option key={session.id} value={session.id}>
                                            {session.name}{session.is_current ? ' (Current)' : ''}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={bulkErrors.academic_session_id} />
                            </label>
                            <label className="grid gap-1.5 text-sm font-medium">
                                Target section
                                <select
                                    value={bulkForm.section_id}
                                    onChange={(event) => setBulkForm((current) => ({
                                        ...current,
                                        section_id: event.target.value,
                                    }))}
                                    className="h-10 rounded-md border border-input bg-background px-3 text-sm"
                                >
                                    <option value="">No section</option>
                                    {bulkSections.map((section) => (
                                        <option key={section.id} value={section.id}>
                                            {section.name} · {section.capacity === null ? 'Unlimited' : `${section.active_students_count}/${section.capacity}`}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={bulkErrors.section_id} />
                            </label>
                            <label className="grid gap-1.5 text-sm font-medium">
                                Starts on
                                <Input
                                    type="date"
                                    value={bulkForm.started_at}
                                    onChange={(event) => setBulkForm((current) => ({
                                        ...current,
                                        started_at: event.target.value,
                                    }))}
                                />
                                <InputError message={bulkErrors.started_at} />
                            </label>
                            {targetAtCapacity && !canOverrideCapacity && (
                                <p className="rounded-lg bg-warning-soft p-3 text-sm text-warning-ink sm:col-span-2">
                                    The selected class or section is at capacity. Ask a madrasa administrator to authorize an override.
                                </p>
                            )}
                            {targetAtCapacity && canOverrideCapacity && (
                                <label className="flex items-start gap-2 text-sm sm:col-span-2">
                                    <input
                                        type="checkbox"
                                        checked={bulkForm.capacity_override}
                                        onChange={(event) => setBulkForm((current) => ({
                                            ...current,
                                            capacity_override: event.target.checked,
                                        }))}
                                        className="mt-0.5 accent-brand"
                                    />
                                    <span>Authorize promotion beyond the selected capacity.</span>
                                </label>
                            )}
                            <InputError message={bulkErrors.student_ids} className="sm:col-span-2" />
                            <DialogFooter className="gap-2 sm:col-span-2">
                                <Button
                                    type="button"
                                    variant="outline"
                                    disabled={bulkProcessing}
                                    onClick={() => setBulkDialogOpen(false)}
                                >
                                    Cancel
                                </Button>
                                <Button
                                    type="submit"
                                    disabled={
                                        bulkProcessing ||
                                        !bulkForm.class_id ||
                                        !bulkForm.academic_session_id ||
                                        (targetAtCapacity && !canOverrideCapacity)
                                    }
                                    className="bg-brand text-white hover:bg-brand-hover"
                                >
                                    {bulkProcessing ? 'Promoting…' : `Promote ${selectedIds.length} students`}
                                </Button>
                            </DialogFooter>
                        </form>
                    </DialogContent>
                </Dialog>

                {canManageStudents && (
                    <Dialog
                        open={showAdd}
                        modal
                        onOpenChange={(open) => {
                            if (open) openAdd();
                            else if (admissionMode) return;
                            else closeAdd();
                        }}
                    >
                        <DialogContent className={admissionMode
                            ? 'fixed inset-0 left-0 top-0 z-50 h-[100dvh] w-screen max-w-none translate-x-0 translate-y-0 gap-6 overflow-y-auto rounded-none border-0 bg-background p-4 shadow-none sm:max-w-none sm:p-6 [&>button]:hidden'
                            : 'flex h-[min(90dvh,60rem)] max-h-[calc(100dvh-1rem)] w-[calc(100%-1rem)] max-w-5xl flex-col gap-0 overflow-hidden rounded-2xl border-border bg-card p-0 shadow-2xl sm:w-[calc(100%-2rem)]'}
                            hideOverlay={admissionMode}
                            style={admissionMode ? {
                                top: '62px',
                                left: admissionLeft,
                                right: 'auto',
                                bottom: 'auto',
                                width: isMobile ? '100vw' : `calc(100vw - ${admissionLeft})`,
                                height: 'calc(100dvh - 62px)',
                                maxWidth: 'none',
                                transform: 'none',
                            } : undefined}>
                            <DialogHeader className={admissionMode
                                ? 'w-full border-b border-border pb-4 text-left'
                                : 'shrink-0 flex-row items-center gap-3 space-y-0 border-b border-border px-4 py-4 pr-12 text-left sm:px-6'}>
                                {!admissionMode && <span className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-brand/10 text-brand-ink"><UserPlus className="size-5" aria-hidden="true" /></span>}
                                <div className="space-y-1">
                                    <DialogTitle className="text-foreground">{admissionMode ? admissionCopy[admissionLang].title : admissionStudent ? 'Edit Student Admission' : 'Add New Student'}</DialogTitle>
                                    <DialogDescription>{admissionMode ? 'Enter the student and guardian details below. Fields marked with * are required.' : "Enter the student's details and class placement."}</DialogDescription>
                                </div>
                            </DialogHeader>
                            {!admissionMode || admissionReady ? <form lang={admissionLang} dir={admissionLang === 'en' ? 'ltr' : 'rtl'} className={admissionMode ? 'flex w-full flex-col gap-5 pb-8' : 'flex min-h-0 flex-1 flex-col overflow-hidden'} onSubmit={submitAdd}>
                                <div className={admissionMode ? 'space-y-5' : 'min-h-0 flex-1 overflow-y-auto overscroll-contain'}>
                                    <div className={admissionMode ? 'space-y-5' : 'space-y-5 px-4 py-4 sm:px-6 sm:py-5'}>
                                        {admissionMode ? (
                                            <StudentFormFields
                                                data={addData}
                                                errors={addErrors}
                                                classes={classes}
                                                academicSessions={academicSessions}
                                                currentAcademicSessionId={currentAcademicSessionId}
                                                canOverrideCapacity={canOverrideCapacity}
                                                branches={branches}
                                                sections={sections}
                                                teachers={teachers}
                                                onChange={handleAddField}
                                                photoFile={addPhoto}
                                                onPhotoSelect={setAddPhoto}
                                                admissionNumber={admissionStudent?.admission_number}
                                                className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3"
                                                lang={admissionLang}
                                            />
                                        ) : (
                                            <QuickStudentFormFields
                                                data={addData}
                                                errors={addErrors}
                                                classes={classes}
                                                branches={branches}
                                                sections={sections}
                                                teachers={teachers}
                                                onChange={handleAddField}
                                            />
                                        )}
                                        {!admissionMode && <section className="rounded-xl border border-border bg-muted/40 p-4 sm:p-5">
                                            <div>
                                                <h3 className="font-semibold text-foreground">Portal access</h3>
                                                <p className="text-sm text-muted-foreground">Optional sign-in accounts for the student and parent.</p>
                                            </div>
                                            <div className="mt-3 space-y-4 text-sm">
                                                <label className="flex items-start gap-3"><input type="checkbox" className="mt-1" checked={addData.create_student_account === '1'} onChange={(e) => handleAddField('create_student_account', e.target.checked ? '1' : '0')} /><span><span className="block font-medium">Create student portal login</span><span className="text-xs text-foreground-tertiary">The student&apos;s email and temporary password will be sent by email.</span></span></label>
                                                {addData.create_student_account === '1' && <div><label className="mb-1.5 block text-sm font-medium">Student email <span className="text-destructive">*</span></label><Input type="email" required readOnly={Boolean(admissionStudent)} value={addData.email} onChange={(e) => handleAddField('email', e.target.value)} /><InputError message={addErrors.email} className="mt-1" /></div>}
                                                <div className="space-y-3">
                                                    <label className="flex items-start gap-3"><input type="checkbox" className="mt-1" checked={addData.create_parent_account === '1'} onChange={(e) => handleAddField('create_parent_account', e.target.checked ? '1' : '0')} /><span><span className="block font-medium">Create parent login</span><span className="text-xs text-foreground-tertiary">A unique guardian email is required. Existing parent accounts can be linked.</span></span></label>
                                                    {addData.create_parent_account === '1' && <div><label className="mb-1.5 block text-sm font-medium">Guardian email <span className="text-destructive">*</span></label><Input type="email" required maxLength={150} value={addData.guardian_email} onChange={(e) => handleAddField('guardian_email', e.target.value)} /><InputError message={addErrors.guardian_email} className="mt-1" /></div>}
                                                    <InputError message={addErrors.create_parent_account} />
                                                </div>
                                            </div>
                                        </section>}
                                    </div>
                                </div>
                                <DialogFooter className={admissionMode ? 'gap-2 border-t border-border pt-4 sm:flex-row' : 'shrink-0 gap-2 border-t border-border bg-muted px-4 py-3 sm:flex-row sm:px-6 sm:py-4'}>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() => admissionMode ? router.visit('/admin/students') : closeAdd()}
                                        disabled={addProcessing}
                                        className={admissionMode ? undefined : 'w-full sm:w-auto'}
                                    >
                                        {admissionCopy[admissionLang].cancel}
                                    </Button>
                                    <Button
                                        type="submit"
                                        disabled={addProcessing}
                                        className={`bg-brand text-white hover:bg-brand-hover ${admissionMode ? '' : 'w-full sm:w-auto'}`}
                                    >
                                        {addProcessing ? (
                                            <Loader2
                                                className="size-4 animate-spin"
                                                aria-hidden="true"
                                            />
                                        ) : (
                                            <Check
                                                className="size-4"
                                                aria-hidden="true"
                                            />
                                        )}
                                        {addProcessing
                                            ? (admissionLang === 'ur' ? 'محفوظ ہو رہا ہے…' : 'Saving…')
                                            : admissionMode
                                                ? admissionCopy[admissionLang].save
                                                : admissionStudent ? 'Save Changes' : 'Save Student'}
                                    </Button>
                                </DialogFooter>
                            </form> : <section className="w-full space-y-4 rounded-xl border border-border bg-card p-6" lang={admissionLang} dir={admissionLang === 'en' ? 'ltr' : 'rtl'}>
                                <h2 className="text-lg font-semibold">{t('admission.setupRequired')}</h2>
                                <p className="text-sm text-muted-foreground">{t(currentAcademicSessionId ? 'admission.classSetupRequired' : 'admission.sessionSetupRequired')}</p>
                                <div className="flex flex-wrap gap-3">
                                    <Button asChild variant="outline"><Link href="/admin/academic-sessions">{t('admission.setupSessions')}</Link></Button>
                                    <Button asChild><Link href="/admin/classes">{t('admission.setupClasses')}</Link></Button>
                                </div>
                            </section>}
                        </DialogContent>
                    </Dialog>
                )}

                <Dialog open={credentialFlash !== null} onOpenChange={(open) => !open && setCredentialFlash(null)}>
                    <DialogContent className="rounded-2xl border-border bg-card sm:max-w-lg">
                        <DialogHeader><DialogTitle>Portal credentials email</DialogTitle><DialogDescription>The account holder receives the email address and temporary password.</DialogDescription></DialogHeader>
                        <div className="space-y-3">
                            <p className="text-sm">Admission completed for <strong>{credentialFlash?.student}</strong>.</p>
                            {credentialFlash?.emails.map((email) => <div key={email} className="rounded-lg border border-border p-4 text-sm"><p className="font-semibold">Portal credentials email sent</p><p className="mt-2">The email address and temporary password were sent to <code>{email}</code>. The account holder must change the password after first login.</p></div>)}
                            {credentialFlash?.failed.map((email) => <div key={email} className="rounded-lg border border-amber-300 p-4 text-sm"><p className="font-semibold">Email not sent</p><p className="mt-2">We could not send the portal credentials to <code>{email}</code>. Check SMTP mail settings and resend or use account reset.</p></div>)}
                        </div>
                        <DialogFooter><Button type="button" onClick={() => setCredentialFlash(null)}>Done</Button></DialogFooter>
                    </DialogContent>
                </Dialog>

                {/* ── Filter bar ───────────────────────────────────────────── */}
                <div className="flex flex-wrap gap-3">
                    {/* Search */}
                    <div className="relative min-w-48 flex-1">
                        <Search
                            className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-foreground-faint"
                            aria-hidden="true"
                        />
                        <Input
                            type="search"
                            placeholder="Search name, roll no. or father"
                            value={search}
                            onChange={handleSearchChange}
                            onKeyDown={handleSearchKey}
                            className="pl-9"
                        />
                    </div>

                    {/* Class filter */}
                    <select
                        value={classId}
                        onChange={handleClassChange}
                        aria-label="Filter by class"
                        className="h-9 rounded-md border border-input bg-background px-3 text-sm shadow-xs"
                    >
                        <option value="">All Classes</option>
                        {classes.map((c) => (
                            <option key={c.id} value={c.id}>
                                {c.name}
                                {c.is_active ? '' : ' (Inactive)'}
                            </option>
                        ))}
                    </select>

                    <select value={sectionId} onChange={(event) => { setSectionId(event.target.value); applyFilters({ section_id: event.target.value || undefined }); }} aria-label="Filter by section" className="h-9 rounded-md border border-input bg-background px-3 text-sm shadow-xs">
                        <option value="">All Sections</option>{sections.filter((section) => !classId || section.class_id.toString() === classId).map((section) => <option key={section.id} value={section.id}>{section.name}</option>)}
                    </select>
                    <select value={sessionId} onChange={(event) => { setSessionId(event.target.value); applyFilters({ academic_session_id: event.target.value || undefined }); }} aria-label="Filter by academic session" className="h-9 rounded-md border border-input bg-background px-3 text-sm shadow-xs">
                        <option value="">All Sessions</option>{academicSessions.map((session) => <option key={session.id} value={session.id}>{session.name}</option>)}
                    </select>
                    <select value={branchId} onChange={(event) => { setBranchId(event.target.value); applyFilters({ branch_id: event.target.value || undefined }); }} aria-label="Filter by branch" className="h-9 rounded-md border border-input bg-background px-3 text-sm shadow-xs">
                        <option value="">All Branches</option>{branches.map((branch) => <option key={branch.id} value={branch.id}>{branch.name}</option>)}
                    </select>

                    {/* Status filter */}
                    <select
                        value={status}
                        onChange={handleStatusChange}
                        aria-label="Filter by status"
                        className="h-9 rounded-md border border-input bg-background px-3 text-sm shadow-xs"
                    >
                        <option value="">All Statuses</option>
                        <option value="active">Active</option>
                        <option value="pending_admission">
                            Pending Admission
                        </option>
                        <option value="inactive">Inactive</option>
                        <option value="suspended">Suspended</option>
                        <option value="transferred">Transferred</option>
                        <option value="graduated">Graduated</option>
                        <option value="dropped">Dropped</option>
                        <option value="withdrawn">Withdrawn</option>
                    </select>

                    <label className="flex h-9 items-center gap-2 rounded-md border border-input px-3 text-sm">
                        <input
                            type="checkbox"
                            checked={trashed === '1'}
                            onChange={(event) => {
                                const value = event.target.checked ? '1' : '0';
                                setTrashed(value);
                                applyFilters({
                                    trashed: value === '1' ? '1' : undefined,
                                });
                            }}
                        />
                        Archived
                    </label>

                    {/* Clear filters */}
                    {hasFilters && (
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={clearFilters}
                            className="h-9"
                        >
                            <X className="size-4" aria-hidden="true" />
                            Clear
                        </Button>
                    )}

                    {/* Search button */}
                    <Button
                        type="button"
                        size="sm"
                        onClick={() => applyFilters()}
                        className="h-9 bg-brand text-white hover:bg-brand-hover"
                    >
                        <Search className="size-4" aria-hidden="true" />
                        Search
                    </Button>
                </div>

                {/* ── Students table ───────────────────────────────────────── */}
                <div className="rounded-2xl border border-border/80 bg-card shadow-[0_2px_12px_rgba(15,23,42,0.03)]">
                    <div className="flex flex-wrap items-center justify-between gap-2 border-b border-border-subtle px-5 py-3.5">
                        <div>
                            <h2 className="text-sm font-semibold text-brand-ink">
                                Student records
                            </h2>
                            <p className="text-xs text-muted-foreground">
                                Showing {students.data.length} of{' '}
                                {students.total} matching students
                            </p>
                        </div>
                        {classId && (
                            <span className="rounded-full bg-brand/10 px-2.5 py-1 text-xs font-semibold text-brand-ink">
                                {classes.find(
                                    (classOption) =>
                                        String(classOption.id) === classId,
                                )?.name ?? 'Selected class'}
                            </span>
                        )}
                    </div>
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead>
                                <tr className="border-b border-border-subtle bg-muted text-left text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                    <th className="w-10 px-3 py-3">
                                        <span className="sr-only">Select</span>
                                    </th>
                                    <th className="px-5 py-3">Roll #</th>
                                    <th className="px-4 py-3">Name</th>
                                    <th className="hidden px-4 py-3 md:table-cell">
                                        Father
                                    </th>
                                    <th className="px-4 py-3">Status</th>
                                    <th className="hidden px-4 py-3 lg:table-cell">
                                        Admitted
                                    </th>
                                    <th className="px-4 py-3 text-right">
                                        Actions
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-border-subtle">
                                {studentGroups.length === 0 ? (
                                    <tr>
                                        <td colSpan={7} className="px-5 py-6">
                                            <EmptyState
                                                icon={UsersRound}
                                                title="No students found"
                                                description={
                                                    hasFilters
                                                        ? 'Try clearing the active filters or add a new student.'
                                                        : 'Add your first student to start managing admissions.'
                                                }
                                                action={
                                                    hasFilters ? (
                                                        <Button
                                                            type="button"
                                                            variant="outline"
                                                            size="sm"
                                                            onClick={
                                                                clearFilters
                                                            }
                                                        >
                                                            Clear filters
                                                        </Button>
                                                    ) : undefined
                                                }
                                            />
                                        </td>
                                    </tr>
                                ) : (
                                    studentGroups.map((group) => (
                                        <React.Fragment
                                            key={`group-${group.id}`}
                                        >
                                            <tr className="bg-brand/[0.04]">
                                                <th
                                                    scope="rowgroup"
                                                    colSpan={7}
                                                    className="border-y border-brand/10 px-5 py-2.5 text-left"
                                                >
                                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                                        <span className="font-semibold text-brand-ink">
                                                            {group.name}
                                                        </span>
                                                        <span className="text-xs font-medium text-muted-foreground">
                                                            {
                                                                group.students
                                                                    .length
                                                            }{' '}
                                                            shown on this page
                                                        </span>
                                                    </div>
                                                </th>
                                            </tr>
                                            {group.students.map((student) => (
                                                <React.Fragment
                                                    key={student.id}
                                                >
                                                    <tr
                                                        className={`transition-colors hover:bg-muted/60 ${editingId === student.id ? 'bg-success-soft/40' : ''}`}
                                                    >
                                                        <td className="w-10 px-3 py-3">
                                                            {canManageStudents && (
                                                                <input
                                                                    type="checkbox"
                                                                    checked={selectedIds.includes(
                                                                        student.id,
                                                                    )}
                                                                    disabled={
                                                                        student.status !== 'active' ||
                                                                        trashed === '1'
                                                                    }
                                                                    onChange={() =>
                                                                        toggleSelected(
                                                                            student.id,
                                                                        )
                                                                    }
                                                                    aria-label={`Select ${student.name}`}
                                                                />
                                                            )}
                                                        </td>
                                                        <td className="px-5 py-3 font-mono text-xs text-muted-foreground">
                                                            {student.admission_number ??
                                                                student.roll_number ??
                                                                '—'}
                                                        </td>
                                                        <td className="px-4 py-3 font-medium text-brand-ink">
                                                            <div className="flex items-center gap-3">
                                                                {/* Student photo / avatar */}
                                                                <div className="shrink-0">
                                                                    {student.photo_url ? (
                                                                        <img
                                                                            src={student.photo_url}
                                                                            alt={student.name}
                                                                            className="size-9 rounded-full border border-border object-cover"
                                                                            onError={(e) => {
                                                                                const target = e.currentTarget as HTMLImageElement;
                                                                                target.style.display = 'none';
                                                                                const next = target.nextElementSibling as HTMLElement | null;
                                                                                if (next) next.style.display = 'flex';
                                                                            }}
                                                                        />
                                                                    ) : null}
                                                                    <span
                                                                        aria-hidden="true"
                                                                        className="size-9 items-center justify-center rounded-full border border-border bg-muted text-sm font-semibold text-muted-foreground uppercase"
                                                                        style={{ display: student.photo_url ? 'none' : 'flex' }}
                                                                    >
                                                                        {student.name.charAt(0)}
                                                                    </span>
                                                                </div>
                                                                <div>
                                                                    <Link
                                                                        href={show.url({
                                                                            student: student.id,
                                                                        })}
                                                                        className="font-semibold hover:underline"
                                                                    >
                                                                        {student.name}
                                                                    </Link>
                                                                    <div className="mt-1 flex flex-wrap gap-1.5 text-[10px] font-medium">
                                                                        <span className={`rounded-full px-2 py-0.5 ${student.student_login?.active ? 'bg-success-soft text-success-ink' : 'bg-subtle text-foreground-tertiary'}`}>Student login {student.student_login ? (student.student_login.active ? 'active' : 'disabled') : 'not created'}</span>
                                                                        <span className={`rounded-full px-2 py-0.5 ${student.parent_login?.active ? 'bg-success-soft text-success-ink' : 'bg-subtle text-foreground-tertiary'}`}>Parent login {student.parent_login ? (student.parent_login.active ? 'active' : 'disabled') : 'not created'}</span>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </td>
                                                        <td className="hidden px-4 py-3 text-muted-foreground md:table-cell">
                                                            {student.father_name ??
                                                                '—'}
                                                        </td>
                                                        <td className="px-4 py-3">
                                                            <span
                                                                className={`rounded-full px-2.5 py-0.5 text-xs font-semibold capitalize ${statusBadge[student.status] ?? 'bg-subtle text-foreground-tertiary'}`}
                                                            >
                                                                {student.status}
                                                            </span>
                                                        </td>
                                                        <td className="hidden px-4 py-3 text-muted-foreground lg:table-cell">
                                                            {shortDate(
                                                                student.admitted_at,
                                                            )}
                                                        </td>
                                                        <td className="px-4 py-3">
                                                            <div className="flex items-center justify-end gap-2">
                                                                {canManageStudents && (
                                                                    <>
                                                                        {student.student_login && <><Button type="button" size="sm" variant="outline" onClick={() => accountAction(student, 'student', 'reset')}>Email student password link</Button><Button type="button" size="sm" variant="ghost" onClick={() => accountAction(student, 'student', student.student_login?.active ? 'disable' : 'enable')}>{student.student_login.active ? 'Disable' : 'Enable'}</Button></>}
                                                                        {student.parent_login && <><Button type="button" size="sm" variant="outline" onClick={() => accountAction(student, 'parent', 'reset')}>Email parent password link</Button><Button type="button" size="sm" variant="ghost" onClick={() => accountAction(student, 'parent', student.parent_login?.active ? 'disable' : 'enable')}>{student.parent_login.active ? 'Disable' : 'Enable'}</Button></>}
                                                                        {editingId ===
                                                                        student.id ? (
                                                                            <Button
                                                                                type="button"
                                                                                size="sm"
                                                                                variant="outline"
                                                                                onClick={
                                                                                    cancelEdit
                                                                                }
                                                                            >
                                                                                <X
                                                                                    className="size-3.5"
                                                                                    aria-hidden="true"
                                                                                />
                                                                                Cancel
                                                                            </Button>
                                                                        ) : (
                                                                            <Button
                                                                                type="button"
                                                                                size="sm"
                                                                                variant="outline"
                                                                                onClick={() =>
                                                                                    startEdit(
                                                                                        student,
                                                                                    )
                                                                                }
                                                                            >
                                                                                <UserPen
                                                                                    className="size-3.5"
                                                                                    aria-hidden="true"
                                                                                />
                                                                                Edit
                                                                            </Button>
                                                                        )}
                                                                        {student.deleted_at ? (
                                                                            <Button
                                                                                type="button"
                                                                                size="sm"
                                                                                variant="outline"
                                                                                onClick={() =>
                                                                                    restoreStudent(
                                                                                        student.id,
                                                                                    )
                                                                                }
                                                                            >
                                                                                Restore
                                                                            </Button>
                                                                        ) : (
                                                                            <Button
                                                                                type="button"
                                                                                size="sm"
                                                                                variant="ghost"
                                                                                onClick={() =>
                                                                                    deleteStudent(
                                                                                        student.id,
                                                                                        student.name,
                                                                                    )
                                                                                }
                                                                                className="text-red-500 hover:bg-danger-soft hover:text-danger-ink"
                                                                            >
                                                                                <Trash2
                                                                                    className="size-3.5"
                                                                                    aria-hidden="true"
                                                                                />
                                                                                <span className="sr-only">
                                                                                    Archive{' '}
                                                                                    {
                                                                                        student.name
                                                                                    }
                                                                                </span>
                                                                            </Button>
                                                                        )}
                                                                    </>
                                                                )}
                                                            </div>
                                                        </td>
                                                    </tr>

                                                    {canManageStudents &&
                                                        editingId ===
                                                            student.id && (
                                                            <tr>
                                                                <td
                                                                    colSpan={7}
                                                                    className="border-t border-brand/10 bg-success-soft/60 px-5 py-5"
                                                                >
                                                                    <form
                                                                        onSubmit={(
                                                                            e,
                                                                        ) =>
                                                                            submitEdit(
                                                                                e,
                                                                                student.id,
                                                                            )
                                                                        }
                                                                        noValidate
                                                                    >
                                                                        <p className="mb-3 text-xs font-semibold tracking-wide text-brand-ink uppercase">
                                                                            Editing:{' '}
                                                                            {
                                                                                student.name
                                                                            }
                                                                        </p>
                                                                        <StudentFormFields
                                                                            data={
                                                                                editData
                                                                            }
                                                                            errors={
                                                                                editErrors
                                                                            }
                                                                            classes={
                                                                                classes
                                                                            }
                                                                            academicSessions={
                                                                                academicSessions
                                                                            }
                                                                            currentAcademicSessionId={currentAcademicSessionId}
                                                                            canOverrideCapacity={canOverrideCapacity}
                                                                            branches={branches}
                                                                            sections={sections}
                                                                            teachers={teachers}
                                                                            onChange={
                                                                                handleEditField
                                                                            }
                                                                            lang={admissionLang}
                                                                        />
                                                                        <div className="mt-4 flex gap-3">
                                                                            <Button
                                                                                type="submit"
                                                                                disabled={
                                                                                    editProcessing
                                                                                }
                                                                                className="bg-brand text-white hover:bg-brand-hover"
                                                                            >
                                                                                {editProcessing
                                                                                    ? 'Saving…'
                                                                                    : 'Save Changes'}
                                                                            </Button>
                                                                            <Button
                                                                                type="button"
                                                                                variant="outline"
                                                                                onClick={
                                                                                    cancelEdit
                                                                                }
                                                                            >
                                                                                Cancel
                                                                            </Button>
                                                                        </div>
                                                                    </form>
                                                                </td>
                                                            </tr>
                                                        )}
                                                </React.Fragment>
                                            ))}
                                        </React.Fragment>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>

                    {/* ── Pagination ──────────────────────────────────────── */}
                    {students.last_page > 1 && (
                        <div className="flex flex-wrap items-center justify-between gap-3 border-t border-border-subtle px-5 py-3.5">
                            <p className="text-xs text-muted-foreground">
                                Page {students.current_page} of{' '}
                                {students.last_page}
                                <span className="ml-2 text-foreground-faint">
                                    ({students.total} total)
                                </span>
                            </p>

                            <div className="flex items-center gap-1">
                                {/* Prev */}
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    disabled={students.current_page === 1}
                                    onClick={() => {
                                        const prev = students.links.find(
                                            (l) =>
                                                l.label === '&laquo; Previous',
                                        );
                                        goToPage(prev?.url ?? null);
                                    }}
                                    aria-label="Previous page"
                                >
                                    <ChevronLeft
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                </Button>

                                {/* Page numbers */}
                                {students.links
                                    .filter(
                                        (l) =>
                                            l.label !== '&laquo; Previous' &&
                                            l.label !== 'Next &raquo;',
                                    )
                                    .map((link, i) => (
                                        <Button
                                            key={i}
                                            type="button"
                                            size="sm"
                                            variant={
                                                link.active
                                                    ? 'default'
                                                    : 'outline'
                                            }
                                            disabled={!link.url}
                                            onClick={() => goToPage(link.url)}
                                            className={
                                                link.active
                                                    ? 'bg-brand text-white hover:bg-brand-hover'
                                                    : ''
                                            }
                                            aria-current={
                                                link.active ? 'page' : undefined
                                            }
                                        >
                                            <span
                                                dangerouslySetInnerHTML={{
                                                    __html: link.label,
                                                }}
                                            />
                                        </Button>
                                    ))}

                                {/* Next */}
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    disabled={
                                        students.current_page ===
                                        students.last_page
                                    }
                                    onClick={() => {
                                        const next = students.links.find(
                                            (l) => l.label === 'Next &raquo;',
                                        );
                                        goToPage(next?.url ?? null);
                                    }}
                                    aria-label="Next page"
                                >
                                    <ChevronRight
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                </Button>
                            </div>
                        </div>
                    )}
                </div>
            </main>
        </>
    );
}

export default function Students(props: Props) {
    const isMobile = useIsMobile();
    const { url } = usePage();
    const admissionMode = url.split('?')[0] === '/admin/admission';

    if (isMobile && !admissionMode) {
        return (
            <MobileStudents
                students={props.students}
                filters={props.filters}
                overview={props.overview}
                canManage={props.canManageStudents}
            />
        );
    }

    return <StudentsDesktop {...props} />;
}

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
import { formatDate } from '@/components/exams/shared';
import { useStatusWords } from '@/lib/status-words';
import { useI18n } from '@/lib/i18n';
import { isolate } from '@/components/admissions/isolate';
import type { LoginLinks } from '@/components/students/login-links-dialog';
import { LoginLinksDialog } from '@/components/students/login-links-dialog';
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
import { useOptionalSidebar } from '@/components/ui/sidebar';
import { MobileStudents } from '@/components/mobile/screens/MobileStudents';
import { useIsMobile } from '@/hooks/use-mobile';
import { useAppLocale } from '@/hooks/use-app-locale';
import { StudentFormFields } from '@/components/admin/student-admission-form-fields';
import { admissionCopy, admissionText, emptyForm, classAccents } from '@/components/admin/admission-form-data';
import type {
    AdmissionLang, StudentFormData, FormErrors, ClassOption, AcademicSessionOption,
    SectionOption, BranchOption, TeacherOption,
} from '@/components/admin/admission-form-data';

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



interface StudentOverview {
    total_students: number;
    active_students: number;
}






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
    admissionWindowOpen: boolean;
    admissionWindow: {
        session_name: string;
        opens_at: string | null;
        closes_at: string | null;
        upcoming: boolean;
        edit_url: string | null;
    } | null;
    branches: BranchOption[];
    sections: SectionOption[];
    teachers: TeacherOption[];
    overview: StudentOverview;
    filters: Filters;
    canManageStudents: boolean;
    canOverrideCapacity: boolean;
    canArchive: boolean;
    admissionStudent: (StudentFormData & { id: number; admission_number: string | null }) | null;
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

// ─── Helpers ──────────────────────────────────────────────────────────────────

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
    const { t } = useI18n();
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
                    <h3 className="font-semibold text-foreground">{t('common.studentDetails')}</h3>
                    <p className="text-sm text-muted-foreground">{t('students.basicInformationForTheStudent')}</p>
                </div>
                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <div className="sm:col-span-2 lg:col-span-3">
                        <label className="mb-1.5 block text-sm font-medium">{t('dash.studentName')}{' '} <span className="text-destructive">*</span></label>
                        <Input autoFocus required maxLength={100} placeholder={t('students.enterStudentsFullName')} {...field('name')} />
                        <InputError message={errors.name} className="mt-1" />
                    </div>
                    <div>
                        <label className="mb-1.5 block text-sm font-medium">{t('mobile.gender')}{' '} <span className="text-destructive">*</span></label>
                        <select required className="h-10 w-full rounded-md border border-input bg-background px-3 text-sm" {...field('gender')}>
                            <option value="">{t('students.selectGender')}</option>
                            <option value="male">{t('apply.male')}</option>
                            <option value="female">{t('apply.female')}</option>
                            <option value="other">{t('admission.form.other')}</option>
                        </select>
                        <InputError message={errors.gender} className="mt-1" />
                    </div>
                    <div>
                        <label className="mb-1.5 block text-sm font-medium">{t('students.dateOfBirth')}</label>
                        <Input type="date" max={new Date().toISOString().slice(0, 10)} {...field('date_of_birth')} />
                        <InputError message={errors.date_of_birth} className="mt-1" />
                    </div>
                    <div>
                        <label className="mb-1.5 block text-sm font-medium">{t('admission.form.copy.fatherName')}</label>
                        <Input maxLength={100} placeholder={t('students.fathersFullName')} {...field('father_name')} />
                        <InputError message={errors.father_name} className="mt-1" />
                    </div>
                    <div>
                        <label className="mb-1.5 block text-sm font-medium">{t('site.form.phone')}</label>
                        <Input type="tel" maxLength={32} placeholder={t('students.studentOrFamilyPhone')} {...field('phone')} />
                        <InputError message={errors.phone} className="mt-1" />
                    </div>
                </div>
            </section>

            <section className="space-y-3 rounded-xl border border-border bg-card p-4 sm:p-5">
                <div>
                    <h3 className="font-semibold text-foreground">{t('students.classPlacement')}</h3>
                    <p className="text-sm text-muted-foreground">{t('students.chooseTheStudentsClassAnd')}</p>
                </div>
                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <div>
                        <label className="mb-1.5 block text-sm font-medium">{t('dash.class')}</label>
                        <select className="h-10 w-full rounded-md border border-input bg-background px-3 text-sm" {...field('class_id')}>
                            <option value="">{t('students.noClassAssigned')}</option>
                            {classes.map((item) => <option key={item.id} value={item.id} disabled={!item.is_active}>{item.name}{item.is_active ? '' : t('common.inactiveInBrackets')}</option>)}
                        </select>
                        <InputError message={errors.class_id} className="mt-1" />
                    </div>
                    <div>
                        <label className="mb-1.5 block text-sm font-medium">{t('dash.section')}</label>
                        <select className="h-10 w-full rounded-md border border-input bg-background px-3 text-sm" disabled={!data.class_id} {...field('section_id')}>
                            <option value="">{t('students.noSectionAssigned')}</option>
                            {eligibleSections.map((section) => <option key={section.id} value={section.id}>{section.name}</option>)}
                        </select>
                        <InputError message={errors.section_id} className="mt-1" />
                    </div>
                    <div>
                        <label className="mb-1.5 block text-sm font-medium">{t('admission.form.branch')}</label>
                        <select className="h-10 w-full rounded-md border border-input bg-background px-3 text-sm" {...field('branch_id')}>
                            <option value="">{t('admission.form.mainBranch')}</option>
                            {branches.map((branch) => <option key={branch.id} value={branch.id}>{branch.name}</option>)}
                        </select>
                        <InputError message={errors.branch_id} className="mt-1" />
                    </div>
                    <div>
                        <label className="mb-1.5 block text-sm font-medium">{t('admission.form.teacher')}</label>
                        <select className="h-10 w-full rounded-md border border-input bg-background px-3 text-sm" disabled={!data.class_id} {...field('assigned_teacher_id')}>
                            <option value="">{t('admission.form.noTeacher')}</option>
                            {teachers.filter((teacher) => teacher.class_ids.includes(Number(data.class_id))).map((teacher) => <option key={teacher.id} value={teacher.id}>{teacher.name}</option>)}
                        </select>
                        <InputError message={errors.assigned_teacher_id} className="mt-1" />
                    </div>
                    <div>
                        <label className="mb-1.5 block text-sm font-medium">{t('dash.status')}{' '} <span className="text-destructive">*</span></label>
                        <select required className="h-10 w-full rounded-md border border-input bg-background px-3 text-sm" {...field('status')}>
                            <option value="active">{t('mobile.active')}</option>
                            <option value="pending_admission">{t('students.pendingAdmission')}</option>
                            <option value="inactive">{t('mobile.inactive')}</option>
                            <option value="suspended">{t('platform.count.suspended')}</option>
                            <option value="transferred">{t('students.transferred')}</option>
                            <option value="graduated">{t('students.graduated')}</option>
                            <option value="withdrawn">{t('library.status.withdrawn')}</option>
                        </select>
                        <InputError message={errors.status} className="mt-1" />
                    </div>
                    <div>
                        <label className="mb-1.5 block text-sm font-medium">{t('admission.form.monthlyFee')}</label>
                        <Input type="number" min="0" max="999999.99" step="0.01" placeholder="0.00" {...field('monthly_fee')} />
                        <InputError message={errors.monthly_fee} className="mt-1" />
                    </div>
                    {selectedClass && <p className="text-sm text-muted-foreground sm:col-span-2">{t('students.academicSession')}{' '} <span className="font-medium text-foreground">{selectedClass.session || t('academicSessions.notSet')}</span></p>}
                </div>
            </section>

            <section className="space-y-3 rounded-xl border border-border bg-card p-4 sm:p-5">
                <div>
                    <h3 className="font-semibold text-foreground">{t('students.parentGuardian')}</h3>
                    <p className="text-sm text-muted-foreground">{t('students.contactDetailsUsedForCommunication')}</p>
                </div>
                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <div>
                        <label className="mb-1.5 block text-sm font-medium">{t('parent.motherName')}</label>
                        <Input maxLength={100} {...field('mother_name')} />
                    </div>
                    <div>
                        <label className="mb-1.5 block text-sm font-medium">{t('students.guardiansName')}</label>
                        <Input maxLength={100} {...field('guardian_name')} />
                    </div>
                    <div>
                        <label className="mb-1.5 block text-sm font-medium">{t('admission.form.relationship')}</label>
                        <Input maxLength={50} placeholder={t('students.eGFatherMother')} {...field('guardian_relationship')} />
                    </div>
                    <div>
                        <label className="mb-1.5 block text-sm font-medium">{t('students.guardianPhone')}</label>
                        <Input type="tel" maxLength={32} {...field('guardian_phone')} />
                        <InputError message={errors.guardian_phone} className="mt-1" />
                    </div>
                    <div>
                        <label className="mb-1.5 block text-sm font-medium">{t('admission.form.copy.bform')}</label>
                        <Input maxLength={20} {...field('b_form')} />
                        <InputError message={errors.b_form} className="mt-1" />
                    </div>
                    <div>
                        <label className="mb-1.5 block text-sm font-medium">{t('admission.form.copy.emergency')}</label>
                        <Input type="tel" maxLength={32} {...field('emergency_contact')} />
                        <InputError message={errors.emergency_contact} className="mt-1" />
                    </div>
                    <div className="sm:col-span-2 lg:col-span-3">
                        <label className="mb-1.5 block text-sm font-medium">{t('apply.current_address')}</label>
                        <textarea maxLength={1000} className="min-h-20 w-full rounded-md border border-input bg-background px-3 py-2 text-sm placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-[3px] focus-visible:outline-none" placeholder={t('students.streetAreaCity')} value={data.address} onChange={(event) => onChange('address', event.target.value)} />
                        <InputError message={errors.address} className="mt-1" />
                    </div>
                </div>
            </section>
        </div>
    );
}

function StudentsDesktop({
    students,
    classes,
    academicSessions,
    currentAcademicSessionId,
    admissionReady,
    admissionWindowOpen,
    admissionWindow,
    branches,
    sections,
    teachers,
    overview,
    filters,
    canManageStudents,
    canOverrideCapacity,
    canArchive,
    admissionStudent,
}: Props) {
    const { url } = usePage();
    const admissionMode = new URL(url, typeof window === 'undefined' ? 'http://localhost' : window.location.origin).pathname === '/admin/admission';
    const word = useStatusWords();
    const { locale } = useAppLocale();
    const { t } = useI18n();
    const admissionLang: AdmissionLang = locale;
    const sidebarState = useOptionalSidebar()?.state;
    const isMobile = useIsMobile();
    // Dialog content is portaled to document.body, outside the sidebar CSS variable scope.
    const admissionLeft = isMobile ? '0px' : sidebarState === 'collapsed' ? '3rem' : '16rem';
    // Add form state
    const [showAdd, setShowAdd] = useState(admissionMode);
    const [addData, setAddData] = useState<StudentFormData>(() =>
        admissionStudent ?? (admissionMode ? { ...emptyForm, create_student_account: '1' } : emptyForm),
    );
    const [addErrors, setAddErrors] = useState<FormErrors>({});
    const [addProcessing, setAddProcessing] = useState(false);
    useEffect(() => {
        if (admissionMode) {
            if (admissionStudent) {
                const { id: _studentId, ...studentData } = admissionStudent;
                setAddData({
                    ...emptyForm,
                    ...studentData,
                    create_student_account: '1',
                });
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
                    toast.success(t('students.bulkPromotionCompletedAlreadyEnrolled'));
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
        setAddData({ ...emptyForm, admission_date: todayIso, declaration_date: todayIso, create_student_account: admissionMode ? '1' : emptyForm.create_student_account, requested_class: selectedClass?.name ?? '', class_id: classId, branch_id: branch, roll_number: '', academic_session_id: currentAcademicSessionId ? String(currentAcademicSessionId) : '', session: '', section_id: eligibleSections.length === 1 ? String(eligibleSections[0].id) : '' });
        setAddErrors({});
        setShowAdd(true);
    }

    function closeAdd() {
        setShowAdd(false);
        setAddData(emptyForm);
        setAddErrors({});
    }

    function handleAddField(key: keyof StudentFormData, value: string) {
        setAddData((prev) => ({ ...prev, [key]: value }));
        setAddErrors((prev) => {
            if (!prev[key]) return prev;
            const next = { ...prev };
            delete next[key];
            return next;
        });
    }

    function submitAdd(e: React.FormEvent) {
        e.preventDefault();
        setAddProcessing(true);
        const payload = new FormData();
        const formData = addData;
        Object.entries(formData).forEach(([key, value]) => payload.append(key, value));
        if (admissionMode) payload.append('admission_mode', '1');
        if (admissionStudent) payload.append('_method', 'patch');
        router.post(admissionStudent ? update.url({ student: admissionStudent.id }) : store.url(), payload, {
            preserveScroll: true,
            onSuccess: () => {
                const name = addData.name.trim();
                closeAdd();
                toast.success(admissionMode
                    ? admissionText(admissionLang, admissionStudent ? 'updated' : 'added').replace('{name}', name || admissionText(admissionLang, 'copy.studentName'))
                    : t(admissionStudent ? 'students.admissionUpdated' : 'students.addedSuccessfully', { name: name || t('role.student') }));
            },
            onError: (errs) => {
                setAddErrors(errs as FormErrors);
                if (admissionMode) {
                    toast.error(admissionText(admissionLang, 'errorMessage'));
                }
            },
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
                t('students.archiveStudentYouCanRestore', { name }),
            )
        )
            return;
        router.delete(destroy.url({ student: id }));
    }

    function restoreStudent(id: number) {
        router.post(restore.url({ student: id }));
    }

    function accountAction(student: Student, account: 'student' | 'parent', action: 'enable' | 'disable' | 'reset') {
        const question = {
            reset: { student: 'students.confirmResetStudent', parent: 'students.confirmResetParent' },
            disable: { student: 'students.confirmDisableStudent', parent: 'students.confirmDisableParent' },
            enable: { student: 'students.confirmEnableStudent', parent: 'students.confirmEnableParent' },
        } as const;
        if (!window.confirm(t(question[action][account]))) return;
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
            <Head title={admissionMode ? admissionCopy[admissionLang].title : t('offline.students')} />
            <main className={admissionMode
                ? 'min-w-0 bg-page md:min-h-[calc(100svh-72px)]'
                : 'flex min-h-[calc(100svh-72px)] flex-col gap-5 bg-page p-3 sm:p-5 lg:p-7'}>
                {!admissionMode && <>
                {/* ── Page header ──────────────────────────────────────────── */}
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div className="flex items-center gap-3">
                        <h1 className="text-xl font-semibold text-brand-ink sm:text-2xl">
                            {t('offline.students')}
                        </h1>
                        <div className="flex items-center gap-2 rounded-full bg-brand/10 px-3 py-1 text-sm font-semibold text-brand-ink">
                            <span>{overview.total_students}</span>
                            <span className="text-xs font-medium text-brand-ink/70">
                                {t('students.active', { active_students: overview.active_students })}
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
                                {t('students.promoteSelected', { count: selectedIds.length })}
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
                                {t('mobile.addStudent')}
                            </Button>
                        )}
                    </div>
                </div>

                {/* ── Class overview ──────────────────────────────────────── */}
                <section className="space-y-3">
                    <div className="flex flex-wrap items-end justify-between gap-2">
                        <div>
                            <h2 className="text-sm font-semibold text-brand-ink">
                                {t('students.browseByClass')}
                            </h2>
                            <p className="text-xs text-muted-foreground">
                                {t('students.chooseAClassToNarrow')}
                            </p>
                        </div>
                        <span className="text-xs text-muted-foreground">
                            {t('students.classes', { count: classes.length })}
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
                                            {t('students.allClasses')}
                                        </p>
                                        <p className="text-xs text-white/75">
                                            {t('students.classes', { count: classes.length })}
                                        </p>
                                    </div>
                                </div>
                                {!classId && (
                                    <span className="flex items-center gap-1 rounded-full bg-white/20 px-2 py-0.5 text-[10px] font-semibold">
                                        <Check
                                            className="size-3"
                                            aria-hidden="true"
                                        />
                                        {t('students.viewing')}
                                    </span>
                                )}
                            </div>
                            <div className="relative mt-4 flex items-end justify-between gap-3">
                                <div>
                                    <p className="text-3xl leading-none font-bold">
                                        {overview.total_students}
                                    </p>
                                    <p className="mt-1 text-xs text-white/75">
                                        {t('students.totalStudents')}
                                    </p>
                                </div>
                                <div className="text-right">
                                    <p className="text-lg leading-none font-semibold">
                                        {overview.active_students}
                                    </p>
                                    <p className="mt-1 text-xs text-white/75">
                                        {t('students.active2')}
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
                                                    {t('mobile.inactive')}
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
                                            {t('students.students')}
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
                                            {t('students.active3', { active_students_count: classOption.active_students_count, activePct })}
                                        </p>
                                    </div>
                                </button>
                            );
                        })}
                    </div>
                </section>

                {/* ── Add student modal ─────────────────────────────────────── */}
                </>}
                <Dialog
                    open={bulkDialogOpen}
                    onOpenChange={(open) => {
                        if (!bulkProcessing) setBulkDialogOpen(open);
                    }}
                >
                    <DialogContent className="rounded-2xl border-border bg-card sm:max-w-xl">
                        <DialogHeader>
                            <DialogTitle>{t('students.reviewBulkPromotion')}</DialogTitle>
                            <DialogDescription>
                                {t('students.promoteSelectedStudentsStudentsAlready', { count: selectedIds.length })}
                            </DialogDescription>
                        </DialogHeader>
                        <form onSubmit={submitBulkPromotion} className="grid gap-4 sm:grid-cols-2">
                            <label className="grid gap-1.5 text-sm font-medium">
                                {t('students.targetClass')}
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
                                    <option value="">{t('mobile.selectClass')}</option>
                                    {classes.filter((item) => item.is_active).map((item) => (
                                        <option key={item.id} value={item.id}>
                                            {item.name} — {item.session} · {item.capacity === null ? t('admission.form.unlimited') : `${item.active_students_count}/${item.capacity}`}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={bulkErrors.class_id} />
                            </label>
                            <label className="grid gap-1.5 text-sm font-medium">
                                {t('admission.form.session')}
                                <select
                                    required
                                    value={bulkForm.academic_session_id}
                                    onChange={(event) => setBulkForm((current) => ({
                                        ...current,
                                        academic_session_id: event.target.value,
                                    }))}
                                    className="h-10 rounded-md border border-input bg-background px-3 text-sm"
                                >
                                    <option value="">{t('admission.form.selectSession')}</option>
                                    {bulkSessions.map((session) => (
                                        <option key={session.id} value={session.id}>
                                            {session.name}{session.is_current ? t('common.currentInBrackets') : ''}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={bulkErrors.academic_session_id} />
                            </label>
                            <label className="grid gap-1.5 text-sm font-medium">
                                {t('students.targetSection')}
                                <select
                                    value={bulkForm.section_id}
                                    onChange={(event) => setBulkForm((current) => ({
                                        ...current,
                                        section_id: event.target.value,
                                    }))}
                                    className="h-10 rounded-md border border-input bg-background px-3 text-sm"
                                >
                                    <option value="">{t('common.noSection')}</option>
                                    {bulkSections.map((section) => (
                                        <option key={section.id} value={section.id}>
                                            {section.name} · {section.capacity === null ? t('admission.form.unlimited') : `${section.active_students_count}/${section.capacity}`}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={bulkErrors.section_id} />
                            </label>
                            <label className="grid gap-1.5 text-sm font-medium">
                                {t('finance.setup.from')}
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
                                    {t('students.theSelectedClassOrSection')}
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
                                    <span>{t('students.authorizePromotionBeyondTheSelected')}</span>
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
                                    {t('admission.form.copy.cancel')}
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
                                    {bulkProcessing ? t('students.promoting') : t('students.promoteStudents', { count: selectedIds.length })}
                                </Button>
                            </DialogFooter>
                        </form>
                    </DialogContent>
                </Dialog>

                {canManageStudents && (
                    <Dialog
                        open={showAdd}
                        modal={!isMobile || !admissionMode}
                        onOpenChange={(open) => {
                            if (open) openAdd();
                            else if (admissionMode) return;
                            else closeAdd();
                        }}
                    >
                        <DialogContent className={admissionMode
                            ? `fixed inset-0 left-0 top-0 max-w-none translate-x-0 translate-y-0 gap-4 overflow-auto rounded-none border-0 bg-background p-3 shadow-none sm:max-w-none sm:p-6 [&>button]:hidden ${isMobile ? 'z-20' : 'z-50'}`
                            : 'flex h-[min(90dvh,60rem)] max-h-[calc(100dvh-1rem)] w-[calc(100%-1rem)] max-w-5xl flex-col gap-0 overflow-hidden rounded-2xl border-border bg-card p-0 shadow-2xl sm:w-[calc(100%-2rem)]'}
                            hideOverlay={admissionMode}
                            style={admissionMode ? {
                                top: isMobile ? '56px' : '62px',
                                left: admissionLang === 'en' ? admissionLeft : 'auto',
                                right: admissionLang === 'en' ? 'auto' : admissionLeft,
                                bottom: 'auto',
                                width: isMobile ? '100%' : `calc(100% - ${admissionLeft})`,
                                height: isMobile ? 'calc(100dvh - 56px - 4.15rem - max(0px, env(safe-area-inset-bottom) - 0.35rem))' : 'calc(100dvh - 62px)',
                                maxWidth: 'none',
                                transform: 'none',
                            } : undefined}>
                            <DialogHeader className={admissionMode
                                ? 'mx-auto w-full max-w-6xl border-b border-border pb-3 text-start sm:pb-4'
                                : 'shrink-0 flex-row items-center gap-3 space-y-0 border-b border-border px-4 py-4 pr-12 text-left sm:px-6'}>
                                {!admissionMode && <span className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-brand/10 text-brand-ink"><UserPlus className="size-5" aria-hidden="true" /></span>}
                                <div className="space-y-1">
                                    <DialogTitle className="text-foreground">{admissionMode ? admissionCopy[admissionLang].title : admissionStudent ? t('students.editStudentAdmission') : t('students.addNewStudent')}</DialogTitle>
                                    <DialogDescription>{admissionMode ? admissionText(admissionLang, 'description') : t('students.enterTheStudentsDetailsAnd')}</DialogDescription>
                                </div>
                            </DialogHeader>
                            {!admissionMode || admissionReady ? <form lang={admissionLang} dir={admissionLang === 'en' ? 'ltr' : 'rtl'} className={admissionMode ? 'mx-auto flex w-full max-w-6xl flex-col gap-5 pb-8' : 'flex min-h-0 flex-1 flex-col overflow-hidden'} onSubmit={submitAdd}>
                                <div className={admissionMode ? 'space-y-5' : 'min-h-0 flex-1 overflow-y-auto overscroll-contain'}>
                                    <div className={admissionMode ? 'space-y-5' : 'space-y-5 px-4 py-4 sm:px-6 sm:py-5'}>
                                        {admissionMode && Object.keys(addErrors).length > 0 && (
                                            <div role="alert" className="rounded-xl border border-destructive/40 bg-card p-4 text-sm">
                                                <p className="mb-2 font-semibold text-destructive">{admissionText(admissionLang, 'reviewErrors')}</p>
                                                <ul className="space-y-1">
                                                    {Object.entries(addErrors).map(([key, message]) => message && (
                                                        <li key={key} className="text-destructive">{message}</li>
                                                    ))}
                                                </ul>
                                            </div>
                                        )}
                                        {admissionMode ? (
                                            <StudentFormFields
                                                data={addData}
                                                errors={addErrors}
                                                classes={classes}
                                                academicSessions={academicSessions}
                                                currentAcademicSessionId={currentAcademicSessionId}
                                                branches={branches}
                                                sections={sections}
                                                onChange={handleAddField}
                                                admissionNumber={admissionStudent?.admission_number}
                                                hasLogin={admissionStudent?.create_student_account === '1'}
                                                className="grid min-w-0 grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3 [&>div]:min-w-0"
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
                                                <h3 className="font-semibold text-foreground">{t('students.portalAccess')}</h3>
                                                <p className="text-sm text-muted-foreground">{t('students.optionalSignInAccountsFor')}</p>
                                            </div>
                                            <div className="mt-3 space-y-4 text-sm">
                                                <label className="flex items-start gap-3"><input type="checkbox" className="mt-1" checked={addData.create_student_account === '1'} onChange={(e) => handleAddField('create_student_account', e.target.checked ? '1' : '0')} /><span><span className="block font-medium">{t('students.createStudentPortalLogin')}</span><span className="text-xs text-foreground-tertiary">{t('students.theStudentGetsAOne')}</span></span></label>
                                                {addData.create_student_account === '1' && <div><label className="mb-1.5 block text-sm font-medium">{t('students.studentEmail')}{' '} <span className="text-destructive">*</span></label><Input type="email" required readOnly={Boolean(admissionStudent)} value={addData.email} onChange={(e) => handleAddField('email', e.target.value)} /><InputError message={addErrors.email} className="mt-1" /></div>}
                                                <div className="space-y-3">
                                                    <label className="flex items-start gap-3"><input type="checkbox" className="mt-1" checked={addData.create_parent_account === '1'} onChange={(e) => handleAddField('create_parent_account', e.target.checked ? '1' : '0')} /><span><span className="block font-medium">{t('students.createParentLogin')}</span><span className="text-xs text-foreground-tertiary">{t('students.aUniqueGuardianEmailIs')}</span></span></label>
                                                    {addData.create_parent_account === '1' && <div><label className="mb-1.5 block text-sm font-medium">{t('admission.form.email')}{' '} <span className="text-destructive">*</span></label><Input type="email" required maxLength={150} value={addData.guardian_email} onChange={(e) => handleAddField('guardian_email', e.target.value)} /><InputError message={addErrors.guardian_email} className="mt-1" /></div>}
                                                    <InputError message={addErrors.create_parent_account} />
                                                </div>
                                            </div>
                                        </section>}
                                    </div>
                                </div>
                                <DialogFooter className={admissionMode ? 'sticky bottom-0 z-10 flex flex-row flex-wrap justify-end gap-2 border-t border-border bg-background py-2 pb-[max(0.5rem,env(safe-area-inset-bottom))] sm:static [&>button]:min-h-11 [&>button]:flex-1 sm:[&>button]:flex-none' : 'shrink-0 gap-2 border-t border-border bg-muted px-4 py-3 sm:flex-row sm:px-6 sm:py-4'}>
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
                                        {addProcessing ? admissionText(admissionLang, 'saving') : admissionStudent ? t('common.save') : admissionCopy[admissionLang].save}
                                    </Button>
                                </DialogFooter>
                            </form> : admissionWindow && !admissionWindowOpen ? <section className="w-full space-y-4 rounded-xl border border-border bg-card p-6" lang={admissionLang} dir={admissionLang === 'en' ? 'ltr' : 'rtl'}>
                                <h2 className="text-lg font-semibold">{t(admissionWindow.upcoming ? 'admission.notOpenYet' : 'admission.closedTitle')}</h2>
                                <p className="text-sm text-muted-foreground">{t(
                                    admissionWindow.upcoming ? 'admission.opensOn' : 'admission.closedOn',
                                    {
                                        session: isolate(admissionWindow.session_name),
                                        date: isolate(formatDate(admissionWindow.upcoming ? admissionWindow.opens_at : admissionWindow.closes_at, locale)),
                                    },
                                )}</p>
                                <p className="text-sm text-muted-foreground">{t(admissionWindow.edit_url ? 'admission.changeDatesHint' : 'admission.askForDates')}</p>
                                {admissionWindow.edit_url && <Button asChild><Link href={admissionWindow.edit_url}>{t('admission.changeDates')}</Link></Button>}
                            </section> : <section className="w-full space-y-4 rounded-xl border border-border bg-card p-6" lang={admissionLang} dir={admissionLang === 'en' ? 'ltr' : 'rtl'}>
                                <h2 className="text-lg font-semibold">{t('admission.setupRequired')}</h2>
                                <p className="text-sm text-muted-foreground">{t(
                                    currentAcademicSessionId
                                        ? 'admission.classSetupRequired'
                                        : 'admission.sessionSetupRequired',
                                )}</p>
                                <div className="flex flex-wrap gap-3">
                                    <Button asChild variant="outline"><Link href="/admin/academic-sessions">{t('admission.setupSessions')}</Link></Button>
                                    <Button asChild><Link href="/admin/classes">{t('admission.setupClasses')}</Link></Button>
                                </div>
                            </section>}
                        </DialogContent>
                    </Dialog>
                )}

                {!admissionMode && <>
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
                            placeholder={t('students.searchNameRollNoOr')}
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
                        aria-label={t('attendance.page.filterClass')}
                        className="h-9 rounded-md border border-input bg-background px-3 text-sm shadow-xs"
                    >
                        <option value="">{t('students.allClasses')}</option>
                        {classes.map((c) => (
                            <option key={c.id} value={c.id}>
                                {c.name}
                                {c.is_active ? '' : t('common.inactiveInBrackets')}
                            </option>
                        ))}
                    </select>

                    <select value={sectionId} onChange={(event) => { setSectionId(event.target.value); applyFilters({ section_id: event.target.value || undefined }); }} aria-label={t('attendance.page.filterSection')} className="h-9 rounded-md border border-input bg-background px-3 text-sm shadow-xs">
                        <option value="">{t('students.allSections')}</option>{sections.filter((section) => !classId || section.class_id.toString() === classId).map((section) => <option key={section.id} value={section.id}>{section.name}</option>)}
                    </select>
                    <select value={sessionId} onChange={(event) => { setSessionId(event.target.value); applyFilters({ academic_session_id: event.target.value || undefined }); }} aria-label={t('sections.filterByAcademicSession')} className="h-9 rounded-md border border-input bg-background px-3 text-sm shadow-xs">
                        <option value="">{t('students.allSessions')}</option>{academicSessions.map((session) => <option key={session.id} value={session.id}>{session.name}</option>)}
                    </select>
                    <select value={branchId} onChange={(event) => { setBranchId(event.target.value); applyFilters({ branch_id: event.target.value || undefined }); }} aria-label={t('dash.branchFilter')} className="h-9 rounded-md border border-input bg-background px-3 text-sm shadow-xs">
                        <option value="">{t('students.allBranches')}</option>{branches.map((branch) => <option key={branch.id} value={branch.id}>{branch.name}</option>)}
                    </select>

                    {/* Status filter */}
                    <select
                        value={status}
                        onChange={handleStatusChange}
                        aria-label={t('common.filterByStatus')}
                        className="h-9 rounded-md border border-input bg-background px-3 text-sm shadow-xs"
                    >
                        <option value="">{t('students.allStatuses')}</option>
                        <option value="active">{t('mobile.active')}</option>
                        <option value="pending_admission">
                            {t('students.pendingAdmission2')}
                        </option>
                        <option value="inactive">{t('mobile.inactive')}</option>
                        <option value="suspended">{t('platform.count.suspended')}</option>
                        <option value="transferred">{t('students.transferred')}</option>
                        <option value="graduated">{t('students.graduated')}</option>
                        <option value="dropped">{t('students.dropped')}</option>
                        <option value="withdrawn">{t('library.status.withdrawn')}</option>
                    </select>

                    {canArchive && (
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
                            {t('mobile.archived')}
                        </label>
                    )}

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
                            {t('classwork.clear')}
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
                        {t('scanner.search')}
                    </Button>
                </div>

                {/* ── Students table ───────────────────────────────────────── */}
                <div className="rounded-2xl border border-border/80 bg-card shadow-[0_2px_12px_rgba(15,23,42,0.03)]">
                    <div className="flex flex-wrap items-center justify-between gap-2 border-b border-border-subtle px-5 py-3.5">
                        <div>
                            <h2 className="text-sm font-semibold text-brand-ink">
                                {t('site.feature.students.title')}
                            </h2>
                            <p className="text-xs text-muted-foreground">
                                {t('students.showingOfMatchingStudents', { count: students.data.length, total: students.total })}
                            </p>
                        </div>
                        {classId && (
                            <span className="rounded-full bg-brand/10 px-2.5 py-1 text-xs font-semibold text-brand-ink">
                                {classes.find(
                                    (classOption) =>
                                        String(classOption.id) === classId,
                                )?.name ?? t('students.selectedClass')}
                            </span>
                        )}
                    </div>
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead>
                                <tr className="border-b border-border-subtle bg-muted text-left text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                    <th className="w-10 px-3 py-3">
                                        <span className="sr-only">{t('admission.form.select')}</span>
                                    </th>
                                    <th className="px-5 py-3">{t('students.roll')}</th>
                                    <th className="px-4 py-3">{t('finance.salaries.name')}</th>
                                    <th className="hidden px-4 py-3 md:table-cell">
                                        {t('admission.form.father')}
                                    </th>
                                    <th className="px-4 py-3">{t('dash.status')}</th>
                                    <th className="hidden px-4 py-3 lg:table-cell">
                                        {t('students.admitted')}
                                    </th>
                                    <th className="px-4 py-3 text-right">
                                        {t('dash.actions')}
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-border-subtle">
                                {studentGroups.length === 0 ? (
                                    <tr>
                                        <td colSpan={7} className="px-5 py-6">
                                            <EmptyState
                                                icon={UsersRound}
                                                title={t('dash.noStudents')}
                                                description={
                                                    hasFilters
                                                        ? t('students.tryClearingTheActiveFilters')
                                                        : t('students.addYourFirstStudentTo')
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
                                                            {t('classes.clearFilters')}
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
                                                            {t('students.shownOnThisPage', { count: group.students
                                                                    .length })}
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
                                                                    aria-label={t('students.select', { name: student.name })}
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
                                                                    {student.deleted_at ? (
                                                                        <span className="font-semibold">{student.name}</span>
                                                                    ) : (
                                                                        <Link
                                                                            href={show.url({
                                                                                student: student.id,
                                                                            })}
                                                                            className="font-semibold hover:underline"
                                                                        >
                                                                            {student.name}
                                                                        </Link>
                                                                    )}
                                                                    <div className="mt-1 flex flex-wrap gap-1.5 text-[10px] font-medium">
                                                                        <span className={`rounded-full px-2 py-0.5 ${student.student_login?.active ? 'bg-success-soft text-success-ink' : 'bg-subtle text-foreground-tertiary'}`}>{t('students.studentLogin')}{' '} {student.student_login ? t(student.student_login.active ? 'students.loginActive' : 'students.loginDisabled') : t('students.notCreated')}</span>
                                                                        <span className={`rounded-full px-2 py-0.5 ${student.parent_login?.active ? 'bg-success-soft text-success-ink' : 'bg-subtle text-foreground-tertiary'}`}>{t('students.parentLogin')}{' '} {student.parent_login ? t(student.parent_login.active ? 'students.loginActive' : 'students.loginDisabled') : t('students.notCreated')}</span>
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
                                                                {word(student.status)}
                                                            </span>
                                                        </td>
                                                        <td className="hidden px-4 py-3 text-muted-foreground lg:table-cell">
                                                            {formatDate(student.admitted_at, locale)}
                                                        </td>
                                                        <td className="px-4 py-3">
                                                            <div className="flex items-center justify-end gap-2">
                                                                {canManageStudents && (
                                                                    <>
                                                                        {!student.deleted_at && student.student_login && <><Button type="button" size="sm" variant="outline" onClick={() => accountAction(student, 'student', 'reset')}>{t('students.emailStudentPasswordLink')}</Button><Button type="button" size="sm" variant="ghost" onClick={() => accountAction(student, 'student', student.student_login?.active ? 'disable' : 'enable')}>{student.student_login.active ? t('students.disable') : t('students.enable')}</Button></>}
                                                                        {!student.deleted_at && student.parent_login && <><Button type="button" size="sm" variant="outline" onClick={() => accountAction(student, 'parent', 'reset')}>{t('students.emailParentPasswordLink')}</Button><Button type="button" size="sm" variant="ghost" onClick={() => accountAction(student, 'parent', student.parent_login?.active ? 'disable' : 'enable')}>{student.parent_login.active ? t('students.disable') : t('students.enable')}</Button></>}
                                                                        {!student.deleted_at &&
                                                                            (editingId === student.id ? (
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
                                                                                    {t('admission.form.copy.cancel')}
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
                                                                                    {t('admission.form.edit')}
                                                                                </Button>
                                                                        ))}
                                                                        {!canArchive ? null : student.deleted_at ? (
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
                                                                                {t('mobile.restore')}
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
                                                                                    {t('students.archive', { name: student.name })}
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
                                                                            {t('students.editing', { name: student.name })}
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
                                                                            branches={branches}
                                                                            sections={sections}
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
                                                                                    ? t('admission.form.saving')
                                                                                    : t('students.saveChanges')}
                                                                            </Button>
                                                                            <Button
                                                                                type="button"
                                                                                variant="outline"
                                                                                onClick={
                                                                                    cancelEdit
                                                                                }
                                                                            >
                                                                                {t('admission.form.copy.cancel')}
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
                                {t('students.pageOf', { current_page: students.current_page, last_page: students.last_page })}
                                <span className="ml-2 text-foreground-faint">
                                    {t('students.total', { total: students.total })}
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
                                    aria-label={t('students.previousPage')}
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
                                    aria-label={t('students.nextPage')}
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
                </>}
            </main>
        </>
    );
}

export default function Students(props: Props) {
    const isMobile = useIsMobile();
    const { url } = usePage();
    const admissionMode = url.split('?')[0] === '/admin/admission';
    const [newLogins, setNewLogins] = useState<LoginLinks | null>(null);

    // Kept here because saving on a phone swaps the form for the phone list.
    useEffect(
        () =>
            router.on('flash', (event) => {
                const data = (event as CustomEvent).detail?.flash
                    ?.admissionAccountSetupSent;
                if (data) setNewLogins(data);
            }),
        [],
    );

    return (
        <>
            {isMobile && !admissionMode ? (
                <MobileStudents
                    students={props.students}
                    filters={props.filters}
                    overview={props.overview}
                    canManage={props.canManageStudents}
                    canArchive={props.canArchive}
                />
            ) : (
                <StudentsDesktop {...props} />
            )}
            {newLogins && (
                <LoginLinksDialog
                    {...newLogins}
                    onClose={() => setNewLogins(null)}
                />
            )}
        </>
    );
}

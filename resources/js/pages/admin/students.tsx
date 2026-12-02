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
import { useIsMobile } from '@/hooks/use-mobile';

// ─── Types ────────────────────────────────────────────────────────────────────

interface Student {
    id: number;
    name: string;
    father_name: string | null;
    mother_name?: string | null;
    date_of_birth?: string | null;
    phone?: string | null;
    address?: string | null;
    previous_school?: string | null;
    student_login?: { email: string; active: boolean } | null;
    parent_login?: { email: string; active: boolean } | null;
    roll_number: string | null;
    admission_number: string | null;
    gender: string;
    status: string;
    class: { id: number; name: string } | null;
    admitted_at: string | null;
    deleted_at: string | null;
}

interface ClassOption {
    id: number;
    name: string;
    is_active: boolean;
    students_count: number;
    active_students_count: number;
    academic_session_id: number | null;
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
interface SectionOption { id: number; name: string; class_id: number; branch_id: number | null }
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

interface Props extends Record<string, unknown> {
    students: PaginatedStudents;
    classes: ClassOption[];
    academicSessions: AcademicSessionOption[];
    branches: BranchOption[];
    sections: SectionOption[];
    teachers: TeacherOption[];
    overview: StudentOverview;
    filters: Filters;
    canManageStudents: boolean;
    admissionStudent: (StudentFormData & { id: number }) | null;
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
    guardian_name: string;
    guardian_relationship: string;
    guardian_phone: string;
    guardian_email: string;
    guardian_address: string;
    emergency_contact: string;
    guardian_whatsapp: string;
    guardian_cnic: string;
    guardian_occupation: string;
    create_student_account: string;
    create_parent_account: string;
}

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

function generateRollNumber(): string {
    const value = new Uint32Array(1);
    crypto.getRandomValues(value);
    return `R-${String(value[0] % 100_000_000).padStart(8, '0')}`;
}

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
    guardian_name: '',
    guardian_relationship: 'Father',
    guardian_phone: '',
    guardian_email: '',
    guardian_address: '',
    emergency_contact: '',
    guardian_whatsapp: '',
    guardian_cnic: '',
    guardian_occupation: '',
    create_student_account: '1',
    create_parent_account: '',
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

function StudentFormFields({
    data,
    errors,
    classes,
    academicSessions,
    branches,
    sections,
    teachers,
    onChange,
    rollNumberReadOnly = false,
    className = 'grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4',
}: {
    data: StudentFormData;
    errors: FormErrors;
    classes: ClassOption[];
    academicSessions: AcademicSessionOption[];
    branches: BranchOption[];
    sections: SectionOption[];
    teachers: TeacherOption[];
    onChange: (key: keyof StudentFormData, value: string) => void;
    rollNumberReadOnly?: boolean;
    className?: string;
}) {
    const selectedClass = classes.find((item) => String(item.id) === data.class_id);
    const changeField = (key: keyof StudentFormData, value: string) => {
        onChange(key, value);
        if (key === 'class_id') {
            const selected = classes.find((item) => String(item.id) === value);
            const eligibleSections = sections.filter((section) => String(section.class_id) === value && (!section.branch_id || String(section.branch_id) === data.branch_id));
            onChange('academic_session_id', selected?.academic_session_id ? String(selected.academic_session_id) : '');
            onChange('session', selected?.session ?? '');
            onChange('section_id', eligibleSections.length === 1 ? String(eligibleSections[0].id) : '');
        }
        if (key === 'branch_id') {
            const eligibleSections = sections.filter((section) => String(section.class_id) === data.class_id && (!section.branch_id || String(section.branch_id) === value));
            onChange('section_id', eligibleSections.length === 1 ? String(eligibleSections[0].id) : '');
        }
    };
    const field = (key: keyof StudentFormData) => ({
        value: data[key],
        onChange: (
            e: React.ChangeEvent<HTMLInputElement | HTMLSelectElement>,
        ) => changeField(key, e.target.value),
    });

    return (
        <div className={className}>
            {/* Name */}
            <div>
                <label className="mb-1 block text-xs font-medium text-foreground-tertiary">
                    Full Name <span className="text-red-500">*</span>
                </label>
                <Input placeholder="Student name" {...field('name')} />
                <InputError message={errors.name} className="mt-1" />
            </div>

            {/* Father name */}
            <div>
                <label className="mb-1 block text-xs font-medium text-foreground-tertiary">
                    Father's Name
                </label>
                <Input placeholder="Father's name" {...field('father_name')} />
                <InputError message={errors.father_name} className="mt-1" />
            </div>

            <div><label className="mb-1 block text-xs font-medium text-foreground-tertiary">Date of Birth</label><Input type="date" {...field('date_of_birth')} /></div>
            <div><label className="mb-1 block text-xs font-medium text-foreground-tertiary">Student Contact</label><Input placeholder="Phone number" {...field('phone')} /></div>
            <div><label className="mb-1 block text-xs font-medium text-foreground-tertiary">Previous School / Madrasa</label><Input placeholder="Previous school" {...field('previous_school')} /></div>
            <div className="sm:col-span-2"><label className="mb-1 block text-xs font-medium text-foreground-tertiary">Student Address</label><Input placeholder="Address" {...field('address')} /></div>

            {/* Class */}
            <div>
                <label className="mb-1 block text-xs font-medium text-foreground-tertiary">
                    Class
                </label>
                <select
                    className="h-9 w-full rounded-md border border-input bg-background px-3 text-sm shadow-xs"
                    value={data.class_id}
                    onChange={(event) => changeField('class_id', event.target.value)}
                >
                    <option value="">— Select class —</option>
                    {classes.map((c) => (
                        <option key={c.id} value={c.id} disabled={!c.is_active}>
                            {c.name}
                            {c.is_active ? '' : ' (Inactive)'}
                        </option>
                    ))}
                </select>
                <InputError message={errors.class_id} className="mt-1" />
            </div>

            <div><label className="mb-1 block text-xs font-medium text-foreground-tertiary">Branch</label><select className="h-9 w-full rounded-md border border-input bg-background px-3 text-sm" {...field('branch_id')}><option value="">Main / unassigned</option>{branches.map((branch) => <option key={branch.id} value={branch.id}>{branch.name}</option>)}</select><InputError message={errors.branch_id} className="mt-1" /></div>
            <div><label className="mb-1 block text-xs font-medium text-foreground-tertiary">Section</label><select className="h-9 w-full rounded-md border border-input bg-background px-3 text-sm" {...field('section_id')}><option value="">— Select section —</option>{sections.filter((section) => section.class_id.toString() === data.class_id && (!section.branch_id || section.branch_id.toString() === data.branch_id)).map((section) => <option key={section.id} value={section.id}>{section.name}</option>)}</select><InputError message={errors.section_id} className="mt-1" /></div>
            <div><label className="mb-1 block text-xs font-medium text-foreground-tertiary">Assigned class teacher</label><select className="h-9 w-full rounded-md border border-input bg-background px-3 text-sm" {...field('assigned_teacher_id')}><option value="">— Select teacher —</option>{teachers.filter((teacher) => teacher.class_ids.includes(Number(data.class_id))).map((teacher) => <option key={teacher.id} value={teacher.id}>{teacher.name}</option>)}</select><InputError message={errors.assigned_teacher_id} className="mt-1" /></div>

            {selectedClass && (
                <div className="sm:col-span-2">
                    <span className="mb-1 block text-xs font-medium text-foreground-tertiary">
                        Subjects for {selectedClass.name}
                    </span>
                    <div className="flex min-h-9 flex-wrap items-center gap-2 rounded-md border border-input bg-subtle/40 px-3 py-2">
                        {selectedClass.subjects.length > 0 ? (
                            selectedClass.subjects.map((subject) => (
                                <span key={subject.id} className="rounded-full bg-info-soft px-2.5 py-1 text-xs font-medium text-info-ink">
                                    {subject.name}
                                </span>
                            ))
                        ) : (
                            <span className="text-xs text-foreground-faint">
                                No subjects assigned to this class yet.
                            </span>
                        )}
                    </div>
                </div>
            )}

            {/* Roll number */}
            <div>
                <label className="mb-1 block text-xs font-medium text-foreground-tertiary">
                    Roll Number
                </label>
                <Input placeholder="Generated automatically" {...field('roll_number')} readOnly={rollNumberReadOnly} />
                <InputError message={errors.roll_number} className="mt-1" />
            </div>

            {/* Gender */}
            <div>
                <label className="mb-1 block text-xs font-medium text-foreground-tertiary">
                    Gender
                </label>
                <select
                    className="h-9 w-full rounded-md border border-input bg-background px-3 text-sm shadow-xs"
                    {...field('gender')}
                >
                    <option value="">— Select —</option>
                    <option value="male">Male</option>
                    <option value="female">Female</option>
                    <option value="other">Other</option>
                </select>
                <InputError message={errors.gender} className="mt-1" />
            </div>

            {/* Status */}
            <div>
                <label className="mb-1 block text-xs font-medium text-foreground-tertiary">
                    Status
                </label>
                <select
                    className="h-9 w-full rounded-md border border-input bg-background px-3 text-sm shadow-xs"
                    {...field('status')}
                >
                    <option value="active">Active</option>
                    <option value="pending_admission">Pending Admission</option>
                    <option value="inactive">Inactive</option>
                    <option value="suspended">Suspended</option>
                    <option value="transferred">Transferred</option>
                    <option value="graduated">Graduated</option>
                    <option value="dropped">Dropped</option>
                    <option value="withdrawn">Withdrawn</option>
                </select>
                <InputError message={errors.status} className="mt-1" />
            </div>

            {/* Admission date */}
            <div>
                <label className="mb-1 block text-xs font-medium text-foreground-tertiary">
                    Admission Date
                </label>
                <Input type="date" {...field('admission_date')} />
                <InputError message={errors.admission_date} className="mt-1" />
            </div>

            {/* Session */}
            <div>
                <label className="mb-1 block text-xs font-medium text-foreground-tertiary">
                    Academic Session
                </label>
                <select
                    className="h-9 w-full rounded-md border border-input bg-background px-3 text-sm shadow-xs"
                    disabled={Boolean(selectedClass?.academic_session_id)}
                    {...field('academic_session_id')}
                >
                    <option value="">— Select session —</option>
                    {selectedClass?.academic_session_id && !academicSessions.some((session) => session.id === selectedClass.academic_session_id) && <option value={selectedClass.academic_session_id}>{selectedClass.session}</option>}
                    {academicSessions.map((session) => (
                        <option key={session.id} value={session.id}>
                            {session.name}{session.is_current ? ' (Current)' : ''}
                        </option>
                    ))}
                </select>
                <InputError message={errors.academic_session_id} className="mt-1" />
            </div>
        </div>
    );
}

// ─── Page ─────────────────────────────────────────────────────────────────────

export default function Students({
    students,
    classes,
    academicSessions,
    branches,
    sections,
    teachers,
    overview,
    filters,
    canManageStudents,
    admissionStudent,
}: Props) {
    const { url } = usePage();
    const admissionMode = new URL(url, typeof window === 'undefined' ? 'http://localhost' : window.location.origin).pathname === '/admin/admission';
    const { state: sidebarState } = useSidebar();
    const isMobile = useIsMobile();
    // Dialog content is portaled to document.body, outside the sidebar CSS variable scope.
    const admissionLeft = isMobile ? '0px' : sidebarState === 'collapsed' ? '3rem' : '16rem';
    // Add form state
    const [showAdd, setShowAdd] = useState(admissionMode);
    const [addData, setAddData] = useState<StudentFormData>(() => admissionStudent ?? emptyForm);
    const [addErrors, setAddErrors] = useState<FormErrors>({});
    const [addProcessing, setAddProcessing] = useState(false);
    const [addPhoto, setAddPhoto] = useState<File | null>(null);

    useEffect(() => {
        if (admissionMode) {
            if (admissionStudent) {
                const { id: _studentId, ...studentData } = admissionStudent;
                setAddData({ ...emptyForm, ...studentData });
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
        router.get(index.url(), clean, { preserveState: true, replace: true });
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
        router.get(index.url(), {}, { preserveState: true, replace: true });
    }

    function toggleSelected(id: number) {
        setSelectedIds((ids) =>
            ids.includes(id)
                ? ids.filter((selectedId) => selectedId !== id)
                : [...ids, id],
        );
    }

    function bulkPromoteSelected() {
        if (selectedIds.length === 0) return;

        const targetClassId = window.prompt('Enter target class ID');
        const academicYear = window.prompt('Enter target academic year');
        if (!targetClassId || !academicYear) return;

        router.post(
            bulkPromote.url(),
            {
                student_ids: selectedIds,
                class_id: targetClassId,
                academic_year: academicYear,
            },
            {
                onSuccess: () => setSelectedIds([]),
            },
        );
    }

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
        setAddData({ ...emptyForm, class_id: classId, branch_id: branch, roll_number: generateRollNumber(), academic_session_id: selectedClass?.academic_session_id ? String(selectedClass.academic_session_id) : '', session: selectedClass?.session ?? '', section_id: eligibleSections.length === 1 ? String(eligibleSections[0].id) : '' });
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
        Object.entries(addData).forEach(([key, value]) => payload.append(key, value));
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
                                onClick={bulkPromoteSelected}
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
                {canManageStudents && (
                    <Dialog
                        open={showAdd}
                        modal={!admissionMode}
                        onOpenChange={(open) => {
                            if (open) openAdd();
                            else if (admissionMode) router.visit('/admin/students');
                            else closeAdd();
                        }}
                    >
                        <DialogContent className={admissionMode
                            ? 'fixed inset-0 left-0 top-0 z-50 h-[100dvh] w-screen max-w-none translate-x-0 translate-y-0 gap-0 overflow-y-auto rounded-none border-0 bg-card p-0 shadow-none sm:max-w-none [&>button]:hidden'
                            : 'max-h-[calc(100svh-2rem)] gap-0 overflow-y-auto rounded-2xl border-border bg-card p-0 sm:max-w-2xl'}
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
                            <DialogHeader className="flex-row items-center gap-3 space-y-0 border-b border-border px-6 py-5 text-left">
                                <span className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-brand/10 text-brand-ink">
                                    <UserPlus
                                        className="size-5"
                                        aria-hidden="true"
                                    />
                                </span>
                                <div className="space-y-1">
                                    <DialogTitle className="text-foreground">
                                        {admissionStudent ? 'Edit Student Admission' : admissionMode ? 'Student Admission' : 'Add New Student'}
                                    </DialogTitle>
                                    <DialogDescription>
                                        Enter the student&apos;s details. Fields
                                        marked * are required.
                                    </DialogDescription>
                                </div>
                            </DialogHeader>
                            <form onSubmit={submitAdd} noValidate>
                                <div className="px-6 py-5">
                                    <StudentFormFields
                                        data={addData}
                                        errors={addErrors}
                                        classes={classes}
                                        academicSessions={academicSessions}
                                        branches={branches}
                                        sections={sections}
                                        teachers={teachers}
                                        onChange={handleAddField}
                                        rollNumberReadOnly
                                        className="grid gap-4 sm:grid-cols-2"
                                    />
                                    <div className="mt-4"><label className="mb-1 block text-xs font-medium text-foreground-tertiary">Student photo</label><Input type="file" accept="image/jpeg,image/png,image/webp" onChange={(event) => setAddPhoto(event.target.files?.[0] ?? null)} /><InputError message={addErrors.photo} className="mt-1" /></div>
                                    <section className="mt-6 border-t border-border pt-5">
                                        <h3 className="font-semibold">Parent / guardian</h3>
                                        <p className="mt-1 text-xs text-foreground-tertiary">Link an existing parent account with the guardian email, or create one below.</p>
                                        <div className="mt-4 grid gap-4 sm:grid-cols-2">
                                            <div><label className="mb-1 block text-xs font-medium">Guardian name</label><Input value={addData.guardian_name} onChange={(e) => handleAddField('guardian_name', e.target.value)} /><InputError message={addErrors.guardian_name} className="mt-1" /></div>
                                            <div><label className="mb-1 block text-xs font-medium">Relationship</label><Input value={addData.guardian_relationship} onChange={(e) => handleAddField('guardian_relationship', e.target.value)} /></div>
                                            <div><label className="mb-1 block text-xs font-medium">Mobile number</label><Input value={addData.guardian_phone} onChange={(e) => handleAddField('guardian_phone', e.target.value)} /></div>
                                            <div><label className="mb-1 block text-xs font-medium">Email / login</label><Input type="email" value={addData.guardian_email} onChange={(e) => handleAddField('guardian_email', e.target.value)} /><InputError message={addErrors.guardian_email} className="mt-1" /></div>
                                            <div><label className="mb-1 block text-xs font-medium">WhatsApp number</label><Input value={addData.guardian_whatsapp} onChange={(e) => handleAddField('guardian_whatsapp', e.target.value)} /></div>
                                            <div><label className="mb-1 block text-xs font-medium">CNIC (optional)</label><Input value={addData.guardian_cnic} onChange={(e) => handleAddField('guardian_cnic', e.target.value)} /></div>
                                            <div><label className="mb-1 block text-xs font-medium">Occupation</label><Input value={addData.guardian_occupation} onChange={(e) => handleAddField('guardian_occupation', e.target.value)} /></div>
                                            <div><label className="mb-1 block text-xs font-medium">Emergency contact</label><Input value={addData.emergency_contact} onChange={(e) => handleAddField('emergency_contact', e.target.value)} /></div>
                                        </div>
                                    </section>
                                    <section className="mt-6 border-t border-border pt-5">
                                        <h3 className="font-semibold">Login accounts</h3>
                                        <div className="mt-3 space-y-3 text-sm">
                                            <label className="flex items-start gap-3"><input type="checkbox" className="mt-1" checked={addData.create_student_account === '1'} onChange={(e) => handleAddField('create_student_account', e.target.checked ? '1' : '0')} /><span><span className="block font-medium">Create student portal login</span><span className="text-xs text-foreground-tertiary">A secure password setup link will be sent to the student&apos;s email.</span></span></label>
                                            {addData.create_student_account === '1' && <div><label className="mb-1 block text-xs font-medium">Student email <span className="text-red-500">*</span></label><Input type="email" required readOnly={Boolean(admissionStudent)} value={addData.email} onChange={(e) => handleAddField('email', e.target.value)} /><InputError message={addErrors.email} className="mt-1" /></div>}
                                            <label className="flex items-start gap-3"><input type="checkbox" className="mt-1" checked={addData.create_parent_account === '1'} onChange={(e) => handleAddField('create_parent_account', e.target.checked ? '1' : '0')} /><span><span className="block font-medium">Create parent login</span><span className="text-xs text-foreground-tertiary">Requires a unique guardian email. Existing parent logins are linked.</span></span></label>
                                            <InputError message={addErrors.create_parent_account} />
                                        </div>
                                    </section>
                                </div>
                                <DialogFooter className="gap-2 border-t border-border bg-muted px-6 py-4 sm:gap-2">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() => admissionMode ? router.visit('/admin/students') : closeAdd()}
                                        disabled={addProcessing}
                                    >
                                        Cancel
                                    </Button>
                                    <Button
                                        type="submit"
                                        disabled={addProcessing}
                                        className="bg-brand text-white hover:bg-brand-hover"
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
                                        {addProcessing ? 'Saving…' : admissionStudent ? 'Save Changes' : 'Save Student'}
                                    </Button>
                                </DialogFooter>
                            </form>
                        </DialogContent>
                    </Dialog>
                )}

                <Dialog open={credentialFlash !== null} onOpenChange={(open) => !open && setCredentialFlash(null)}>
                    <DialogContent className="rounded-2xl border-border bg-card sm:max-w-lg">
                        <DialogHeader><DialogTitle>Portal setup email</DialogTitle><DialogDescription>The account holder can create a password using the secure link sent by email.</DialogDescription></DialogHeader>
                        <div className="space-y-3">
                            <p className="text-sm">Admission completed for <strong>{credentialFlash?.student}</strong>.</p>
                            {credentialFlash?.emails.map((email) => <div key={email} className="rounded-lg border border-border p-4 text-sm"><p className="font-semibold">Portal setup email sent</p><p className="mt-2">A secure password setup link was sent to <code>{email}</code>. The student can use that email to sign in after setting a password.</p></div>)}
                            {credentialFlash?.failed.map((email) => <div key={email} className="rounded-lg border border-amber-300 p-4 text-sm"><p className="font-semibold">Email not sent</p><p className="mt-2">We could not send the password setup link to <code>{email}</code>. Check the mail settings, then use Forgot password to retry.</p></div>)}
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
                                                            <Link
                                                                href={show.url({
                                                                    student:
                                                                        student.id,
                                                                })}
                                                                className="font-semibold hover:underline"
                                                            >
                                                                {student.name}
                                                            </Link>
                                                            <div className="mt-1 flex flex-wrap gap-1.5 text-[10px] font-medium">
                                                                <span className={`rounded-full px-2 py-0.5 ${student.student_login?.active ? 'bg-success-soft text-success-ink' : 'bg-subtle text-foreground-tertiary'}`}>Student login {student.student_login ? (student.student_login.active ? 'active' : 'disabled') : 'not created'}</span>
                                                                <span className={`rounded-full px-2 py-0.5 ${student.parent_login?.active ? 'bg-success-soft text-success-ink' : 'bg-subtle text-foreground-tertiary'}`}>Parent login {student.parent_login ? (student.parent_login.active ? 'active' : 'disabled') : 'not created'}</span>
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
                                                                            branches={branches}
                                                                            sections={sections}
                                                                            teachers={teachers}
                                                                            onChange={
                                                                                handleEditField
                                                                            }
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

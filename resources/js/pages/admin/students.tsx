import { Head, Link, router } from '@inertiajs/react';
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
import React, { useState } from 'react';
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

// ─── Types ────────────────────────────────────────────────────────────────────

interface Student {
    id: number;
    name: string;
    father_name: string | null;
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
}

interface Props extends Record<string, unknown> {
    students: PaginatedStudents;
    classes: ClassOption[];
    academicSessions: AcademicSessionOption[];
    overview: StudentOverview;
    filters: Filters;
    canManageStudents: boolean;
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
}

interface FormErrors {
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
        name: s.name,
        father_name: s.father_name ?? '',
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
    onChange,
    className = 'grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4',
}: {
    data: StudentFormData;
    errors: FormErrors;
    classes: ClassOption[];
    academicSessions: AcademicSessionOption[];
    onChange: (key: keyof StudentFormData, value: string) => void;
    className?: string;
}) {
    const field = (key: keyof StudentFormData) => ({
        value: data[key],
        onChange: (
            e: React.ChangeEvent<HTMLInputElement | HTMLSelectElement>,
        ) => onChange(key, e.target.value),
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

            {/* Class */}
            <div>
                <label className="mb-1 block text-xs font-medium text-foreground-tertiary">
                    Class
                </label>
                <select
                    className="h-9 w-full rounded-md border border-input bg-background px-3 text-sm shadow-xs"
                    {...field('class_id')}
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

            {/* Roll number */}
            <div>
                <label className="mb-1 block text-xs font-medium text-foreground-tertiary">
                    Roll Number
                </label>
                <Input placeholder="e.g. 001" {...field('roll_number')} />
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
                    {...field('academic_session_id')}
                >
                    <option value="">— Select session —</option>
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
    overview,
    filters,
    canManageStudents,
}: Props) {
    // Add form state
    const [showAdd, setShowAdd] = useState(false);
    const [addData, setAddData] = useState<StudentFormData>(emptyForm);
    const [addErrors, setAddErrors] = useState<FormErrors>({});
    const [addProcessing, setAddProcessing] = useState(false);

    // Edit state — keyed by student id
    const [editingId, setEditingId] = useState<number | null>(null);
    const [editData, setEditData] = useState<StudentFormData>(emptyForm);
    const [editErrors, setEditErrors] = useState<FormErrors>({});
    const [editProcessing, setEditProcessing] = useState(false);

    // Filter state (controlled locally, applied on change)
    const [search, setSearch] = useState(filters.search ?? '');
    const [classId, setClassId] = useState(filters.class_id ?? '');
    const [status, setStatus] = useState(filters.status ?? '');
    const [trashed, setTrashed] = useState(filters.trashed ?? '0');
    const [selectedIds, setSelectedIds] = useState<number[]>([]);

    // ── Filter helpers ──────────────────────────────────────────────────────

    function applyFilters(overrides: Partial<Filters> = {}) {
        const params: Filters = {
            search: search || undefined,
            class_id: classId || undefined,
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

    const hasFilters = search || classId || status || trashed === '1';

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
        setAddData({ ...emptyForm, class_id: classId });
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
    }

    function submitAdd(e: React.FormEvent) {
        e.preventDefault();
        setAddProcessing(true);
        router.post(store.url(), addData as unknown as Record<string, string>, {
            preserveScroll: true,
            onSuccess: () => {
                const name = addData.name.trim();
                closeAdd();
                toast.success(`${name || 'Student'} added successfully.`);
            },
            onError: (errs) => setAddErrors(errs as FormErrors),
            onFinish: () => setAddProcessing(false),
        });
    }

    // ── Edit form ───────────────────────────────────────────────────────────

    function startEdit(student: Student) {
        setEditingId(student.id);
        setEditData(formDataFromStudent(student));
        setEditErrors({});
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

    // ── Pagination ──────────────────────────────────────────────────────────

    function goToPage(url: string | null) {
        if (!url) return;
        router.get(url, {}, { preserveState: true, replace: true });
    }

    // ─── Render ──────────────────────────────────────────────────────────────

    return (
        <>
            <Head title="Students" />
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
                        onOpenChange={(open) => (open ? openAdd() : closeAdd())}
                    >
                        <DialogContent className="max-h-[calc(100svh-2rem)] gap-0 overflow-y-auto rounded-2xl border-border bg-card p-0 sm:max-w-2xl">
                            <DialogHeader className="flex-row items-center gap-3 space-y-0 border-b border-border px-6 py-5 text-left">
                                <span className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-brand/10 text-brand-ink">
                                    <UserPlus
                                        className="size-5"
                                        aria-hidden="true"
                                    />
                                </span>
                                <div className="space-y-1">
                                    <DialogTitle className="text-foreground">
                                        Add New Student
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
                                        onChange={handleAddField}
                                        className="grid gap-4 sm:grid-cols-2"
                                    />
                                </div>
                                <DialogFooter className="gap-2 border-t border-border bg-muted px-6 py-4 sm:gap-2">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={closeAdd}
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
                                        {addProcessing ? 'Saving…' : 'Save Student'}
                                    </Button>
                                </DialogFooter>
                            </form>
                        </DialogContent>
                    </Dialog>
                )}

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

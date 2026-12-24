import { Head, Link, router } from '@inertiajs/react';
import {
    AlertTriangle,
    BookOpen,
    CalendarDays,
    Check,
    CheckCircle2,
    GraduationCap,
    Layers,
    Loader2,
    Pencil,
    PlusCircle,
    Search,
    Trash2,
    Users,
    X,
    XCircle,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import { toast } from 'sonner';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { index as studentsIndex } from '@/routes/admin/students';
import { destroy, store, update } from '@/routes/admin/classes';
import { AcademicTabs } from '@/components/admin/academic-tabs';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import { useStatusWords } from '@/lib/status-words';

// ─── Types ───────────────────────────────────────────────────────────────────

interface ClassItem {
    id: number;
    name: string;
    code: string | null;
    description: string | null;
    capacity: number | null;
    type: string;
    department_id: number | null;
    department_name: string | null;
    session: string;
    academic_session_id: number | null;
    is_active: boolean;
    /** Number of *active* students enrolled (see ClassController@index). */
    student_count: number;
    sections_count: number;
    subjects_count: number;
}

interface AcademicSessionOption {
    id: number;
    name: string;
    code: string;
    is_current: boolean;
    is_active: boolean;
}

interface DepartmentOption {
    id: number;
    name: string;
    name_ur: string | null;
    is_active: boolean;
}

interface Props {
    classes: ClassItem[];
    academicSessions: AcademicSessionOption[];
    departments: DepartmentOption[];
}

type StatusFilter = 'all' | 'active' | 'inactive';

// ─── Constants ───────────────────────────────────────────────────────────────

const CLASS_TYPES = [
    { value: 'hifz', labelKey: 'classes.hifz' },
    { value: 'nazra', labelKey: 'classes.nazra' },
    { value: 'dars_e_nizami', labelKey: 'admission.form.programDars' },
    { value: 'tajweed', labelKey: 'classes.tajweed' },
    { value: 'arabic', labelKey: 'rules.language.ar' },
    { value: 'modern', labelKey: 'classes.modern' },
    { value: 'general', labelKey: 'madrasa.category.general' },
] as const;

type ClassType = (typeof CLASS_TYPES)[number]['value'];

/** Visual identity per class type. Theme tokens only, so both modes stay readable. */
const TYPE_STYLES: Record<
    ClassType,
    {
        tile: string;
        bar: string;
        badge: string;
        labelKey: TranslationKey;
    }
> = {
    hifz: {
        tile: 'bg-success-soft text-success-ink',
        bar: 'bg-success-ink',
        badge: 'bg-success-soft text-success-ink ring-success-border',
        labelKey: 'classes.hifz',
    },
    nazra: {
        tile: 'bg-warning-soft text-warning-ink',
        bar: 'bg-warning-ink',
        badge: 'bg-warning-soft text-warning-ink ring-warning-border',
        labelKey: 'classes.nazra',
    },
    dars_e_nizami: {
        tile: 'bg-iris-soft text-iris-ink',
        bar: 'bg-iris-ink',
        badge: 'bg-iris-soft text-iris-ink ring-iris-border',
        labelKey: 'admission.form.programDars',
    },
    tajweed: {
        tile: 'bg-info-soft text-info-ink',
        bar: 'bg-info-ink',
        badge: 'bg-info-soft text-info-ink ring-info-border',
        labelKey: 'classes.tajweed',
    },
    arabic: {
        tile: 'bg-danger-soft text-danger-ink',
        bar: 'bg-danger-ink',
        badge: 'bg-danger-soft text-danger-ink ring-danger-border',
        labelKey: 'rules.language.ar',
    },
    modern: {
        tile: 'bg-info-soft text-info-ink',
        bar: 'bg-info-ink',
        badge: 'bg-info-soft text-info-ink ring-info-border',
        labelKey: 'classes.modern',
    },
    general: {
        tile: 'bg-subtle text-foreground-secondary',
        bar: 'bg-foreground-faint',
        badge: 'bg-subtle text-foreground-secondary ring-border',
        labelKey: 'madrasa.category.general',
    },
};

function typeStyle(type: string) {
    return (
        TYPE_STYLES[type as ClassType] ?? {
            tile: 'bg-subtle text-foreground-secondary',
            bar: 'bg-foreground-faint',
            badge: 'bg-subtle text-foreground-secondary ring-border',
            labelKey: null,
        }
    );
}

// ─── Form data ───────────────────────────────────────────────────────────────

interface ClassFormData {
    name: string;
    code: string;
    description: string;
    capacity: string;
    type: ClassType;
    department_id: string;
    academic_session_id: string;
    is_active: boolean;
}

type ClassFormErrors = Partial<Record<keyof ClassFormData, string>>;

const emptyForm = (
    sessions: AcademicSessionOption[],
    departments: DepartmentOption[],
): ClassFormData => ({
    name: '',
    code: '',
    description: '',
    capacity: '',
    type: 'hifz',
    department_id: String(
        departments.find((department) => department.is_active)?.id ?? '',
    ),
    academic_session_id: String(
        sessions.find((session) => session.is_current && session.is_active)
            ?.id ??
            sessions.find((session) => session.is_active)?.id ??
            '',
    ),
    is_active: true,
});

const selectClass =
    'h-9 w-full rounded-md border border-input bg-transparent px-3 text-sm shadow-xs outline-none transition-[color,box-shadow] focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 dark:bg-input/30';

// ─── Stat tile ───────────────────────────────────────────────────────────────

function StatTile({
    icon: Icon,
    label,
    value,
    hint,
    tone,
}: {
    icon: typeof Layers;
    label: string;
    value: number | string;
    hint?: string;
    tone: string;
}) {
    return (
        <div className="flex items-center gap-3 rounded-2xl border border-border bg-card p-3 shadow-xs sm:p-4">
            <span
                className={`flex size-9 shrink-0 items-center justify-center rounded-xl sm:size-11 ${tone}`}
            >
                <Icon className="size-5" aria-hidden="true" />
            </span>
            <div className="min-w-0">
                <p className="text-xs leading-tight font-medium text-muted-foreground">
                    {label}
                </p>
                <p className="text-2xl leading-tight font-bold text-foreground">
                    {value}
                </p>
                {hint && (
                    <p className="truncate text-[11px] text-foreground-faint">
                        {hint}
                    </p>
                )}
            </div>
        </div>
    );
}

// ─── Create / edit modal ─────────────────────────────────────────────────────

function ClassFormDialog({
    open,
    editing,
    academicSessions,
    departments,
    onClose,
}: {
    open: boolean;
    editing: ClassItem | null;
    academicSessions: AcademicSessionOption[];
    departments: DepartmentOption[];
    onClose: () => void;
}) {
    const { t } = useI18n();
    const [data, setData] = useState<ClassFormData>(() =>
        emptyForm(academicSessions, departments),
    );
    const [errors, setErrors] = useState<ClassFormErrors>({});
    const [submitting, setSubmitting] = useState(false);
    const [syncedFor, setSyncedFor] = useState<string | null>(null);

    // Reset the form whenever the dialog opens for a different target.
    const key = open ? (editing ? `edit-${editing.id}` : 'create') : null;
    if (key !== syncedFor) {
        setSyncedFor(key);
        if (key) {
            setData(
                editing
                    ? {
                          name: editing.name,
                          code: editing.code ?? '',
                          description: editing.description ?? '',
                          capacity: editing.capacity?.toString() ?? '',
                          type: editing.type as ClassType,
                          department_id: String(editing.department_id ?? ''),
                          academic_session_id: String(
                              editing.academic_session_id ?? '',
                          ),
                          is_active: editing.is_active,
                      }
                    : emptyForm(academicSessions, departments),
            );
            setErrors({});
        }
    }

    function set<K extends keyof ClassFormData>(k: K, v: ClassFormData[K]) {
        setData((prev) => ({ ...prev, [k]: v }));
        setErrors((prev) => ({ ...prev, [k]: undefined }));
    }

    function submit(e: React.FormEvent) {
        e.preventDefault();
        setSubmitting(true);
        const payload: Record<string, string | boolean> = { ...data };
        const options = {
            preserveScroll: true,
            onSuccess: () => {
                toast.success(
                    editing
                        ? t('classes.updated', { name: data.name })
                        : t('classes.created', { name: data.name }),
                );
                onClose();
            },
            onError: (errs: Record<string, string>) =>
                setErrors(errs as ClassFormErrors),
            onFinish: () => setSubmitting(false),
        };

        if (editing) {
            router.patch(update.url({ class: editing.id }), payload, options);
        } else {
            router.post(store.url(), payload, options);
        }
    }

    return (
        <Dialog
            open={open}
            onOpenChange={(o) => !o && !submitting && onClose()}
        >
            <DialogContent className="max-h-[calc(100svh-2rem)] gap-0 overflow-y-auto rounded-2xl border-border bg-card p-0 sm:max-w-lg">
                <DialogHeader className="flex-row items-center gap-3 space-y-0 border-b border-border px-6 py-5 text-left">
                    <span className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-brand/10 text-brand-ink">
                        {editing ? (
                            <Pencil className="size-5" aria-hidden="true" />
                        ) : (
                            <BookOpen className="size-5" aria-hidden="true" />
                        )}
                    </span>
                    <div className="space-y-1">
                        <DialogTitle className="text-foreground">
                            {editing ? t('classes.editClass') : t('classes.addNewClass')}
                        </DialogTitle>
                        <DialogDescription>
                            {editing
                                ? t('classes.updateTheClassDetailsBelow')
                                : t('classes.createAClassToStart')}
                        </DialogDescription>
                    </div>
                </DialogHeader>

                <form onSubmit={submit} noValidate>
                    <div className="grid gap-4 px-6 py-5 sm:grid-cols-2">
                        <div className="sm:col-span-2">
                            <label
                                htmlFor="class-name"
                                className="mb-1 block text-xs font-medium text-foreground-tertiary"
                            >
                                {t('classes.className')}
                                <span className="text-danger-ink">*</span>
                            </label>
                            <Input
                                id="class-name"
                                dir="auto"
                                autoFocus
                                value={data.name}
                                onChange={(e) => set('name', e.target.value)}
                                placeholder={t('classes.eGHifzGroupA')}
                                aria-invalid={!!errors.name}
                            />
                            <InputError
                                message={errors.name}
                                className="mt-1"
                            />
                        </div>

                        <div>
                            <label
                                htmlFor="class-code"
                                className="mb-1 block text-xs font-medium text-foreground-tertiary"
                            >
                                {t('classes.classCode')}
                            </label>
                            <Input
                                id="class-code"
                                value={data.code}
                                onChange={(e) => set('code', e.target.value)}
                                maxLength={30}
                                placeholder={t('classes.optionalUniqueCode')}
                                aria-invalid={!!errors.code}
                            />
                            <InputError message={errors.code} className="mt-1" />
                        </div>

                        <div>
                            <label
                                htmlFor="class-capacity"
                                className="mb-1 block text-xs font-medium text-foreground-tertiary"
                            >
                                {t('common.studentCapacity')}
                            </label>
                            <Input
                                id="class-capacity"
                                type="number"
                                min={1}
                                max={100000}
                                value={data.capacity}
                                onChange={(e) => set('capacity', e.target.value)}
                                placeholder={t('admission.form.unlimited')}
                                aria-invalid={!!errors.capacity}
                            />
                            <InputError
                                message={errors.capacity}
                                className="mt-1"
                            />
                        </div>

                        <div className="sm:col-span-2">
                            <label
                                htmlFor="class-description"
                                className="mb-1 block text-xs font-medium text-foreground-tertiary"
                            >
                                {t('platform.plans.about')}
                            </label>
                            <textarea
                                id="class-description"
                                value={data.description}
                                onChange={(e) =>
                                    set('description', e.target.value)
                                }
                                maxLength={2000}
                                rows={3}
                                className={`${selectClass} h-auto py-2`}
                                aria-invalid={!!errors.description}
                            />
                            <InputError
                                message={errors.description}
                                className="mt-1"
                            />
                        </div>

                        <div>
                            <label
                                htmlFor="class-department"
                                className="mb-1 block text-xs font-medium text-foreground-tertiary"
                            >
                                {t('apply.department_id')}
                                <span className="text-danger-ink">*</span>
                            </label>
                            <select
                                id="class-department"
                                required
                                value={data.department_id}
                                onChange={(e) =>
                                    set('department_id', e.target.value)
                                }
                                className={selectClass}
                                aria-invalid={!!errors.department_id}
                            >
                                <option value="">{t('classes.selectADepartment')}</option>
                                {departments
                                    .filter(
                                        (department) =>
                                            department.is_active ||
                                            department.id ===
                                                editing?.department_id,
                                    )
                                    .map((department) => (
                                        <option
                                            key={department.id}
                                            value={department.id}
                                        >
                                            {department.name}
                                            {department.is_active
                                                ? ''
                                                : t('common.inactiveInBrackets')}
                                        </option>
                                    ))}
                            </select>
                            <InputError
                                message={errors.department_id}
                                className="mt-1"
                            />
                        </div>

                        <div>
                            <label
                                htmlFor="class-type"
                                className="mb-1 block text-xs font-medium text-foreground-tertiary"
                            >
                                {t('exams.field.type')}{' '} <span className="text-danger-ink">*</span>
                            </label>
                            <select
                                id="class-type"
                                value={data.type}
                                onChange={(e) =>
                                    set('type', e.target.value as ClassType)
                                }
                                className={selectClass}
                            >
                                {CLASS_TYPES.map((type) => (
                                    <option key={type.value} value={type.value}>
                                        {t(type.labelKey)}
                                    </option>
                                ))}
                            </select>
                            <InputError
                                message={errors.type}
                                className="mt-1"
                            />
                        </div>

                        <div>
                            <label
                                htmlFor="class-session"
                                className="mb-1 block text-xs font-medium text-foreground-tertiary"
                            >
                                {t('offline.session')}
                                <span className="text-danger-ink">*</span>
                            </label>
                            <select
                                id="class-session"
                                required
                                value={data.academic_session_id}
                                onChange={(e) =>
                                    set('academic_session_id', e.target.value)
                                }
                                className={selectClass}
                                aria-invalid={!!errors.academic_session_id}
                            >
                                <option value="">
                                    {t('classes.selectAnAcademicSession')}
                                </option>
                                {academicSessions
                                    .filter(
                                        (session) =>
                                            session.is_active ||
                                            session.id ===
                                                editing?.academic_session_id,
                                    )
                                    .map((session) => (
                                        <option
                                            key={session.id}
                                            value={session.id}
                                        >
                                            {session.name} ({session.code})
                                            {session.is_active
                                                ? ''
                                                : t('common.inactiveInBrackets')}
                                        </option>
                                    ))}
                            </select>
                            <InputError
                                message={errors.academic_session_id}
                                className="mt-1"
                            />
                        </div>

                        {/* Status switch */}
                        <div className="sm:col-span-2">
                            <button
                                type="button"
                                role="switch"
                                aria-checked={data.is_active}
                                onClick={() =>
                                    set('is_active', !data.is_active)
                                }
                                className="flex w-full items-center justify-between gap-3 rounded-xl border border-border bg-muted px-4 py-3 text-left transition-colors hover:border-border-strong"
                            >
                                <span>
                                    <span className="block text-sm font-medium text-foreground">
                                        {t('classes.activeClass')}
                                    </span>
                                    <span className="block text-xs text-muted-foreground">
                                        {t('classes.inactiveClassesCantReceiveNew')}
                                    </span>
                                </span>
                                <span
                                    className={`relative inline-flex h-6 w-11 shrink-0 items-center rounded-full transition-colors ${
                                        data.is_active
                                            ? 'bg-brand'
                                            : 'bg-subtle-strong'
                                    }`}
                                >
                                    <span
                                        className={`inline-block size-5 rounded-full bg-white shadow transition-transform ${
                                            data.is_active
                                                ? 'translate-x-5.5 rtl:-translate-x-5.5'
                                                : 'translate-x-0.5 rtl:-translate-x-0.5'
                                        }`}
                                    />
                                </span>
                            </button>
                        </div>
                    </div>

                    <DialogFooter className="gap-2 border-t border-border bg-muted px-6 py-4 sm:gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={onClose}
                            disabled={submitting}
                        >
                            {t('admission.form.copy.cancel')}
                        </Button>
                        <Button
                            type="submit"
                            disabled={submitting}
                            className="bg-brand text-white hover:bg-brand-hover"
                        >
                            {submitting ? (
                                <Loader2
                                    className="size-4 animate-spin"
                                    aria-hidden="true"
                                />
                            ) : (
                                <Check className="size-4" aria-hidden="true" />
                            )}
                            {submitting
                                ? t('admission.form.saving')
                                : editing
                                  ? t('classes.saveChanges')
                                  : t('classes.createClass')}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

// ─── Delete confirmation modal ───────────────────────────────────────────────

function DeleteClassDialog({
    cls,
    onClose,
}: {
    cls: ClassItem | null;
    onClose: () => void;
}) {
    const { t } = useI18n();
    const [deleting, setDeleting] = useState(false);

    function confirmDelete() {
        if (!cls) return;
        setDeleting(true);
        const name = cls.name;
        router.delete(destroy.url({ class: cls.id }), {
            preserveScroll: true,
            onSuccess: () => {
                toast.success(t('classes.deleted', { name }));
                onClose();
            },
            onError: () => toast.error(t('classes.couldNotDeleteThisClass')),
            onFinish: () => setDeleting(false),
        });
    }

    return (
        <Dialog open={!!cls} onOpenChange={(o) => !o && !deleting && onClose()}>
            <DialogContent className="rounded-2xl border-border bg-card sm:max-w-md">
                <DialogHeader className="items-center text-center sm:items-start sm:text-left">
                    <span className="mb-2 flex size-11 items-center justify-center rounded-full bg-danger-soft text-danger-ink">
                        <AlertTriangle className="size-5" aria-hidden="true" />
                    </span>
                    <DialogTitle className="text-foreground">
                        {t('classes.deleteThisClass')}
                    </DialogTitle>
                    <DialogDescription>
                        <span
                            dir="auto"
                            className="font-semibold text-foreground"
                        >
                            {cls?.name}
                        </span>{t('classes.willBePermanentlyRemovedThis')}
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter className="gap-2 sm:gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        onClick={onClose}
                        disabled={deleting}
                    >
                        {t('admission.form.copy.cancel')}
                    </Button>
                    <Button
                        type="button"
                        variant="destructive"
                        onClick={confirmDelete}
                        disabled={deleting}
                    >
                        {deleting ? (
                            <Loader2
                                className="size-4 animate-spin"
                                aria-hidden="true"
                            />
                        ) : (
                            <Trash2 className="size-4" aria-hidden="true" />
                        )}
                        {deleting ? t('classes.deleting') : t('classes.deleteClass')}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

// ─── Class card ──────────────────────────────────────────────────────────────

function ClassCard({
    cls,
    maxStudents,
    onEdit,
    onDelete,
}: {
    cls: ClassItem;
    maxStudents: number;
    onEdit: () => void;
    onDelete: () => void;
}) {
    const { t } = useI18n();
    const style = typeStyle(cls.type);
    const canDelete = cls.student_count === 0;
    const fill =
        maxStudents > 0
            ? Math.round((cls.student_count / maxStudents) * 100)
            : 0;

    return (
        <article
            className={`group flex flex-col rounded-2xl border border-border bg-card shadow-xs transition-all duration-200 hover:-translate-y-0.5 hover:border-brand/30 hover:shadow-md ${
                cls.is_active ? '' : 'opacity-75 hover:opacity-100'
            }`}
        >
            <div className="flex flex-1 flex-col p-5">
                {/* Header */}
                <div className="flex items-start gap-3">
                    <span
                        className={`flex size-11 shrink-0 items-center justify-center rounded-xl ${style.tile}`}
                    >
                        <GraduationCap className="size-5" aria-hidden="true" />
                    </span>
                    <div className="min-w-0 flex-1">
                        <h3
                            title={cls.name}
                            className="line-clamp-2 text-base leading-snug font-semibold text-foreground"
                        >
                            <bdi>{cls.name}</bdi>
                        </h3>
                        {cls.code && (
                            <p className="mt-0.5 text-xs text-muted-foreground">
                                {cls.code}
                            </p>
                        )}
                        <div className="mt-1.5 flex flex-wrap items-center gap-1.5">
                            {cls.department_name && (
                                <span className="rounded-full bg-muted px-2 py-0.5 text-[11px] font-medium text-foreground-tertiary">
                                    {cls.department_name}
                                </span>
                            )}
                            <span
                                className={`rounded-full px-2 py-0.5 text-[11px] font-semibold ring-1 ring-inset ${style.badge}`}
                            >
                                {style.labelKey ? t(style.labelKey) : cls.type}
                            </span>
                            {cls.is_active ? (
                                <span className="inline-flex items-center gap-1 rounded-full bg-success-soft px-2 py-0.5 text-[11px] font-semibold text-success-ink">
                                    <CheckCircle2
                                        className="size-3"
                                        aria-hidden="true"
                                    />
                                    {t('mobile.active')}
                                </span>
                            ) : (
                                <span className="inline-flex items-center gap-1 rounded-full bg-subtle px-2 py-0.5 text-[11px] font-semibold text-muted-foreground">
                                    <XCircle
                                        className="size-3"
                                        aria-hidden="true"
                                    />
                                    {t('mobile.inactive')}
                                </span>
                            )}
                        </div>
                    </div>
                </div>

                {/* Figures */}
                <div className="mt-5 flex items-end justify-between gap-3">
                    <div>
                        <p className="text-3xl leading-none font-bold text-foreground">
                            {cls.student_count}
                        </p>
                        <p className="mt-1 text-xs text-muted-foreground">
                            {t(
                                cls.student_count === 1
                                    ? 'classes.activeStudent'
                                    : 'classes.activeStudentsLabel',
                            )}
                        </p>
                    </div>
                    <span className="inline-flex items-center gap-1 rounded-lg bg-muted px-2 py-1 text-xs font-medium text-foreground-tertiary">
                        <CalendarDays className="size-3.5" aria-hidden="true" />
                        {cls.session}
                    </span>
                </div>

                <p className="mt-3 text-xs text-muted-foreground">
                    {t('classes.sectionsSubjects', { sections_count: cls.sections_count, subjects_count: cls.subjects_count })}
                    {cls.capacity === null
                        ? t('classes.unlimitedCapacity')
                        : t('classes.students', { student_count: cls.student_count, capacity: cls.capacity })}
                </p>
                {cls.description && (
                    <p className="mt-2 line-clamp-2 text-xs text-muted-foreground">
                        {cls.description}
                    </p>
                )}

                {/* Relative size vs. largest class */}
                <div className="mt-3" title={t('classes.ofTheLargestClass', { fill })}>
                    <div className="h-1.5 overflow-hidden rounded-full bg-subtle">
                        <div
                            className={`h-full rounded-full transition-[width] duration-500 ${style.bar}`}
                            style={{ width: `${fill}%` }}
                        />
                    </div>
                </div>
            </div>

            {/* Footer actions */}
            <div className="flex items-center gap-2 border-t border-border-subtle px-4 py-3">
                <Link
                    href={studentsIndex.url({ query: { class_id: cls.id } })}
                    className="inline-flex flex-1 items-center justify-center gap-1.5 rounded-lg px-2 py-1.5 text-xs font-semibold text-brand-ink transition-colors hover:bg-brand/10"
                >
                    <Users className="size-3.5" aria-hidden="true" />
                    {t('classes.viewStudents')}
                </Link>
                <Tooltip>
                    <TooltipTrigger asChild>
                        <button
                            type="button"
                            onClick={onEdit}
                            aria-label={t('common.editName', { name: cls.name })}
                            className="flex size-8 items-center justify-center rounded-lg text-foreground-tertiary transition-colors hover:bg-subtle hover:text-foreground"
                        >
                            <Pencil className="size-4" aria-hidden="true" />
                        </button>
                    </TooltipTrigger>
                    <TooltipContent>{t('classes.editClass2')}</TooltipContent>
                </Tooltip>
                <Tooltip>
                    <TooltipTrigger asChild>
                        {/* span keeps the tooltip working while the button is disabled */}
                        <span tabIndex={canDelete ? -1 : 0}>
                            <button
                                type="button"
                                onClick={onDelete}
                                disabled={!canDelete}
                                aria-label={t('common.deleteName', { name: cls.name })}
                                className="flex size-8 items-center justify-center rounded-lg text-danger-ink transition-colors hover:bg-danger-soft disabled:pointer-events-none disabled:text-foreground-faint disabled:opacity-50"
                            >
                                <Trash2 className="size-4" aria-hidden="true" />
                            </button>
                        </span>
                    </TooltipTrigger>
                    <TooltipContent>
                        {canDelete
                            ? t('classes.deleteClass2')
                            : t('classes.moveOrRemoveItsStudents')}
                    </TooltipContent>
                </Tooltip>
            </div>
        </article>
    );
}

// ─── Page ────────────────────────────────────────────────────────────────────

export default function ClassesPage({
    classes,
    academicSessions,
    departments,
}: Props) {
    const { t } = useI18n();
    const word = useStatusWords();
    const [formOpen, setFormOpen] = useState(false);
    const [editing, setEditing] = useState<ClassItem | null>(null);
    const [deleting, setDeleting] = useState<ClassItem | null>(null);

    const [search, setSearch] = useState('');
    const [typeFilter, setTypeFilter] = useState<string>('all');
    const [statusFilter, setStatusFilter] = useState<StatusFilter>('all');

    const stats = useMemo(() => {
        const active = classes.filter((c) => c.is_active).length;
        const students = classes.reduce((sum, c) => sum + c.student_count, 0);
        return {
            total: classes.length,
            active,
            inactive: classes.length - active,
            students,
            average: classes.length ? Math.round(students / classes.length) : 0,
            max: Math.max(0, ...classes.map((c) => c.student_count)),
        };
    }, [classes]);

    const typeCounts = useMemo(() => {
        const counts: Record<string, number> = {};
        classes.forEach((c) => (counts[c.type] = (counts[c.type] ?? 0) + 1));
        return counts;
    }, [classes]);

    const visible = useMemo(() => {
        const q = search.trim().toLowerCase();
        return classes.filter(
            (c) =>
                (typeFilter === 'all' || c.type === typeFilter) &&
                (statusFilter === 'all' ||
                    (statusFilter === 'active') === c.is_active) &&
                (!q ||
                    c.name.toLowerCase().includes(q) ||
                    c.session.toLowerCase().includes(q)),
        );
    }, [classes, search, typeFilter, statusFilter]);

    const hasFilters =
        search !== '' || typeFilter !== 'all' || statusFilter !== 'all';

    function openCreate() {
        setEditing(null);
        setFormOpen(true);
    }

    function openEdit(cls: ClassItem) {
        setEditing(cls);
        setFormOpen(true);
    }

    function clearFilters() {
        setSearch('');
        setTypeFilter('all');
        setStatusFilter('all');
    }

    const chip = (active: boolean) =>
        `inline-flex shrink-0 items-center gap-1.5 rounded-full border px-3 py-1.5 text-xs font-semibold transition-colors ${
            active
                ? 'border-brand bg-brand text-white shadow-sm'
                : 'border-border bg-card text-foreground-tertiary hover:border-brand/40 hover:text-foreground'
        }`;

    return (
        <>
            <Head title={t('offline.classes')} />
            <main className="min-h-[calc(100svh-72px)] bg-page px-3 py-5 sm:px-5 lg:px-7">
                <div className="mx-auto max-w-[1600px] space-y-5">
                    <AcademicTabs />
                    {/* ── Header ── */}
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h1 className="text-xl font-bold text-foreground sm:text-2xl">
                                {t('offline.classes')}
                            </h1>
                            <p className="text-sm text-muted-foreground">
                                {t('classes.organiseClassesSessionsAndEnrolment')}
                            </p>
                        </div>
                        <Button
                            onClick={openCreate}
                            disabled={
                                !academicSessions.some(
                                    (session) => session.is_active,
                                )
                            }
                            className="bg-brand text-white shadow-sm hover:bg-brand-hover"
                        >
                            <PlusCircle className="size-4" aria-hidden="true" />
                            {t('classes.addClass')}
                        </Button>
                    </div>
                    {!academicSessions.some((session) => session.is_active) && (
                        <p className="text-sm text-warning-ink">
                            {t('classes.createAnActiveAcademicSession')}
                        </p>
                    )}

                    {/* ── Summary ── */}
                    <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                        <StatTile
                            icon={Layers}
                            label={t('classes.totalClasses')}
                            value={stats.total}
                            hint={t('classes.programmeTypes', { count: Object.keys(typeCounts).length })}
                            tone="bg-brand/10 text-brand-ink"
                        />
                        <StatTile
                            icon={CheckCircle2}
                            label={t('classes.activeClasses')}
                            value={stats.active}
                            hint={t('classes.inactive', { inactive: stats.inactive })}
                            tone="bg-success-soft text-success-ink"
                        />
                        <StatTile
                            icon={Users}
                            label={t('classes.activeStudents')}
                            value={stats.students}
                            hint={t('classes.acrossAllClasses')}
                            tone="bg-info-soft text-info-ink"
                        />
                        <StatTile
                            icon={GraduationCap}
                            label={t('classes.averageClassSize')}
                            value={stats.average}
                            hint={t('classes.largest', { max: stats.max })}
                            tone="bg-iris-soft text-iris-ink"
                        />
                    </div>

                    {/* ── Toolbar ── */}
                    {classes.length > 0 && (
                        <div className="space-y-3 rounded-2xl border border-border bg-card p-3 shadow-xs sm:p-4">
                            <div className="flex flex-col gap-3 sm:flex-row sm:items-center">
                                <div className="relative flex-1">
                                    <Search
                                        className="pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2 text-foreground-faint"
                                        aria-hidden="true"
                                    />
                                    <Input
                                        value={search}
                                        onChange={(e) =>
                                            setSearch(e.target.value)
                                        }
                                        placeholder={t('classes.searchByClassNameOr')}
                                        aria-label={t('branches.searchClasses')}
                                        className="ps-9"
                                    />
                                </div>
                                <div
                                    role="radiogroup"
                                    aria-label={t('common.filterByStatus')}
                                    className="inline-flex shrink-0 rounded-lg border border-border bg-muted p-0.5"
                                >
                                    {(
                                        ['all', 'active', 'inactive'] as const
                                    ).map((s) => (
                                        <button
                                            key={s}
                                            type="button"
                                            role="radio"
                                            aria-checked={statusFilter === s}
                                            onClick={() => setStatusFilter(s)}
                                            className={`flex-1 rounded-md px-3 py-1.5 text-xs font-semibold transition-colors sm:flex-none ${
                                                statusFilter === s
                                                    ? 'bg-card text-foreground shadow-xs'
                                                    : 'text-muted-foreground hover:text-foreground'
                                            }`}
                                        >
                                            {s === 'all' ? t('mobile.all') : word(s)}
                                        </button>
                                    ))}
                                </div>
                            </div>

                            <div className="-mx-1 flex gap-2 overflow-x-auto px-1 pb-1">
                                <button
                                    type="button"
                                    onClick={() => setTypeFilter('all')}
                                    className={chip(typeFilter === 'all')}
                                >
                                    {t('classes.allTypes')}
                                    <span className="opacity-70">
                                        {classes.length}
                                    </span>
                                </button>
                                {CLASS_TYPES.filter(
                                    (type) => typeCounts[type.value],
                                ).map((type) => (
                                    <button
                                        key={type.value}
                                        type="button"
                                        onClick={() => setTypeFilter(type.value)}
                                        className={chip(typeFilter === type.value)}
                                    >
                                        {t(type.labelKey)}
                                        <span className="opacity-70">
                                            {typeCounts[type.value]}
                                        </span>
                                    </button>
                                ))}
                            </div>
                        </div>
                    )}

                    {/* ── Results ── */}
                    {classes.length === 0 ? (
                        <div className="flex flex-col items-center justify-center rounded-2xl border border-dashed border-border-strong bg-card py-16 text-center">
                            <span className="mb-4 flex size-14 items-center justify-center rounded-2xl bg-brand/10 text-brand-ink">
                                <BookOpen
                                    className="size-7"
                                    aria-hidden="true"
                                />
                            </span>
                            <p className="text-base font-semibold text-foreground">
                                {t('classes.noClassesYet')}
                            </p>
                            <p className="mt-1 mb-5 text-sm text-muted-foreground">
                                {t('classes.createYourFirstClassTo')}
                            </p>
                            <Button
                                onClick={openCreate}
                                disabled={
                                    !academicSessions.some(
                                        (session) => session.is_active,
                                    )
                                }
                                className="bg-brand text-white hover:bg-brand-hover"
                            >
                                <PlusCircle
                                    className="size-4"
                                    aria-hidden="true"
                                />
                                {t('classes.addClass')}
                            </Button>
                        </div>
                    ) : visible.length === 0 ? (
                        <div className="flex flex-col items-center justify-center rounded-2xl border border-dashed border-border-strong bg-card py-14 text-center">
                            <Search
                                className="mb-3 size-8 text-foreground-faint"
                                aria-hidden="true"
                            />
                            <p className="text-sm font-semibold text-foreground">
                                {t('classes.noClassesMatchYourFilters')}
                            </p>
                            <Button
                                variant="outline"
                                size="sm"
                                className="mt-4"
                                onClick={clearFilters}
                            >
                                <X className="size-4" aria-hidden="true" />
                                {t('classes.clearFilters')}
                            </Button>
                        </div>
                    ) : (
                        <section aria-label={t('offline.classes')} className="space-y-3">
                            <div className="flex items-center justify-between text-xs text-muted-foreground">
                                <span>
                                    {t('classes.showing')}
                                    <span className="font-semibold text-foreground">
                                        {visible.length}
                                    </span>{t('classes.ofClasses', { count: classes.length })}
                                </span>
                                {hasFilters && (
                                    <button
                                        type="button"
                                        onClick={clearFilters}
                                        className="inline-flex items-center gap-1 font-semibold text-brand-ink hover:underline"
                                    >
                                        <X
                                            className="size-3.5"
                                            aria-hidden="true"
                                        />
                                        {t('classes.clearFilters')}
                                    </button>
                                )}
                            </div>
                            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-4">
                                {visible.map((cls) => (
                                    <ClassCard
                                        key={cls.id}
                                        cls={cls}
                                        maxStudents={stats.max}
                                        onEdit={() => openEdit(cls)}
                                        onDelete={() => setDeleting(cls)}
                                    />
                                ))}
                            </div>
                        </section>
                    )}
                </div>
            </main>

            <ClassFormDialog
                open={formOpen}
                editing={editing}
                academicSessions={academicSessions}
                departments={departments}
                onClose={() => setFormOpen(false)}
            />
            <DeleteClassDialog
                cls={deleting}
                onClose={() => setDeleting(null)}
            />
        </>
    );
}

import { Head, Link, router } from '@inertiajs/react';
import {
    BookOpen,
    CheckCircle2,
    Pencil,
    Plus,
    Search,
    Trash2,
} from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { toast } from 'sonner';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { destroy, index, store, update } from '@/routes/admin/subjects';
import { AcademicTabs } from '@/components/admin/academic-tabs';
import { useI18n } from '@/lib/i18n';

type Subject = {
    id: number;
    name: string;
    code: string | null;
    description: string | null;
    category: string | null;
    weekly_periods: number | null;
    class_id: number;
    class_name: string;
    class_type: string;
    class_session: string | null;
    teacher_id: number | null;
    teacher_name: string;
    is_active: boolean;
    total_marks: number;
    passing_marks: number;
    unit_type: string;
    total_units: number | null;
    created_at: string | null;
};

type PageLink = { url: string | null; label: string; active: boolean };
type Page<T> = {
    data: T[];
    links: PageLink[];
    total: number;
    from: number | null;
    to: number | null;
};
type ClassOption = {
    id: number;
    name: string;
    type: string;
    session: string | null;
    is_active: boolean;
};
type StaffOption = { id: number; name: string };
type Filters = { search: string; class_id: string; status: string };

type Props = {
    subjects: Page<Subject>;
    classes: ClassOption[];
    staffUsers: StaffOption[];
    filters: Filters;
};

type SubjectForm = {
    name: string;
    code: string;
    description: string;
    category: string;
    weekly_periods: string;
    class_id: string;
    teacher_id: string;
    is_active: boolean;
    total_marks: string;
    passing_marks: string;
    unit_type: string;
    total_units: string;
};

type SubjectErrors = Partial<Record<keyof SubjectForm, string>>;

const emptyForm = (): SubjectForm => ({
    name: '',
    code: '',
    description: '',
    category: '',
    weekly_periods: '',
    class_id: '',
    teacher_id: '',
    is_active: true,
    total_marks: '100',
    passing_marks: '40',
    unit_type: 'custom',
    total_units: '',
});

const fieldClass =
    'h-10 w-full rounded-lg border border-input bg-background px-3 text-sm text-foreground outline-none transition focus-visible:border-ring focus-visible:ring-2 focus-visible:ring-ring/40';

function paginationLabel(label: string): string {
    return label.replace(/&laquo;/g, '«').replace(/&raquo;/g, '»');
}

export default function SubjectsPage({
    subjects,
    classes,
    staffUsers,
    filters,
}: Props) {
    const { t } = useI18n();
    const [search, setSearch] = useState(filters.search);
    const [classId, setClassId] = useState(filters.class_id);
    const [status, setStatus] = useState(filters.status || 'all');
    const [dialogOpen, setDialogOpen] = useState(false);
    const [editing, setEditing] = useState<Subject | null>(null);
    const [form, setForm] = useState<SubjectForm>(emptyForm);
    const [errors, setErrors] = useState<SubjectErrors>({});
    const [processing, setProcessing] = useState(false);

    function applyFilters(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        router.get(
            index.url({
                query: {
                    search: search || undefined,
                    class_id: classId || undefined,
                    status: status === 'all' ? undefined : status,
                },
            }),
            {},
            { preserveState: true, preserveScroll: true, replace: true },
        );
    }

    function openCreate() {
        setEditing(null);
        setForm({
            ...emptyForm(),
            class_id: classes[0] ? String(classes[0].id) : '',
        });
        setErrors({});
        setDialogOpen(true);
    }

    function openEdit(subject: Subject) {
        setEditing(subject);
        setForm({
            name: subject.name,
            code: subject.code ?? '',
            description: subject.description ?? '',
            category: subject.category ?? '',
            weekly_periods: subject.weekly_periods?.toString() ?? '',
            class_id: String(subject.class_id),
            teacher_id: subject.teacher_id ? String(subject.teacher_id) : '',
            is_active: subject.is_active,
            total_marks: String(subject.total_marks),
            passing_marks: String(subject.passing_marks),
            unit_type: subject.unit_type,
            total_units: subject.total_units?.toString() ?? '',
        });
        setErrors({});
        setDialogOpen(true);
    }

    function setField<K extends keyof SubjectForm>(
        key: K,
        value: SubjectForm[K],
    ) {
        setForm((current) => ({ ...current, [key]: value }));
        setErrors((current) => ({ ...current, [key]: undefined }));
    }

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        setProcessing(true);
        const options = {
            preserveScroll: true,
            onSuccess: () => {
                toast.success(
                    editing ? t('subjects.subjectUpdated') : t('subjects.subjectCreated'),
                );
                setDialogOpen(false);
            },
            onError: (validationErrors: Record<string, string>) =>
                setErrors(validationErrors as SubjectErrors),
            onFinish: () => setProcessing(false),
        };

        if (editing) {
            router.patch(update.url({ subject: editing.id }), form, options);
        } else {
            router.post(store.url(), form, options);
        }
    }

    function remove(subject: Subject) {
        if (
            !window.confirm(t('subjects.deleteThisCannotBeUndone', { name: subject.name }))
        ) {
            return;
        }

        router.delete(destroy.url({ subject: subject.id }), {
            preserveScroll: true,
            onSuccess: () => toast.success(t('subjects.subjectDeleted')),
            onError: () => toast.error(t('subjects.couldNotDeleteThisSubject')),
        });
    }

    return (
        <>
            <Head title={t('nav.subjects')} />
            <main className="w-full min-w-0 bg-[var(--page)] p-3 sm:p-5 xl:p-6">
                <div className="mx-auto flex w-full max-w-7xl flex-col gap-5">
                    <AcademicTabs />
                    <header className="flex flex-col justify-between gap-4 rounded-2xl bg-card p-5 shadow-xs sm:flex-row sm:items-center sm:p-6">
                        <div>
                            <p className="text-sm font-medium text-muted-foreground">
                                {t('common.academicManagement')}
                            </p>
                            <h1 className="mt-1 text-2xl font-bold text-foreground">
                                {t('nav.subjects')}
                            </h1>
                            <p className="mt-1 text-sm text-muted-foreground">
                                {t('subjects.manageSubjectsDarjaAssignmentsTeachers')}
                            </p>
                        </div>
                        <Button
                            onClick={openCreate}
                            disabled={classes.length === 0}
                        >
                            <Plus className="size-4" aria-hidden="true" />
                            {t('subjects.addSubject')}
                        </Button>
                    </header>

                    <section className="rounded-2xl border border-border bg-card p-4 shadow-xs sm:p-5">
                        <form
                            onSubmit={applyFilters}
                            className="grid gap-3 md:grid-cols-[minmax(12rem,1fr)_minmax(10rem,0.7fr)_minmax(9rem,0.6fr)_auto]"
                        >
                            <label className="relative">
                                <span className="sr-only">{t('subjects.searchSubjects')}</span>
                                <Search
                                    className="absolute start-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"
                                    aria-hidden="true"
                                />
                                <Input
                                    value={search}
                                    onChange={(event) =>
                                        setSearch(event.target.value)
                                    }
                                    placeholder={t('subjects.searchNameOrCode')}
                                    className="ps-9"
                                />
                            </label>
                            <select
                                className={fieldClass}
                                value={classId}
                                onChange={(event) =>
                                    setClassId(event.target.value)
                                }
                                aria-label={t('subjects.filterByDarjaClass')}
                            >
                                <option value="">{t('subjects.allDarjaClasses')}</option>
                                {classes.map((item) => (
                                    <option key={item.id} value={item.id}>
                                        {item.session
                                            ? `${item.name} — ${item.session}`
                                            : item.name}
                                    </option>
                                ))}
                            </select>
                            <select
                                className={fieldClass}
                                value={status}
                                onChange={(event) =>
                                    setStatus(event.target.value)
                                }
                                aria-label={t('common.filterByStatus')}
                            >
                                <option value="all">{t('dash.allStatuses')}</option>
                                <option value="active">{t('mobile.active')}</option>
                                <option value="inactive">{t('mobile.inactive')}</option>
                            </select>
                            <Button type="submit" variant="outline">
                                {t('applications.apply')}
                            </Button>
                        </form>

                        <div className="mt-4 overflow-x-auto">
                            <table className="table-stack w-full min-w-[760px] text-left text-sm">
                                <thead>
                                    <tr className="border-b border-border text-xs text-muted-foreground">
                                        <th className="px-3 py-3 font-medium">
                                            {t('madrasa.subjectName')}
                                        </th>
                                        <th className="px-3 py-3 font-medium">
                                            {t('subjects.darjaClass')}
                                        </th>
                                        <th className="px-3 py-3 font-medium">
                                            {t('role.staff')}
                                        </th>
                                        <th className="px-3 py-3 font-medium">
                                            {t('dash.status')}
                                        </th>
                                        <th className="px-3 py-3 font-medium">
                                            {t('madrasa.marks')}
                                        </th>
                                        <th className="px-3 py-3 text-right font-medium">
                                            {t('dash.actions')}
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-border">
                                    {subjects.data.map((subject) => (
                                        <tr
                                            key={subject.id}
                                            className="hover:bg-muted/30"
                                        >
                                            <td className="px-3 py-3">
                                                <p className="font-semibold text-foreground">
                                                    {subject.name}
                                                </p>
                                                <p className="mt-0.5 text-xs text-muted-foreground">
                                                    {[
                                                        subject.code,
                                                        subject.category,
                                                    ]
                                                        .filter(Boolean)
                                                        .join(' · ') ||
                                                        t('subjects.noCodeOrCategory')}
                                                </p>
                                            </td>
                                            <td data-label={t('dash.class')} className="px-3 py-3">
                                                <p className="font-medium">
                                                    {subject.class_name}
                                                </p>
                                                {subject.class_session && (
                                                    <p className="mt-0.5 text-xs text-muted-foreground">
                                                        {subject.class_session}
                                                    </p>
                                                )}
                                                <p className="mt-0.5 text-xs text-muted-foreground">
                                                    {subject.class_type}
                                                </p>
                                            </td>
                                            <td data-label={t('role.staff')} className="px-3 py-3">
                                                {subject.teacher_name}
                                            </td>
                                            <td data-label={t('dash.status')} className="px-3 py-3">
                                                <span
                                                    className={`inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-xs font-medium ${subject.is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-muted text-muted-foreground'}`}
                                                >
                                                    <CheckCircle2
                                                        className="size-3.5"
                                                        aria-hidden="true"
                                                    />
                                                    {subject.is_active
                                                        ? t('mobile.active')
                                                        : t('mobile.inactive')}
                                                </span>
                                            </td>
                                            <td data-label={t('madrasa.marks')} className="px-3 py-3 text-xs text-muted-foreground">
                                                {t('subjects.pass', { total_marks: subject.total_marks, passing_marks: subject.passing_marks })}
                                                {subject.weekly_periods && (
                                                    <span className="mt-1 block">
                                                        {t('subjects.periodsWeek', { weekly_periods: subject.weekly_periods })}
                                                    </span>
                                                )}
                                            </td>
                                            <td className="px-3 py-3">
                                                <div className="flex justify-end gap-2">
                                                    <Button
                                                        variant="outline"
                                                        size="sm"
                                                        onClick={() =>
                                                            openEdit(subject)
                                                        }
                                                        aria-label={t('common.editName', { name: subject.name })}
                                                    >
                                                        <Pencil
                                                            className="size-4"
                                                            aria-hidden="true"
                                                        />
                                                    </Button>
                                                    <Button
                                                        variant="outline"
                                                        size="sm"
                                                        onClick={() =>
                                                            remove(subject)
                                                        }
                                                        aria-label={t('common.deleteName', { name: subject.name })}
                                                    >
                                                        <Trash2
                                                            className="size-4 text-destructive"
                                                            aria-hidden="true"
                                                        />
                                                    </Button>
                                                </div>
                                            </td>
                                        </tr>
                                    ))}
                                    {subjects.data.length === 0 && (
                                        <tr>
                                            <td
                                                colSpan={6}
                                                className="px-3 py-16 text-center"
                                            >
                                                <BookOpen
                                                    className="mx-auto size-9 text-muted-foreground/60"
                                                    aria-hidden="true"
                                                />
                                                <p className="mt-3 font-semibold text-foreground">
                                                    {t('subjects.noSubjectsFound')}
                                                </p>
                                                <p className="mt-1 text-sm text-muted-foreground">
                                                    {t('subjects.createASubjectOrAdjust')}
                                                </p>
                                            </td>
                                        </tr>
                                    )}
                                </tbody>
                            </table>
                        </div>

                        <div className="mt-4 flex flex-col justify-between gap-3 border-t border-border pt-4 sm:flex-row sm:items-center">
                            <p className="text-xs text-muted-foreground">
                                {t('subjects.ofSubjects', { value: subjects.from ?? 0, value2: subjects.to ?? 0, total: subjects.total })}
                            </p>
                            <nav
                                aria-label={t('subjects.subjectPages')}
                                className="flex flex-wrap gap-1"
                            >
                                {subjects.links.map((link, position) => {
                                    const label = paginationLabel(link.label);
                                    return link.url ? (
                                        <Link
                                            key={`${position}-${label}`}
                                            href={link.url}
                                            preserveScroll
                                            className={`rounded-md border px-3 py-1.5 text-xs ${link.active ? 'border-primary bg-primary text-primary-foreground' : 'border-border hover:bg-muted'}`}
                                        >
                                            {label}
                                        </Link>
                                    ) : (
                                        <span
                                            key={`${position}-${label}`}
                                            className="rounded-md border border-border px-3 py-1.5 text-xs text-muted-foreground/60"
                                        >
                                            {label}
                                        </span>
                                    );
                                })}
                            </nav>
                        </div>
                    </section>
                </div>
            </main>

            <Dialog
                open={dialogOpen}
                onOpenChange={(open) => !processing && setDialogOpen(open)}
            >
                <DialogContent className="max-h-[calc(100svh-2rem)] overflow-y-auto sm:max-w-2xl">
                    <DialogHeader>
                        <DialogTitle>
                            {editing ? t('subjects.editSubject') : t('subjects.createSubject')}
                        </DialogTitle>
                        <DialogDescription>
                            {t('subjects.setTheSubjectDetailsAnd')}
                        </DialogDescription>
                    </DialogHeader>
                    <form
                        onSubmit={submit}
                        className="grid gap-4 sm:grid-cols-2"
                    >
                        <label className="grid gap-1.5 text-sm font-medium">
                            {t('subjects.subjectName')}
                            <Input
                                value={form.name}
                                onChange={(event) =>
                                    setField('name', event.target.value)
                                }
                                required
                                maxLength={100}
                            />
                            <InputError message={errors.name} />
                        </label>
                        <label className="grid gap-1.5 text-sm font-medium">
                            {t('subjects.subjectCode')}
                            <Input
                                value={form.code}
                                onChange={(event) =>
                                    setField('code', event.target.value)
                                }
                                maxLength={30}
                            />
                            <InputError message={errors.code} />
                        </label>
                        <label className="grid gap-1.5 text-sm font-medium">
                            {t('subjects.category')}
                            <Input
                                value={form.category}
                                onChange={(event) =>
                                    setField('category', event.target.value)
                                }
                                maxLength={80}
                                placeholder={t('subjects.coreElectiveQuranicStudies')}
                            />
                            <InputError message={errors.category} />
                        </label>
                        <label className="grid gap-1.5 text-sm font-medium">
                            {t('subjects.weeklyPeriods')}
                            <Input
                                type="number"
                                min={1}
                                max={60}
                                value={form.weekly_periods}
                                onChange={(event) =>
                                    setField(
                                        'weekly_periods',
                                        event.target.value,
                                    )
                                }
                                placeholder={t('subjects.optional')}
                            />
                            <InputError message={errors.weekly_periods} />
                        </label>
                        <label className="grid gap-1.5 text-sm font-medium">
                            {t('subjects.darjaClass')}
                            <select
                                className={fieldClass}
                                value={form.class_id}
                                onChange={(event) =>
                                    setField('class_id', event.target.value)
                                }
                                required
                            >
                                <option value="">{t('subjects.selectADarjaClass')}</option>
                                {classes.map((item) => (
                                    <option key={item.id} value={item.id}>
                                        {item.session
                                            ? `${item.name} — ${item.session}`
                                            : item.name}
                                        {item.is_active ? '' : t('common.inactiveInBrackets')}
                                    </option>
                                ))}
                            </select>
                            <InputError message={errors.class_id} />
                        </label>
                        <label className="grid gap-1.5 text-sm font-medium">
                            {t('admission.form.teacher')}
                            <select
                                className={fieldClass}
                                value={form.teacher_id}
                                onChange={(event) =>
                                    setField('teacher_id', event.target.value)
                                }
                            >
                                <option value="">{t('admission.form.noTeacher')}</option>
                                {staffUsers.map((teacher) => (
                                    <option key={teacher.id} value={teacher.id}>
                                        {teacher.name}
                                    </option>
                                ))}
                            </select>
                            <InputError message={errors.teacher_id} />
                        </label>
                        <label className="grid gap-1.5 text-sm font-medium">
                            {t('subjects.syllabusUnitType')}
                            <select
                                className={fieldClass}
                                value={form.unit_type}
                                onChange={(event) =>
                                    setField('unit_type', event.target.value)
                                }
                            >
                                <option value="para">{t('subjects.paraJuz')}</option>
                                <option value="page">{t('subjects.page')}</option>
                                <option value="chapter">{t('subjects.chapterBab')}</option>
                                <option value="lesson">{t('subjects.lessonSabaq')}</option>
                                <option value="hadith">{t('subjects.hadithNumber')}</option>
                                <option value="custom">{t('subjects.customText')}</option>
                            </select>
                            <InputError message={errors.unit_type} />
                        </label>
                        <label className="grid gap-1.5 text-sm font-medium">
                            {t('subjects.totalUnits')}
                            <span className="font-normal text-muted-foreground">
                                {t('subjects.optional2')}
                            </span>
                            <Input
                                type="number"
                                min={1}
                                value={form.total_units}
                                onChange={(event) =>
                                    setField('total_units', event.target.value)
                                }
                                placeholder={t('subjects.eG30ParasOr')}
                            />
                            <InputError message={errors.total_units} />
                        </label>
                        <label className="grid gap-1.5 text-sm font-medium">
                            {t('exams.totalMarks')}
                            <Input
                                type="number"
                                min={1}
                                max={9999}
                                value={form.total_marks}
                                onChange={(event) =>
                                    setField('total_marks', event.target.value)
                                }
                                required
                            />
                            <InputError message={errors.total_marks} />
                        </label>
                        <label className="grid gap-1.5 text-sm font-medium">
                            {t('subjects.passingMarks')}
                            <Input
                                type="number"
                                min={0}
                                max={9999}
                                value={form.passing_marks}
                                onChange={(event) =>
                                    setField(
                                        'passing_marks',
                                        event.target.value,
                                    )
                                }
                                required
                            />
                            <InputError message={errors.passing_marks} />
                        </label>
                        <label className="grid gap-1.5 text-sm font-medium sm:col-span-2">
                            {t('platform.plans.about')}
                            <textarea
                                className={`${fieldClass} h-24 resize-y py-2`}
                                value={form.description}
                                onChange={(event) =>
                                    setField('description', event.target.value)
                                }
                                maxLength={1000}
                            />
                            <InputError message={errors.description} />
                        </label>
                        <label className="flex items-center gap-2 text-sm font-medium sm:col-span-2">
                            <input
                                type="checkbox"
                                checked={form.is_active}
                                onChange={(event) =>
                                    setField('is_active', event.target.checked)
                                }
                                className="size-4 accent-primary"
                            />
                            {t('subjects.activeSubjectVisibleToStudents')}
                        </label>
                        <div className="flex justify-end gap-2 border-t border-border pt-4 sm:col-span-2">
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setDialogOpen(false)}
                                disabled={processing}
                            >
                                {t('admission.form.copy.cancel')}
                            </Button>
                            <Button
                                type="submit"
                                disabled={processing || classes.length === 0}
                            >
                                {processing
                                    ? t('admission.form.saving')
                                    : editing
                                      ? t('platform.site.save')
                                      : t('subjects.createSubject')}
                            </Button>
                        </div>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}

import { Head, router } from '@inertiajs/react';
import { Pencil, Plus, Trash2 } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { toast } from 'sonner';
import { AcademicTabs } from '@/components/admin/academic-tabs';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import InputError from '@/components/input-error';
import { useI18n } from '@/lib/i18n';
import { destroy, index as sectionsIndex, store, update } from '@/routes/admin/sections';

type Section = {
    id: number;
    name: string;
    class_id: number;
    class_name: string;
    class_session: string | null;
    branch_id: number | null;
    teacher_id: number | null;
    teacher_name: string | null;
    room_number: string | null;
    capacity: number | null;
    description: string | null;
    is_active: boolean;
    students_count: number;
};

type Option = { id: number; name: string; session?: string | null };
type Props = {
    sections: Section[];
    classes: Option[];
    branches: Option[];
    staffUsers: Option[];
    academicSessions: Option[];
    filters: { class_id: string; academic_session_id: string; branch_id: string };
    canManage: boolean;
};
type Form = {
    name: string;
    class_id: string;
    branch_id: string;
    teacher_id: string;
    room_number: string;
    capacity: string;
    description: string;
    is_active: boolean;
};
const emptyForm = (): Form => ({
    name: '',
    class_id: '',
    branch_id: '',
    teacher_id: '',
    room_number: '',
    capacity: '',
    description: '',
    is_active: true,
});

export default function SectionsPage({
    sections,
    classes,
    branches,
    staffUsers,
    academicSessions,
    filters,
    canManage,
}: Props) {
    const { t } = useI18n();
    const [form, setForm] = useState<Form>(emptyForm());
    const [editing, setEditing] = useState<Section | null>(null);
    const [dialogOpen, setDialogOpen] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);
    const [filterClassId, setFilterClassId] = useState(filters.class_id);
    const [filterSessionId, setFilterSessionId] = useState(filters.academic_session_id);
    const [filterBranchId, setFilterBranchId] = useState(filters.branch_id);

    function applyFilters(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        router.get(
            sectionsIndex.url({
                query: {
                    class_id: filterClassId || undefined,
                    academic_session_id: filterSessionId || undefined,
                    branch_id: filterBranchId || undefined,
                },
            }),
            {},
            { preserveState: true, preserveScroll: true, replace: true },
        );
    }

    function startEdit(section: Section) {
        setEditing(section);
        setForm({
            name: section.name,
            class_id: String(section.class_id),
            branch_id: section.branch_id ? String(section.branch_id) : '',
            teacher_id: section.teacher_id ? String(section.teacher_id) : '',
            room_number: section.room_number ?? '',
            capacity: section.capacity?.toString() ?? '',
            description: section.description ?? '',
            is_active: section.is_active,
        });
        setErrors({});
        setDialogOpen(true);
    }

    function reset() {
        setEditing(null);
        setForm(emptyForm());
        setErrors({});
    }

    function submit(event: FormEvent) {
        event.preventDefault();
        setProcessing(true);
        const options = {
            preserveScroll: true,
            onSuccess: () => {
                toast.success(
                    editing ? t('sections.sectionUpdated') : t('sections.sectionCreated'),
                );
                reset();
                setDialogOpen(false);
            },
            onError: (validation: Record<string, string>) =>
                setErrors(validation),
            onFinish: () => setProcessing(false),
        };
        if (editing)
            router.patch(update.url({ section: editing.id }), form, options);
        else router.post(store.url(), form, options);
    }

    function remove(section: Section) {
        if (!window.confirm(t('sections.deleteSection', { name: section.name }))) return;
        router.delete(destroy.url({ section: section.id }), {
            preserveScroll: true,
            onSuccess: () => toast.success(t('sections.sectionDeleted')),
        });
    }

    return (
        <>
            <Head title={t('nav.sections')} />
            <AdminPageContent className="max-w-7xl">
                <AcademicTabs />
                <AdminPageHeader
                    eyebrow={t('common.academicManagement')}
                    title={t('nav.sections')}
                    description={t('sections.createClassSectionsAndAssign')}
                    actions={
                        canManage && (
                            <button
                                type="button"
                                onClick={() => {
                                    reset();
                                    setDialogOpen(true);
                                }}
                                className="inline-flex min-h-10 items-center gap-2 rounded-lg bg-brand px-4 text-sm font-semibold text-white"
                            >
                                <Plus className="size-4" /> {' '}{t('sections.addSection')}
                            </button>
                        )
                    }
                />

                <form onSubmit={applyFilters} className="grid gap-3 rounded-xl border bg-card p-4 sm:grid-cols-4">
                    <select value={filterSessionId} onChange={(event) => setFilterSessionId(event.target.value)} aria-label={t('sections.filterByAcademicSession')} className="h-10 rounded-md border bg-background px-3 text-sm">
                        <option value="">{t('attendance.reports.allSessions')}</option>
                        {academicSessions.map((session) => <option key={session.id} value={session.id}>{session.name}</option>)}
                    </select>
                    <select value={filterClassId} onChange={(event) => setFilterClassId(event.target.value)} aria-label={t('attendance.page.filterClass')} className="h-10 rounded-md border bg-background px-3 text-sm">
                        <option value="">{t('exams.allClasses')}</option>
                        {classes.map((item) => <option key={item.id} value={item.id}>{item.session ? `${item.name} — ${item.session}` : item.name}</option>)}
                    </select>
                    <select value={filterBranchId} onChange={(event) => setFilterBranchId(event.target.value)} aria-label={t('dash.branchFilter')} className="h-10 rounded-md border bg-background px-3 text-sm">
                        <option value="">{t('dash.allBranches')}</option>
                        {branches.map((branch) => <option key={branch.id} value={branch.id}>{branch.name}</option>)}
                    </select>
                    <button type="submit" className="h-10 rounded-lg border px-4 text-sm font-medium">{t('applications.apply')}</button>
                </form>

                <Dialog
                    open={dialogOpen}
                    onOpenChange={(open) => {
                        setDialogOpen(open);
                        if (!open) reset();
                    }}
                >
                    <DialogContent className="rounded-2xl border-border bg-card sm:max-w-xl">
                        <DialogHeader>
                            <DialogTitle>
                                {editing ? t('sections.editSection') : t('sections.addSection')}
                            </DialogTitle>
                            <DialogDescription>
                                {t('sections.chooseAClassAndEnter')}
                            </DialogDescription>
                        </DialogHeader>
                        <form
                            onSubmit={submit}
                            className="grid gap-4 sm:grid-cols-2"
                        >
                            <label className="text-xs font-medium sm:col-span-2">
                                {t('sections.sectionName')}
                                <input
                                    required
                                    maxLength={60}
                                    value={form.name}
                                    onChange={(e) =>
                                        setForm({
                                            ...form,
                                            name: e.target.value,
                                        })
                                    }
                                    className="mt-1 h-10 w-full rounded-md border bg-background px-3 text-sm"
                                    placeholder="A"
                                />
                                {errors.name && (
                                    <span className="mt-1 block text-danger-ink">
                                        {errors.name}
                                    </span>
                                )}
                            </label>
                            <label className="text-xs font-medium">
                                {t('dash.class')}
                                <select
                                    required
                                    value={form.class_id}
                                    onChange={(e) =>
                                        setForm({
                                            ...form,
                                            class_id: e.target.value,
                                        })
                                    }
                                    className="mt-1 h-10 w-full rounded-md border bg-background px-3 text-sm"
                                >
                                    <option value="">{t('mobile.selectClass')}</option>
                                    {classes.map((item) => (
                                        <option key={item.id} value={item.id}>
                                            {item.session
                                                ? `${item.name} — ${item.session}`
                                                : item.name}
                                        </option>
                                    ))}
                                </select>
                                {errors.class_id && (
                                    <span className="mt-1 block text-danger-ink">
                                        {errors.class_id}
                                    </span>
                                )}
                            </label>
                            <label className="text-xs font-medium">
                                {t('admission.form.branch')}
                                <select
                                    value={form.branch_id}
                                    onChange={(e) =>
                                        setForm({
                                            ...form,
                                            branch_id: e.target.value,
                                        })
                                    }
                                    className="mt-1 h-10 w-full rounded-md border bg-background px-3 text-sm"
                                >
                                    <option value="">
                                        {t('branches.none')}
                                    </option>
                                    {branches.map((item) => (
                                        <option key={item.id} value={item.id}>
                                            {item.name}
                                        </option>
                                    ))}
                                </select>
                                {errors.branch_id && (
                                    <span className="mt-1 block text-danger-ink">
                                        {errors.branch_id}
                                    </span>
                                )}
                            </label>
                            <label className="text-xs font-medium">
                                {t('role.staff')}
                                <select
                                    value={form.teacher_id}
                                    onChange={(e) =>
                                        setForm({
                                            ...form,
                                            teacher_id: e.target.value,
                                        })
                                    }
                                    className="mt-1 h-10 w-full rounded-md border bg-background px-3 text-sm"
                                >
                                    <option value="">{t('admission.form.noTeacher')}</option>
                                    {staffUsers.map((item) => (
                                        <option key={item.id} value={item.id}>
                                            {item.name}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={errors.teacher_id} />
                            </label>
                            <label className="text-xs font-medium">
                                {t('sections.roomNumber')}
                                <input
                                    maxLength={60}
                                    value={form.room_number}
                                    onChange={(e) =>
                                        setForm({
                                            ...form,
                                            room_number: e.target.value,
                                        })
                                    }
                                    className="mt-1 h-10 w-full rounded-md border bg-background px-3 text-sm"
                                />
                                <InputError message={errors.room_number} />
                            </label>
                            <label className="text-xs font-medium">
                                {t('common.studentCapacity')}
                                <input
                                    type="number"
                                    min={1}
                                    max={100000}
                                    value={form.capacity}
                                    onChange={(e) =>
                                        setForm({
                                            ...form,
                                            capacity: e.target.value,
                                        })
                                    }
                                    placeholder={t('admission.form.unlimited')}
                                    className="mt-1 h-10 w-full rounded-md border bg-background px-3 text-sm"
                                />
                                <InputError message={errors.capacity} />
                            </label>
                            <label className="text-xs font-medium sm:col-span-2">
                                {t('platform.plans.about')}
                                <textarea
                                    maxLength={1000}
                                    rows={3}
                                    value={form.description}
                                    onChange={(e) =>
                                        setForm({
                                            ...form,
                                            description: e.target.value,
                                        })
                                    }
                                    className="mt-1 w-full rounded-md border bg-background px-3 py-2 text-sm"
                                />
                                <InputError message={errors.description} />
                            </label>
                            <label className="flex items-center gap-2 text-sm sm:col-span-2">
                                <input
                                    type="checkbox"
                                    checked={form.is_active}
                                    onChange={(e) =>
                                        setForm({
                                            ...form,
                                            is_active: e.target.checked,
                                        })
                                    }
                                />{t('mobile.active')}
                            </label>
                            <div className="flex justify-end gap-2 sm:col-span-2">
                                <button
                                    type="button"
                                    onClick={() => {
                                        setDialogOpen(false);
                                        reset();
                                    }}
                                    className="h-10 rounded-lg border px-4 text-sm"
                                >
                                    {t('admission.form.copy.cancel')}
                                </button>
                                <button
                                    disabled={processing}
                                    className="h-10 rounded-lg bg-brand px-4 text-sm font-semibold text-white disabled:opacity-50"
                                >
                                    {processing
                                        ? t('admission.form.saving')
                                        : editing
                                          ? t('platform.site.save')
                                          : t('sections.createSection')}
                                </button>
                            </div>
                        </form>
                    </DialogContent>
                </Dialog>

                <div className="overflow-x-auto rounded-2xl border bg-card">
                    <table className="table-stack w-full min-w-[760px] text-left text-sm">
                        <thead className="bg-muted text-xs text-muted-foreground uppercase">
                            <tr>
                                <th className="px-4 py-3">{t('dash.section')}</th>
                                <th className="px-4 py-3">{t('dash.class')}</th>
                                <th className="px-4 py-3">{t('admission.form.branch')}</th>
                                <th className="px-4 py-3">{t('sections.teacherRoom')}</th>
                                <th className="px-4 py-3">{t('offline.students')}</th>
                                <th className="px-4 py-3">{t('dash.status')}</th>
                                <th className="px-4 py-3 text-right">
                                    {t('dash.actions')}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {sections.map((section) => (
                                <tr key={section.id} className="border-t">
                                    <td className="px-4 py-3 font-semibold">
                                        {section.name}
                                    </td>
                                    <td data-label={t('dash.class')} className="px-4 py-3">
                                        <span>{section.class_name}</span>
                                        {section.class_session && (
                                            <span className="mt-0.5 block text-xs text-muted-foreground">
                                                {section.class_session}
                                            </span>
                                        )}
                                    </td>
                                    <td data-label={t('admission.form.branch')} className="px-4 py-3">
                                        {branches.find(
                                            (branch) =>
                                                branch.id === section.branch_id,
                                        )?.name ?? t('branches.noBranch')}
                                    </td>
                                    <td data-label={t('sections.teacherRoom')} className="px-4 py-3">
                                        <span>{section.teacher_name ?? '—'}</span>
                                        <span className="mt-0.5 block text-xs text-muted-foreground">
                                            {section.room_number ?? t('sections.noRoom')} ·{' '}
                                            {section.capacity === null
                                                ? t('admission.form.unlimited')
                                                : `${section.students_count} / ${section.capacity}`}
                                        </span>
                                    </td>
                                    <td data-label={t('offline.students')} className="px-4 py-3">
                                        {section.students_count}
                                    </td>
                                    <td data-label={t('dash.status')} className="px-4 py-3">
                                        {section.is_active
                                            ? t('mobile.active')
                                            : t('mobile.inactive')}
                                    </td>
                                    <td className="px-4 py-3">
                                        <div className="flex justify-end gap-2">
                                            {canManage && (
                                                <>
                                                    <button
                                                        type="button"
                                                        title={t('admission.form.edit')}
                                                        onClick={() =>
                                                            startEdit(section)
                                                        }
                                                        className="rounded-md border p-2"
                                                    >
                                                        <Pencil className="size-4" />
                                                    </button>
                                                    <button
                                                        type="button"
                                                        title={t('branches.delete')}
                                                        onClick={() =>
                                                            remove(section)
                                                        }
                                                        className="rounded-md border p-2 text-danger-ink"
                                                    >
                                                        <Trash2 className="size-4" />
                                                    </button>
                                                </>
                                            )}
                                        </div>
                                    </td>
                                </tr>
                            ))}
                            {sections.length === 0 && (
                                <tr>
                                    <td
                                        colSpan={7}
                                        className="px-4 py-12 text-center text-muted-foreground"
                                    >
                                        {t('sections.noSectionsYetCreateA')}
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>
            </AdminPageContent>
        </>
    );
}

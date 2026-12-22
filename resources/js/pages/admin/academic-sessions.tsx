import { Head, router } from '@inertiajs/react';
import { CalendarDays, Pencil, Plus, Trash2 } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { toast } from 'sonner';
import { AcademicTabs } from '@/components/admin/academic-tabs';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import InputError from '@/components/input-error';
import { destroy, store, update } from '@/routes/admin/academic-sessions';

type AcademicSession = {
    id: number;
    name: string;
    code: string;
    hijri_label: string | null;
    starts_at: string | null;
    ends_at: string | null;
    admissions_open_at: string | null;
    admissions_close_at: string | null;
    description: string | null;
    is_active: boolean;
    is_current: boolean;
    operational_status: 'upcoming' | 'active' | 'completed' | 'inactive';
    classes_count: number;
    enrollments_count: number;
};

type Overview = {
    current_session: string | null;
    active_sessions: number;
    classes: number;
    sections: number;
    subjects: number;
    active_students: number;
    classes_without_sections: number;
    classes_without_subjects: number;
};

type Props = { sessions: AcademicSession[]; overview: Overview };

type FormData = {
    name: string;
    code: string;
    hijri_label: string;
    starts_at: string;
    ends_at: string;
    admissions_open_at: string;
    admissions_close_at: string;
    description: string;
    is_active: boolean;
    is_current: boolean;
};

const emptyForm = (): FormData => ({
    name: '',
    code: '',
    hijri_label: '',
    starts_at: '',
    ends_at: '',
    admissions_open_at: '',
    admissions_close_at: '',
    description: '',
    is_active: true,
    is_current: false,
});

const dateValue = (value: string | null) => value?.slice(0, 10) ?? '';

export default function AcademicSessionsPage({ sessions, overview }: Props) {
    const [editing, setEditing] = useState<AcademicSession | null>(null);
    const [open, setOpen] = useState(false);
    const [form, setForm] = useState<FormData>(emptyForm);
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});

    const create = () => {
        setEditing(null);
        setForm(emptyForm());
        setErrors({});
        setOpen(true);
    };

    const edit = (session: AcademicSession) => {
        setEditing(session);
        setForm({
            name: session.name,
            code: session.code,
            hijri_label: session.hijri_label ?? '',
            starts_at: dateValue(session.starts_at),
            ends_at: dateValue(session.ends_at),
            admissions_open_at: dateValue(session.admissions_open_at),
            admissions_close_at: dateValue(session.admissions_close_at),
            description: session.description ?? '',
            is_active: session.is_active,
            is_current: session.is_current,
        });
        setErrors({});
        setOpen(true);
    };

    const suggestFromDates = () => {
        if (!form.starts_at) {
            setErrors({ starts_at: 'Choose a start date before generating a suggestion.' });
            return;
        }
        const startYear = new Date(`${form.starts_at}T00:00:00`).getFullYear();
        const endYear = form.ends_at
            ? new Date(`${form.ends_at}T00:00:00`).getFullYear()
            : startYear + 1;
        const suggestion = `${startYear}-${endYear}`;
        setForm((current) => ({ ...current, name: suggestion, code: suggestion }));
        setErrors({});
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        setProcessing(true);
        const options = {
            preserveScroll: true,
            onSuccess: () => {
                toast.success(editing ? 'Academic session updated.' : 'Academic session created.');
                setOpen(false);
            },
            onError: (validation: Record<string, string>) => {
                setErrors(validation);
                toast.error('Could not save the academic session.');
            },
            onFinish: () => setProcessing(false),
        };
        if (editing) {
            router.patch(update.url({ session: editing.id }), form, options);
        } else {
            router.post(store.url(), form, options);
        }
    };

    const remove = (session: AcademicSession) => {
        if (!window.confirm(`Delete “${session.name}”?`)) return;
        router.delete(destroy.url({ session: session.id }), {
            preserveScroll: true,
            onSuccess: () => toast.success('Academic session deleted.'),
            onError: () => toast.error('Session is in use or could not be deleted.'),
        });
    };

    return (
        <>
            <Head title="Academic Sessions" />
            <main className="min-w-0 p-4 sm:p-6">
                <div className="mx-auto max-w-7xl">
                    <AcademicTabs />
                    <header className="mb-5 flex items-center justify-between rounded-2xl border bg-card p-5">
                        <div>
                            <p className="text-sm text-muted-foreground">Academic management</p>
                            <h1 className="text-2xl font-bold">Academic Sessions</h1>
                            <p className="mt-1 text-sm text-muted-foreground">
                                Create the next session, then prepare its classes and enrollment.
                            </p>
                        </div>
                        <button type="button" onClick={create} className="inline-flex items-center gap-2 rounded-lg bg-violet-700 px-4 py-2 text-sm font-semibold text-white">
                            <Plus className="size-4" /> Add session
                        </button>
                    </header>

                    <section className="mb-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        {[
                            ['Current session', overview.current_session ?? 'Not set'],
                            ['Active sessions', overview.active_sessions],
                            ['Classes / sections', `${overview.classes} / ${overview.sections}`],
                            ['Subjects / active students', `${overview.subjects} / ${overview.active_students}`],
                        ].map(([label, value]) => (
                            <div key={label} className="rounded-xl border bg-card p-4">
                                <p className="text-xs text-muted-foreground">{label}</p>
                                <p className="mt-1 text-lg font-semibold">{value}</p>
                            </div>
                        ))}
                    </section>
                    <div className="mb-5 flex flex-wrap gap-3 text-xs text-muted-foreground">
                        <span>{overview.classes_without_sections} active classes need sections</span>
                        <span>{overview.classes_without_subjects} active classes need subjects</span>
                    </div>

                    <Dialog open={open} onOpenChange={setOpen}>
                        <DialogContent className="rounded-2xl border-border bg-card sm:max-w-2xl">
                            <DialogHeader>
                                <DialogTitle>{editing ? 'Edit session' : 'Add session'}</DialogTitle>
                                <DialogDescription>Set the session dates, admission window, and display labels.</DialogDescription>
                            </DialogHeader>
                            <form onSubmit={submit} className="grid gap-4 sm:grid-cols-2">
                                <label className="text-xs font-medium">Name
                                    <input required maxLength={30} value={form.name} onChange={(event) => setForm({ ...form, name: event.target.value })} className="mt-1 h-10 w-full rounded-md border bg-background px-3 text-sm" placeholder="2026-2027" />
                                    <InputError message={errors.name} />
                                </label>
                                <label className="text-xs font-medium">Code
                                    <input required maxLength={30} value={form.code} onChange={(event) => setForm({ ...form, code: event.target.value })} className="mt-1 h-10 w-full rounded-md border bg-background px-3 text-sm" placeholder="2026-2027" />
                                    <InputError message={errors.code} />
                                </label>
                                <label className="text-xs font-medium">Hijri label
                                    <input maxLength={30} value={form.hijri_label} onChange={(event) => setForm({ ...form, hijri_label: event.target.value })} className="mt-1 h-10 w-full rounded-md border bg-background px-3 text-sm" placeholder="1448-1449 AH" />
                                    <InputError message={errors.hijri_label} />
                                </label>
                                <label className="text-xs font-medium">Starts
                                    <input type="date" value={form.starts_at} onChange={(event) => setForm({ ...form, starts_at: event.target.value })} className="mt-1 h-10 w-full rounded-md border bg-background px-3 text-sm" />
                                    <InputError message={errors.starts_at} />
                                </label>
                                <label className="text-xs font-medium">Ends
                                    <input type="date" value={form.ends_at} onChange={(event) => setForm({ ...form, ends_at: event.target.value })} className="mt-1 h-10 w-full rounded-md border bg-background px-3 text-sm" />
                                    <InputError message={errors.ends_at} />
                                </label>
                                <button type="button" onClick={suggestFromDates} className="rounded-md border px-3 py-2 text-sm sm:col-span-2">Suggest name and code from dates</button>
                                <label className="text-xs font-medium">Admissions open
                                    <input type="date" value={form.admissions_open_at} onChange={(event) => setForm({ ...form, admissions_open_at: event.target.value })} className="mt-1 h-10 w-full rounded-md border bg-background px-3 text-sm" />
                                    <InputError message={errors.admissions_open_at} />
                                </label>
                                <label className="text-xs font-medium">Admissions close
                                    <input type="date" value={form.admissions_close_at} onChange={(event) => setForm({ ...form, admissions_close_at: event.target.value })} className="mt-1 h-10 w-full rounded-md border bg-background px-3 text-sm" />
                                    <InputError message={errors.admissions_close_at} />
                                </label>
                                <label className="text-xs font-medium sm:col-span-2">Description
                                    <textarea maxLength={2000} value={form.description} onChange={(event) => setForm({ ...form, description: event.target.value })} className="mt-1 min-h-20 w-full rounded-md border bg-background px-3 py-2 text-sm" />
                                    <InputError message={errors.description} />
                                </label>
                                <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={form.is_active} onChange={(event) => setForm({ ...form, is_active: event.target.checked })} /> Active</label>
                                <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={form.is_current} onChange={(event) => setForm({ ...form, is_current: event.target.checked })} /> Current</label>
                                <DialogFooter className="gap-2 sm:col-span-2">
                                    <button type="button" onClick={() => setOpen(false)} className="rounded-lg border px-4 py-2 text-sm">Cancel</button>
                                    <button disabled={processing} type="submit" className="rounded-lg bg-violet-700 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50">{processing ? 'Saving…' : editing ? 'Save session' : 'Create session'}</button>
                                </DialogFooter>
                            </form>
                        </DialogContent>
                    </Dialog>

                    <div className="overflow-x-auto rounded-2xl border bg-card">
                        <table className="table-stack w-full min-w-[820px] text-left text-sm">
                            <thead className="bg-muted text-xs uppercase text-muted-foreground"><tr><th className="px-4 py-3">Session</th><th className="px-4 py-3">Dates / Hijri</th><th className="px-4 py-3">Admission window</th><th className="px-4 py-3">Classes</th><th className="px-4 py-3">Enrollments</th><th className="px-4 py-3">Status</th><th className="px-4 py-3 text-right">Actions</th></tr></thead>
                            <tbody>
                                {sessions.map((session) => (
                                    <tr key={session.id} className="border-t">
                                        <td className="px-4 py-3"><div className="flex items-center gap-3"><span className="flex size-9 items-center justify-center rounded-lg bg-iris-soft text-iris-ink"><CalendarDays className="size-4" /></span><div><p className="font-semibold">{session.name}</p><p className="text-xs text-muted-foreground">{session.code}</p></div></div></td>
                                        <td data-label="Dates / Hijri" className="px-4 py-3">{dateValue(session.starts_at) || '—'} — {dateValue(session.ends_at) || '—'}<span className="mt-1 block text-xs text-muted-foreground">{session.hijri_label || '—'}</span></td>
                                        <td data-label="Admissions" className="px-4 py-3">{dateValue(session.admissions_open_at) || '—'} — {dateValue(session.admissions_close_at) || '—'}</td>
                                        <td data-label="Classes" className="px-4 py-3">{session.classes_count}</td>
                                        <td data-label="Enrollments" className="px-4 py-3">{session.enrollments_count}</td>
                                        <td data-label="Status" className="px-4 py-3"><span className="rounded-full bg-subtle px-2 py-1 text-xs capitalize">{session.operational_status}</span>{session.is_current && <span className="ml-1 rounded-full bg-success-soft px-2 py-1 text-xs text-success-ink">Current</span>}</td>
                                        <td className="px-4 py-3"><div className="flex justify-end gap-2"><button type="button" title="Edit" onClick={() => edit(session)} className="rounded-md border p-2"><Pencil className="size-4" /></button><button type="button" title="Delete" onClick={() => remove(session)} className="rounded-md border p-2 text-danger-ink"><Trash2 className="size-4" /></button></div></td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </div>
            </main>
        </>
    );
}

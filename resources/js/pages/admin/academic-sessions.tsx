import { Head, router } from '@inertiajs/react';
import { CalendarDays, Pencil, Plus, Trash2 } from 'lucide-react';
import { FormEvent, useState } from 'react';
import { toast } from 'sonner';
import { AcademicTabs } from '@/components/admin/academic-tabs';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';

type AcademicSession = {
    id: number;
    name: string;
    code: string;
    starts_at: string | null;
    ends_at: string | null;
    is_active: boolean;
    is_current: boolean;
    classes_count: number;
    enrollments_count: number;
};

type Props = { sessions: AcademicSession[] };

type FormData = {
    name: string;
    code: string;
    starts_at: string;
    ends_at: string;
    is_active: boolean;
    is_current: boolean;
};

const emptyForm = (): FormData => ({
    name: '',
    code: '',
    starts_at: '',
    ends_at: '',
    is_active: true,
    is_current: false,
});

export default function AcademicSessionsPage({ sessions }: Props) {
    const [editing, setEditing] = useState<AcademicSession | null>(null);
    const [open, setOpen] = useState(false);
    const [form, setForm] = useState<FormData>(emptyForm);
    const [processing, setProcessing] = useState(false);

    const create = () => {
        setEditing(null);
        setForm(emptyForm());
        setOpen(true);
    };

    const edit = (session: AcademicSession) => {
        setEditing(session);
        setForm({
            name: session.name,
            code: session.code,
            starts_at: session.starts_at?.slice(0, 10) ?? '',
            ends_at: session.ends_at?.slice(0, 10) ?? '',
            is_active: session.is_active,
            is_current: session.is_current,
        });
        setOpen(true);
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
            onError: () => toast.error('Could not save the academic session.'),
            onFinish: () => setProcessing(false),
        };
        if (editing) {
            router.patch(`/admin/academic-sessions/${editing.id}`, form, options);
        } else {
            router.post('/admin/academic-sessions', form, options);
        }
    };

    const remove = (session: AcademicSession) => {
        if (!window.confirm(`Delete “${session.name}”?`)) return;
        router.delete(`/admin/academic-sessions/${session.id}`, {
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
                        </div>
                        <button type="button" onClick={create} className="inline-flex items-center gap-2 rounded-lg bg-violet-700 px-4 py-2 text-sm font-semibold text-white">
                            <Plus className="size-4" /> Add session
                        </button>
                    </header>

                    <Dialog open={open} onOpenChange={setOpen}>
                        <DialogContent className="rounded-2xl border-border bg-card sm:max-w-2xl">
                            <DialogHeader>
                                <DialogTitle>{editing ? 'Edit session' : 'Add session'}</DialogTitle>
                                <DialogDescription>Set the academic year and its date range.</DialogDescription>
                            </DialogHeader>
                            <form onSubmit={submit} className="grid gap-4 sm:grid-cols-2">
                                <label className="text-xs font-medium">Name
                                    <input required value={form.name} onChange={(event) => setForm({ ...form, name: event.target.value })} className="mt-1 h-10 w-full rounded-md border bg-background px-3 text-sm" placeholder="2026-2027" />
                                </label>
                                <label className="text-xs font-medium">Code
                                    <input required value={form.code} onChange={(event) => setForm({ ...form, code: event.target.value })} className="mt-1 h-10 w-full rounded-md border bg-background px-3 text-sm" placeholder="2026-2027" />
                                </label>
                                <label className="text-xs font-medium">Starts
                                    <input type="date" value={form.starts_at} onChange={(event) => setForm({ ...form, starts_at: event.target.value })} className="mt-1 h-10 w-full rounded-md border bg-background px-3 text-sm" />
                                </label>
                                <label className="text-xs font-medium">Ends
                                    <input type="date" value={form.ends_at} onChange={(event) => setForm({ ...form, ends_at: event.target.value })} className="mt-1 h-10 w-full rounded-md border bg-background px-3 text-sm" />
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
                        <table className="w-full min-w-[720px] text-left text-sm">
                            <thead className="bg-muted text-xs uppercase text-muted-foreground"><tr><th className="px-4 py-3">Session</th><th className="px-4 py-3">Dates</th><th className="px-4 py-3">Classes</th><th className="px-4 py-3">Enrollments</th><th className="px-4 py-3">Status</th><th className="px-4 py-3 text-right">Actions</th></tr></thead>
                            <tbody>
                                {sessions.map((session) => (
                                    <tr key={session.id} className="border-t">
                                        <td className="px-4 py-3"><div className="flex items-center gap-3"><span className="flex size-9 items-center justify-center rounded-lg bg-iris-soft text-iris-ink"><CalendarDays className="size-4" /></span><div><p className="font-semibold">{session.name}</p><p className="text-xs text-muted-foreground">{session.code}</p></div></div></td>
                                        <td className="px-4 py-3">{session.starts_at?.slice(0, 10) || '—'} — {session.ends_at?.slice(0, 10) || '—'}</td>
                                        <td className="px-4 py-3">{session.classes_count}</td>
                                        <td className="px-4 py-3">{session.enrollments_count}</td>
                                        <td className="px-4 py-3">{session.is_current ? <span className="rounded-full bg-success-soft px-2 py-1 text-xs text-success-ink">Current</span> : session.is_active ? <span className="rounded-full bg-subtle px-2 py-1 text-xs">Active</span> : <span className="rounded-full bg-subtle px-2 py-1 text-xs">Inactive</span>}</td>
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

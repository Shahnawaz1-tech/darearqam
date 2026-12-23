import { Head, router } from '@inertiajs/react';
import { CalendarDays, Eye, Pencil, Plus, Power, Trash2 } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { toast } from 'sonner';
import { AcademicTabs } from '@/components/admin/academic-tabs';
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
    admissions_open_at: string;
    admissions_close_at: string;
    is_active: boolean;
};

const emptyForm = (): FormData => ({
    name: '',
    admissions_open_at: '',
    admissions_close_at: '',
    is_active: true,
});

const dateValue = (value: string | null) => value?.slice(0, 10) ?? '';

export default function AcademicSessionsPage({ sessions, overview }: Props) {
    const [editing, setEditing] = useState<AcademicSession | null>(null);
    const [viewing, setViewing] = useState<AcademicSession | null>(null);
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
            admissions_open_at: dateValue(session.admissions_open_at),
            admissions_close_at: dateValue(session.admissions_close_at),
            is_active: session.is_active,
        });
        setErrors({});
        setOpen(true);
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        setProcessing(true);
        const options = {
            preserveScroll: true,
            onSuccess: () => {
                toast.success(
                    editing
                        ? 'Academic session updated.'
                        : 'Academic session created.',
                );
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

    const toggle = (session: AcademicSession) => {
        router.patch(
            update.url({ session: session.id }),
            {
                name: session.name,
                admissions_open_at: dateValue(session.admissions_open_at),
                admissions_close_at: dateValue(session.admissions_close_at),
                is_active: !session.is_active,
            },
            {
                preserveScroll: true,
                onSuccess: () =>
                    toast.success(
                        session.is_active
                            ? 'Academic session deactivated.'
                            : 'Academic session activated.',
                    ),
                onError: () =>
                    toast.error('The academic session could not be updated.'),
            },
        );
    };

    const remove = (session: AcademicSession) => {
        if (!window.confirm(`Delete "${session.name}"?`)) return;
        router.delete(destroy.url({ session: session.id }), {
            preserveScroll: true,
            onSuccess: () => toast.success('Academic session deleted.'),
            onError: () =>
                toast.error('Session is in use or could not be deleted.'),
        });
    };

    return (
        <>
            <Head title="Academic Sessions" />
            <main className="min-w-0 p-4 sm:p-6">
                <div className="mx-auto max-w-7xl">
                    <AcademicTabs />
                    <header className="mb-5 flex flex-wrap items-center justify-between gap-3 rounded-2xl border bg-card p-5">
                        <div>
                            <p className="text-sm text-muted-foreground">
                                Academic management
                            </p>
                            <h1 className="text-2xl font-bold">
                                Academic Sessions
                            </h1>
                            <p className="mt-1 text-sm text-muted-foreground">
                                Create an Islamic Hijri session and set its
                                admission window.
                            </p>
                        </div>
                        <Button type="button" onClick={create}>
                            <Plus className="size-4" />
                            Add session
                        </Button>
                    </header>

                    <section className="mb-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        {[
                            [
                                'Current session',
                                overview.current_session ?? 'Not set',
                            ],
                            ['Active sessions', overview.active_sessions],
                            [
                                'Classes / sections',
                                `${overview.classes} / ${overview.sections}`,
                            ],
                            [
                                'Subjects / active students',
                                `${overview.subjects} / ${overview.active_students}`,
                            ],
                        ].map(([label, value]) => (
                            <div
                                key={label}
                                className="rounded-xl border bg-card p-4"
                            >
                                <p className="text-xs text-muted-foreground">
                                    {label}
                                </p>
                                <p className="mt-1 text-lg font-semibold">
                                    {value}
                                </p>
                            </div>
                        ))}
                    </section>

                    <div className="mb-5 flex flex-wrap gap-3 text-xs text-muted-foreground">
                        <span>
                            {overview.classes_without_sections} active classes
                            need sections
                        </span>
                        <span>
                            {overview.classes_without_subjects} active classes
                            need subjects
                        </span>
                    </div>

                    <Dialog open={open} onOpenChange={setOpen}>
                        <DialogContent className="rounded-2xl border-border bg-card sm:max-w-xl">
                            <DialogHeader>
                                <DialogTitle>
                                    {editing ? 'Edit session' : 'Add session'}
                                </DialogTitle>
                                <DialogDescription>
                                    The session code and Hijri label are
                                    generated from the session name.
                                </DialogDescription>
                            </DialogHeader>
                            <form
                                onSubmit={submit}
                                className="grid gap-4 sm:grid-cols-2"
                            >
                                <label className="text-sm font-medium sm:col-span-2">
                                    Session name
                                    <input
                                        required
                                        maxLength={30}
                                        value={form.name}
                                        onChange={(event) =>
                                            setForm({
                                                ...form,
                                                name: event.target.value,
                                            })
                                        }
                                        className="mt-1 h-11 w-full rounded-md border bg-background px-3 text-sm"
                                        placeholder="Session 1448–1449 AH"
                                    />
                                    <InputError message={errors.name} />
                                </label>
                                <label className="text-sm font-medium">
                                    Admission start date
                                    <input
                                        type="date"
                                        value={form.admissions_open_at}
                                        onChange={(event) =>
                                            setForm({
                                                ...form,
                                                admissions_open_at:
                                                    event.target.value,
                                            })
                                        }
                                        className="mt-1 h-11 w-full rounded-md border bg-background px-3 text-sm"
                                    />
                                    <InputError
                                        message={errors.admissions_open_at}
                                    />
                                </label>
                                <label className="text-sm font-medium">
                                    Admission end date
                                    <input
                                        type="date"
                                        min={
                                            form.admissions_open_at || undefined
                                        }
                                        value={form.admissions_close_at}
                                        onChange={(event) =>
                                            setForm({
                                                ...form,
                                                admissions_close_at:
                                                    event.target.value,
                                            })
                                        }
                                        className="mt-1 h-11 w-full rounded-md border bg-background px-3 text-sm"
                                    />
                                    <InputError
                                        message={errors.admissions_close_at}
                                    />
                                </label>
                                <label className="flex items-center gap-3 text-sm sm:col-span-2">
                                    <input
                                        type="checkbox"
                                        checked={form.is_active}
                                        onChange={(event) =>
                                            setForm({
                                                ...form,
                                                is_active: event.target.checked,
                                            })
                                        }
                                        className="size-4 accent-brand"
                                    />
                                    Active session
                                </label>
                                <DialogFooter className="gap-2 sm:col-span-2">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() => setOpen(false)}
                                    >
                                        Cancel
                                    </Button>
                                    <Button disabled={processing} type="submit">
                                        {processing
                                            ? 'Saving…'
                                            : editing
                                              ? 'Save session'
                                              : 'Create session'}
                                    </Button>
                                </DialogFooter>
                            </form>
                        </DialogContent>
                    </Dialog>

                    <Dialog
                        open={viewing !== null}
                        onOpenChange={(next) => {
                            if (!next) setViewing(null);
                        }}
                    >
                        <DialogContent className="rounded-2xl border-border bg-card sm:max-w-lg">
                            <DialogHeader>
                                <DialogTitle>
                                    {viewing?.name ?? 'Session details'}
                                </DialogTitle>
                                <DialogDescription>
                                    Academic and admission configuration.
                                </DialogDescription>
                            </DialogHeader>
                            {viewing && (
                                <dl className="grid gap-3 text-sm sm:grid-cols-2">
                                    <div>
                                        <dt className="text-muted-foreground">
                                            Admission start
                                        </dt>
                                        <dd className="font-medium">
                                            {dateValue(
                                                viewing.admissions_open_at,
                                            ) || '—'}
                                        </dd>
                                    </div>
                                    <div>
                                        <dt className="text-muted-foreground">
                                            Admission end
                                        </dt>
                                        <dd className="font-medium">
                                            {dateValue(
                                                viewing.admissions_close_at,
                                            ) || '—'}
                                        </dd>
                                    </div>
                                    <div>
                                        <dt className="text-muted-foreground">
                                            Status
                                        </dt>
                                        <dd className="font-medium">
                                            {viewing.is_active
                                                ? 'Active'
                                                : 'Inactive'}
                                        </dd>
                                    </div>
                                    <div>
                                        <dt className="text-muted-foreground">
                                            Classes / enrollments
                                        </dt>
                                        <dd className="font-medium">
                                            {viewing.classes_count} /{' '}
                                            {viewing.enrollments_count}
                                        </dd>
                                    </div>
                                </dl>
                            )}
                            <DialogFooter>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setViewing(null)}
                                >
                                    Close
                                </Button>
                            </DialogFooter>
                        </DialogContent>
                    </Dialog>

                    <div className="overflow-x-auto rounded-2xl border bg-card">
                        <table className="table-stack w-full min-w-[720px] text-left text-sm">
                            <thead className="bg-muted text-xs text-muted-foreground uppercase">
                                <tr>
                                    <th className="px-4 py-3">Session name</th>
                                    <th className="px-4 py-3">
                                        Admission dates
                                    </th>
                                    <th className="px-4 py-3">Status</th>
                                    <th className="px-4 py-3 text-right">
                                        Actions
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {sessions.map((session) => (
                                    <tr key={session.id} className="border-t">
                                        <td
                                            data-label="Session name"
                                            className="px-4 py-3"
                                        >
                                            <div className="flex items-center gap-3">
                                                <span className="flex size-9 items-center justify-center rounded-lg bg-iris-soft text-iris-ink">
                                                    <CalendarDays className="size-4" />
                                                </span>
                                                <div>
                                                    <p className="font-semibold">
                                                        {session.name}
                                                    </p>
                                                    {session.is_current && (
                                                        <p className="text-xs text-success-ink">
                                                            Current session
                                                        </p>
                                                    )}
                                                </div>
                                            </div>
                                        </td>
                                        <td
                                            data-label="Admission dates"
                                            className="px-4 py-3"
                                        >
                                            {dateValue(
                                                session.admissions_open_at,
                                            ) || '—'}
                                            {' — '}
                                            {dateValue(
                                                session.admissions_close_at,
                                            ) || '—'}
                                        </td>
                                        <td
                                            data-label="Status"
                                            className="px-4 py-3"
                                        >
                                            <span
                                                className={`rounded-full px-2 py-1 text-xs ${session.is_active ? 'bg-success-soft text-success-ink' : 'bg-subtle text-foreground-tertiary'}`}
                                            >
                                                {session.is_active
                                                    ? 'Active'
                                                    : 'Inactive'}
                                            </span>
                                        </td>
                                        <td
                                            data-label="Actions"
                                            className="px-4 py-3"
                                        >
                                            <div className="flex justify-end gap-2">
                                                <Button
                                                    type="button"
                                                    size="icon"
                                                    variant="outline"
                                                    title="View details"
                                                    onClick={() =>
                                                        setViewing(session)
                                                    }
                                                >
                                                    <Eye className="size-4" />
                                                </Button>
                                                <Button
                                                    type="button"
                                                    size="icon"
                                                    variant="outline"
                                                    title="Edit"
                                                    onClick={() =>
                                                        edit(session)
                                                    }
                                                >
                                                    <Pencil className="size-4" />
                                                </Button>
                                                <Button
                                                    type="button"
                                                    size="icon"
                                                    variant="outline"
                                                    title={
                                                        session.is_active
                                                            ? 'Deactivate'
                                                            : 'Activate'
                                                    }
                                                    onClick={() =>
                                                        toggle(session)
                                                    }
                                                >
                                                    <Power className="size-4" />
                                                </Button>
                                                <Button
                                                    type="button"
                                                    size="icon"
                                                    variant="outline"
                                                    title="Delete"
                                                    onClick={() =>
                                                        remove(session)
                                                    }
                                                    className="text-danger-ink"
                                                >
                                                    <Trash2 className="size-4" />
                                                </Button>
                                            </div>
                                        </td>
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

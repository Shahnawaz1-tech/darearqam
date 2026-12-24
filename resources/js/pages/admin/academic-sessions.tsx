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
import { useI18n } from '@/lib/i18n';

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
    const { t } = useI18n();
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
                        ? t('academicSessions.academicSessionUpdated')
                        : t('academicSessions.academicSessionCreated'),
                );
                setOpen(false);
            },
            onError: (validation: Record<string, string>) => {
                setErrors(validation);
                toast.error(t('academicSessions.couldNotSaveTheAcademic'));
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
                            ? t('academicSessions.academicSessionDeactivated')
                            : t('academicSessions.academicSessionActivated'),
                    ),
                onError: () =>
                    toast.error(t('academicSessions.theAcademicSessionCouldNot')),
            },
        );
    };

    const remove = (session: AcademicSession) => {
        if (!window.confirm(t('academicSessions.delete', { name: session.name }))) return;
        router.delete(destroy.url({ session: session.id }), {
            preserveScroll: true,
            onSuccess: () => toast.success(t('academicSessions.academicSessionDeleted')),
            onError: () =>
                toast.error(t('academicSessions.sessionIsInUseOr')),
        });
    };

    return (
        <>
            <Head title={t('academicSessions.academicSessions')} />
            <main className="min-w-0 p-4 sm:p-6">
                <div className="mx-auto max-w-7xl">
                    <AcademicTabs />
                    <header className="mb-5 flex flex-wrap items-center justify-between gap-3 rounded-2xl border bg-card p-5">
                        <div>
                            <p className="text-sm text-muted-foreground">
                                {t('common.academicManagement')}
                            </p>
                            <h1 className="text-2xl font-bold">
                                {t('academicSessions.academicSessions')}
                            </h1>
                            <p className="mt-1 text-sm text-muted-foreground">
                                {t('academicSessions.createAnIslamicHijriSession')}
                            </p>
                        </div>
                        <Button type="button" onClick={create}>
                            <Plus className="size-4" />
                            {t('academicSessions.addSession')}
                        </Button>
                    </header>

                    <section className="mb-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        {[
                            [
                                t('dash.currentSession'),
                                overview.current_session ?? t('academicSessions.notSet'),
                            ],
                            [t('academicSessions.activeSessions'), overview.active_sessions],
                            [
                                t('academicSessions.classesSections'),
                                `${overview.classes} / ${overview.sections}`,
                            ],
                            [
                                t('academicSessions.subjectsStudents'),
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
                            {t('academicSessions.activeClassesNeedSections', { classes_without_sections: overview.classes_without_sections })}
                        </span>
                        <span>
                            {t('academicSessions.activeClassesNeedSubjects', { classes_without_subjects: overview.classes_without_subjects })}
                        </span>
                    </div>

                    <Dialog open={open} onOpenChange={setOpen}>
                        <DialogContent className="rounded-2xl border-border bg-card sm:max-w-xl">
                            <DialogHeader>
                                <DialogTitle>
                                    {editing ? t('academicSessions.editSession') : t('academicSessions.addSession')}
                                </DialogTitle>
                                <DialogDescription>
                                    {t('academicSessions.theSessionCodeAndHijri')}
                                </DialogDescription>
                            </DialogHeader>
                            <form
                                onSubmit={submit}
                                className="grid gap-4 sm:grid-cols-2"
                            >
                                <label className="text-sm font-medium sm:col-span-2">
                                    {t('academicSessions.sessionName')}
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
                                        placeholder={t('academicSessions.session14481449Ah')}
                                    />
                                    <InputError message={errors.name} />
                                </label>
                                <label className="text-sm font-medium">
                                    {t('academicSessions.admissionStartDate')}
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
                                    {t('academicSessions.admissionEndDate')}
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
                                    {t('academicSessions.activeSession')}
                                </label>
                                <DialogFooter className="gap-2 sm:col-span-2">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() => setOpen(false)}
                                    >
                                        {t('admission.form.copy.cancel')}
                                    </Button>
                                    <Button disabled={processing} type="submit">
                                        {processing
                                            ? t('admission.form.saving')
                                            : editing
                                              ? t('academicSessions.saveSession')
                                              : t('academicSessions.createSession')}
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
                                    {viewing?.name ?? t('academicSessions.sessionDetails')}
                                </DialogTitle>
                                <DialogDescription>
                                    {t('academicSessions.academicAndAdmissionConfiguration')}
                                </DialogDescription>
                            </DialogHeader>
                            {viewing && (
                                <dl className="grid gap-3 text-sm sm:grid-cols-2">
                                    <div>
                                        <dt className="text-muted-foreground">
                                            {t('academicSessions.admissionStart')}
                                        </dt>
                                        <dd className="font-medium">
                                            {dateValue(
                                                viewing.admissions_open_at,
                                            ) || '—'}
                                        </dd>
                                    </div>
                                    <div>
                                        <dt className="text-muted-foreground">
                                            {t('academicSessions.admissionEnd')}
                                        </dt>
                                        <dd className="font-medium">
                                            {dateValue(
                                                viewing.admissions_close_at,
                                            ) || '—'}
                                        </dd>
                                    </div>
                                    <div>
                                        <dt className="text-muted-foreground">
                                            {t('dash.status')}
                                        </dt>
                                        <dd className="font-medium">
                                            {viewing.is_active
                                                ? t('mobile.active')
                                                : t('mobile.inactive')}
                                        </dd>
                                    </div>
                                    <div>
                                        <dt className="text-muted-foreground">
                                            {t('academicSessions.classesEnrollments')}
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
                                    {t('mobile.close')}
                                </Button>
                            </DialogFooter>
                        </DialogContent>
                    </Dialog>

                    <div className="overflow-x-auto rounded-2xl border bg-card">
                        <table className="table-stack w-full min-w-[720px] text-left text-sm">
                            <thead className="bg-muted text-xs text-muted-foreground uppercase">
                                <tr>
                                    <th className="px-4 py-3">{t('academicSessions.sessionName')}</th>
                                    <th className="px-4 py-3">
                                        {t('academicSessions.admissionDates')}
                                    </th>
                                    <th className="px-4 py-3">{t('dash.status')}</th>
                                    <th className="px-4 py-3 text-right">
                                        {t('dash.actions')}
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {sessions.map((session) => (
                                    <tr key={session.id} className="border-t">
                                        <td
                                            data-label={t('academicSessions.sessionName')}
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
                                                            {t('dash.currentSession')}
                                                        </p>
                                                    )}
                                                </div>
                                            </div>
                                        </td>
                                        <td
                                            data-label={t('academicSessions.admissionDates')}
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
                                            data-label={t('dash.status')}
                                            className="px-4 py-3"
                                        >
                                            <span
                                                className={`rounded-full px-2 py-1 text-xs ${session.is_active ? 'bg-success-soft text-success-ink' : 'bg-subtle text-foreground-tertiary'}`}
                                            >
                                                {session.is_active
                                                    ? t('mobile.active')
                                                    : t('mobile.inactive')}
                                            </span>
                                        </td>
                                        <td
                                            data-label={t('dash.actions')}
                                            className="px-4 py-3"
                                        >
                                            <div className="flex justify-end gap-2">
                                                <Button
                                                    type="button"
                                                    size="icon"
                                                    variant="outline"
                                                    title={t('applications.view')}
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
                                                    title={t('admission.form.edit')}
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
                                                            ? t('academicSessions.deactivate')
                                                            : t('academicSessions.activate')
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
                                                    title={t('branches.delete')}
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

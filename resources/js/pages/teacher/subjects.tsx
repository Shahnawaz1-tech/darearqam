import { Head, Link, router } from '@inertiajs/react';
import { BookOpen, ClipboardList, Pencil, Search, Users } from 'lucide-react';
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
import {
    index,
    students as studentsRoute,
    update,
} from '@/routes/teacher/subjects';
import { useTeacherShell } from '@/layouts/teacher-layout';
import { useI18n } from '@/lib/i18n';

type Subject = {
    id: number;
    name: string;
    code: string | null;
    description: string | null;
    class_id: number;
    class_name: string;
    class_type: string;
    is_active: boolean;
    total_marks: number;
    is_mine: boolean;
    student_count: number;
};

type PageLink = { url: string | null; label: string; active: boolean };
type Page<T> = {
    data: T[];
    links: PageLink[];
    total: number;
    from: number | null;
    to: number | null;
};
type Props = { subjects: Page<Subject>; filters: { search: string } };

function paginationLabel(label: string): string {
    return label.replace(/&laquo;/g, '«').replace(/&raquo;/g, '»');
}

export default function TeacherSubjectsPage({ subjects, filters }: Props) {
    const { t } = useTeacherShell();
    const { t: translate } = useI18n();
    const [search, setSearch] = useState(filters.search);
    const [editing, setEditing] = useState<Subject | null>(null);
    const [description, setDescription] = useState('');
    const [error, setError] = useState<string | undefined>();
    const [processing, setProcessing] = useState(false);

    function applySearch(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        router.get(
            index.url({ query: { search: search || undefined } }),
            {},
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            },
        );
    }

    function edit(subject: Subject) {
        setEditing(subject);
        setDescription(subject.description ?? '');
        setError(undefined);
    }

    function save(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!editing) return;

        setProcessing(true);
        router.patch(
            update.url({ subject: editing.id }),
            { description },
            {
                preserveScroll: true,
                onSuccess: () => {
                    toast.success(t.save);
                    setEditing(null);
                },
                onError: (errors) => setError(errors.description),
                onFinish: () => setProcessing(false),
            },
        );
    }

    return (
        <>
            <Head title={t.subjectsTitle} />
            <main className="w-full min-w-0 bg-[var(--page)] p-3 sm:p-5 xl:p-6">
                <div className="mx-auto flex w-full max-w-7xl flex-col gap-5">
                    <header className="rounded-2xl bg-brand p-5 text-white shadow-sm sm:p-7">
                        <p className="text-xs font-semibold tracking-wide text-white/75">
                            {t.teaching}
                        </p>
                        <h1 className="mt-1 text-2xl font-bold">
                            {t.subjectsTitle}
                        </h1>
                        <p className="mt-2 text-sm text-white/80">
                            {t.myClasses}
                        </p>
                    </header>

                    <section className="rounded-2xl border border-[var(--student-border)] bg-white p-4 shadow-sm sm:p-5">
                        <form
                            onSubmit={applySearch}
                            className="mb-4 flex flex-col gap-2 sm:flex-row"
                        >
                            <label className="relative flex-1">
                                <span className="sr-only">{t.search}</span>
                                <Search
                                    className="absolute start-3 top-1/2 size-4 -translate-y-1/2 text-slate-400"
                                    aria-hidden="true"
                                />
                                <input
                                    value={search}
                                    onChange={(event) =>
                                        setSearch(event.target.value)
                                    }
                                    placeholder={t.subjectsTitle}
                                    className="h-10 w-full rounded-lg border border-slate-200 bg-white ps-9 pe-3 text-sm outline-none focus:border-[var(--brand)]"
                                />
                            </label>
                            <Button type="submit" variant="outline">
                                {t.search}
                            </Button>
                        </form>

                        {subjects.data.length ? (
                            <div className="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                                {subjects.data.map((subject) => (
                                    <article
                                        key={subject.id}
                                        className="flex flex-col rounded-xl border border-slate-200 bg-white shadow-sm"
                                    >
                                        <div className="flex items-start gap-3 p-4">
                                            <span className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-[var(--brand-soft)] text-[var(--brand)]">
                                                <BookOpen
                                                    className="size-5"
                                                    aria-hidden="true"
                                                />
                                            </span>
                                            <div className="min-w-0 flex-1">
                                                <h2 className="font-semibold text-slate-800">
                                                    {subject.name}
                                                </h2>
                                                <p className="mt-1 text-xs text-slate-500">
                                                    {subject.code ||
                                                        t.subjectCode +
                                                            ' —'}{' '}
                                                    · {subject.class_name}
                                                </p>
                                            </div>
                                            <span
                                                className={`rounded-full px-2 py-1 text-[10px] font-semibold ${subject.is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-600'}`}
                                            >
                                                {subject.is_active
                                                    ? t.active
                                                    : t.inactive}
                                            </span>
                                        </div>
                                        {subject.description && (
                                            <p className="line-clamp-3 px-4 pb-3 text-sm leading-relaxed text-slate-600">
                                                {subject.description}
                                            </p>
                                        )}
                                        <div className="mt-auto flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 px-4 py-3">
                                            <Link
                                                href={studentsRoute.url({
                                                    subject: subject.id,
                                                })}
                                                className="inline-flex items-center gap-1.5 text-xs font-semibold text-[var(--brand)] hover:underline"
                                            >
                                                <Users
                                                    className="size-4"
                                                    aria-hidden="true"
                                                />
                                                {subject.student_count}{' '}
                                                {t.assignedStudents}
                                            </Link>
                                            {subject.is_mine && (
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    onClick={() =>
                                                        edit(subject)
                                                    }
                                                >
                                                    <Pencil
                                                        className="size-3.5"
                                                        aria-hidden="true"
                                                    />
                                                    {t.editDescription}
                                                </Button>
                                            )}
                                        </div>
                                    </article>
                                ))}
                            </div>
                        ) : (
                            <div className="flex flex-col items-center gap-3 rounded-xl border border-dashed border-slate-300 py-14 text-center">
                                <ClipboardList
                                    className="size-9 text-slate-400"
                                    aria-hidden="true"
                                />
                                <p className="text-sm font-semibold text-slate-700">
                                    {t.noAssignedSubjects}
                                </p>
                            </div>
                        )}

                        <div className="mt-5 flex flex-col justify-between gap-3 border-t border-slate-100 pt-4 sm:flex-row sm:items-center">
                            <p className="text-xs text-slate-500">
                                {subjects.from ?? 0}–{subjects.to ?? 0} /{' '}
                                {subjects.total}
                            </p>
                            <nav
                                aria-label={translate('subjects.subjectPages')}
                                className="flex flex-wrap gap-1"
                            >
                                {subjects.links.map((link, position) => {
                                    const label = paginationLabel(link.label);
                                    return link.url ? (
                                        <Link
                                            key={`${position}-${label}`}
                                            href={link.url}
                                            preserveScroll
                                            className={`rounded-md border px-3 py-1.5 text-xs ${link.active ? 'border-[var(--brand)] bg-brand text-white' : 'border-slate-200 hover:bg-slate-50'}`}
                                        >
                                            {label}
                                        </Link>
                                    ) : (
                                        <span
                                            key={`${position}-${label}`}
                                            className="rounded-md border border-slate-200 px-3 py-1.5 text-xs text-slate-400"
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
                open={editing !== null}
                onOpenChange={(open) =>
                    !processing && !open && setEditing(null)
                }
            >
                <DialogContent className="sm:max-w-xl">
                    <DialogHeader>
                        <DialogTitle>{t.editDescription}</DialogTitle>
                        <DialogDescription>
                            {editing?.name} · {editing?.class_name}
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={save} className="grid gap-4">
                        <label className="grid gap-1.5 text-sm font-medium">
                            {t.description}
                            <textarea
                                value={description}
                                onChange={(event) =>
                                    setDescription(event.target.value)
                                }
                                maxLength={1000}
                                className="min-h-32 w-full resize-y rounded-lg border border-slate-200 bg-white p-3 text-sm outline-none focus:border-[var(--brand)]"
                            />
                            <InputError message={error} />
                        </label>
                        <div className="flex justify-end gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setEditing(null)}
                                disabled={processing}
                            >
                                {t.close}
                            </Button>
                            <Button type="submit" disabled={processing}>
                                {processing ? '…' : t.save}
                            </Button>
                        </div>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}

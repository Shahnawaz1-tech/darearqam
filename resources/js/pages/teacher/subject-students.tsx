import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, GraduationCap, Users } from 'lucide-react';
import { index } from '@/routes/teacher/subjects';
import { useTeacherShell } from '@/layouts/teacher-layout';
import { useI18n } from '@/lib/i18n';

type Student = { id: number; name: string; roll_number: string | null };
type PageLink = { url: string | null; label: string; active: boolean };
type Page<T> = {
    data: T[];
    links: PageLink[];
    total: number;
    from: number | null;
    to: number | null;
};
type Props = {
    subject: { id: number; name: string; code: string | null };
    class: { id: number; name: string; session: string };
    students: Page<Student>;
};

function paginationLabel(label: string): string {
    return label.replace(/&laquo;/g, '«').replace(/&raquo;/g, '»');
}

export default function TeacherSubjectStudentsPage({
    subject,
    class: darja,
    students,
}: Props) {
    const { t } = useTeacherShell();
    const { t: translate } = useI18n();

    return (
        <>
            <Head title={`${subject.name} · ${darja.name}`} />
            <main className="w-full min-w-0 bg-[var(--page)] p-3 sm:p-5 xl:p-6">
                <div className="mx-auto flex w-full max-w-5xl flex-col gap-5">
                    <header className="rounded-2xl bg-brand p-5 text-white shadow-sm sm:p-7">
                        <Link
                            href={index.url()}
                            className="mb-4 inline-flex items-center gap-2 text-xs font-semibold text-white/80 hover:text-white"
                        >
                            <ArrowLeft className="size-4" aria-hidden="true" />
                            {t.subjectsTitle}
                        </Link>
                        <div className="flex items-start gap-3">
                            <span className="flex size-11 shrink-0 items-center justify-center rounded-xl border border-white/20 bg-white/10">
                                <GraduationCap
                                    className="size-6"
                                    aria-hidden="true"
                                />
                            </span>
                            <div>
                                <h1 className="text-xl font-bold sm:text-2xl">
                                    {subject.name}
                                </h1>
                                <p className="mt-1 text-sm text-white/80">
                                    {darja.name} · {darja.session} ·{' '}
                                    {students.total} {t.assignedStudents}
                                </p>
                            </div>
                        </div>
                    </header>

                    <section className="rounded-2xl border border-[var(--student-border)] bg-white p-4 shadow-sm sm:p-6">
                        <div className="mb-4 flex items-center justify-between gap-3">
                            <h2 className="font-bold text-slate-800">
                                {t.studentRoster}
                            </h2>
                            <span className="inline-flex items-center gap-1.5 rounded-full bg-[var(--brand-soft)] px-3 py-1 text-xs font-semibold text-[var(--brand)]">
                                <Users
                                    className="size-3.5"
                                    aria-hidden="true"
                                />
                                {students.total}
                            </span>
                        </div>
                        {students.data.length ? (
                            <div className="overflow-x-auto">
                                <table className="w-full text-left text-sm">
                                    <thead>
                                        <tr className="border-b border-slate-200 text-xs text-slate-500">
                                            <th className="px-3 py-3 font-medium">
                                                {t.studentName}
                                            </th>
                                            <th className="px-3 py-3 font-medium">
                                                {t.rollNumber}
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100">
                                        {students.data.map((student) => (
                                            <tr key={student.id}>
                                                <td className="px-3 py-3 font-medium text-slate-800">
                                                    {student.name}
                                                </td>
                                                <td className="px-3 py-3 text-slate-600">
                                                    {student.roll_number || '—'}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        ) : (
                            <p className="rounded-xl border border-dashed border-slate-300 py-12 text-center text-sm text-slate-500">
                                {t.noStudents}
                            </p>
                        )}
                        <div className="mt-4 flex flex-col justify-between gap-3 border-t border-slate-100 pt-4 sm:flex-row sm:items-center">
                            <p className="text-xs text-slate-500">
                                {students.from ?? 0}–{students.to ?? 0} /{' '}
                                {students.total}
                            </p>
                            <nav
                                aria-label={translate('subjectStudents.studentPages')}
                                className="flex flex-wrap gap-1"
                            >
                                {students.links.map((link, position) => {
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
        </>
    );
}

import { Head, router, useForm } from '@inertiajs/react';
import { Award, BarChart3, CreditCard, FileText, Printer, ReceiptText, Search } from 'lucide-react';
import { useState, type FormEvent } from 'react';

type StudentRow = {
    id: number;
    name: string;
    father_name: string | null;
    admission_number: string | null;
    roll_number: string | null;
    class_name: string | null;
    section_name: string | null;
    session_name: string | null;
    status: string;
};

type PageProps = {
    section: string;
    students: { data: StudentRow[]; links: { url: string | null; label: string; active: boolean }[] };
    classes: { id: number; name: string }[];
    sessions: { id: number; name: string }[];
    exams: { id: number; title: string; class_name: string | null; exam_date: string | null; type: string }[];
    invoices: { id: number; invoice_number: string; title: string; student_name: string | null; admission_number: string | null; class_name: string | null; total: number; paid: number; balance: number; status: string; due_date: string | null }[];
    payments: { id: number; receipt_number: string; student_name: string | null; admission_number: string | null; invoice_number: string | null; amount: number; method: string; paid_at: string | null }[];
    certificates: { id: number; certificate_number: string; type: string; title: string; student_name: string | null; issue_date: string; verification_token: string }[];
    summary: { students: number; active_students: number; published_exams: number; open_invoices: number; certificates: number };
    filters: { search?: string; class_id?: number };
};

const tabs = [
    { key: 'id-cards', label: 'Student ID Cards', icon: CreditCard },
    { key: 'result-cards', label: 'Result Cards', icon: FileText },
    { key: 'fee-vouchers', label: 'Fee Vouchers', icon: ReceiptText },
    { key: 'fee-receipts', label: 'Fee Receipts', icon: ReceiptText },
    { key: 'certificates', label: 'Certificates', icon: Award },
    { key: 'student-reports', label: 'Student Reports', icon: BarChart3 },
];

export default function DocumentsIndex(props: PageProps) {
    const [search, setSearch] = useState(props.filters.search ?? '');
    const form = useForm({
        student_id: '',
        type: 'character',
        title: 'Character Certificate',
        content: '',
        issue_date: new Date().toISOString().slice(0, 10),
        principal_name: '',
        hifz_completion_date: '',
        quran_status: '',
        examiner_name: '',
    });

    function changeSection(section: string) {
        router.get(`/admin/documents/${section}`, {}, { preserveState: false });
    }

    function applyFilters(event: FormEvent) {
        event.preventDefault();
        router.get(`/admin/documents/${props.section}`, { search, class_id: props.filters.class_id }, { preserveState: true, replace: true });
    }

    function openPrint(url: string) {
        window.open(url, '_blank', 'noopener,noreferrer');
    }

    return (
        <>
            <Head title="Documents & Cards" />
            <main className="min-w-0 p-4 sm:p-6">
                <div className="mx-auto max-w-7xl">
                    <header className="mb-5 rounded-2xl border bg-card p-5">
                        <p className="text-sm text-muted-foreground">Administration</p>
                        <h1 className="text-2xl font-bold">Documents & Cards</h1>
                        <p className="mt-1 text-sm text-muted-foreground">Generate and print official student documents.</p>
                    </header>

                    <nav className="mb-5 grid grid-cols-2 gap-2 md:grid-cols-3 xl:grid-cols-6">
                        {tabs.map((tab) => (
                            <button
                                key={tab.key}
                                type="button"
                                onClick={() => changeSection(tab.key)}
                                className={`flex min-h-16 items-center gap-2 rounded-xl border p-3 text-left text-sm font-semibold transition ${
                                    props.section === tab.key
                                        ? 'border-brand bg-brand text-white shadow-sm'
                                        : 'bg-card text-foreground-secondary hover:bg-muted'
                                }`}
                            >
                                <tab.icon className="size-4 shrink-0" />
                                <span>{tab.label}</span>
                            </button>
                        ))}
                    </nav>

                    {props.section !== 'student-reports' && (
                        <form onSubmit={applyFilters} className="mb-4 flex flex-col gap-2 sm:flex-row">
                            <div className="relative max-w-md flex-1">
                                <Search className="absolute top-2.5 left-3 size-4 text-muted-foreground" />
                                <input value={search} onChange={(event) => setSearch(event.target.value)} placeholder="Search name or admission number" className="h-10 w-full rounded-lg border bg-background pr-3 pl-9 text-sm" />
                            </div>
                            <select value={props.filters.class_id ?? ''} onChange={(event) => router.get(`/admin/documents/${props.section}`, { search, class_id: event.target.value || undefined }, { preserveState: true, replace: true })} className="h-10 rounded-lg border bg-background px-3 text-sm">
                                <option value="">All classes</option>
                                {props.classes.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
                            </select>
                        </form>
                    )}

                    {props.section === 'id-cards' && (
                        <section className="overflow-hidden rounded-2xl border bg-card">
                            <div className="grid grid-cols-1 divide-y md:grid-cols-2 md:divide-x md:divide-y-0">
                                {props.students.data.map((student) => (
                                    <article key={student.id} className="flex items-center justify-between gap-3 p-4">
                                        <div>
                                            <p className="font-semibold">{student.name}</p>
                                            <p className="text-xs text-muted-foreground">{student.class_name ?? 'No class'} · {student.admission_number ?? student.roll_number ?? 'No ID'}</p>
                                        </div>
                                        <a href="/admin/attendance/id-cards" className="rounded-lg border px-3 py-2 text-xs font-semibold hover:bg-muted">Open Card</a>
                                    </article>
                                ))}
                            </div>
                            {props.students.data.length === 0 && <p className="p-8 text-center text-sm text-muted-foreground">No students found.</p>}
                        </section>
                    )}

                    {props.section === 'result-cards' && (
                        <section className="overflow-x-auto rounded-2xl border bg-card">
                            <table className="w-full text-left text-sm">
                                <thead className="bg-muted text-xs uppercase text-muted-foreground"><tr><th className="p-3">Student</th><th className="p-3">Class</th><th className="p-3">Exam</th><th className="p-3">Action</th></tr></thead>
                                <tbody>
                                    {props.students.data.map((student) => {
                                        const exam = props.exams.find((item) => item.class_name === student.class_name);
                                        return (
                                            <tr key={student.id} className="border-t">
                                                <td className="p-3 font-medium">{student.name}</td>
                                                <td className="p-3">{student.class_name ?? '—'}</td>
                                                <td className="p-3">{exam?.title ?? 'No published exam'}</td>
                                                <td className="p-3">{exam && <button type="button" onClick={() => openPrint(`/admin/documents/result-cards/${exam.id}/${student.id}/print`)} className="flex items-center gap-1 rounded-lg border px-3 py-1.5"><Printer className="size-3" /> Print</button>}</td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </section>
                    )}

                    {(props.section === 'fee-vouchers' || props.section === 'fee-receipts') && (
                        <section className="overflow-x-auto rounded-2xl border bg-card">
                            {props.section === 'fee-vouchers' ? (
                                <table className="w-full text-left text-sm">
                                    <thead className="bg-muted text-xs uppercase text-muted-foreground"><tr><th className="p-3">Invoice</th><th className="p-3">Student</th><th className="p-3">Total</th><th className="p-3">Balance</th><th className="p-3">Action</th></tr></thead>
                                    <tbody>{props.invoices.map((invoice) => <tr key={invoice.id} className="border-t"><td className="p-3 font-medium">{invoice.invoice_number}</td><td className="p-3">{invoice.student_name}</td><td className="p-3">{invoice.total}</td><td className="p-3">{invoice.balance}</td><td className="p-3"><button type="button" onClick={() => openPrint(`/admin/documents/fee-vouchers/${invoice.id}/print`)} className="flex items-center gap-1 rounded-lg border px-3 py-1.5"><Printer className="size-3" /> Print</button></td></tr>)}</tbody>
                                </table>
                            ) : (
                                <table className="w-full text-left text-sm">
                                    <thead className="bg-muted text-xs uppercase text-muted-foreground"><tr><th className="p-3">Receipt</th><th className="p-3">Student</th><th className="p-3">Amount</th><th className="p-3">Method</th><th className="p-3">Action</th></tr></thead>
                                    <tbody>{props.payments.map((payment) => <tr key={payment.id} className="border-t"><td className="p-3 font-medium">{payment.receipt_number}</td><td className="p-3">{payment.student_name}</td><td className="p-3">{payment.amount}</td><td className="p-3 capitalize">{payment.method}</td><td className="p-3"><button type="button" onClick={() => openPrint(`/admin/documents/fee-receipts/${payment.id}/print`)} className="flex items-center gap-1 rounded-lg border px-3 py-1.5"><Printer className="size-3" /> Print</button></td></tr>)}</tbody>
                                </table>
                            )}
                        </section>
                    )}

                    {props.section === 'certificates' && (
                        <div className="grid gap-5 lg:grid-cols-[360px_1fr]">
                            <form onSubmit={(event) => { event.preventDefault(); form.post('/admin/documents/certificates', { preserveScroll: true }); }} className="h-fit rounded-2xl border bg-card p-4">
                                <h2 className="mb-4 font-semibold">Generate Certificate</h2>
                                <div className="grid gap-3">
                                    <label className="grid gap-1 text-xs font-medium">Student<select value={form.data.student_id} onChange={(event) => form.setData('student_id', event.target.value)} className="h-10 rounded-lg border bg-background px-3"><option value="">Select student</option>{props.students.data.map((student) => <option key={student.id} value={student.id}>{student.name}</option>)}</select></label>
                                    <label className="grid gap-1 text-xs font-medium">Certificate type<select value={form.data.type} onChange={(event) => { form.setData('type', event.target.value); form.setData('title', event.target.options[event.target.selectedIndex].text + ' Certificate'); }} className="h-10 rounded-lg border bg-background px-3"><option value="character">Character</option><option value="school_leaving">School Leaving</option><option value="bonafide">Bonafide</option><option value="admission">Admission</option><option value="hifz_completion">Hifz Completion</option></select></label>
                                    <label className="grid gap-1 text-xs font-medium">Title<input value={form.data.title} onChange={(event) => form.setData('title', event.target.value)} className="h-10 rounded-lg border bg-background px-3" /></label>
                                    <label className="grid gap-1 text-xs font-medium">Content<textarea value={form.data.content} onChange={(event) => form.setData('content', event.target.value)} rows={5} className="rounded-lg border bg-background p-3" /></label>
                                    <label className="grid gap-1 text-xs font-medium">Issue date<input type="date" value={form.data.issue_date} onChange={(event) => form.setData('issue_date', event.target.value)} className="h-10 rounded-lg border bg-background px-3" /></label>
                                    {form.data.type === 'hifz_completion' && (
                                        <>
                                            <input type="date" value={form.data.hifz_completion_date} onChange={(event) => form.setData('hifz_completion_date', event.target.value)} className="h-10 rounded-lg border bg-background px-3" />
                                            <input value={form.data.quran_status} onChange={(event) => form.setData('quran_status', event.target.value)} placeholder="Quran memorization status" className="h-10 rounded-lg border bg-background px-3" />
                                            <input value={form.data.examiner_name} onChange={(event) => form.setData('examiner_name', event.target.value)} placeholder="Examiner name" className="h-10 rounded-lg border bg-background px-3" />
                                        </>
                                    )}
                                    <button type="submit" disabled={form.processing} className="h-10 rounded-lg bg-brand text-sm font-semibold text-white disabled:opacity-60">{form.processing ? 'Generating…' : 'Generate Certificate'}</button>
                                </div>
                            </form>
                            <section className="overflow-x-auto rounded-2xl border bg-card">
                                <table className="w-full text-left text-sm"><thead className="bg-muted text-xs uppercase text-muted-foreground"><tr><th className="p-3">Certificate</th><th className="p-3">Student</th><th className="p-3">Date</th><th className="p-3">Action</th></tr></thead>
                                    <tbody>{props.certificates.map((certificate) => <tr key={certificate.id} className="border-t"><td className="p-3"><p className="font-medium">{certificate.certificate_number}</p><p className="text-xs text-muted-foreground">{certificate.type.replace('_', ' ')}</p></td><td className="p-3">{certificate.student_name}</td><td className="p-3">{certificate.issue_date}</td><td className="p-3"><button type="button" onClick={() => openPrint(`/admin/documents/certificates/${certificate.id}/print`)} className="flex items-center gap-1 rounded-lg border px-3 py-1.5"><Printer className="size-3" /> Print</button></td></tr>)}</tbody>
                                </table>
                            </section>
                        </div>
                    )}

                    {props.section === 'student-reports' && (
                        <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
                            {[['Students', props.summary.students], ['Active students', props.summary.active_students], ['Published exams', props.summary.published_exams], ['Open invoices', props.summary.open_invoices], ['Certificates', props.summary.certificates]].map(([label, value]) => (
                                <article key={String(label)} className="rounded-2xl border bg-card p-5"><p className="text-xs uppercase text-muted-foreground">{label}</p><p className="mt-2 text-3xl font-bold">{value}</p></article>
                            ))}
                        </div>
                    )}
                </div>
            </main>
        </>
    );
}

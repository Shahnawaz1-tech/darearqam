import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, CalendarDays, Wallet } from 'lucide-react';
import type { ReactNode } from 'react';
import { useI18n } from '@/lib/i18n';

type Child = { id: number; name: string; admissionNumber: string | null; class: string | null; section: string | null; session: string | null; attendance: { present: number; sessions: number; percent: number | null }; fees: { total: number; paid: number } };
type Row = {
    date?: string | null; session?: string | null; status?: string | null; type?: string | null;
    exam?: { title?: string | null } | null; subject?: { name?: string | null } | null;
    exam_date?: string | null; hall?: string | null; starts_at?: string | null;
    marks_obtained?: number | null; grade?: string | null; title?: string | null;
    due_date?: string | null; amount?: number | null; paid_amount?: number | null;
    category?: string | null; body?: string | null;
    surah?: string | null; sabaq_para?: string | null; sabaq_revision?: string | null; remarks?: string | null;
    published_at?: string | null;
};

type Profile = { fatherName: string | null; motherName: string | null; dateOfBirth: string | null; gender: string | null; address: string | null; phone: string | null };
type ResultCard = { examId: number; title: string | null; percentage: number; grade: string | null; passed: boolean; position: number | null };
type Invoice = { invoice_number: string; title: string; total: number; due_date: string | null; status: string; payments: { receipt_number: string; amount: number; paid_at: string }[] };

export default function ParentChild({ child, profile, attendance, results, exams, fees, invoices, remarks, hifz, notices, resultCards }: { child: Child; profile: Profile; attendance: Row[]; results: Row[]; exams: Row[]; fees: Row[]; invoices: Invoice[]; remarks: Row[]; hifz: Row[]; notices: Row[]; resultCards: ResultCard[] }) {
    const { t } = useI18n();

    return (
        <>
            <Head title={`${child.name} · Parent portal`} />
            <main className="min-h-screen bg-page p-4 sm:p-7">
                <div className="mx-auto max-w-5xl space-y-5">
                    <Link href="/parent/dashboard" className="inline-flex items-center gap-2 text-sm text-brand"><ArrowLeft className="size-4" />All children</Link>
                    <header className="rounded-2xl border border-border bg-card p-5"><p className="text-sm text-brand">{child.admissionNumber ?? 'Student profile'}</p><h1 className="mt-1 text-2xl font-semibold">{child.name}</h1><p className="mt-1 text-sm text-foreground-tertiary">{[child.class, child.section, child.session].filter(Boolean).join(' · ') || 'Class assignment pending'}</p></header>
                    <div className="grid gap-4 sm:grid-cols-3">
                        <Summary icon={<CalendarDays className="size-5" />} label="Attendance sessions (30 days)" value={child.attendance.percent === null ? 'No records' : `${child.attendance.percent}%`} detail={`${child.attendance.present} of ${child.attendance.sessions} sessions attended`} />
                        <Summary icon={<Wallet className="size-5" />} label="Fees paid" value={child.fees.paid.toLocaleString()} detail={`Balance ${(child.fees.total - child.fees.paid).toLocaleString()}`} />
                        <Summary icon={<Wallet className="size-5" />} label="Total fees" value={child.fees.total.toLocaleString()} detail="Recorded invoices" />
                    </div>
                    <section className="rounded-xl border border-border bg-card p-5"><h2 className="font-semibold">Student profile</h2><dl className="mt-3 grid gap-3 text-sm sm:grid-cols-2">{[{ label: 'Father', value: profile.fatherName }, { label: 'Mother', value: profile.motherName }, { label: 'Date of birth', value: profile.dateOfBirth }, { label: 'Gender', value: profile.gender }, { label: 'Phone', value: profile.phone }, { label: 'Address', value: profile.address }].map(({ label, value }) => <div key={label}><dt className="text-xs text-foreground-tertiary">{label}</dt><dd className="mt-1">{value || '—'}</dd></div>)}</dl></section>
                    <DataSection title="Recent attendance" rows={attendance.map((row) => ({ label: String(row.date ?? ''), detail: String(row.session ?? 'daily'), value: String(row.status ?? '') }))} />
                    <DataSection title="Upcoming examinations" rows={exams.map((row) => ({ label: String(row.title ?? ''), detail: `${row.exam_date ?? ''}${row.hall ? ` · ${row.hall}` : ''}`, value: String(row.starts_at ?? '') }))} />
                    <DataSection title="Examination results" rows={results.map((row) => ({ label: String(row.exam?.title ?? 'Examination'), detail: String(row.subject?.name ?? ''), value: `${row.marks_obtained ?? '—'}${row.grade ? ` · ${row.grade}` : ''}` }))} />
                    {resultCards.length > 0 && (
                        <section className="rounded-xl border border-border bg-card p-5">
                            <h2 className="font-semibold">{t('exams.resultCards')}</h2>
                            <ul className="mt-3 divide-y divide-border">
                                {resultCards.map((card) => (
                                    <li key={card.examId} className="flex flex-wrap items-center justify-between gap-2 py-3 text-sm">
                                        <span>
                                            <bdi className="font-medium">{card.title}</bdi>
                                            <span className="block text-xs text-foreground-tertiary">
                                                {card.percentage}% · <bdi>{card.grade}</bdi> · {card.passed ? t('exams.pass') : t('exams.fail')}
                                                {card.position ? ` · ${t('exams.position')} ${card.position}` : ''}
                                            </span>
                                        </span>
                                        <a className="font-semibold text-brand underline" href={`/parent/children/${child.id}/results/${card.examId}/print`} target="_blank" rel="noreferrer">
                                            {t('exams.card')}
                                        </a>
                                    </li>
                                ))}
                            </ul>
                        </section>
                    )}
                    <DataSection title="Fee details" rows={fees.map((row) => ({ label: String(row.title ?? 'Fee'), detail: String(row.due_date ?? ''), value: `Balance ${Math.max(0, Number(row.amount ?? 0) - Number(row.paid_amount ?? 0)).toLocaleString()}` }))} />
                    <DataSection title="Payment receipts" rows={invoices.flatMap((invoice) => invoice.payments.map((payment) => ({ label: payment.receipt_number, detail: `${invoice.title} · ${payment.paid_at}`, value: payment.amount.toLocaleString() })))} />
                    <DataSection title="Teacher remarks" rows={remarks.map((row) => ({ label: String(row.category ?? 'Remark'), detail: String(row.date ?? ''), value: String(row.body ?? '') }))} />
                    <DataSection title="Quran and Hifz progress" rows={hifz.map((row) => ({ label: String(row.type ?? 'Lesson'), detail: String(row.date ?? ''), value: [row.surah, row.sabaq_para, row.sabaq_revision, row.remarks].filter(Boolean).join(' · ') }))} />
                    <DataSection title="Madrasa announcements" rows={notices.map((row) => ({ label: String(row.title ?? ''), detail: `${row.type ?? 'general'} · ${row.published_at ?? ''}`, value: String(row.body ?? '') }))} />
                </div>
            </main>
        </>
    );
}

function Summary({ icon, label, value, detail }: { icon: ReactNode; label: string; value: string; detail: string }) {
    return <section className="rounded-xl border border-border bg-card p-4"><div className="flex items-center gap-2 text-brand">{icon}<span className="text-sm text-foreground-tertiary">{label}</span></div><p className="mt-3 text-xl font-semibold">{value}</p><p className="mt-1 text-xs text-foreground-tertiary">{detail}</p></section>;
}

function DataSection({ title, rows }: { title: string; rows: { label: string; detail: string; value: string }[] }) {
    return <section className="rounded-xl border border-border bg-card p-5"><h2 className="font-semibold">{title}</h2>{rows.length ? <div className="mt-3 divide-y divide-border">{rows.map((row, index) => <div key={`${row.label}-${index}`} className="flex flex-wrap justify-between gap-2 py-3 text-sm"><div><p className="font-medium">{row.label}</p><p className="text-xs text-foreground-tertiary">{row.detail}</p></div><p className="max-w-xl text-right text-foreground-tertiary">{row.value}</p></div>)}</div> : <p className="mt-3 text-sm text-foreground-tertiary">No records available.</p>}</section>;
}

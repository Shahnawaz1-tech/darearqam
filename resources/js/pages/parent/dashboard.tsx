import { Head, Link } from '@inertiajs/react';
import { ArrowRight, BookOpen, CalendarDays, GraduationCap, Wallet } from 'lucide-react';

type Child = {
    id: number;
    name: string;
    photo: string | null;
    admissionNumber: string | null;
    class: string | null;
    section: string | null;
    session: string | null;
    attendance: { present: number; sessions: number; percent: number | null };
    fees: { total: number; paid: number };
};

export default function ParentDashboard({ children }: { children: Child[] }) {
    return (
        <>
            <Head title="Family dashboard" />
            <main className="min-h-screen bg-page p-4 sm:p-7">
                <div className="mx-auto max-w-6xl space-y-6">
                    <header>
                        <p className="text-sm font-medium text-brand">Parent portal</p>
                        <h1 className="mt-1 text-2xl font-semibold text-brand-ink">Your children</h1>
                        <p className="mt-1 text-sm text-foreground-tertiary">Attendance, learning progress and fee summaries for children linked to your account.</p>
                    </header>
                    {children.length === 0 ? (
                        <section className="rounded-2xl border border-border bg-card p-8 text-center">
                            <GraduationCap className="mx-auto size-9 text-brand" />
                            <h2 className="mt-3 font-semibold">No children linked yet</h2>
                            <p className="mt-1 text-sm text-foreground-tertiary">Please contact the madrasa office to link your account to a student.</p>
                        </section>
                    ) : (
                        <div className="grid gap-4 md:grid-cols-2">
                            {children.map((child) => (
                                <Link key={child.id} href={`/parent/children/${child.id}`} className="group rounded-2xl border border-border bg-card p-5 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md">
                                    <div className="flex items-center gap-4">
                                        {child.photo ? <img src={child.photo} alt="" className="size-14 rounded-full object-cover" /> : <div className="flex size-14 items-center justify-center rounded-full bg-brand/10 text-brand"><GraduationCap className="size-6" /></div>}
                                        <div className="min-w-0 flex-1">
                                            <h2 className="truncate text-lg font-semibold">{child.name}</h2>
                                            <p className="text-sm text-foreground-tertiary">{child.admissionNumber ?? 'Admission number pending'}</p>
                                        </div>
                                        <ArrowRight className="size-5 text-foreground-tertiary transition group-hover:translate-x-1" />
                                    </div>
                                    <div className="mt-5 grid grid-cols-1 gap-3 border-t border-border pt-4 text-sm min-[400px]:grid-cols-3">
                                        <div><GraduationCap className="mb-1 size-4 text-brand" /><span className="block font-medium">{[child.class, child.section].filter(Boolean).join(' · ') || 'Unassigned'}</span><span className="text-xs text-foreground-tertiary">{child.session ?? 'Current class'}</span></div>
                                        <div><CalendarDays className="mb-1 size-4 text-brand" /><span className="block font-medium">{child.attendance.percent === null ? '—' : `${child.attendance.percent}%`}</span><span className="text-xs text-foreground-tertiary">30 day session attendance</span></div>
                                        <div><Wallet className="mb-1 size-4 text-brand" /><span className="block font-medium">{(child.fees.total - child.fees.paid).toLocaleString()}</span><span className="text-xs text-foreground-tertiary">Fee balance</span></div>
                                    </div>
                                    <div className="mt-4 flex items-center gap-2 text-xs text-foreground-tertiary"><BookOpen className="size-4" />View attendance, results, fees and teacher remarks</div>
                                </Link>
                            ))}
                        </div>
                    )}
                </div>
            </main>
        </>
    );
}

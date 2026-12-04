import { Head } from '@inertiajs/react';
import { ClipboardCheck } from 'lucide-react';

type Props = { studentName: string; schoolName: string };

export default function PendingAdmission({ studentName, schoolName }: Props) {
    return <>
        <Head title="Admission in progress" />
        <main className="mx-auto flex min-h-[60vh] max-w-2xl items-center justify-center p-4 sm:p-8">
            <section className="w-full rounded-2xl border bg-card p-6 text-center shadow-sm sm:p-10">
                <span className="mx-auto flex size-14 items-center justify-center rounded-2xl bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-200">
                    <ClipboardCheck className="size-7" aria-hidden="true" />
                </span>
                <p className="mt-5 text-sm font-semibold uppercase tracking-wide text-amber-800 dark:text-amber-200">Admission in progress</p>
                <h1 className="mt-2 text-2xl font-bold">Welcome, {studentName}</h1>
                <p className="mt-3 leading-relaxed text-muted-foreground">
                    Your account is approved. {schoolName} is completing your student admission profile. Your student dashboard will be available when the school finishes your admission details.
                </p>
                <p className="mt-5 rounded-xl bg-muted p-4 text-sm text-muted-foreground">Please contact the school office if you have already completed your admission.</p>
            </section>
        </main>
    </>;
}

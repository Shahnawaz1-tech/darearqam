import { Head } from '@inertiajs/react';
import { ClipboardCheck } from 'lucide-react';
import { useI18n } from '@/lib/i18n';

type Props = { studentName: string; schoolName: string };

export default function PendingAdmission({ studentName, schoolName }: Props) {
    const { t } = useI18n();
    return <>
        <Head title={t('pendingAdmission.admissionInProgress')} />
        <main className="mx-auto flex min-h-[60vh] max-w-2xl items-center justify-center p-4 sm:p-8">
            <section className="w-full rounded-2xl border bg-card p-6 text-center shadow-sm sm:p-10">
                <span className="mx-auto flex size-14 items-center justify-center rounded-2xl bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-200">
                    <ClipboardCheck className="size-7" aria-hidden="true" />
                </span>
                <p className="mt-5 text-sm font-semibold uppercase tracking-wide text-amber-800 dark:text-amber-200">{t('pendingAdmission.admissionInProgress')}</p>
                <h1 className="mt-2 text-2xl font-bold">{t('pendingAdmission.welcomeStudentName', { studentName })}</h1>
                <p className="mt-3 leading-relaxed text-muted-foreground">
                    {t('pendingAdmission.yourAccountIsApprovedIsSchoolName', { schoolName })}
                </p>
                <p className="mt-5 rounded-xl bg-muted p-4 text-sm text-muted-foreground">{t('pendingAdmission.pleaseContactTheSchoolOffice')}</p>
            </section>
        </main>
    </>;
}

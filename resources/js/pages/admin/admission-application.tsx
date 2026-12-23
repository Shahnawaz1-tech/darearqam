import { Head, Link, router, usePage } from '@inertiajs/react';
import { FileText, Phone, Printer } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import {
    CorrectDialog,
    type ApplicationFields,
} from '@/components/admissions/correct-dialog';
import { StatusBadge } from '@/components/admissions/status-badge';
import {
    ConfirmDialog,
    formatDateTime,
    useSave,
    type Option,
} from '@/components/classwork/shared';
import { ReasonDialog } from '@/components/exams/reason-dialog';
import { cardClass, formatDate } from '@/components/exams/shared';
import { Button } from '@/components/ui/button';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import {
    accept,
    document as documentFile,
    index,
    print,
    status as saveStatus,
} from '@/routes/admin/admission-applications';
import { create as admissionForm } from '@/routes/admin/admission';
import type { ApplicationRow } from './admission-applications';

type Application = ApplicationRow & {
    fields: ApplicationFields;
    session: string | null;
    message: string | null;
    documents: { id: number; name: string; file: string; size_kb: number }[];
    history: {
        id: number;
        action: string;
        by: string | null;
        remarks: string | null;
        at: string | null;
    }[];
    student: { id: number; waiting: boolean; archived: boolean } | null;
};
type Props = {
    application: Application;
    departments: Option[];
    branches: Option[];
};
type Step = 'accept' | 'correct' | 'correction_requested' | 'rejected';

export default function AdmissionApplicationPage({
    application,
    departments,
    branches,
}: Props) {
    const { t, locale } = useI18n();
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const { processing, options } = useSave();
    const [step, setStep] = useState<Step | null>(null);
    const { fields, status } = application;
    const undecided = status !== 'approved' && status !== 'rejected';
    const close = () => setStep(null);

    const move = (next: string, message?: string) =>
        router.patch(
            saveStatus.url(application.id),
            { status: next, message: message ?? null },
            options(close),
        );

    const details: [TranslationKey, ReactNode][] = [
        ['apply.student_name', fields.student_name],
        ['apply.father_name', fields.father_name],
        ['apply.date_of_birth', formatDate(fields.date_of_birth, locale)],
        [
            'apply.gender',
            fields.gender && t(`apply.${fields.gender}` as TranslationKey),
        ],
        ['apply.department_id', application.department],
        ['apply.branch_id', application.branch ?? t('apply.noBranch')],
        ['applications.session', application.session],
        [
            'apply.hifz_status',
            fields.hifz_status &&
                `${t(`apply.hifz.${fields.hifz_status}` as TranslationKey)}${fields.current_para ? ` — ${t('apply.current_para')} ${fields.current_para}` : ''}`,
        ],
        ['apply.previous_school', fields.previous_school],
        ['apply.previous_class', fields.previous_class],
        [
            'apply.father_mobile',
            fields.father_mobile && (
                <a
                    href={`tel:${fields.father_mobile}`}
                    className="inline-flex min-h-11 items-center gap-2 text-brand-ink underline"
                >
                    <Phone className="size-4" aria-hidden="true" />
                    <bdi dir="ltr">{fields.father_mobile}</bdi>
                </a>
            ),
        ],
        [
            'apply.guardian_whatsapp',
            fields.guardian_whatsapp && (
                <bdi dir="ltr">{fields.guardian_whatsapp}</bdi>
            ),
        ],
        ['apply.guardian_name', fields.guardian_name],
        ['apply.guardian_relationship', fields.guardian_relationship],
        ['apply.current_address', fields.current_address],
    ];

    return (
        <AdminPageContent>
            <Head title={application.student ?? t('applications.details')} />
            <AdminPageHeader
                title={application.student ?? t('applications.details')}
                description={`${t('apply.number')}: ${application.number ?? '—'}`}
                actions={
                    <div className="flex flex-wrap gap-2">
                        <Button asChild variant="outline">
                            <Link href={index.url()}>
                                {t('applications.back')}
                            </Link>
                        </Button>
                        <Button asChild variant="outline">
                            <a
                                href={print.url(application.id)}
                                target="_blank"
                                rel="noopener"
                            >
                                <Printer className="size-4" />
                                {t('applications.print')}
                            </a>
                        </Button>
                    </div>
                }
            />
            <section className={cardClass}>
                <div className="flex flex-wrap items-center gap-3">
                    <StatusBadge status={status} />
                    <p className="min-w-0 flex-1 basis-60 text-sm text-muted-foreground">
                        {t(`applications.next.${status}` as TranslationKey)}
                    </p>
                </div>
                {application.message && (
                    <p
                        dir="auto"
                        className="mt-3 rounded-lg bg-muted/50 p-3 text-sm whitespace-pre-line"
                    >
                        {application.message}
                    </p>
                )}
                {errors.status && (
                    <p role="alert" className="mt-3 text-sm text-destructive">
                        {errors.status}
                    </p>
                )}
                <div className="mt-4 flex flex-wrap gap-2">
                    {undecided && (
                        <>
                            <Button onClick={() => setStep('accept')}>
                                {t('applications.accept')}
                            </Button>
                            {status !== 'under_review' && (
                                <Button
                                    variant="outline"
                                    disabled={processing}
                                    onClick={() => move('under_review')}
                                >
                                    {t('applications.startReview')}
                                </Button>
                            )}
                            {status !== 'correction_requested' && (
                                <Button
                                    variant="outline"
                                    onClick={() =>
                                        setStep('correction_requested')
                                    }
                                >
                                    {t('applications.askFamily')}
                                </Button>
                            )}
                            <Button
                                variant="outline"
                                onClick={() => setStep('correct')}
                            >
                                {t('applications.correct')}
                            </Button>
                            <Button
                                variant="outline"
                                className="text-destructive"
                                onClick={() => setStep('rejected')}
                            >
                                {t('applications.refuse')}
                            </Button>
                        </>
                    )}
                    {status === 'rejected' && (
                        <Button
                            variant="outline"
                            disabled={processing}
                            onClick={() => move('under_review')}
                        >
                            {t('applications.reopen')}
                        </Button>
                    )}
                    {application.student && !application.student.archived && (
                        <Button asChild>
                            <Link
                                href={
                                    application.student.waiting
                                        ? admissionForm.url({
                                              query: {
                                                  student_id:
                                                      application.student.id,
                                              },
                                          })
                                        : `/admin/students/${application.student.id}`
                                }
                            >
                                {t(
                                    application.student.waiting
                                        ? 'applications.finish'
                                        : 'applications.openStudent',
                                )}
                            </Link>
                        </Button>
                    )}
                </div>
            </section>
            <section className={cardClass}>
                <h2 className="mb-3 font-semibold">
                    {t('applications.details')}
                </h2>
                <dl className="grid gap-x-6 gap-y-3 sm:grid-cols-2 lg:grid-cols-3">
                    {details.map(([label, value]) => (
                        <div key={label} className="min-w-0">
                            <dt className="text-sm text-muted-foreground">
                                {t(label)}
                            </dt>
                            <dd
                                dir="auto"
                                className="font-medium break-words whitespace-pre-line"
                            >
                                {value || '—'}
                            </dd>
                        </div>
                    ))}
                </dl>
            </section>
            <section className={cardClass}>
                <h2 className="mb-3 font-semibold">{t('apply.documents')}</h2>
                {application.documents.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        {t('applications.noDocuments')}
                    </p>
                ) : (
                    <ul className="grid gap-2 sm:grid-cols-2">
                        {application.documents.map((item) => (
                            <li key={item.id}>
                                <a
                                    href={documentFile.url({
                                        application: application.id,
                                        document: item.id,
                                    })}
                                    target="_blank"
                                    rel="noopener"
                                    className="flex min-h-11 items-center gap-3 rounded-lg border border-border p-3 hover:bg-muted/50"
                                >
                                    <FileText
                                        className="size-5 shrink-0"
                                        aria-hidden="true"
                                    />
                                    <span className="min-w-0">
                                        <span className="block font-medium">
                                            {item.name}
                                        </span>
                                        <bdi className="block truncate text-xs text-muted-foreground">
                                            {item.file} · {item.size_kb} KB
                                        </bdi>
                                    </span>
                                </a>
                            </li>
                        ))}
                    </ul>
                )}
            </section>
            <section className={cardClass}>
                <h2 className="mb-3 font-semibold">
                    {t('applications.history')}
                </h2>
                <ol className="grid gap-3">
                    {application.history.map((entry) => (
                        <li
                            key={entry.id}
                            className="border-s-2 border-border ps-3 text-sm"
                        >
                            <p className="font-medium">
                                {t(
                                    `applications.action.${entry.action}` as TranslationKey,
                                )}
                            </p>
                            <p className="text-muted-foreground">
                                {[
                                    entry.by ?? t('applications.byFamily'),
                                    entry.at &&
                                        formatDateTime(entry.at, locale),
                                ]
                                    .filter(Boolean)
                                    .join(' · ')}
                            </p>
                            {entry.remarks && (
                                <p dir="auto" className="whitespace-pre-line">
                                    {entry.remarks}
                                </p>
                            )}
                        </li>
                    ))}
                </ol>
            </section>
            {step === 'accept' && (
                <ConfirmDialog
                    title={t('applications.accept')}
                    text={t('applications.acceptText', {
                        name: application.student ?? '',
                    })}
                    action={t('applications.accept')}
                    processing={processing}
                    destructive={false}
                    onClose={close}
                    onConfirm={() =>
                        router.post(
                            accept.url(application.id),
                            {},
                            options(close),
                        )
                    }
                />
            )}
            {(step === 'correction_requested' || step === 'rejected') && (
                <ReasonDialog
                    key={step}
                    open
                    title={t(
                        step === 'rejected'
                            ? 'applications.refuse'
                            : 'applications.askFamily',
                    )}
                    description={t('applications.familySees')}
                    confirmLabel={t(
                        step === 'rejected'
                            ? 'applications.refuse'
                            : 'applications.askFamily',
                    )}
                    error={errors.message ?? errors.status}
                    processing={processing}
                    onClose={close}
                    onConfirm={(message) => move(step, message)}
                />
            )}
            {step === 'correct' && (
                <CorrectDialog
                    id={application.id}
                    fields={fields}
                    departments={departments}
                    branches={branches}
                    onClose={close}
                />
            )}
        </AdminPageContent>
    );
}

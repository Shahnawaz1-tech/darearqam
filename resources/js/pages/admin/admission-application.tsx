import { Head, Link, router, usePage } from '@inertiajs/react';
import { CircleAlert, Pencil, Printer } from 'lucide-react';
import { useState } from 'react';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import { AcceptDialog } from '@/components/admissions/accept-dialog';
import { FeeCard } from '@/components/admissions/fee-card';
import { Meetings } from '@/components/admissions/meetings';
import { Papers } from '@/components/admissions/papers';
import {
    Answers,
    History,
    Messages,
} from '@/components/admissions/record-cards';
import { StatusBadge } from '@/components/admissions/status-badge';
import type {
    Application,
    Fee,
    Lookalike,
    Move,
    Planning,
    Steps,
} from '@/components/admissions/types';
import {
    ConfirmDialog,
    formatDateTime,
    useSave,
} from '@/components/classwork/shared';
import { ReasonDialog } from '@/components/exams/reason-dialog';
import { cardClass } from '@/components/exams/shared';
import { Button } from '@/components/ui/button';
import { WhatsAppButton } from '@/components/whatsapp-button';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import {
    confirm,
    edit,
    index,
    print,
    status as saveStatus,
} from '@/routes/admin/admission-applications';
import { create as admissionForm } from '@/routes/admin/admission';
import { isolate } from '@/components/admissions/isolate';

type Props = {
    application: Application;
    steps: Steps;
    whatsapp: { to: string; text: string } | null;
    lookalikes: Lookalike[];
    planning: Planning | null;
    fee: Fee | null;
};
type Asking = 'accept' | 'confirm' | Exclude<Move, 'under_review'>;

const MOVE_WORDS: Record<Move, TranslationKey> = {
    under_review: 'applications.startReview',
    documents_incomplete: 'applications.askPapers',
    correction_requested: 'applications.askFamily',
    rejected: 'applications.refuse',
};

export default function AdmissionApplicationPage({
    application,
    steps,
    whatsapp,
    lookalikes,
    planning,
    fee,
}: Props) {
    const { t, locale } = useI18n();
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const { processing, options } = useSave();
    const [asking, setAsking] = useState<Asking | null>(null);
    const { status, record } = application;
    const close = () => setAsking(null);
    const title = application.student ?? t('applications.details');

    const move = (next: Move, message?: string) =>
        router.patch(
            saveStatus.url(application.id),
            { status: next, message: message ?? null },
            options(close),
        );

    return (
        <AdminPageContent>
            <Head title={title} />
            <AdminPageHeader
                title={title}
                description={[
                    `${t('apply.number')}: ${application.number ?? '—'}`,
                    application.department,
                    application.branch,
                    application.session,
                    t(`applications.channel.${application.channel}`),
                    application.sent_at &&
                        formatDateTime(application.sent_at, locale),
                ]
                    .filter(Boolean)
                    .map(isolate)
                    .join(' · ')}
                actions={
                    <>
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
                                <Printer
                                    className="size-4"
                                    aria-hidden="true"
                                />
                                {t('applications.print')}
                            </a>
                        </Button>
                    </>
                }
            />
            <section className={cardClass}>
                <div className="flex flex-wrap items-center gap-3">
                    <StatusBadge status={status} />
                    <p className="min-w-0 flex-1 basis-60 text-sm text-muted-foreground">
                        {t(
                            status === 'enrolled' && application.confirmed_at
                                ? 'applications.next.confirmed'
                                : `applications.next.${status}`,
                        )}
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
                {steps.accept && steps.missing.length > 0 && (
                    <div className="mt-3 rounded-lg bg-warning-soft p-3 text-sm text-warning-ink">
                        <p className="flex items-center gap-2 font-medium">
                            <CircleAlert
                                className="size-4 shrink-0"
                                aria-hidden="true"
                            />
                            {t('applications.beforeAccept')}
                        </p>
                        <ul className="ms-6 mt-1 list-disc">
                            {steps.missing.map((item) => (
                                <li key={item}>
                                    {t(
                                        `applications.missing.${item}` as TranslationKey,
                                    )}
                                </li>
                            ))}
                        </ul>
                    </div>
                )}
                {(errors.status || errors.student_id) && !asking && (
                    <p role="alert" className="mt-3 text-sm text-destructive">
                        {errors.status ?? errors.student_id}
                    </p>
                )}
                <div className="mt-4 flex flex-wrap gap-2">
                    {steps.accept && (
                        <Button
                            disabled={steps.missing.length > 0}
                            onClick={() => setAsking('accept')}
                        >
                            {t('applications.accept')}
                        </Button>
                    )}
                    {steps.confirm && (
                        <Button
                            disabled={
                                fee !== null && fee.required && !fee.settled
                            }
                            onClick={() => setAsking('confirm')}
                        >
                            {t('applications.confirm')}
                        </Button>
                    )}
                    {record && !record.archived && (
                        <Button
                            asChild
                            variant={record.waiting ? 'default' : 'outline'}
                        >
                            <Link
                                href={
                                    record.waiting
                                        ? admissionForm.url({
                                              query: {
                                                  student_id: record.id,
                                              },
                                          })
                                        : `/admin/students/${record.id}`
                                }
                            >
                                {t(
                                    record.waiting
                                        ? 'applications.finish'
                                        : 'applications.openStudent',
                                )}
                            </Link>
                        </Button>
                    )}
                    {steps.moves.map((next) => (
                        <Button
                            key={next}
                            variant="outline"
                            className={
                                next === 'rejected' ? 'text-destructive' : ''
                            }
                            disabled={processing}
                            onClick={() =>
                                next === 'under_review'
                                    ? move(next)
                                    : setAsking(next)
                            }
                        >
                            {t(
                                next === 'under_review' && status === 'rejected'
                                    ? 'applications.reopen'
                                    : MOVE_WORDS[next],
                            )}
                        </Button>
                    ))}
                    {steps.correct && (
                        <Button asChild variant="outline">
                            <Link href={edit.url(application.id)}>
                                <Pencil className="size-4" aria-hidden="true" />
                                {t(
                                    status === 'draft'
                                        ? 'applications.finishDraft'
                                        : 'applications.correct',
                                )}
                            </Link>
                        </Button>
                    )}
                    {whatsapp && (
                        <WhatsAppButton
                            number={whatsapp.to}
                            message={whatsapp.text}
                            name={application.father ?? title}
                        />
                    )}
                </div>
                {steps.confirm && fee?.required && !fee.settled && (
                    <p className="mt-2 text-sm text-muted-foreground">
                        {t('applications.feeFirst')}
                    </p>
                )}
            </section>
            <div className="grid items-start gap-4 lg:grid-cols-2">
                <div className="grid min-w-0 gap-4">
                    <Answers sections={application.sections} />
                </div>
                <div className="grid min-w-0 gap-4">
                    {fee && (
                        <FeeCard applicationId={application.id} fee={fee} />
                    )}
                    {status !== 'draft' && (
                        <>
                            <Papers
                                applicationId={application.id}
                                papers={application.documents}
                                canEdit={steps.plan}
                            />
                            <Meetings
                                applicationId={application.id}
                                kind="assessments"
                                items={application.assessments}
                                planning={planning}
                            />
                            <Meetings
                                applicationId={application.id}
                                kind="interviews"
                                items={application.interviews}
                                planning={planning}
                            />
                            <Messages
                                applicationId={application.id}
                                messages={application.messages}
                            />
                        </>
                    )}
                    <History history={application.history} />
                </div>
            </div>
            {asking === 'accept' && (
                <AcceptDialog
                    application={application}
                    lookalikes={lookalikes}
                    onClose={close}
                />
            )}
            {asking === 'confirm' && (
                <ConfirmDialog
                    title={t('applications.confirm')}
                    text={t('applications.confirmText', { name: title })}
                    action={t('applications.confirm')}
                    destructive={false}
                    processing={processing}
                    onClose={close}
                    onConfirm={() =>
                        router.post(
                            confirm.url(application.id),
                            {},
                            options(close),
                        )
                    }
                />
            )}
            {asking && asking !== 'accept' && asking !== 'confirm' && (
                <ReasonDialog
                    key={asking}
                    open
                    title={t(MOVE_WORDS[asking])}
                    description={t('applications.familySees')}
                    confirmLabel={t(MOVE_WORDS[asking])}
                    error={errors.message ?? errors.status}
                    processing={processing}
                    onClose={close}
                    onConfirm={(message) => move(asking, message)}
                />
            )}
        </AdminPageContent>
    );
}

import { Head, Link } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import {
    FatherIsGuardian,
    FieldGrid,
    PaperInputs,
    showFirstError,
    useFieldWords,
    useFileCheck,
    useFormCheck,
    type FormSection,
    type Paper,
} from '@/components/admissions/form';
import { OFFICE } from '@/components/admissions/skins';
import { useAdmissionForm } from '@/components/admissions/use-admission-form';
import { cardClass } from '@/components/exams/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import {
    index,
    show,
    store,
    update,
} from '@/routes/admin/admission-applications';

type Props = {
    /** Null: a new one. */
    application: { id: number; number: string | null; draft: boolean } | null;
    sections: FormSection[];
    documents: Paper[];
    values: Record<string, unknown>;
    custom: Record<string, unknown>;
    inquiry: { id: number; name: string; message: string } | null;
};

/** The office writes down a paper form, or corrects an application. */
export default function AdmissionApplicationForm({
    application,
    sections,
    documents,
    values,
    custom,
    inquiry,
}: Props) {
    const { t } = useI18n();
    const words = useFieldWords();
    const form = useAdmissionForm(sections, values, custom);
    const check = useFormCheck();
    const checkFiles = useFileCheck(documents, Number.MAX_SAFE_INTEGER);
    const isNew = application === null;
    const canDraft = isNew || application.draft;
    const title = t(
        isNew
            ? 'applications.newTitle'
            : application.draft
              ? 'applications.finishDraft'
              : 'applications.correct',
    );

    function send(draft: boolean) {
        const fields = sections.flatMap(form.fields);
        // A correction is not held up by questions that became required later,
        // and a draft may still have gaps.
        const known = canDraft && !draft ? check(fields, form.data) : {};
        // Files that a family must send may still come to the office later.
        const errors = Object.fromEntries(
            Object.entries({
                ...known,
                ...checkFiles(fields, form.data.uploads),
            }).filter(
                ([name]) =>
                    !name.startsWith('files.') || form.data.uploads[name],
            ),
        );
        form.setErrors(errors);
        if (Object.keys(errors).length > 0) return showFirstError();
        form.send(
            isNew ? 'post' : 'patch',
            isNew ? store.url() : update.url(application.id),
            {
                ...(draft ? { draft: 1 } : {}),
                ...(inquiry ? { contact_inquiry_id: inquiry.id } : {}),
            },
        );
    }

    return (
        <AdminPageContent>
            <Head title={title} />
            <AdminPageHeader
                title={title}
                description={
                    application?.number
                        ? `${t('apply.number')}: ${application.number}`
                        : t('applications.newHint')
                }
                actions={
                    <Button asChild variant="outline">
                        <Link
                            href={
                                application
                                    ? show.url(application.id)
                                    : index.url()
                            }
                        >
                            {t('applications.back')}
                        </Link>
                    </Button>
                }
            />
            {inquiry && (
                <section className={cardClass}>
                    <h2 className="font-semibold">
                        {t('applications.fromInquiry', { name: inquiry.name })}
                    </h2>
                    <p dir="auto" className="mt-1 text-sm whitespace-pre-line">
                        {inquiry.message}
                    </p>
                </section>
            )}
            <form
                noValidate
                className="grid gap-4"
                onSubmit={(event: FormEvent) => {
                    event.preventDefault();
                    send(false);
                }}
            >
                {sections.length > 1 && (
                    <nav
                        aria-label={title}
                        className="flex flex-wrap gap-2 rounded-xl border border-border bg-card p-3 print:hidden"
                    >
                        {sections.map((section, index) => (
                            <a
                                key={section.key}
                                href={`#admission-section-${index}`}
                                className="inline-flex min-h-9 items-center gap-2 rounded-lg border border-border px-3 py-1.5 text-sm font-medium text-foreground hover:border-brand/40 hover:bg-brand/5 focus-visible:outline-2 focus-visible:outline-ring"
                            >
                                <span className="text-xs text-muted-foreground tabular-nums">{index + 1}</span>
                                {words.title(section)}
                            </a>
                        ))}
                    </nav>
                )}
                {sections.map((section, index) => (
                    <section
                        id={`admission-section-${index}`}
                        key={section.key}
                        className={`${cardClass} min-w-0 scroll-mt-20`}
                    >
                        <div className="mb-4 flex items-center gap-3 border-b border-border pb-3">
                            <span
                                aria-hidden="true"
                                className="flex size-9 shrink-0 items-center justify-center rounded-lg bg-brand/10 text-sm font-semibold text-brand-ink tabular-nums"
                            >
                                {index + 1}
                            </span>
                            <h2 className="min-w-0 text-base font-semibold text-foreground">
                                {words.title(section)}
                            </h2>
                        </div>
                        {form.asksGuardian(section) && (
                            <FatherIsGuardian
                                checked={form.isFather}
                                onChange={form.setIsFather}
                            />
                        )}
                        <FieldGrid
                            fields={form
                                .fields(section)
                                // Files of a sent application are added on its own page.
                                .filter(
                                    (field) => isNew || field.type !== 'file',
                                )}
                            data={form.data}
                            errors={form.errors}
                            skin={OFFICE}
                            onAnswer={form.answer}
                            onFile={form.upload}
                        />
                    </section>
                ))}
                {isNew && documents.length > 0 && (
                    <section className={cardClass}>
                        <h2 className="font-semibold">
                            {t('apply.documents')}
                        </h2>
                        <p className="mt-1 mb-3 text-sm text-muted-foreground">
                            {t('applications.papersLater')}
                        </p>
                        <PaperInputs
                            papers={documents}
                            required={false}
                            uploads={form.data.uploads}
                            errors={form.errors}
                            skin={OFFICE}
                            onFile={form.upload}
                        />
                    </section>
                )}
                {Object.values(form.errors).some(Boolean) && (
                    <p
                        role="alert"
                        className="rounded-lg bg-danger-soft p-3 text-sm text-danger-ink"
                    >
                        {form.errors.status ??
                            form.errors.contact_inquiry_id ??
                            t('apply.checkFields')}
                    </p>
                )}
                <div className="sticky bottom-[calc(4.75rem+env(safe-area-inset-bottom))] z-10 flex flex-col-reverse gap-2 rounded-xl border border-border bg-card p-3 shadow-sm md:bottom-0 sm:flex-row sm:justify-end print:static">
                    {canDraft && (
                        <Button
                            type="button"
                            variant="outline"
                            disabled={form.processing}
                            onClick={() => send(true)}
                        >
                            {t('applications.saveDraft')}
                        </Button>
                    )}
                    <Button type="submit" disabled={form.processing}>
                        {form.processing
                            ? form.progress !== null
                                ? t('apply.uploading', {
                                      percent: form.progress,
                                  })
                                : t('classwork.saving')
                            : t(
                                  canDraft
                                      ? 'applications.record'
                                      : 'applications.saveCorrection',
                              )}
                    </Button>
                </div>
            </form>
        </AdminPageContent>
    );
}

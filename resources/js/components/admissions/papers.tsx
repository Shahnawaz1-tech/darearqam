import { router, usePage } from '@inertiajs/react';
import {
    BadgeCheck,
    CircleDashed,
    Clock3,
    Download,
    Eye,
    FileText,
    FileWarning,
    Upload,
} from 'lucide-react';
import { useState } from 'react';
import { formatDateTime, useSave } from '@/components/classwork/shared';
import { ReasonDialog } from '@/components/exams/reason-dialog';
import { cardClass } from '@/components/exams/shared';
import { Button } from '@/components/ui/button';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import { document as documentFile } from '@/routes/admin/admission-applications';
import {
    store as storeDocument,
    update as updateDocument,
} from '@/routes/admin/admission-applications/documents';
import type { PaperFile, PaperRow } from './types';
import { isolate } from '@/components/admissions/isolate';

const LOOK: Record<string, { tone: string; icon: typeof Clock3 }> = {
    not_submitted: {
        tone: 'bg-muted text-muted-foreground',
        icon: CircleDashed,
    },
    submitted: { tone: 'bg-warning-soft text-warning-ink', icon: Clock3 },
    under_verification: { tone: 'bg-info-soft text-info-ink', icon: Eye },
    verified: { tone: 'bg-success-soft text-success-ink', icon: BadgeCheck },
    rejected: { tone: 'bg-danger-soft text-danger-ink', icon: FileWarning },
    replacement_requested: {
        tone: 'bg-iris-soft text-iris-ink',
        icon: FileWarning,
    },
};

function PaperStatus({ status }: { status: string }) {
    const { t } = useI18n();
    const { tone, icon: Icon } = LOOK[status] ?? LOOK.submitted;

    return (
        <span
            className={`inline-flex items-center gap-1 rounded-md px-2 py-0.5 text-xs font-medium ${tone}`}
        >
            <Icon className="size-3.5" aria-hidden="true" />
            {t(`applications.paper.${status}` as TranslationKey)}
        </span>
    );
}

/** What came for each paper, and whether the office has checked it. */
export function Papers({
    applicationId,
    papers,
    canEdit,
}: {
    applicationId: number;
    papers: PaperRow[];
    canEdit: boolean;
}) {
    const { t } = useI18n();
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const { processing, options } = useSave();
    const [asking, setAsking] = useState<{
        file: number;
        status: 'rejected' | 'replacement_requested';
    } | null>(null);
    const failed = Object.entries(errors).find(([key]) =>
        /^(documents|files)(\.|$)/.test(key),
    )?.[1];

    const check = (file: number, status: string, remarks?: string) =>
        router.patch(
            updateDocument.url({ application: applicationId, document: file }),
            { status, remarks: remarks ?? null },
            options(() => setAsking(null)),
        );

    function upload(paper: PaperRow, file: File | undefined) {
        if (!file) return;
        router.post(
            storeDocument.url(applicationId),
            paper.type_id !== null
                ? { documents: { [paper.type_id]: file } }
                : { files: { [paper.field_key ?? '']: file } },
            { ...options(), forceFormData: true },
        );
    }

    return (
        <section className={cardClass}>
            <h2 className="mb-3 font-semibold">{t('apply.documents')}</h2>
            {failed && (
                <p role="alert" className="mb-3 text-sm text-destructive">
                    {failed}
                </p>
            )}
            {papers.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    {t('applications.noDocuments')}
                </p>
            ) : (
                <ul className="divide-y divide-border">
                    {papers.map((paper) => (
                        <li key={paper.key} className="grid gap-2 py-3">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <p className="font-medium">
                                    {paper.name}{' '}
                                    {paper.required && (
                                        <span className="text-xs font-normal text-muted-foreground">
                                            {t('applications.requiredPaper')}
                                        </span>
                                    )}
                                </p>
                                <PaperStatus status={paper.status} />
                            </div>
                            {paper.current && (
                                <FileLine
                                    applicationId={applicationId}
                                    file={paper.current}
                                />
                            )}
                            {canEdit && (
                                <div className="flex flex-wrap gap-2">
                                    {paper.current &&
                                        paper.status !== 'verified' && (
                                            <Button
                                                size="sm"
                                                disabled={processing}
                                                onClick={() =>
                                                    check(
                                                        paper.current!.id,
                                                        'verified',
                                                    )
                                                }
                                            >
                                                {t('applications.verify')}
                                            </Button>
                                        )}
                                    {paper.current &&
                                        paper.status === 'submitted' && (
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                disabled={processing}
                                                onClick={() =>
                                                    check(
                                                        paper.current!.id,
                                                        'under_verification',
                                                    )
                                                }
                                            >
                                                {t('applications.checking')}
                                            </Button>
                                        )}
                                    {paper.current &&
                                        (paper.type_id !== null ||
                                            paper.field_key !== null) &&
                                        paper.status !==
                                            'replacement_requested' && (
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                onClick={() =>
                                                    setAsking({
                                                        file: paper.current!.id,
                                                        status: 'replacement_requested',
                                                    })
                                                }
                                            >
                                                {t('applications.askNewFile')}
                                            </Button>
                                        )}
                                    {paper.current &&
                                        paper.status !== 'rejected' && (
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                className="text-destructive"
                                                onClick={() =>
                                                    setAsking({
                                                        file: paper.current!.id,
                                                        status: 'rejected',
                                                    })
                                                }
                                            >
                                                {t('applications.refusePaper')}
                                            </Button>
                                        )}
                                    {(paper.type_id !== null ||
                                        paper.field_key !== null) && (
                                        <label
                                            className={`inline-flex h-8 cursor-pointer items-center gap-1.5 rounded-md border border-input px-3 text-sm font-medium focus-within:ring-2 focus-within:ring-ring/40 hover:bg-muted ${processing ? 'pointer-events-none opacity-60' : ''}`}
                                        >
                                            <Upload
                                                className="size-4"
                                                aria-hidden="true"
                                            />
                                            {t(
                                                paper.current
                                                    ? 'applications.replaceFile'
                                                    : 'applications.addFile',
                                            )}
                                            <span className="sr-only">
                                                {paper.name}
                                            </span>
                                            <input
                                                type="file"
                                                className="sr-only"
                                                accept=".jpg,.jpeg,.png,.pdf"
                                                disabled={processing}
                                                onChange={(event) => {
                                                    upload(
                                                        paper,
                                                        event.target.files?.[0],
                                                    );
                                                    event.target.value = '';
                                                }}
                                            />
                                        </label>
                                    )}
                                </div>
                            )}
                            {paper.older.length > 0 && (
                                <details className="text-sm">
                                    <summary className="min-h-8 cursor-pointer text-muted-foreground">
                                        {t('applications.olderFiles', {
                                            total: paper.older.length,
                                        })}
                                    </summary>
                                    <ul className="mt-2 grid gap-2 border-s-2 border-border ps-3">
                                        {paper.older.map((file) => (
                                            <li key={file.id}>
                                                <FileLine
                                                    applicationId={
                                                        applicationId
                                                    }
                                                    file={file}
                                                    old
                                                />
                                            </li>
                                        ))}
                                    </ul>
                                </details>
                            )}
                        </li>
                    ))}
                </ul>
            )}
            {asking && (
                <ReasonDialog
                    open
                    title={t(
                        asking.status === 'rejected'
                            ? 'applications.refusePaper'
                            : 'applications.askNewFile',
                    )}
                    description={t(
                        asking.status === 'rejected'
                            ? 'applications.refusePaperText'
                            : 'applications.askNewFileText',
                    )}
                    confirmLabel={t(
                        asking.status === 'rejected'
                            ? 'applications.refusePaper'
                            : 'applications.askNewFile',
                    )}
                    error={errors.remarks ?? errors.status}
                    processing={processing}
                    onClose={() => setAsking(null)}
                    onConfirm={(remarks) =>
                        check(asking.file, asking.status, remarks)
                    }
                />
            )}
        </section>
    );
}

function FileLine({
    applicationId,
    file,
    old = false,
}: {
    applicationId: number;
    file: PaperFile;
    old?: boolean;
}) {
    const { t, locale } = useI18n();
    const address = { application: applicationId, document: file.id };

    return (
        <div className="text-sm">
            <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                <a
                    href={documentFile.url(address)}
                    target="_blank"
                    rel="noopener"
                    className="flex min-h-9 min-w-0 items-center gap-2 text-brand-ink underline underline-offset-4"
                >
                    <FileText className="size-4 shrink-0" aria-hidden="true" />
                    <bdi className="truncate">{file.file}</bdi>
                </a>
                <span className="text-xs text-muted-foreground">
                    <bdi>{file.size_kb} KB</bdi>
                </span>
                <a
                    href={documentFile.url(address, {
                        query: { download: 1 },
                    })}
                    className="inline-flex min-h-9 items-center gap-1 text-xs font-medium underline-offset-4 hover:underline"
                >
                    <Download className="size-3.5" aria-hidden="true" />
                    {t('applications.download')}
                </a>
                {old && <PaperStatus status={file.status} />}
            </div>
            <p className="text-xs text-muted-foreground">
                {[
                    file.sent_at &&
                        t('applications.sentAt', {
                            time: formatDateTime(file.sent_at, locale),
                        }),
                    file.checked_by &&
                        file.checked_at &&
                        t('applications.checkedBy', {
                            name: file.checked_by,
                            time: formatDateTime(file.checked_at, locale),
                        }),
                ]
                    .filter(Boolean)
                    .map(isolate)
                    .join(' · ')}
            </p>
            {file.remarks && (
                <p dir="auto" className="mt-1 whitespace-pre-line">
                    {file.remarks}
                </p>
            )}
        </div>
    );
}

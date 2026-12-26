import { router } from '@inertiajs/react';
import {
    Award,
    Eye,
    FileText,
    ImageIcon,
    ListChecks,
    Printer,
    Trash2,
    Upload,
} from 'lucide-react';
import { useState } from 'react';
import {
    destroyDocument,
    storeDocument,
} from '@/actions/App/Http/Controllers/Admin/StudentProfileController';
import { useQuestion } from '@/components/academics/form';
import { Field, FormButtons, useSave } from '@/components/classwork/shared';
import { formatDate, inputClass } from '@/components/exams/shared';
import { FormDialog, useErrors } from '@/components/finance/dialogs';
import { Pill } from '@/components/finance/shared';
import { Nothing, Section } from '@/components/students/profile/shared';
import type {
    Can,
    Documents,
    Student,
} from '@/components/students/profile/types';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import { useStatusWords } from '@/lib/status-words';
import { cn } from '@/lib/utils';

const TYPES = [
    'b_form',
    'birth_certificate',
    'previous_certificate',
    'photograph',
    'other',
];
const PAPERS = {
    has_two_photos: 'studentProfile.paper.photos',
    has_b_form_copy: 'studentProfile.paper.bForm',
    has_father_cnic_copy: 'studentProfile.paper.cnic',
    has_previous_certificate: 'studentProfile.paper.certificate',
} as const;
/** The same limit as on the server. */
const MAX_MB = 5;

export function DocumentsTab({
    student,
    documents: { files, papers, certificates },
    can,
}: {
    student: Student;
    documents: Documents;
    can: Can;
}) {
    const { t, n, locale } = useI18n();
    const word = useStatusWords();
    const { ask, dialog } = useQuestion();
    const [isAdding, setIsAdding] = useState(false);
    const size = (bytes: number | null) =>
        !bytes
            ? t('studentProfile.unknownSize')
            : bytes < 1024 * 1024
              ? `${n(Math.ceil(bytes / 1024))} KB`
              : `${n(Math.round((bytes / 1024 / 1024) * 10) / 10)} MB`;

    return (
        <div className="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_20rem]">
            <Section
                title={t('studentProfile.documents')}
                icon={FileText}
                actions={
                    can.update && (
                        <Button
                            type="button"
                            size="sm"
                            onClick={() => setIsAdding(true)}
                        >
                            <Upload aria-hidden="true" />
                            {t('studentProfile.upload')}
                        </Button>
                    )
                }
            >
                {files.length === 0 ? (
                    <Nothing
                        icon={FileText}
                        title={t('studentProfile.noDocumentsUploaded')}
                        hint={
                            can.update
                                ? t('studentProfile.uploadHint')
                                : undefined
                        }
                    />
                ) : (
                    <ul className="divide-y divide-border">
                        {files.map((file) => {
                            const Icon = file.mime_type?.startsWith('image/')
                                ? ImageIcon
                                : FileText;

                            return (
                                <li
                                    key={file.id}
                                    className="flex flex-wrap items-center gap-3 py-3 first:pt-0 last:pb-0"
                                >
                                    <span className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-iris-soft text-iris-ink">
                                        <Icon
                                            aria-hidden="true"
                                            className="size-5"
                                        />
                                    </span>
                                    <div className="min-w-0 flex-1 basis-40 text-sm">
                                        <p className="font-semibold break-words">
                                            <bdi>{file.title}</bdi>
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            {word(file.type)} ·{' '}
                                            <bdi dir="ltr">
                                                {size(file.file_size)}
                                            </bdi>
                                            {file.created_at &&
                                                ` · ${formatDate(file.created_at, locale)}`}
                                            {file.uploaded_by && (
                                                <>
                                                    {' · '}
                                                    <bdi>
                                                        {file.uploaded_by}
                                                    </bdi>
                                                </>
                                            )}
                                        </p>
                                    </div>
                                    <div className="flex gap-2">
                                        <Button
                                            asChild
                                            size="sm"
                                            variant="outline"
                                        >
                                            <a
                                                href={file.url}
                                                target="_blank"
                                                rel="noopener"
                                                aria-label={`${t('common.view')}: ${file.title}`}
                                            >
                                                <Eye aria-hidden="true" />
                                                {t('common.view')}
                                            </a>
                                        </Button>
                                        {can.update && (
                                            <Button
                                                type="button"
                                                size="icon"
                                                variant="ghost"
                                                className="size-8 text-danger-ink"
                                                aria-label={`${t('admission.form.remove')}: ${file.title}`}
                                                title={t(
                                                    'admission.form.remove',
                                                )}
                                                onClick={() =>
                                                    ask({
                                                        title: file.title,
                                                        text: t(
                                                            'studentProfile.removeDocumentText',
                                                        ),
                                                        action: t(
                                                            'admission.form.remove',
                                                        ),
                                                        url: destroyDocument.url(
                                                            {
                                                                student:
                                                                    student.id,
                                                                document:
                                                                    file.id,
                                                            },
                                                        ),
                                                        method: 'delete',
                                                        destructive: true,
                                                    })
                                                }
                                            >
                                                <Trash2 aria-hidden="true" />
                                            </Button>
                                        )}
                                    </div>
                                </li>
                            );
                        })}
                    </ul>
                )}
            </Section>

            <div className="grid gap-5">
                <Section
                    title={t('admission.form.copy.section5')}
                    hint={t('studentProfile.papersHint')}
                    icon={ListChecks}
                >
                    <ul className="grid gap-2.5 text-sm">
                        {(Object.keys(PAPERS) as (keyof typeof PAPERS)[]).map(
                            (key) => (
                                <li
                                    key={key}
                                    className="flex items-center justify-between gap-3"
                                >
                                    <span className="min-w-0 font-medium break-words">
                                        {t(PAPERS[key])}
                                    </span>
                                    <Pill tone={papers[key] ? 'good' : 'wait'}>
                                        {t(
                                            papers[key]
                                                ? 'studentProfile.paper.received'
                                                : 'studentProfile.paper.missing',
                                        )}
                                    </Pill>
                                </li>
                            ),
                        )}
                    </ul>
                </Section>

                <Section title={t('studentProfile.certificates')} icon={Award}>
                    {certificates.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            {t('studentProfile.noCertificates')}
                        </p>
                    ) : (
                        <ul className="divide-y divide-border">
                            {certificates.map((certificate) => (
                                <li
                                    key={certificate.id}
                                    className="flex items-center justify-between gap-3 py-2.5 text-sm first:pt-0 last:pb-0"
                                >
                                    <div className="min-w-0">
                                        <p className="font-medium break-words">
                                            <bdi>{certificate.title}</bdi>
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            <bdi dir="ltr">
                                                {certificate.number}
                                            </bdi>{' '}
                                            ·{' '}
                                            {formatDate(certificate.on, locale)}
                                        </p>
                                    </div>
                                    <Button
                                        asChild
                                        size="icon"
                                        variant="outline"
                                        className="size-8 shrink-0"
                                    >
                                        <a
                                            href={certificate.print}
                                            target="_blank"
                                            rel="noopener"
                                            aria-label={`${t('finance.print')}: ${certificate.title}`}
                                            title={t('finance.print')}
                                        >
                                            <Printer aria-hidden="true" />
                                        </a>
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    )}
                </Section>
            </div>

            {isAdding && (
                <UploadDialog
                    studentId={student.id}
                    onClose={() => setIsAdding(false)}
                />
            )}
            {dialog}
        </div>
    );
}

function UploadDialog({
    studentId,
    onClose,
}: {
    studentId: number;
    onClose: () => void;
}) {
    const { t } = useI18n();
    const word = useStatusWords();
    const errors = useErrors();
    const { processing, options } = useSave();
    const [type, setType] = useState(TYPES[0]);
    const [title, setTitle] = useState('');
    const [file, setFile] = useState<File | null>(null);
    const isTooLarge = file !== null && file.size > MAX_MB * 1024 * 1024;

    return (
        <FormDialog
            title={t('studentProfile.uploadTitle')}
            text={t('studentProfile.uploadText')}
            onClose={onClose}
            onSubmit={() => {
                if (!file || isTooLarge) return;
                router.post(
                    storeDocument.url({ student: studentId }),
                    // Without a name of its own it is called what it is.
                    { type, title: title.trim() || word(type), file },
                    options(onClose),
                );
            }}
        >
            <Field label={t('studentProfile.documentType')} error={errors.type}>
                <select
                    className={inputClass}
                    value={type}
                    onChange={(event) => setType(event.target.value)}
                >
                    {TYPES.map((name) => (
                        <option key={name} value={name}>
                            {word(name)}
                        </option>
                    ))}
                </select>
            </Field>
            <Field
                label={t('studentProfile.documentName')}
                hint={t('studentProfile.documentNameHint')}
                error={errors.title}
            >
                <input
                    className={inputClass}
                    maxLength={150}
                    placeholder={word(type)}
                    value={title}
                    onChange={(event) => setTitle(event.target.value)}
                />
            </Field>
            <Field
                label={t('studentProfile.file')}
                hint={t('studentProfile.fileHint')}
                error={
                    isTooLarge ? t('studentProfile.fileTooLarge') : errors.file
                }
            >
                <input
                    type="file"
                    required
                    accept=".jpg,.jpeg,.png,.pdf"
                    className={cn(
                        inputClass,
                        'h-auto cursor-pointer py-2 file:me-3 file:rounded-md file:border-0 file:bg-subtle file:px-3 file:py-1.5 file:text-sm file:font-medium',
                    )}
                    onChange={(event) =>
                        setFile(event.target.files?.[0] ?? null)
                    }
                />
            </Field>
            <FormButtons
                label={t('studentProfile.upload')}
                processing={processing}
                disabled={!file || isTooLarge}
                onCancel={onClose}
            />
        </FormDialog>
    );
}

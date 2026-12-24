import { router, useForm, usePage } from '@inertiajs/react';
import { CalendarDays, Check, Clock3, MapPin } from 'lucide-react';
import { useRef, useState, type FormEvent } from 'react';
import {
    FileInput,
    FormItem,
    inputId,
    megabytes,
    showFirstError,
    type FormErrors,
} from '@/components/admissions/form';
import { WEBSITE } from '@/components/admissions/skins';
import type { ApplicationStatus } from '@/components/admissions/status-badge';
import { formatClock } from '@/components/classwork/shared';
import Chrome from '@/components/madrasa/chrome';
import PageHeader from '@/components/madrasa/page-header';
import type { Site } from '@/components/madrasa/types';
import {
    BTN_OUTLINE,
    BTN_PRIMARY,
    FIELD,
    SmartLink,
    useDateFormat,
} from '@/components/madrasa/ui';
import { useI18n } from '@/lib/i18n';

type WantedPaper = {
    name: string;
    input: string;
    status: string;
    remarks: string | null;
    kinds: string[];
    max_bytes: number;
};
type Application = {
    number: string;
    student: string;
    status: Exclude<ApplicationStatus, 'draft'>;
    message: string | null;
    sent_at: string | null;
    steps: Record<'sent' | 'read' | 'decided' | 'admitted', string | null>;
    meetings: {
        kind: 'assessment' | 'interview';
        date: string;
        time: string | null;
        place: string | null;
        note: string;
    }[];
    canReply: boolean;
    papers: WantedPaper[];
};
type Props = {
    site: Site;
    application: Application | null;
    sent: boolean;
    maxTotalBytes: number;
};

export default function ApplyStatus({
    site,
    application,
    sent,
    maxTotalBytes,
}: Props) {
    const { t } = useI18n();
    const { flash } = usePage<{ flash?: { success?: string | null } }>().props;
    const address = `${site.base}/apply/status`;

    return (
        <Chrome site={site} title={t('apply.check')}>
            <PageHeader title={t('apply.check')} />
            <div className="mx-auto max-w-2xl space-y-6 px-4 py-10 sm:px-6">
                {application ? (
                    <>
                        {flash?.success && (
                            <p
                                role="status"
                                className="rounded-lg bg-forest/10 p-4 font-semibold text-forest"
                            >
                                {flash.success}
                            </p>
                        )}
                        <Standing application={application} sent={sent} />
                        {application.canReply && (
                            <Reply
                                key={application.papers.length}
                                papers={application.papers}
                                address={`${address}/reply`}
                                maxTotalBytes={maxTotalBytes}
                            />
                        )}
                        <div className="flex flex-wrap gap-3">
                            <SmartLink
                                href="/madrasa/page/contact"
                                className={BTN_PRIMARY}
                            >
                                {t('apply.contact')}
                            </SmartLink>
                            <button
                                type="button"
                                className={BTN_OUTLINE}
                                onClick={() => router.delete(address)}
                            >
                                {t('apply.another')}
                            </button>
                        </div>
                    </>
                ) : (
                    <Lookup address={address} />
                )}
                {!application && site.apply && (
                    <p className="text-center">
                        <SmartLink
                            href="/madrasa/apply"
                            className="font-semibold text-forest underline underline-offset-4"
                        >
                            {t('apply.new')}
                        </SmartLink>
                    </p>
                )}
            </div>
        </Chrome>
    );
}

function Standing({
    application,
    sent,
}: {
    application: Application;
    sent: boolean;
}) {
    const { t, locale } = useI18n();
    const formatDate = useDateFormat();
    const refused = application.status === 'rejected';
    const steps = (['sent', 'read', 'decided', 'admitted'] as const).filter(
        (step) => step !== 'admitted' || !refused,
    );

    return (
        <section className="rounded-2xl border border-forest/10 bg-ivory p-5 sm:p-8">
            {sent && (
                <p
                    role="status"
                    className="mb-5 rounded-lg bg-forest/10 p-4 font-semibold text-forest"
                >
                    {t('apply.received')}
                </p>
            )}
            <p className="text-sm text-sage">{t('apply.number')}</p>
            <p
                dir="ltr"
                className="text-3xl font-bold tracking-wider text-forest select-all rtl:text-end"
            >
                {application.number}
            </p>
            {sent && (
                <p className="mt-2 text-sm font-semibold">
                    {t('apply.keepNumber')}
                </p>
            )}
            <dl className="mt-5 grid gap-4 sm:grid-cols-2">
                <div>
                    <dt className="text-sm text-sage">
                        {t('apply.student_name')}
                    </dt>
                    <dd className="font-semibold">
                        <bdi>{application.student}</bdi>
                    </dd>
                </div>
                <div>
                    <dt className="text-sm text-sage">{t('apply.sentOn')}</dt>
                    <dd className="font-semibold">
                        {formatDate(application.sent_at)}
                    </dd>
                </div>
            </dl>
            <div className="mt-5 rounded-xl border border-gold bg-white p-4">
                <p className="font-bold">
                    {t(`apply.status.${application.status}`)}
                </p>
                <p className="mt-1">
                    {t(`apply.statusText.${application.status}`)}
                </p>
                {application.message && (
                    <p
                        dir="auto"
                        className="mt-3 border-s-4 border-gold ps-3 whitespace-pre-line"
                    >
                        {application.message}
                    </p>
                )}
            </div>
            {application.meetings.map((meeting, index) => (
                <div
                    key={index}
                    className="mt-4 rounded-xl border border-forest/15 bg-white p-4"
                >
                    <p className="font-bold">
                        {t(`apply.meeting.${meeting.kind}`)}
                    </p>
                    <ul className="mt-2 flex flex-wrap gap-x-5 gap-y-2">
                        <li className="flex items-center gap-2">
                            <CalendarDays
                                className="size-4 text-forest"
                                aria-hidden="true"
                            />
                            {formatDate(meeting.date)}
                        </li>
                        {meeting.time && (
                            <li className="flex items-center gap-2">
                                <Clock3
                                    className="size-4 text-forest"
                                    aria-hidden="true"
                                />
                                {formatClock(meeting.time, locale)}
                            </li>
                        )}
                        {meeting.place && (
                            <li className="flex items-center gap-2">
                                <MapPin
                                    className="size-4 shrink-0 text-forest"
                                    aria-hidden="true"
                                />
                                <bdi>{meeting.place}</bdi>
                            </li>
                        )}
                    </ul>
                    {meeting.note && (
                        <p dir="auto" className="mt-2 whitespace-pre-line">
                            {meeting.note}
                        </p>
                    )}
                </div>
            ))}
            <ol className="mt-6 space-y-3" aria-label={t('apply.steps')}>
                {steps.map((step) => {
                    const day = application.steps[step];

                    return (
                        <li key={step} className="flex items-center gap-3">
                            <span
                                className={`flex size-7 shrink-0 items-center justify-center rounded-full border ${day ? 'border-forest bg-forest text-white' : 'border-forest/25 bg-white'}`}
                            >
                                {day && (
                                    <Check
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                )}
                            </span>
                            <span className={day ? '' : 'text-sage'}>
                                {t(`apply.timeline.${step}`)}
                                {day && (
                                    <span className="text-sm text-sage">
                                        {' '}
                                        · {formatDate(day)}
                                    </span>
                                )}
                            </span>
                        </li>
                    );
                })}
            </ol>
        </section>
    );
}

/** The family answers, and sends the papers the madrasa asked for. */
function Reply({
    papers,
    address,
    maxTotalBytes,
}: {
    papers: WantedPaper[];
    address: string;
    maxTotalBytes: number;
}) {
    const { t } = useI18n();
    const [reply, setReply] = useState('');
    const [uploads, setUploads] = useState<Record<string, File | null>>({});
    const [errors, setErrors] = useState<FormErrors>({});
    const [processing, setProcessing] = useState(false);
    const busy = useRef(false);

    function submit(event: FormEvent) {
        event.preventDefault();
        if (busy.current) return;
        const found: FormErrors = {};
        let total = 0;
        for (const paper of papers) {
            const file = uploads[paper.input];
            total += file?.size ?? 0;
            if (file && file.size > paper.max_bytes)
                found[paper.input] = t('apply.fileTooBig', {
                    size: megabytes(paper.max_bytes),
                });
            else if (file && total > maxTotalBytes * 0.95)
                found[paper.input] = t('apply.filesTooBig', {
                    size: megabytes(maxTotalBytes),
                });
        }
        setErrors(found);
        if (Object.keys(found).length > 0) return showFirstError();
        const documents: Record<string, File> = {};
        const files: Record<string, File> = {};
        for (const [name, file] of Object.entries(uploads)) {
            const [kind, key] = name.split('.');
            if (file) (kind === 'files' ? files : documents)[key] = file;
        }
        router.post(
            address,
            { reply, documents, files },
            {
                forceFormData: true,
                preserveScroll: 'errors',
                preserveState: 'errors',
                onStart: () => {
                    busy.current = true;
                    setProcessing(true);
                },
                onError: (failed) => {
                    setErrors(failed);
                    showFirstError();
                },
                onFinish: () => {
                    busy.current = false;
                    setProcessing(false);
                },
            },
        );
    }

    return (
        <form
            onSubmit={submit}
            noValidate
            className="space-y-4 rounded-2xl border border-forest/10 bg-ivory p-5 sm:p-8"
        >
            <h2 className="text-lg font-bold text-forest">
                {t('apply.answerMadrasa')}
            </h2>
            {papers.map((paper) => (
                <div key={paper.input}>
                    <FormItem
                        id={inputId(paper.input)}
                        label={paper.name}
                        error={errors[paper.input]}
                        hint={t('apply.fileHint', {
                            kinds: paper.kinds.join(', ').toUpperCase(),
                            size: megabytes(paper.max_bytes),
                        })}
                        skin={WEBSITE}
                    >
                        {paper.remarks && (
                            <p
                                dir="auto"
                                className="mb-2 border-s-4 border-gold ps-3 text-sm whitespace-pre-line"
                            >
                                {paper.remarks}
                            </p>
                        )}
                        <FileInput
                            id={inputId(paper.input)}
                            name={paper.input}
                            kinds={paper.kinds}
                            file={uploads[paper.input] ?? null}
                            skin={WEBSITE}
                            aria-invalid={!!errors[paper.input]}
                            aria-describedby={`${inputId(paper.input)}-hint`}
                            onFile={(file) =>
                                setUploads({ ...uploads, [paper.input]: file })
                            }
                        />
                    </FormItem>
                </div>
            ))}
            <FormItem
                id="reply"
                label={t('apply.yourAnswer')}
                error={errors.reply}
                skin={WEBSITE}
            >
                <textarea
                    id="reply"
                    rows={3}
                    maxLength={1000}
                    dir="auto"
                    value={reply}
                    aria-invalid={!!errors.reply}
                    onChange={(event) => setReply(event.target.value)}
                    className={`${FIELD} h-auto py-3`}
                />
            </FormItem>
            <button type="submit" disabled={processing} className={BTN_PRIMARY}>
                {t(processing ? 'madrasa.sending' : 'apply.sendAnswer')}
            </button>
        </form>
    );
}

function Lookup({ address }: { address: string }) {
    const { t } = useI18n();
    const form = useForm({ number: '', phone: '' });
    // Sent back here because the page was open for too long.
    const { errors: sent } = usePage<{ errors: FormErrors }>().props;
    const errors: FormErrors = { ...sent, ...form.errors };

    return (
        <form
            onSubmit={(event: FormEvent) => {
                event.preventDefault();
                form.post(address, { preserveScroll: true });
            }}
            className="space-y-4 rounded-2xl border border-forest/10 bg-ivory p-5 sm:p-8"
        >
            <p>{t('apply.lookupHint')}</p>
            {(['number', 'phone'] as const).map((key) => (
                <div key={key}>
                    <label
                        htmlFor={`lookup-${key}`}
                        className="mb-1 block text-sm font-semibold"
                    >
                        {t(
                            key === 'number'
                                ? 'apply.number'
                                : 'apply.father_mobile',
                        )}
                    </label>
                    <input
                        id={`lookup-${key}`}
                        type={key === 'phone' ? 'tel' : 'text'}
                        dir="ltr"
                        required
                        autoCapitalize={
                            key === 'number' ? 'characters' : undefined
                        }
                        placeholder={
                            key === 'number' ? 'A26-7K3M9Q' : '0300 1234567'
                        }
                        value={form.data[key]}
                        onChange={(event) =>
                            form.setData(key, event.target.value)
                        }
                        aria-invalid={!!errors[key]}
                        className={FIELD}
                    />
                    {errors[key] && (
                        <p role="alert" className="mt-1 text-sm text-red-700">
                            {errors[key]}
                        </p>
                    )}
                </div>
            ))}
            <button
                type="submit"
                disabled={form.processing}
                className={BTN_PRIMARY}
            >
                {t('apply.check')}
            </button>
        </form>
    );
}

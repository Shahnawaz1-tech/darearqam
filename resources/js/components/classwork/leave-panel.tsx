import { router, usePage } from '@inertiajs/react';
import { Paperclip } from 'lucide-react';
import { useRef, useState, type FormEvent } from 'react';
import { Field, useSave } from '@/components/classwork/shared';
import { formatDate, inputClass } from '@/components/exams/shared';
import { Button } from '@/components/ui/button';
import { useI18n, type TranslationKey } from '@/lib/i18n';

export type Leave = {
    id: number;
    fromDate: string;
    toDate: string;
    reason: string;
    remarks: string | null;
    status: 'pending' | 'approved' | 'rejected';
    note: string | null;
    document: { name: string; url: string } | null;
};

const tone = {
    pending: 'bg-warning-soft text-warning-ink',
    approved: 'bg-success-soft text-success-ink',
    rejected: 'bg-danger-soft text-danger-ink',
};

export function LeaveStatus({ status }: { status: Leave['status'] }) {
    const { t } = useI18n();

    return (
        <span
            className={`shrink-0 rounded-md px-2 py-0.5 text-xs font-semibold ${tone[status]}`}
        >
            {t(`leave.status.${status}` as TranslationKey)}
        </span>
    );
}

export function LeaveDates({ from, to }: { from: string; to: string }) {
    const { t, locale } = useI18n();

    return (
        <>
            {from === to
                ? formatDate(from, locale)
                : t('leave.fromTo', {
                      from: formatDate(from, locale),
                      to: formatDate(to, locale),
                  })}
        </>
    );
}

/** The paper sent with a request, for those who may see it. */
export function LeaveDocument({ document }: { document: Leave['document'] }) {
    return (
        document && (
            <a
                href={document.url}
                className="inline-flex w-fit items-center gap-1.5 text-sm font-medium break-all text-brand-ink underline-offset-4 hover:underline"
            >
                <Paperclip className="size-4 shrink-0" aria-hidden="true" />
                <bdi>{document.name}</bdi>
            </a>
        )
    );
}

/** A student, parent or staff member asks for leave and follows the answer. */
export function LeavePanel({
    leave,
    url,
    compact = false,
}: {
    leave: Leave[];
    url: string;
    compact?: boolean;
}) {
    const { t } = useI18n();
    const errors = usePage().props.errors as Record<string, string>;
    const { processing, options } = useSave();
    const empty = {
        from_date: '',
        to_date: '',
        reason: '',
        remarks: '',
        document: null as File | null,
    };
    const file = useRef<HTMLInputElement>(null);
    const [form, setForm] = useState(empty);
    const now = new Date();
    const today = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;

    function submit(event: FormEvent) {
        event.preventDefault();
        router.post(
            url,
            { ...form, to_date: form.to_date || form.from_date },
            options(() => {
                setForm(empty);
                if (file.current) file.current.value = '';
            }),
        );
    }

    return (
        <div className={`grid gap-5 ${compact ? '' : 'lg:grid-cols-2'}`}>
            <form onSubmit={submit} className="grid content-start gap-3">
                <div className="grid gap-3 sm:grid-cols-2">
                    <Field label={t('leave.from')} error={errors.from_date}>
                        <input
                            type="date"
                            required
                            min={today}
                            className={inputClass}
                            value={form.from_date}
                            onChange={(event) =>
                                setForm({
                                    ...form,
                                    from_date: event.target.value,
                                })
                            }
                        />
                    </Field>
                    <Field label={t('leave.to')} error={errors.to_date}>
                        <input
                            type="date"
                            min={form.from_date || today}
                            className={inputClass}
                            value={form.to_date}
                            onChange={(event) =>
                                setForm({
                                    ...form,
                                    to_date: event.target.value,
                                })
                            }
                        />
                    </Field>
                </div>
                <Field label={t('leave.reason')} error={errors.reason}>
                    <textarea
                        required
                        rows={3}
                        minLength={5}
                        maxLength={2000}
                        className={`${inputClass} h-auto py-2`}
                        value={form.reason}
                        onChange={(event) =>
                            setForm({ ...form, reason: event.target.value })
                        }
                    />
                </Field>
                <Field
                    label={t('leave.remarks')}
                    hint={t('leave.remarksHint')}
                    error={errors.remarks}
                >
                    <textarea
                        rows={2}
                        maxLength={2000}
                        className={`${inputClass} h-auto py-2`}
                        value={form.remarks}
                        onChange={(event) =>
                            setForm({ ...form, remarks: event.target.value })
                        }
                    />
                </Field>
                <Field
                    label={t('leave.document')}
                    hint={t('leave.documentHint')}
                    error={errors.document}
                >
                    <input
                        ref={file}
                        type="file"
                        accept=".pdf,.jpg,.jpeg,.png"
                        className={`${inputClass} h-auto py-2`}
                        onChange={(event) =>
                            setForm({
                                ...form,
                                document: event.target.files?.[0] ?? null,
                            })
                        }
                    />
                </Field>
                <Button type="submit" disabled={processing} className="w-fit">
                    {t(processing ? 'classwork.saving' : 'leave.ask')}
                </Button>
            </form>
            {leave.length === 0 ? (
                <p className="self-center text-center text-sm text-muted-foreground">
                    {t('leave.none')}
                </p>
            ) : (
                <ul className="divide-y divide-border">
                    {(compact ? leave.slice(0, 3) : leave).map((item) => (
                        <li key={item.id} className="py-3 first:pt-0">
                            <div className="flex items-start justify-between gap-2">
                                <p className="text-sm font-medium">
                                    <LeaveDates
                                        from={item.fromDate}
                                        to={item.toDate}
                                    />
                                </p>
                                <LeaveStatus status={item.status} />
                            </div>
                            <p className="mt-1 text-sm break-words text-muted-foreground">
                                <bdi>{item.reason}</bdi>
                            </p>
                            {item.remarks && (
                                <p className="mt-1 text-sm break-words text-muted-foreground">
                                    {t('leave.remarks')}:{' '}
                                    <bdi>{item.remarks}</bdi>
                                </p>
                            )}
                            <LeaveDocument document={item.document} />
                            {item.note && (
                                <p className="mt-1 text-sm break-words">
                                    {t('leave.answer')}: <bdi>{item.note}</bdi>
                                </p>
                            )}
                            {item.status === 'pending' && (
                                <Button
                                    size="sm"
                                    variant="outline"
                                    className="mt-2"
                                    disabled={processing}
                                    onClick={() =>
                                        router.delete(
                                            `${url}/${item.id}`,
                                            options(),
                                        )
                                    }
                                >
                                    {t('leave.withdraw')}
                                </Button>
                            )}
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}

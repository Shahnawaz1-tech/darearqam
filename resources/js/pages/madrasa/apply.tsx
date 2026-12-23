import { useForm } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import Chrome from '@/components/madrasa/chrome';
import PageHeader from '@/components/madrasa/page-header';
import type { Site } from '@/components/madrasa/types';
import {
    BTN_OUTLINE,
    BTN_PRIMARY,
    FIELD,
    SmartLink,
} from '@/components/madrasa/ui';
import { useI18n } from '@/lib/i18n';

type Option = { id: number; name: string };
type DocumentType = Option & {
    needed: boolean;
    kinds: string[];
    max_bytes: number;
};
type Props = {
    site: Site;
    open: boolean;
    departments: Option[];
    branches: Option[];
    documents: DocumentType[];
    maxTotalBytes?: number;
};

const EMPTY = {
    student_name: '',
    father_name: '',
    date_of_birth: '',
    gender: '',
    department_id: '',
    branch_id: '',
    father_mobile: '',
    guardian_whatsapp: '',
    guardian_name: '',
    guardian_relationship: '',
    current_address: '',
    previous_school: '',
    previous_class: '',
    hifz_status: 'not_started',
    current_para: '',
    website: '',
};
type TextKey = keyof typeof EMPTY;

const megabytes = (bytes: number) =>
    Math.max(1, Math.floor(bytes / 1024 / 1024));

export default function Apply(props: Props) {
    const { t } = useI18n();

    return (
        <Chrome site={props.site} title={t('apply.title')}>
            <PageHeader title={t('apply.title')} />
            <div className="mx-auto max-w-3xl px-4 py-10 sm:px-6">
                <p className="mb-6 flex flex-wrap items-center justify-between gap-3 rounded-xl bg-ivory p-4">
                    <span>{t('apply.haveNumber')}</span>
                    <SmartLink
                        href="/madrasa/apply/status"
                        className={BTN_OUTLINE}
                    >
                        {t('apply.check')}
                    </SmartLink>
                </p>
                {props.open ? (
                    <ApplyForm {...props} />
                ) : (
                    <div className="rounded-2xl border border-forest/10 p-8 text-center">
                        <p className="text-lg font-semibold">
                            {t('apply.closed')}
                        </p>
                        <SmartLink
                            href="/madrasa/page/contact"
                            className={`${BTN_PRIMARY} mt-5`}
                        >
                            {t('apply.contact')}
                        </SmartLink>
                    </div>
                )}
            </div>
        </Chrome>
    );
}

function ApplyForm({
    site,
    departments,
    branches,
    documents,
    maxTotalBytes = Number.MAX_SAFE_INTEGER,
}: Props) {
    const { t } = useI18n();
    const form = useForm<
        typeof EMPTY & { documents: Record<number, File | null> }
    >({ ...EMPTY, documents: {} });
    const errors = form.errors as Record<string, string | undefined>;
    const today = new Date().toISOString().slice(0, 10);

    function showFirstError() {
        setTimeout(() =>
            document
                .querySelector<HTMLElement>('form [aria-invalid="true"]')
                ?.focus(),
        );
    }

    /** Found here, before a slow upload, instead of after it. */
    function filesFit(): boolean {
        let total = 0;
        for (const type of documents) {
            const file = form.data.documents[type.id];
            if (!file) continue;
            total += file.size;
            if (file.size > type.max_bytes || total > maxTotalBytes * 0.95) {
                form.setError(
                    `documents.${type.id}` as never,
                    t(
                        file.size > type.max_bytes
                            ? 'apply.fileTooBig'
                            : 'apply.filesTooBig',
                        {
                            size: megabytes(
                                file.size > type.max_bytes
                                    ? type.max_bytes
                                    : maxTotalBytes,
                            ),
                        },
                    ),
                );
                showFirstError();
                return false;
            }
        }
        return true;
    }

    function submit(event: FormEvent) {
        event.preventDefault();
        form.clearErrors();
        if (!filesFit()) return;
        form.post(`${site.base}/apply`, {
            forceFormData: true,
            preserveScroll: 'errors',
            onError: showFirstError,
        });
    }

    const text = (
        key: TextKey,
        input: {
            required?: boolean;
            type?: string;
            max?: number | string;
            min?: number;
            hint?: string;
        } = {},
    ) => (
        <Item
            id={key}
            label={t(`apply.${key}` as never)}
            required={input.required}
            error={errors[key]}
            hint={input.hint}
        >
            <input
                id={key}
                name={key}
                type={input.type ?? 'text'}
                dir={input.type === 'tel' ? 'ltr' : undefined}
                required={input.required}
                {...(input.type === 'date' || input.type === 'number'
                    ? { max: input.max, min: input.min }
                    : { maxLength: Number(input.max ?? 100) })}
                value={form.data[key]}
                onChange={(event) => form.setData(key, event.target.value)}
                aria-invalid={!!errors[key]}
                aria-describedby={errors[key] ? `${key}-error` : undefined}
                className={FIELD}
            />
        </Item>
    );
    const choice = (
        key: TextKey,
        options: { value: string | number; label: string }[],
        required = true,
        blank = true,
    ) => (
        <Item
            id={key}
            label={t(`apply.${key}` as never)}
            required={required}
            error={errors[key]}
        >
            <select
                id={key}
                name={key}
                required={required}
                value={form.data[key]}
                onChange={(event) => form.setData(key, event.target.value)}
                aria-invalid={!!errors[key]}
                aria-describedby={errors[key] ? `${key}-error` : undefined}
                className={FIELD}
            >
                {blank && <option value="">{t('apply.choose')}</option>}
                {options.map((option) => (
                    <option key={option.value} value={option.value}>
                        {option.label}
                    </option>
                ))}
            </select>
        </Item>
    );
    const named = (items: Option[]) =>
        items.map((item) => ({ value: item.id, label: item.name }));

    return (
        <form onSubmit={submit} className="space-y-6">
            <Group title={t('apply.child')}>
                {text('student_name', { required: true })}
                {text('father_name', { required: true })}
                {text('date_of_birth', {
                    required: true,
                    type: 'date',
                    max: today,
                })}
                {choice('gender', [
                    { value: 'male', label: t('apply.male') },
                    { value: 'female', label: t('apply.female') },
                ])}
            </Group>
            <Group title={t('apply.study')}>
                {departments.length > 0 &&
                    choice('department_id', named(departments))}
                {branches.length > 0 && choice('branch_id', named(branches))}
                {choice(
                    'hifz_status',
                    (['not_started', 'in_progress', 'completed'] as const).map(
                        (value) => ({
                            value,
                            label: t(`apply.hifz.${value}`),
                        }),
                    ),
                    true,
                    false,
                )}
                {form.data.hifz_status === 'in_progress' &&
                    text('current_para', { type: 'number', min: 1, max: 30 })}
                {text('previous_school', { max: 150 })}
                {text('previous_class')}
            </Group>
            <Group title={t('apply.family')}>
                {text('father_mobile', {
                    required: true,
                    type: 'tel',
                    max: 20,
                    hint: t('apply.mobileHint'),
                })}
                {text('guardian_whatsapp', { type: 'tel', max: 20 })}
                {text('guardian_name', { hint: t('apply.guardianHint') })}
                {text('guardian_relationship', { max: 50 })}
                <div className="sm:col-span-2">
                    <Item
                        id="current_address"
                        label={t('apply.current_address')}
                        required
                        error={errors.current_address}
                    >
                        <textarea
                            id="current_address"
                            rows={3}
                            required
                            maxLength={500}
                            value={form.data.current_address}
                            onChange={(event) =>
                                form.setData(
                                    'current_address',
                                    event.target.value,
                                )
                            }
                            aria-invalid={!!errors.current_address}
                            className={`${FIELD} h-auto py-3`}
                        />
                    </Item>
                </div>
            </Group>
            {documents.length > 0 && (
                <Group
                    title={t('apply.documents')}
                    text={t('apply.documentsHint')}
                >
                    {documents.map((type) => {
                        const id = `document-${type.id}`;
                        const error = errors[`documents.${type.id}`];

                        return (
                            <Item
                                key={type.id}
                                id={id}
                                label={type.name}
                                error={error}
                                hint={`${type.needed ? `${t('apply.neededLater')} ` : ''}${t('apply.fileHint', { kinds: type.kinds.join(', ').toUpperCase(), size: megabytes(type.max_bytes) })}`}
                            >
                                <input
                                    id={id}
                                    type="file"
                                    accept={type.kinds
                                        .map((kind) => `.${kind}`)
                                        .join(',')}
                                    aria-invalid={!!error}
                                    onChange={(event) =>
                                        form.setData('documents', {
                                            ...form.data.documents,
                                            [type.id]:
                                                event.target.files?.[0] ?? null,
                                        })
                                    }
                                    className="block w-full min-w-0 rounded-lg border border-forest/15 bg-white p-2 text-sm file:me-3 file:min-h-9 file:rounded-md file:border-0 file:bg-forest/10 file:px-3 file:font-semibold file:text-forest"
                                />
                            </Item>
                        );
                    })}
                </Group>
            )}
            {/* Honeypot: hidden from people and screen readers. */}
            <input
                type="text"
                name="website"
                tabIndex={-1}
                autoComplete="off"
                aria-hidden="true"
                value={form.data.website}
                onChange={(event) =>
                    form.setData('website', event.target.value)
                }
                className="hidden"
            />
            <p className="text-sm text-sage">{t('apply.privacy')}</p>
            {Object.keys(errors).length > 0 && (
                <p
                    role="alert"
                    className="rounded-lg bg-red-50 p-3 text-red-700"
                >
                    {t('apply.checkFields')}
                </p>
            )}
            <button
                type="submit"
                disabled={form.processing}
                className={`${BTN_PRIMARY} w-full sm:w-auto`}
            >
                {form.processing
                    ? form.progress
                        ? t('apply.uploading', {
                              percent: Math.round(
                                  form.progress.percentage ?? 0,
                              ),
                          })
                        : t('madrasa.sending')
                    : t('apply.send')}
            </button>
        </form>
    );
}

function Group({
    title,
    text,
    children,
}: {
    title: string;
    text?: string;
    children: ReactNode;
}) {
    return (
        <fieldset className="min-w-0 rounded-2xl border border-forest/10 bg-ivory p-4 sm:p-6">
            <legend className="px-2 text-lg font-bold text-forest">
                {title}
            </legend>
            {text && <p className="mb-4 text-sm text-sage">{text}</p>}
            <div className="grid gap-4 sm:grid-cols-2">{children}</div>
        </fieldset>
    );
}

function Item({
    id,
    label,
    required,
    error,
    hint,
    children,
}: {
    id: string;
    label: string;
    required?: boolean;
    error?: string;
    hint?: string;
    children: ReactNode;
}) {
    return (
        <div className="min-w-0">
            <label htmlFor={id} className="mb-1 block text-sm font-semibold">
                {label}
                {required && (
                    <span aria-hidden="true" className="text-red-700">
                        {' '}
                        *
                    </span>
                )}
            </label>
            {children}
            {hint && <p className="mt-1 text-xs text-sage">{hint}</p>}
            {error && (
                <p
                    id={`${id}-error`}
                    role="alert"
                    className="mt-1 text-sm text-red-700"
                >
                    {error}
                </p>
            )}
        </div>
    );
}

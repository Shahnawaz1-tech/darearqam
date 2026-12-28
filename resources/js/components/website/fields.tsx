import { Check, ImageIcon, Trash2, Upload } from 'lucide-react';
import { useId, useState } from 'react';
import { Field } from '@/components/classwork/shared';
import { inputClass } from '@/components/exams/shared';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { useI18n } from '@/lib/i18n';
import type { Errors, Lang, Words } from './types';
import { PAGES } from './words';

export const LANGS: { key: Lang; name: string; dir: 'rtl' | 'ltr' }[] = [
    { key: 'ur', name: 'اردو', dir: 'rtl' },
    { key: 'en', name: 'English', dir: 'ltr' },
    { key: 'ar', name: 'العربية', dir: 'rtl' },
];

export const areaClass = `${inputClass} h-auto min-h-24 py-2 leading-7`;

/** All three languages, whatever was stored. */
export const words = (value?: Partial<Words> | null): Words => ({
    ur: value?.ur ?? '',
    en: value?.en ?? '',
    ar: value?.ar ?? '',
});

/** The language a form opens in: the first that has something written. */
export const firstLanguage = (values: (Partial<Words> | null | undefined)[]) =>
    LANGS.find(({ key }) => values.some((value) => value?.[key]))?.key ?? 'ur';

/** Where to look after a form was refused: the open language, or the one with the mistake. */
export function refusedLanguage(errors: Errors, open: Lang): Lang {
    const refused = LANGS.filter(({ key }) =>
        Object.keys(errors).some((name) => name.endsWith(`.${key}`)),
    );

    return refused.some(({ key }) => key === open)
        ? open
        : (refused[0]?.key ?? open);
}

/** Chooses the one language a form is written in now, so each box stands there once. */
export function LanguageBar({
    lang,
    onChange,
    values,
}: {
    lang: Lang;
    onChange: (lang: Lang) => void;
    /** Everything of the form that has languages, to mark the ones already written. */
    values: (Partial<Words> | null | undefined)[];
}) {
    const { t } = useI18n();

    return (
        <div className="flex flex-wrap items-center gap-x-3 gap-y-2">
            <div
                role="group"
                aria-label={t('websiteEditor.language')}
                className="inline-flex rounded-lg border border-border bg-subtle p-1"
            >
                {LANGS.map((option) => {
                    const written = values.some((value) => value?.[option.key]);

                    return (
                        <button
                            key={option.key}
                            type="button"
                            lang={option.key}
                            aria-pressed={lang === option.key}
                            onClick={() => onChange(option.key)}
                            className={`inline-flex min-h-8 items-center gap-1.5 rounded-md px-3 text-sm font-medium outline-none focus-visible:ring-2 focus-visible:ring-ring ${lang === option.key ? 'bg-brand text-white' : 'text-foreground-secondary hover:bg-card'}`}
                        >
                            {option.name}
                            {written && (
                                <Check
                                    className="size-3.5"
                                    aria-label={t('websiteEditor.written')}
                                />
                            )}
                        </button>
                    );
                })}
            </div>
            <p className="min-w-0 flex-1 basis-56 text-xs text-muted-foreground">
                {t('websiteEditor.languageHint')}
            </p>
        </div>
    );
}

/** One box of a text that is kept in three languages. */
export function WordsField({
    label,
    name,
    lang,
    value,
    onChange,
    errors,
    rows,
    maxLength,
    hint,
    needed = false,
    className,
}: {
    label: string;
    /** Its place in the form, as the server names it in a message. */
    name: string;
    lang: Lang;
    value: Partial<Words> | null | undefined;
    onChange: (value: Words) => void;
    errors: Errors;
    /** Several lines instead of one. */
    rows?: number;
    maxLength?: number;
    hint?: string;
    needed?: boolean;
    className?: string;
}) {
    const current = words(value);
    const { dir, name: language } = LANGS.find(({ key }) => key === lang)!;
    const elsewhere = LANGS.find(
        ({ key }) => key !== lang && errors[`${name}.${key}`],
    );
    const own = errors[`${name}.${lang}`] ?? errors[name];
    const error =
        own ??
        (elsewhere &&
            `${elsewhere.name}: ${errors[`${name}.${elsewhere.key}`]}`);
    const box = {
        dir,
        lang,
        maxLength,
        value: current[lang] ?? '',
        'aria-invalid': own ? true : undefined,
        onChange: (event: { target: { value: string } }) =>
            onChange({ ...current, [lang]: event.target.value }),
    };
    const font = lang === 'en' ? '' : 'font-arabic text-base';

    return (
        <Field
            label={`${label} (${language})`}
            error={error}
            hint={hint}
            needed={needed}
            className={className}
        >
            {rows ? (
                <textarea
                    rows={rows}
                    className={`${areaClass} ${font}`}
                    {...box}
                />
            ) : (
                <input className={`${inputClass} ${font}`} {...box} />
            )}
        </Field>
    );
}

/** A page of the website from a list, or an address typed by hand. */
export function LinkField({
    label,
    value,
    onChange,
    error,
    needed = false,
    className,
}: {
    label: string;
    value: string | null;
    onChange: (value: string) => void;
    error?: string;
    needed?: boolean;
    className?: string;
}) {
    const { t } = useI18n();
    const address = value ?? '';
    const [typing, setTyping] = useState(
        address !== '' && !PAGES.some(([page]) => page === address),
    );

    return (
        <div className={className}>
            <Field label={label} needed={needed}>
                <select
                    className={inputClass}
                    value={typing ? 'other' : address}
                    required={needed}
                    aria-invalid={error && !typing ? true : undefined}
                    onChange={(event) => {
                        const other = event.target.value === 'other';
                        setTyping(other);
                        onChange(other ? '' : event.target.value);
                    }}
                >
                    <option value="">
                        {t(
                            needed
                                ? 'websiteEditor.choosePage'
                                : 'websiteEditor.noLink',
                        )}
                    </option>
                    {PAGES.map(([page, name]) => (
                        <option key={page} value={page}>
                            {t(name)}
                        </option>
                    ))}
                    <option value="other">
                        {t('websiteEditor.otherAddress')}
                    </option>
                </select>
            </Field>
            {typing && (
                <input
                    dir="ltr"
                    inputMode="url"
                    required={needed}
                    maxLength={500}
                    className={`${inputClass} mt-2`}
                    aria-label={t('websiteEditor.address')}
                    aria-invalid={error ? true : undefined}
                    placeholder="https://"
                    value={address}
                    onChange={(event) => onChange(event.target.value.trim())}
                />
            )}
            <InputError message={error} className="mt-1" />
        </div>
    );
}

const LIMIT = { image: 5, file: 20 };
const ACCEPT = {
    image: 'image/jpeg,image/png,image/webp',
    file: 'application/pdf',
};

/** Picks a picture and shows it at once, or picks a PDF. */
export function UploadField({
    label,
    kind = 'image',
    current,
    onPick,
    onRemove,
    error,
    hint,
    needed = false,
    disabled = false,
}: {
    label: string;
    kind?: 'image' | 'file';
    /** The picture that is stored now, or that there is a PDF. */
    current: string | boolean | null;
    onPick: (file: File) => void;
    /** Left out when it cannot do without one. */
    onRemove?: () => void;
    error?: string;
    hint?: string;
    needed?: boolean;
    disabled?: boolean;
}) {
    const { t } = useI18n();
    const id = useId();
    const [picked, setPicked] = useState<{ name: string; url: string }>();
    const [removed, setRemoved] = useState(false);
    const [tooBig, setTooBig] = useState(false);
    const stored = removed ? null : current;
    const picture =
        kind === 'image'
            ? (picked?.url ?? (typeof stored === 'string' ? stored : null))
            : null;

    return (
        <div className="min-w-0">
            <p data-slot="label" className="mb-1 text-sm font-medium">
                {label}
                {needed && (
                    <span aria-hidden="true" className="text-destructive">
                        {' *'}
                    </span>
                )}
            </p>
            <div className="flex flex-wrap items-center gap-4 rounded-xl border border-dashed border-border-strong p-3">
                {kind === 'image' && (
                    <span className="flex aspect-video w-36 shrink-0 items-center justify-center overflow-hidden rounded-lg bg-subtle text-foreground-faint">
                        {picture ? (
                            <img
                                src={picture}
                                alt=""
                                className="size-full object-cover"
                            />
                        ) : (
                            <ImageIcon className="size-7" aria-hidden="true" />
                        )}
                    </span>
                )}
                <div className="min-w-0 flex-1 basis-48 space-y-2">
                    <div className="flex flex-wrap gap-2">
                        <Button
                            asChild
                            variant="outline"
                            className={`relative cursor-pointer focus-within:ring-[3px] focus-within:ring-ring/50 ${disabled ? 'pointer-events-none opacity-50' : ''}`}
                        >
                            <label htmlFor={id}>
                                <Upload aria-hidden="true" />
                                {t(
                                    picked || stored
                                        ? 'websiteEditor.replace'
                                        : kind === 'image'
                                          ? 'websiteEditor.choosePicture'
                                          : 'websiteEditor.choosePdf',
                                )}
                                <input
                                    id={id}
                                    type="file"
                                    accept={ACCEPT[kind]}
                                    disabled={disabled}
                                    className="sr-only"
                                    onChange={(event) => {
                                        const file = event.target.files?.[0];
                                        event.target.value = '';
                                        if (!file) return;
                                        const big =
                                            file.size >
                                            LIMIT[kind] * 1024 * 1024;
                                        setTooBig(big);
                                        if (big) return;
                                        if (picked)
                                            URL.revokeObjectURL(picked.url);
                                        setPicked({
                                            name: file.name,
                                            url: URL.createObjectURL(file),
                                        });
                                        setRemoved(false);
                                        onPick(file);
                                    }}
                                />
                            </label>
                        </Button>
                        {onRemove && (picked || stored) && (
                            <Button
                                type="button"
                                variant="ghost"
                                disabled={disabled}
                                onClick={() => {
                                    if (picked) URL.revokeObjectURL(picked.url);
                                    setPicked(undefined);
                                    setRemoved(true);
                                    onRemove();
                                }}
                            >
                                <Trash2 aria-hidden="true" />
                                {t('admission.form.remove')}
                            </Button>
                        )}
                    </div>
                    <p className="text-xs break-words text-muted-foreground">
                        {picked ? (
                            <bdi>{picked.name}</bdi>
                        ) : kind === 'file' && stored ? (
                            t('websiteEditor.pdfStored')
                        ) : (
                            (hint ??
                            t(
                                kind === 'image'
                                    ? 'websiteEditor.pictureHint'
                                    : 'websiteEditor.pdfHint',
                            ))
                        )}
                    </p>
                </div>
            </div>
            <InputError
                className="mt-1"
                message={
                    tooBig
                        ? t('websiteEditor.tooBig', { size: LIMIT[kind] })
                        : error
                }
            />
        </div>
    );
}

export function CheckField({
    label,
    hint,
    checked,
    onChange,
}: {
    label: string;
    hint?: string;
    checked: boolean;
    onChange: (value: boolean) => void;
}) {
    return (
        <label className="flex items-start gap-3 text-sm">
            <Checkbox
                className="mt-1"
                checked={checked}
                onCheckedChange={(value) => onChange(value === true)}
            />
            <span className="min-w-0">
                <span className="block font-medium">{label}</span>
                {hint && (
                    <span className="block text-xs text-muted-foreground">
                        {hint}
                    </span>
                )}
            </span>
        </label>
    );
}

/** On or off at once, for one row of a list. */
export function Switch({
    checked,
    onChange,
    label,
    disabled = false,
}: {
    checked: boolean;
    onChange: (value: boolean) => void;
    label: string;
    disabled?: boolean;
}) {
    return (
        <button
            type="button"
            role="switch"
            aria-checked={checked}
            aria-label={label}
            title={label}
            disabled={disabled}
            onClick={() => onChange(!checked)}
            className={`inline-flex h-6 w-11 shrink-0 items-center rounded-full p-0.5 transition-colors outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:opacity-50 ${checked ? 'justify-end bg-brand' : 'justify-start bg-border-strong'}`}
        >
            <span className="size-5 rounded-full bg-white shadow-sm" />
        </button>
    );
}

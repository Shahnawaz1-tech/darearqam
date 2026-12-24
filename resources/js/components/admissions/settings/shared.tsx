import type { ReactNode } from 'react';
import { router, usePage } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import InputError from '@/components/input-error';
import { useSave } from '@/components/classwork/shared';
import { cardClass, inputClass } from '@/components/exams/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import { options as saveOptions } from '@/routes/admin/admission-settings';

export type Texts = { en: string; ur: string; ar: string };
export const LANGUAGES = ['ur', 'en', 'ar'] as const;
export const NO_TEXTS: Texts = { en: '', ur: '', ar: '' };

/** One text in the three languages. A reader gets their own, or else one that is written. */
export function ThreeTexts({
    label,
    hint,
    value,
    standard,
    onChange,
    max,
    name,
    long = false,
    disabled = false,
}: {
    label: string;
    hint?: string;
    value: Texts | null;
    /** What is used for a language left empty. */
    standard?: Texts;
    onChange: (value: Texts) => void;
    max: number;
    /** Where the server reports a mistake, without the language. */
    name?: string;
    long?: boolean;
    disabled?: boolean;
}) {
    const { t } = useI18n();
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const texts = value ?? NO_TEXTS;

    return (
        <fieldset className="min-w-0" disabled={disabled}>
            <legend className="mb-1 text-sm font-medium">{label}</legend>
            {hint && (
                <p className="mb-2 text-xs text-muted-foreground">{hint}</p>
            )}
            <div className="grid gap-2 md:grid-cols-3">
                {LANGUAGES.map((language) => {
                    const shared = {
                        value: texts[language],
                        maxLength: max,
                        placeholder: standard?.[language],
                        dir: language === 'en' ? 'ltr' : 'rtl',
                        onChange: (event: { target: { value: string } }) =>
                            onChange({
                                ...texts,
                                [language]: event.target.value,
                            }),
                    };

                    return (
                        <label key={language} className="block text-xs">
                            <span className="mb-1 block text-muted-foreground">
                                {t(`admissionSetup.language.${language}`)}
                            </span>
                            {long ? (
                                <textarea
                                    {...shared}
                                    rows={4}
                                    className={`${inputClass} h-auto py-2`}
                                />
                            ) : (
                                <input {...shared} className={inputClass} />
                            )}
                            <InputError
                                message={name && errors[`${name}.${language}`]}
                            />
                        </label>
                    );
                })}
            </div>
        </fieldset>
    );
}

export function Check({
    label,
    hint,
    checked,
    onChange,
    disabled = false,
}: {
    label: ReactNode;
    hint?: string;
    checked: boolean;
    onChange: (checked: boolean) => void;
    disabled?: boolean;
}) {
    return (
        <label className="flex min-h-11 cursor-pointer items-start gap-3 py-2 text-sm">
            <input
                type="checkbox"
                className="mt-0.5 size-5 shrink-0"
                checked={checked}
                disabled={disabled}
                onChange={(event) => onChange(event.target.checked)}
            />
            <span>
                <span className="font-medium">{label}</span>
                {hint && (
                    <span className="block text-xs text-muted-foreground">
                        {hint}
                    </span>
                )}
            </span>
        </label>
    );
}

export type Payload = Parameters<typeof router.put>[1];

/** One group of settings with its own save button. */
export function OptionCard<T extends object>({
    section,
    title,
    hint,
    start,
    canEdit,
    toServer = (values) => values as Payload,
    children,
}: {
    section: string;
    title: string;
    hint?: string;
    start: T;
    canEdit: boolean;
    toServer?: (values: T) => Payload;
    children: (
        values: T,
        set: (change: Partial<T>) => void,
        errors: Record<string, string>,
    ) => ReactNode;
}) {
    const { t } = useI18n();
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const { processing, options } = useSave();
    const [values, setValues] = useState(start);
    const failed = Object.keys(errors).length > 0;

    return (
        <form
            noValidate
            className={`${cardClass} grid gap-4`}
            onSubmit={(event: FormEvent) => {
                event.preventDefault();
                router.put(
                    saveOptions.url(section),
                    toServer(values),
                    options(),
                );
            }}
        >
            <div>
                <h2 className="font-semibold">{title}</h2>
                {hint && (
                    <p className="mt-1 text-sm text-muted-foreground">{hint}</p>
                )}
            </div>
            <fieldset disabled={!canEdit} className="grid min-w-0 gap-4">
                {children(
                    values,
                    (change) => setValues((now) => ({ ...now, ...change })),
                    errors,
                )}
            </fieldset>
            {canEdit && (
                <div className="flex flex-wrap items-center justify-end gap-3">
                    {failed && (
                        <p role="alert" className="text-sm text-destructive">
                            {t('apply.checkFields')}
                        </p>
                    )}
                    <Button type="submit" disabled={processing}>
                        {t(
                            processing
                                ? 'classwork.saving'
                                : 'applications.save',
                        )}
                    </Button>
                </div>
            )}
        </form>
    );
}

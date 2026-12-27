import { router } from '@inertiajs/react';
import { Check as CheckMark } from 'lucide-react';
import {
    createContext,
    use,
    useEffect,
    useId,
    useRef,
    useState,
    type FormEvent,
    type ReactNode,
} from 'react';
import { useSave } from '@/components/classwork/shared';
import { inputClass } from '@/components/exams/shared';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import { options as saveOptions } from '@/routes/admin/admission-settings';

export type Texts = { en: string; ur: string; ar: string };
export type Errors = Record<string, string>;
export type Payload = Parameters<typeof router.put>[1];
type Language = keyof Texts;

export const LANGUAGES = ['ur', 'en', 'ar'] as const;
export const NO_TEXTS: Texts = { en: '', ur: '', ar: '' };

/** What every part of the page knows: who may change it, and where to say that something is not saved. */
export const SettingsPage = createContext<{
    canEdit: boolean;
    mark: (part: string, unsaved: boolean) => void;
}>({ canEdit: false, mark: () => {} });

/** Something left empty is saved as null, so an empty box and null are the same. */
const plain = (value: unknown) =>
    JSON.stringify(value, (_, part: unknown) => (part === null ? '' : part));
export const differs = (one: unknown, other: unknown) =>
    plain(one) !== plain(other);

/** Refusals that belong to no field. The page shows them by itself. */
const GENERAL = ['refused', 'madrasa', 'message'];

/**
 * What is typed, beside what is saved. A newer saved state, such as after
 * another part was saved, is taken over unless something was typed here.
 */
export function useEdited<T>(part: string, saved: T) {
    const { mark } = use(SettingsPage);
    const [base, setBase] = useState(saved);
    const [values, setValues] = useState(saved);
    const changed = differs(values, base);
    if (saved !== base && differs(saved, base)) {
        setBase(saved);
        if (!changed) setValues(saved);
    }
    useEffect(() => {
        mark(part, changed);

        return () => mark(part, false);
    }, [mark, part, changed]);

    return {
        values,
        setValues,
        changed,
        undo: () => setValues(base),
        /** The server's own version: tidied up, and with the keys of what is new. */
        take: (next: T) => {
            setBase(next);
            setValues(next);
        },
    };
}

/** Sends one form. The page holds several, so its mistakes stay with it. */
export function useSend() {
    const { processing, options } = useSave();
    const [errors, setErrors] = useState<Errors>({});
    const send = (
        method: 'post' | 'put' | 'patch',
        url: string,
        data: Payload,
        done?: (props: Record<string, unknown>) => void,
    ) => {
        const base = options();
        router[method](url, data, {
            ...base,
            onSuccess: (page) => {
                base.onSuccess(page);
                setErrors({});
                done?.(page.props);
            },
            onError: (failed: Errors) => {
                base.onError(failed);
                setErrors(failed);
            },
        });
    };

    return {
        processing,
        errors,
        clear: () => setErrors({}),
        failed: Object.keys(errors).some((key) => !GENERAL.includes(key)),
        send,
    };
}

/** Undo and save, always in view while a long form is filled in. */
export function SaveBar({
    changed,
    processing,
    problem,
    label,
    onUndo,
    onSave,
    small = false,
}: {
    changed: boolean;
    processing: boolean;
    problem?: string;
    label?: string;
    onUndo: () => void;
    /** Left out inside a form, where the button submits it. */
    onSave?: () => void;
    /** Under a short form it needs no place of its own. */
    small?: boolean;
}) {
    const { t } = useI18n();

    return (
        <div
            className={`flex flex-wrap items-center justify-end gap-2 ${small ? '' : 'rounded-2xl border border-border bg-card p-3'} ${!small && (changed || problem) ? 'sticky bottom-20 z-10 shadow-lg md:bottom-3' : ''}`}
        >
            {problem ? (
                <p
                    role="alert"
                    className="me-auto text-sm text-destructive max-sm:w-full"
                >
                    {problem}
                </p>
            ) : (
                <p
                    role="status"
                    className="me-auto text-sm text-muted-foreground max-sm:w-full"
                >
                    {t(
                        changed
                            ? 'branding.youHaveUnsavedChanges'
                            : 'admissionSetup.allSaved',
                    )}
                </p>
            )}
            {changed && (
                <Button
                    type="button"
                    variant="outline"
                    className="max-sm:flex-1"
                    disabled={processing}
                    onClick={onUndo}
                >
                    {t('admissionSetup.undo')}
                </Button>
            )}
            <Button
                type={onSave ? 'button' : 'submit'}
                className="max-sm:flex-1"
                disabled={processing || !changed}
                onClick={onSave}
            >
                {processing
                    ? t('classwork.saving')
                    : (label ?? t('applications.save'))}
            </Button>
        </div>
    );
}

/** One group of settings, saved by itself. */
export function OptionForm<T extends object>({
    section,
    start,
    small,
    children,
}: {
    section: string;
    start: T;
    small?: boolean;
    children: (
        values: T,
        set: (change: Partial<T>) => void,
        errors: Errors,
    ) => ReactNode;
}) {
    const { t } = useI18n();
    const { canEdit } = use(SettingsPage);
    const { values, setValues, changed, undo, take } = useEdited(
        section,
        start,
    );
    const { processing, errors, clear, failed, send } = useSend();
    const [round, setRound] = useState(0);
    const form = useRef<HTMLFormElement>(null);

    // Leads to the first box that was refused, wherever it is in the form.
    useEffect(() => {
        form.current
            ?.querySelector<HTMLElement>('[aria-invalid="true"]')
            ?.focus();
    }, [errors]);

    return (
        <form
            ref={form}
            noValidate
            className="grid gap-4"
            onSubmit={(event: FormEvent) => {
                event.preventDefault();
                if (changed && !processing)
                    send(
                        'put',
                        saveOptions.url(section),
                        values as Payload,
                        (props) =>
                            take((props.options as Record<string, T>)[section]),
                    );
            }}
        >
            <fieldset
                key={round}
                disabled={!canEdit || processing}
                className="grid min-w-0 gap-4"
            >
                {children(
                    values,
                    (change) => setValues((now) => ({ ...now, ...change })),
                    errors,
                )}
            </fieldset>
            {canEdit && (
                <SaveBar
                    small={small}
                    changed={changed}
                    processing={processing}
                    problem={failed ? t('apply.checkFields') : undefined}
                    onUndo={() => {
                        undo();
                        clear();
                        // Everything in the form starts again as it was opened.
                        setRound(round + 1);
                    }}
                />
            )}
        </form>
    );
}

const letters = (language: Language) =>
    language === 'ur'
        ? {
              fontFamily: "'Noto Nastaliq Urdu', serif",
              lineHeight: 2.1,
          }
        : undefined;

/**
 * One text in three languages, one at a time. A mark shows which are written;
 * a reader gets their own language, or else one that is written.
 */
export function ThreeTexts({
    label,
    hint,
    value,
    standard,
    onChange,
    max,
    name,
    errors = {},
    words,
    long = false,
}: {
    label: string;
    hint?: string;
    /** A language that was saved empty comes back as null. */
    value: { [one in Language]: string | null } | null;
    /** What is used for a language left empty. */
    standard?: Texts;
    onChange: (value: Texts) => void;
    max: number;
    /** Where the server reports a mistake, without the language. */
    name?: string;
    errors?: Errors;
    /** Words in braces that are filled in for each family. Pressing one writes it. */
    words?: string[];
    long?: boolean;
}) {
    const { t, locale } = useI18n();
    const { canEdit } = use(SettingsPage);
    const id = useId();
    const box = useRef<HTMLTextAreaElement>(null);
    const texts: Texts = {
        en: value?.en ?? '',
        ur: value?.ur ?? '',
        ar: value?.ar ?? '',
    };
    const mistake = (language: Language) =>
        name ? errors[`${name}.${language}`] : undefined;
    const [language, setLanguage] = useState<Language>(locale);
    // A refused language opens by itself. Its name is compared, not the list of
    // mistakes: a list made anew at every drawing would never come to rest.
    const wrong = LANGUAGES.find((one) => mistake(one));
    const [seen, setSeen] = useState(wrong);
    if (wrong !== seen) {
        setSeen(wrong);
        if (wrong) setLanguage(wrong);
    }
    const write = (text: string) => onChange({ ...texts, [language]: text });

    if (!canEdit) {
        const written = LANGUAGES.filter((one) => texts[one] !== '');

        return (
            <div className="col-span-full min-w-0">
                <p className="text-sm font-medium">{label}</p>
                {written.length === 0 && (
                    <p className="mt-1 text-sm text-muted-foreground">
                        {t('admissionSetup.nothingWritten')}
                    </p>
                )}
                {written.map((one) => (
                    <p
                        key={one}
                        lang={one}
                        dir={one === 'en' ? 'ltr' : 'rtl'}
                        style={letters(one)}
                        className="mt-1 rounded-lg bg-subtle px-3 py-2 text-sm whitespace-pre-line"
                    >
                        {texts[one]}
                    </p>
                ))}
            </div>
        );
    }

    const shared = {
        id: `${id}-box`,
        value: texts[language],
        maxLength: max,
        placeholder: standard?.[language],
        lang: language,
        dir: language === 'en' ? 'ltr' : 'rtl',
        style: letters(language),
        'aria-invalid': Boolean(mistake(language)),
        'aria-describedby': hint ? `${id}-hint` : undefined,
        onChange: (event: { target: { value: string } }) =>
            write(event.target.value),
    };

    return (
        <div className="col-span-full min-w-0">
            <div className="mb-1.5 flex flex-wrap items-end justify-between gap-x-4 gap-y-2">
                <div className="min-w-0 flex-1 basis-48">
                    <label
                        htmlFor={shared.id}
                        className="block text-sm font-medium"
                    >
                        {label}
                    </label>
                    {hint && (
                        <p
                            id={`${id}-hint`}
                            className="text-xs text-muted-foreground"
                        >
                            {hint}
                        </p>
                    )}
                </div>
                <div
                    role="group"
                    aria-label={t('admissionSetup.languageOf', { name: label })}
                    className="inline-flex shrink-0 rounded-lg border border-border bg-subtle p-0.5"
                >
                    {LANGUAGES.map((one) => (
                        <button
                            key={one}
                            type="button"
                            aria-pressed={one === language}
                            onClick={() => setLanguage(one)}
                            className={`inline-flex min-h-8 items-center gap-1 rounded-md px-2.5 text-xs font-medium outline-none focus-visible:ring-2 focus-visible:ring-ring/40 ${one === language ? 'bg-card text-foreground shadow-xs' : 'text-muted-foreground hover:text-foreground'} ${mistake(one) ? 'text-destructive' : ''}`}
                        >
                            {t(`admissionSetup.language.${one}`)}
                            {texts[one] !== '' && (
                                <>
                                    <CheckMark
                                        aria-hidden="true"
                                        className="size-3.5 text-success-ink"
                                    />
                                    <span className="sr-only">
                                        {t('admissionSetup.written')}
                                    </span>
                                </>
                            )}
                        </button>
                    ))}
                </div>
            </div>
            {long ? (
                <textarea
                    {...shared}
                    ref={box}
                    rows={4}
                    className={`${inputClass} h-auto py-2`}
                />
            ) : (
                <input
                    {...shared}
                    className={`${inputClass} ${language === 'ur' ? 'h-13' : ''}`}
                />
            )}
            <InputError message={mistake(language)} className="mt-1" />
            {words && (
                <div
                    role="group"
                    aria-label={t('admissionSetup.wordsHint')}
                    className="mt-2 flex flex-wrap items-center gap-1.5"
                >
                    <span className="w-full text-xs text-muted-foreground">
                        {t('admissionSetup.wordsHint')}
                    </span>
                    {words.map((word) => (
                        <button
                            key={word}
                            type="button"
                            title={`{${word}}`}
                            onClick={() => {
                                const at = box.current;
                                const from = at?.selectionStart ?? 0;
                                const to = at?.selectionEnd ?? from;
                                const now = texts[language];
                                write(
                                    `${now.slice(0, from)}{${word}}${now.slice(to)}`,
                                );
                                at?.focus();
                                // After the new text is in the box.
                                requestAnimationFrame(() => {
                                    const end = from + word.length + 2;
                                    at?.setSelectionRange(end, end);
                                });
                            }}
                            className="inline-flex min-h-8 items-center rounded-full border border-dashed border-border-strong px-2.5 text-xs font-medium outline-none hover:border-solid hover:bg-subtle focus-visible:ring-2 focus-visible:ring-ring/40"
                        >
                            {t(`admissionSetup.word.${word}` as TranslationKey)}
                        </button>
                    ))}
                </div>
            )}
        </div>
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
    hint?: ReactNode;
    checked: boolean;
    onChange: (checked: boolean) => void;
    disabled?: boolean;
}) {
    return (
        <label className="flex min-h-11 cursor-pointer items-start gap-3 py-2 text-sm has-disabled:cursor-default">
            <input
                type="checkbox"
                className="mt-0.5 size-5 shrink-0 accent-brand"
                checked={checked}
                disabled={disabled}
                onChange={(event) => onChange(event.target.checked)}
            />
            <span className="min-w-0">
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

/** Larger files are never taken, whatever was entered here before. */
const LARGEST = 10240;

export const megabytes = (kb: number) =>
    Math.round((Math.min(kb, LARGEST) / 1024) * 10) / 10;

/** The largest file that is taken. Saved in KB, chosen in MB. */
export function SizeSelect({
    value,
    onChange,
}: {
    value: number;
    onChange: (kb: number) => void;
}) {
    const { t, n } = useI18n();
    const now = Math.min(value, LARGEST);
    const sizes = [1024, 2048, 5120, LARGEST];

    return (
        <select
            className={inputClass}
            value={now}
            onChange={(event) => onChange(Number(event.target.value))}
        >
            {/* A size that was typed in before stays one of the choices. */}
            {(sizes.includes(now) ? sizes : [now, ...sizes]).map((kb) => (
                <option key={kb} value={kb}>
                    {t('admissionSetup.upTo', { size: n(megabytes(kb)) })}
                </option>
            ))}
        </select>
    );
}

/** Something that stops a setting from working, said where it is made. */
export function Notice({ children }: { children: ReactNode }) {
    return (
        <p className="col-span-full rounded-lg bg-warning-soft px-3 py-2 text-sm text-warning-ink">
            {children}
        </p>
    );
}

import type { ReactNode } from 'react';
import { usePage } from '@inertiajs/react';
import { digits, madrasaDay, validPhone } from './admission-validation';
import { useI18n, type TranslationKey } from '@/lib/i18n';

/** One question of the admission form, as App\Services\Admissions\AdmissionForm draws it. */
export type FormField = {
    key: string;
    /** The software's own question. Others were added by the madrasa. */
    system: boolean;
    type: string;
    /** Null: the page has its own word for it. */
    label: string | null;
    help: string;
    required: boolean;
    options?: FieldOption[];
    min?: number | null;
    max?: number | null;
    kinds?: string[];
    max_bytes?: number;
    /** Asked only while these answers were given. */
    when?: Record<string, string>;
};
export type FieldOption = {
    value: string;
    label: string | null;
    /** Offered only while these answers match, or are still open. */
    only?: Record<string, string>;
};
export type FormSection = {
    key: string;
    title: string | null;
    note: string;
    fields: FormField[];
};
export type Paper = {
    id: number;
    name: string;
    required: boolean;
    kinds: string[];
    max_bytes: number;
};
export type Answer = string | string[];
export type AdmissionAnswers = {
    /** By key of the question. */
    answers: Record<string, Answer>;
    /** By name of the input: "documents.5" or "files.c_abc". */
    uploads: Record<string, File | null>;
};
export type FormErrors = Record<string, string | undefined>;

export const megabytes = (bytes: number) =>
    Math.max(1, Math.floor(bytes / 1024 / 1024));

/** The name the server knows an answer by. */
export function inputName(field: FormField): string {
    if (field.type === 'file') return `files.${field.key}`;

    return field.system ? field.key : `custom.${field.key}`;
}

export const inputId = (name: string) => `field-${name.replace(/\W+/g, '-')}`;

/** Every question with the answer it starts with. */
export function startAnswers(
    sections: FormSection[],
    values: Record<string, unknown> = {},
    custom: Record<string, unknown> = {},
): Record<string, Answer> {
    const answers: Record<string, Answer> = {};
    for (const field of sections.flatMap((section) => section.fields)) {
        if (field.type === 'file') continue;
        const known = field.system ? values[field.key] : custom[field.key];
        if (Array.isArray(known)) answers[field.key] = known.map(String);
        else if (typeof known === 'boolean')
            answers[field.key] = known ? '1' : '';
        else if (typeof known === 'string' || typeof known === 'number')
            answers[field.key] = String(known);
        else
            answers[field.key] = isList(field)
                ? []
                : field.key === 'hifz_status'
                  ? 'not_started'
                  : '';
    }

    return answers;
}

const isList = (field: FormField) =>
    field.type === 'checkbox' && (field.options?.length ?? 0) > 0;

const isEmpty = (answer: Answer | undefined) =>
    answer === undefined || answer.length === 0;

/** "only": the choice fits what else was chosen. An open answer fits everything. */
function offered(option: FieldOption, answers: Record<string, Answer>) {
    return Object.entries(option.only ?? {}).every(
        ([key, value]) => isEmpty(answers[key]) || answers[key] === value,
    );
}

export function isAsked(field: FormField, answers: Record<string, Answer>) {
    return Object.entries(field.when ?? {}).every(
        ([key, value]) => answers[key] === value,
    );
}

/** Writes one answer, and takes back choices that no longer go with it. */
export function answered(
    sections: FormSection[],
    before: Record<string, Answer>,
    key: string,
    value: Answer,
): Record<string, Answer> {
    const answers = { ...before, [key]: value };
    // Twice: another branch takes back the class, and with it the section.
    for (let round = 0; round < 2; round++) {
        for (const field of sections.flatMap((section) => section.fields)) {
            const chosen = field.options?.find(
                (option) => option.value === answers[field.key],
            );
            if (chosen?.only && !offered(chosen, answers))
                answers[field.key] = '';
        }
    }

    return answers;
}

/** What the server receives. */
export function toPayload(
    sections: FormSection[],
    { answers, uploads }: AdmissionAnswers,
    withFiles = true,
) {
    const system: Record<string, Answer | null> = {};
    const custom: Record<string, Answer | null> = {};
    for (const field of sections.flatMap((section) => section.fields)) {
        if (field.type === 'file') continue;
        const asked = isAsked(field, answers);
        const answer = answers[field.key];
        const value = !asked || isEmpty(answer) ? null : answer;
        if (field.type === 'yesno') system[field.key] = value ?? '0';
        else if (field.system) system[field.key] = value;
        else custom[field.key] = value;
    }
    const documents: Record<string, File> = {};
    const files: Record<string, File> = {};
    for (const [name, file] of Object.entries(uploads)) {
        const [kind, key] = name.split('.');
        if (file) (kind === 'files' ? files : documents)[key] = file;
    }

    return { ...system, custom, ...(withFiles ? { documents, files } : {}) };
}

/** Questions that name another person than the father. */
export const GUARDIAN_KEYS = [
    'guardian_name',
    'guardian_relationship',
    'guardian_mobile',
    'guardian_email',
    'guardian_cnic',
    'guardian_address',
];

/** Finds the common mistakes before anything is sent. The server checks everything again. */
export function useFormCheck() {
    const { t } = useI18n();

    return (
        fields: FormField[],
        { answers, uploads }: AdmissionAnswers,
    ): Record<string, string> => {
        const errors: Record<string, string> = {};
        for (const field of fields) {
            if (!isAsked(field, answers)) continue;
            const name = inputName(field);
            if (field.type === 'file') {
                if (field.required && !uploads[name])
                    errors[name] = t('apply.fileNeeded');
                continue;
            }
            const answer = answers[field.key];
            if (isEmpty(answer)) {
                if (field.required) errors[name] = t('apply.needed');
                continue;
            }
            if (typeof answer !== 'string') continue;
            const number = digits(answer);
            if (
                field.type === 'mobile' &&
                !/^(?:0|(?:00)?92)3\d{9}$/.test(number)
            )
                errors[name] = t('apply.badMobile');
            else if (field.type === 'phone' && !validPhone(answer))
                errors[name] = t('apply.badPhone');
            else if (field.type === 'cnic' && number.length !== 13)
                errors[name] = t('apply.badCnic');
            else if (field.type === 'email' && !/^\S+@\S+\.\S+$/.test(answer))
                errors[name] = t('apply.badEmail');
            else if (
                field.type === 'number' &&
                ((typeof field.min === 'number' &&
                    Number(answer) < field.min) ||
                    (typeof field.max === 'number' &&
                        Number(answer) > field.max))
            )
                errors[name] = t('apply.badNumber', {
                    min: field.min ?? '…',
                    max: field.max ?? '…',
                });
        }

        return errors;
    };
}

/** Files that the server would turn away for their size, found before a slow upload. */
export function useFileCheck(papers: Paper[], maxTotalBytes: number) {
    const { t } = useI18n();

    return (
        fields: FormField[],
        uploads: AdmissionAnswers['uploads'],
    ): Record<string, string> => {
        const limits: Record<string, number> = {};
        for (const paper of papers)
            limits[`documents.${paper.id}`] = paper.max_bytes;
        for (const field of fields)
            if (field.type === 'file')
                limits[inputName(field)] = field.max_bytes ?? 0;
        const errors: Record<string, string> = {};
        let total = 0;
        for (const [name, file] of Object.entries(uploads)) {
            if (!file) continue;
            total += file.size;
            if (limits[name] && file.size > limits[name])
                errors[name] = t('apply.fileTooBig', {
                    size: megabytes(limits[name]),
                });
            else if (total > maxTotalBytes * 0.95)
                errors[name] = t('apply.filesTooBig', {
                    size: megabytes(maxTotalBytes),
                });
        }

        return errors;
    };
}

export function useFieldWords() {
    const { t } = useI18n();
    const option = (field: { key: string }, item: FieldOption) => {
        if (item.label !== null) return item.label;
        const group =
            field.key === 'gender'
                ? ''
                : field.key === 'hifz_status'
                  ? 'hifz.'
                  : 'source.';

        return t(`apply.${group}${item.value}` as TranslationKey);
    };

    return {
        option,
        label: (field: { key: string; label: string | null }) =>
            field.label ?? t(`apply.${field.key}` as TranslationKey),
        title: (section: { key: string; title: string | null }) =>
            section.title ??
            t(`apply.section.${section.key}` as TranslationKey),
        /** An answer in words, for reading it back. */
        said: (field: FormField, answer: Answer | undefined): string => {
            if (
                field.type === 'yesno' ||
                (field.type === 'checkbox' && !isList(field))
            )
                return t(answer === '1' ? 'apply.yes' : 'apply.no');
            const words = (value: string) => {
                const item = field.options?.find((one) => one.value === value);

                return item ? option(field, item) : value;
            };

            return (Array.isArray(answer) ? answer : [answer ?? ''])
                .map(words)
                .join('، ');
        },
    };
}

/** How the website and the office dress the same inputs. */
export type Skin = {
    input: string;
    hint: string;
    error: string;
    star: string;
    file: string;
};

export function FormItem({
    id,
    label,
    required,
    error,
    hint,
    skin,
    group = false,
    children,
}: {
    id: string;
    label: string;
    required?: boolean;
    error?: string;
    hint?: string;
    skin: Skin;
    /** Several inputs under one question. */
    group?: boolean;
    children: ReactNode;
}) {
    const text = (
        <>
            {label}
            {required && (
                <span aria-hidden="true" className={skin.star}>
                    {' '}
                    *
                </span>
            )}
        </>
    );
    const rest = (
        <>
            {children}
            {hint && (
                <p id={`${id}-hint`} className={`mt-1 text-xs ${skin.hint}`}>
                    {hint}
                </p>
            )}
            {error && (
                <p
                    id={`${id}-error`}
                    role="alert"
                    className={`mt-1 text-sm ${skin.error}`}
                >
                    {error}
                </p>
            )}
        </>
    );

    return group ? (
        <fieldset
            className="min-w-0"
            aria-describedby={error ? `${id}-error` : undefined}
        >
            <legend className="mb-1 text-sm font-semibold rtl:mb-2">
                {text}
            </legend>
            {rest}
        </fieldset>
    ) : (
        <div className="min-w-0">
            <label
                htmlFor={id}
                className="mb-1 block text-sm font-semibold rtl:mb-2"
            >
                {text}
            </label>
            {rest}
        </div>
    );
}

const isWide = (field: FormField) =>
    field.type === 'textarea' || field.type === 'yesno' || isList(field);

export function FieldGrid({
    fields,
    data,
    errors,
    skin,
    onAnswer,
    onFile,
}: {
    fields: FormField[];
    data: AdmissionAnswers;
    errors: FormErrors;
    skin: Skin;
    onAnswer: (key: string, value: Answer) => void;
    onFile: (name: string, file: File | null) => void;
}) {
    return (
        <div className="grid min-w-0 grid-cols-1 gap-x-5 gap-y-4 sm:grid-cols-2">
            {fields
                .filter((field) => isAsked(field, data.answers))
                .map((field) => (
                    <div
                        key={field.key}
                        className={`min-w-0 ${isWide(field) ? 'sm:col-span-2' : ''}`}
                    >
                        <AnswerInput
                            field={field}
                            data={data}
                            errors={errors}
                            skin={skin}
                            onAnswer={onAnswer}
                            onFile={onFile}
                        />
                    </div>
                ))}
        </div>
    );
}

function AnswerInput({
    field,
    data,
    errors,
    skin,
    onAnswer,
    onFile,
}: {
    field: FormField;
    data: AdmissionAnswers;
    errors: FormErrors;
    skin: Skin;
    onAnswer: (key: string, value: Answer) => void;
    onFile: (name: string, file: File | null) => void;
}) {
    const { madrasaTimezone = 'Asia/Karachi' } = usePage().props;
    const { t } = useI18n();
    const words = useFieldWords();
    const name = inputName(field);
    const id = inputId(name);
    const label = words.label(field);
    // A wrong choice in a list is reported under its number.
    const error =
        errors[name] ??
        Object.entries(errors).find(([key]) => key.startsWith(`${name}.`))?.[1];
    const answer = data.answers[field.key];
    const text = typeof answer === 'string' ? answer : '';
    const set = (value: Answer) => onAnswer(field.key, value);
    const hint =
        field.help ||
        (field.type === 'mobile' && field.key === 'father_mobile'
            ? t('apply.mobileHint')
            : field.type === 'cnic'
              ? t('apply.cnicHint')
              : undefined);
    const shared = {
        id,
        name,
        'aria-invalid': !!error,
        'aria-required': field.required || undefined,
        'aria-describedby':
            [hint && `${id}-hint`, error && `${id}-error`]
                .filter(Boolean)
                .join(' ') || undefined,
    };
    const item = { id, label, required: field.required, error, hint, skin };
    const options = (field.options ?? []).filter((option) =>
        offered(option, data.answers),
    );

    if (field.type === 'file')
        return (
            <FormItem
                {...item}
                hint={[
                    field.help,
                    t('apply.fileHint', {
                        kinds: (field.kinds ?? []).join(', ').toUpperCase(),
                        size: megabytes(field.max_bytes ?? 0),
                    }),
                ]
                    .filter(Boolean)
                    .join(' ')}
            >
                <FileInput
                    {...shared}
                    skin={skin}
                    kinds={field.kinds ?? []}
                    file={data.uploads[name] ?? null}
                    onFile={(file) => onFile(name, file)}
                />
            </FormItem>
        );
    if (field.type === 'yesno' || (field.type === 'checkbox' && !isList(field)))
        return (
            <>
                <label className="flex min-h-11 cursor-pointer items-center gap-3 text-sm font-semibold">
                    <input
                        {...shared}
                        type="checkbox"
                        className="size-5 shrink-0"
                        checked={text === '1'}
                        onChange={(event) =>
                            set(event.target.checked ? '1' : '')
                        }
                    />
                    <span>
                        {label}
                        {field.required && (
                            <span aria-hidden="true" className={skin.star}>
                                {' '}
                                *
                            </span>
                        )}
                    </span>
                </label>
                {hint && (
                    <p
                        id={`${id}-hint`}
                        className={`mt-1 text-xs ${skin.hint}`}
                    >
                        {hint}
                    </p>
                )}
                {error && (
                    <p
                        id={`${id}-error`}
                        role="alert"
                        className={`mt-1 text-sm ${skin.error}`}
                    >
                        {error}
                    </p>
                )}
            </>
        );
    if (field.type === 'radio' || isList(field)) {
        const chosen = Array.isArray(answer) ? answer : [text];

        return (
            <FormItem {...item} group>
                <div className="flex flex-wrap gap-x-6">
                    {options.map((option, index) => (
                        <label
                            key={option.value}
                            className="flex min-h-11 cursor-pointer items-center gap-2 text-sm"
                        >
                            <input
                                id={index === 0 ? id : undefined}
                                name={name}
                                aria-invalid={!!error}
                                type={
                                    field.type === 'radio'
                                        ? 'radio'
                                        : 'checkbox'
                                }
                                className="size-5 shrink-0"
                                checked={chosen.includes(option.value)}
                                onChange={(event) =>
                                    set(
                                        field.type === 'radio'
                                            ? option.value
                                            : event.target.checked
                                              ? [
                                                    ...chosen.filter(Boolean),
                                                    option.value,
                                                ]
                                              : chosen.filter(
                                                    (value) =>
                                                        value !== option.value,
                                                ),
                                    )
                                }
                            />
                            {words.option(field, option)}
                        </label>
                    ))}
                </div>
            </FormItem>
        );
    }
    if (field.type === 'select')
        return (
            <FormItem {...item}>
                <select
                    {...shared}
                    className={skin.input}
                    value={text}
                    onChange={(event) => set(event.target.value)}
                >
                    {field.key !== 'hifz_status' && (
                        <option value="">{t('apply.choose')}</option>
                    )}
                    {options.map((option) => (
                        <option key={option.value} value={option.value}>
                            {words.option(field, option)}
                        </option>
                    ))}
                </select>
            </FormItem>
        );
    if (field.type === 'textarea')
        return (
            <FormItem {...item}>
                <textarea
                    {...shared}
                    rows={3}
                    dir="auto"
                    className={`${skin.input} h-auto py-2`}
                    maxLength={field.max ?? 2000}
                    value={text}
                    onChange={(event) => set(event.target.value)}
                />
            </FormItem>
        );

    const isPhone = field.type === 'mobile' || field.type === 'phone';
    const isNumber = field.type === 'number';
    const latin = isPhone || field.type === 'cnic' || field.type === 'email';

    return (
        <FormItem {...item}>
            <input
                {...shared}
                type={
                    isPhone
                        ? 'tel'
                        : field.type === 'date' ||
                            field.type === 'email' ||
                            isNumber
                          ? field.type
                          : 'text'
                }
                inputMode={field.type === 'cnic' ? 'numeric' : undefined}
                dir={latin ? 'ltr' : field.type === 'text' ? 'auto' : undefined}
                className={`${skin.input} ${latin ? 'rtl:text-end' : ''}`}
                list={options.length > 0 ? `${id}-list` : undefined}
                {...(isNumber
                    ? {
                          min:
                              field.key === 'current_para'
                                  ? 1
                                  : (field.min ?? undefined),
                          max:
                              field.key === 'current_para'
                                  ? 30
                                  : (field.max ?? undefined),
                      }
                    : field.type === 'date'
                      ? {
                            max:
                                field.key === 'date_of_birth'
                                    ? madrasaDay(new Date(), madrasaTimezone)
                                    : undefined,
                        }
                      : {
                            maxLength:
                                isPhone || field.type === 'cnic'
                                    ? 25
                                    : (field.max ?? 255),
                        })}
                value={text}
                onChange={(event) => set(event.target.value)}
            />
            {options.length > 0 && (
                <datalist id={`${id}-list`}>
                    {options.map((option) => (
                        <option
                            key={option.value}
                            value={option.label ?? option.value}
                        />
                    ))}
                </datalist>
            )}
        </FormItem>
    );
}

export function FileInput({
    kinds,
    file,
    skin,
    onFile,
    ...rest
}: {
    id: string;
    name: string;
    kinds: string[];
    file: File | null;
    skin: Skin;
    onFile: (file: File | null) => void;
    'aria-invalid'?: boolean;
    'aria-describedby'?: string;
}) {
    const { t } = useI18n();

    // A browser cannot fill a file box again, so a chosen file is named beside it.
    return file ? (
        <div
            className={`${skin.input} flex h-auto min-h-11 items-center justify-between gap-3 py-1`}
        >
            <bdi className="min-w-0 truncate text-sm">{file.name}</bdi>
            <button
                type="button"
                className="min-h-9 shrink-0 text-sm font-semibold underline"
                onClick={() => onFile(null)}
            >
                {t('apply.removeFile')}
            </button>
        </div>
    ) : (
        <input
            {...rest}
            type="file"
            accept={kinds.map((kind) => `.${kind}`).join(',')}
            className={skin.file}
            onChange={(event) => onFile(event.target.files?.[0] ?? null)}
        />
    );
}

export function PaperInputs({
    papers,
    required,
    uploads,
    errors,
    skin,
    onFile,
}: {
    papers: Paper[];
    /** Whether the needed ones must come with this form. */
    required: boolean;
    uploads: AdmissionAnswers['uploads'];
    errors: FormErrors;
    skin: Skin;
    onFile: (name: string, file: File | null) => void;
}) {
    const { t } = useI18n();

    return (
        <div className="grid gap-4 sm:grid-cols-2">
            {papers.map((paper) => {
                const name = `documents.${paper.id}`;
                const id = inputId(name);

                return (
                    <FormItem
                        key={paper.id}
                        id={id}
                        label={paper.name}
                        required={paper.required && required}
                        error={errors[name]}
                        hint={`${paper.required && !required ? `${t('apply.neededLater')} ` : ''}${t('apply.fileHint', { kinds: paper.kinds.join(', ').toUpperCase(), size: megabytes(paper.max_bytes) })}`}
                        skin={skin}
                    >
                        <FileInput
                            id={id}
                            name={name}
                            kinds={paper.kinds}
                            file={uploads[name] ?? null}
                            skin={skin}
                            aria-invalid={!!errors[name]}
                            aria-describedby={`${id}-hint`}
                            onFile={(file) => onFile(name, file)}
                        />
                    </FormItem>
                );
            })}
        </div>
    );
}

/** "The father is the guardian": then nobody is asked for the same person twice. */
export function FatherIsGuardian({
    checked,
    onChange,
}: {
    checked: boolean;
    onChange: (checked: boolean) => void;
}) {
    const { t } = useI18n();

    return (
        <label className="mb-4 flex min-h-11 cursor-pointer items-center gap-3 text-sm font-semibold">
            <input
                type="checkbox"
                className="size-5 shrink-0"
                checked={checked}
                onChange={(event) => onChange(event.target.checked)}
            />
            {t('apply.fatherIsGuardian')}
        </label>
    );
}

/** Moves to the first marked input, so that nobody has to look for it. */
export function showFirstError() {
    setTimeout(() =>
        document
            .querySelector<HTMLElement>('form [aria-invalid="true"]')
            ?.focus(),
    );
}

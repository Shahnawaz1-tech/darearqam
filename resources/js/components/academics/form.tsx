import { Link, router } from '@inertiajs/react';
import { ChevronDown, Plus } from 'lucide-react';
import {
    Fragment,
    useEffect,
    useId,
    useRef,
    useState,
    type FormEvent,
    type ReactNode,
    type Ref,
} from 'react';
import { flushSync } from 'react-dom';
import type { TeacherOption } from '@/components/academics/types';
import {
    ConfirmDialog,
    Field,
    useSave,
    type Option,
} from '@/components/classwork/shared';
import { cardClass, inputClass } from '@/components/exams/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';

/** A titled part of a long form. */
export function FormSection({
    title,
    hint,
    step,
    optional = false,
    children,
}: {
    title: string;
    hint?: string;
    /** Its number, in a form that is filled in one after the other. */
    step?: number;
    /** Nothing in it has to be filled in now. */
    optional?: boolean;
    children: ReactNode;
}) {
    const { t, n } = useI18n();

    return (
        <fieldset className={`${cardClass} min-w-0`}>
            <legend className="sr-only">{title}</legend>
            <h2
                aria-hidden="true"
                className="flex items-center gap-2.5 text-lg font-semibold"
            >
                {step !== undefined && (
                    <span className="flex size-7 shrink-0 items-center justify-center rounded-full bg-brand text-sm text-white">
                        {n(step)}
                    </span>
                )}
                {title}
                {optional && (
                    <span className="rounded-full bg-subtle px-2 py-0.5 text-xs font-medium text-muted-foreground">
                        {t('academics.optional')}
                    </span>
                )}
            </h2>
            {hint && (
                <p className="mt-1 text-sm text-muted-foreground">{hint}</p>
            )}
            <div className="mt-4 grid gap-4 sm:grid-cols-2">{children}</div>
        </fieldset>
    );
}

/**
 * Fields that are seldom needed, behind one button. It opens by itself when one
 * of them is refused, so a message is never hidden.
 */
export function MoreFields({
    title,
    hint,
    refused = false,
    inside = false,
    children,
}: {
    title: string;
    hint?: string;
    /** One of its fields has a message. */
    refused?: boolean;
    /** Part of a section, not a card of its own. */
    inside?: boolean;
    children: ReactNode;
}) {
    const id = useId();
    const box = useRef<HTMLDivElement>(null);
    const [open, setOpen] = useState(refused);
    if (refused && !open) setOpen(true);
    useEffect(() => {
        const around = box.current;
        // The browser leads to a wrong value only when it can be seen.
        const show = () => flushSync(() => setOpen(true));
        around?.addEventListener('invalid', show, true);

        return () => around?.removeEventListener('invalid', show, true);
    }, []);

    return (
        <div
            className={
                inside
                    ? 'col-span-full min-w-0 rounded-xl border border-border'
                    : 'min-w-0 rounded-2xl border border-border bg-card'
            }
        >
            <button
                type="button"
                aria-expanded={open}
                aria-controls={id}
                onClick={() => setOpen(!open)}
                className={`flex w-full items-center gap-3 rounded-[inherit] text-start outline-none hover:bg-subtle focus-visible:ring-2 focus-visible:ring-ring/40 ${inside ? 'px-3 py-2.5' : 'p-4 sm:px-5'}`}
            >
                <span className="min-w-0 flex-1">
                    <span
                        className={`block ${inside ? 'text-sm font-medium' : 'font-semibold'}`}
                    >
                        {title}
                    </span>
                    {hint && (
                        <span className="mt-0.5 block text-xs text-muted-foreground">
                            {hint}
                        </span>
                    )}
                </span>
                <ChevronDown
                    aria-hidden="true"
                    className={`size-4 shrink-0 text-muted-foreground transition-transform ${open ? 'rotate-180' : ''}`}
                />
            </button>
            <div
                ref={box}
                id={id}
                role="group"
                aria-label={title}
                hidden={!open}
                className={`grid gap-4 border-t border-border sm:grid-cols-2 ${inside ? 'p-3' : 'p-4 sm:p-5'}`}
            >
                {children}
            </div>
        </div>
    );
}

/** Words to press instead of typing them. */
export function Suggestions({
    label,
    words,
    onPick,
}: {
    label: string;
    words: string[];
    onPick: (word: string) => void;
}) {
    if (words.length === 0) return null;

    return (
        <div
            role="group"
            aria-label={label}
            className="col-span-full flex flex-wrap items-center gap-1.5 text-sm"
        >
            <span className="text-xs text-muted-foreground">{label}</span>
            {words.map((word) => (
                <button
                    key={word}
                    type="button"
                    onClick={() => onPick(word)}
                    className="inline-flex min-h-8 items-center gap-1 rounded-full border border-dashed border-border-strong px-2.5 font-medium outline-none hover:border-solid hover:bg-subtle focus-visible:ring-2 focus-visible:ring-ring/40"
                >
                    <Plus aria-hidden="true" className="size-3.5" />
                    <bdi>{word}</bdi>
                </button>
            ))}
        </div>
    );
}

/** One of a short list, all of it in view. */
export function PickOne({
    name,
    label,
    options,
    value,
    onChange,
    empty,
    hint,
    error,
}: {
    name: string;
    label: string;
    options: Option[];
    value: string;
    onChange: (value: string) => void;
    /** What stands here when there is nothing to choose from. */
    empty?: ReactNode;
    hint?: string;
    error?: string;
}) {
    return (
        <div
            role="radiogroup"
            aria-label={label}
            className="col-span-full min-w-0"
        >
            <p className="mb-1.5 text-sm font-medium">
                {label}
                <span aria-hidden="true" className="text-destructive">
                    {' *'}
                </span>
            </p>
            {options.length === 0 && empty}
            <div className="flex flex-wrap gap-2">
                {options.map((option) => {
                    const chosen = String(option.id) === value;

                    return (
                        <label
                            key={option.id}
                            className={`relative inline-flex min-h-10 max-w-full cursor-pointer items-center rounded-xl border px-3.5 py-1.5 text-sm font-medium transition-colors has-focus-visible:ring-2 has-focus-visible:ring-ring/40 ${chosen ? 'border-brand bg-brand text-white' : `bg-background hover:bg-subtle ${error ? 'border-destructive' : 'border-input'}`}`}
                        >
                            <input
                                type="radio"
                                name={name}
                                required
                                className="absolute inset-0 size-full cursor-pointer opacity-0"
                                aria-invalid={Boolean(error)}
                                checked={chosen}
                                onChange={() => onChange(String(option.id))}
                            />
                            <bdi className="min-w-0 break-words">
                                {option.name}
                            </bdi>
                        </label>
                    );
                })}
            </div>
            {hint && (
                <p className="mt-1.5 text-xs text-muted-foreground">{hint}</p>
            )}
            {error && (
                <p role="alert" className="mt-1.5 text-sm text-destructive">
                    {error}
                </p>
            )}
        </div>
    );
}

/** A form on its own page. It saves once, however often the button is pressed. */
export function PageForm({
    onSubmit,
    processing,
    label,
    cancel,
    changed,
    also,
    children,
}: {
    onSubmit: () => void;
    processing: boolean;
    label: string;
    /** The address to go back to. */
    cancel: string;
    /** For a wide form: its buttons stay in view and say when something is not saved. */
    changed?: boolean;
    /** A second way to save, such as to add another one. */
    also?: { label: string; onSubmit: () => void };
    children: ReactNode;
}) {
    const { t } = useI18n();
    const wide = changed !== undefined;

    return (
        <form
            className={`grid gap-5 ${wide ? '@container' : 'max-w-4xl'}`}
            onSubmit={(event: FormEvent) => {
                event.preventDefault();
                if (!processing) onSubmit();
            }}
        >
            {children}
            <div
                className={`flex flex-wrap items-center justify-end gap-2 ${wide ? 'sticky bottom-20 z-10 rounded-2xl border border-border bg-card p-3 shadow-lg md:bottom-3 max-sm:[&>a]:flex-1 max-sm:[&>button]:flex-1' : ''}`}
            >
                {wide && (
                    <p
                        role="status"
                        // On a phone the buttons need the room. Leaving the page still asks first.
                        className="me-auto text-sm text-muted-foreground max-sm:sr-only"
                    >
                        {changed && t('branding.youHaveUnsavedChanges')}
                    </p>
                )}
                <Button asChild variant="outline">
                    <Link href={cancel}>{t('classwork.cancel')}</Link>
                </Button>
                {also && (
                    <Button
                        type="button"
                        variant="outline"
                        disabled={processing}
                        onClick={(event) => {
                            if (event.currentTarget.form?.reportValidity())
                                also.onSubmit();
                        }}
                    >
                        {also.label}
                    </Button>
                )}
                <Button type="submit" disabled={processing}>
                    {processing ? t('classwork.saving') : label}
                </Button>
            </div>
        </form>
    );
}

/** The fields, with a summary that stays beside them where there is room, and below them where not. */
export function FormBody({
    fields,
    summary,
    children,
}: {
    fields: Ref<HTMLDivElement>;
    summary?: ReactNode;
    children: ReactNode;
}) {
    return (
        <div className={`grid items-start gap-5 ${summary ? '@4xl:grid-cols-[minmax(0,1fr)_20rem]' : ''}`}>
            <div ref={fields} className="grid min-w-0 gap-5">
                {children}
            </div>
            {summary && <div className="min-w-0 rounded-2xl @4xl:sticky @4xl:top-20 @4xl:max-h-[calc(100dvh-11rem)] @4xl:overflow-y-auto">
                {summary}
            </div>}
        </div>
    );
}

/** One of a few, each with a line that says what it means. */
export function Choices<Value extends string>({
    name,
    options,
    value,
    onChange,
    error,
}: {
    name: string;
    options: {
        value: Value;
        label: string;
        hint: string;
        /** Its hint then says why. */
        disabled?: boolean;
    }[];
    value: Value;
    onChange: (value: Value) => void;
    error?: string;
}) {
    return (
        <div className="grid gap-3 sm:col-span-2">
            <div
                className={`grid gap-3 ${options.length > 2 ? '@2xl:grid-cols-3' : '@md:grid-cols-2'}`}
            >
                {options.map((option) => (
                    <label
                        key={option.value}
                        className={`flex items-start gap-2.5 rounded-xl border p-3 text-sm has-focus-visible:ring-2 has-focus-visible:ring-ring/40 ${option.value === value ? 'border-brand-ink bg-subtle' : 'border-border'} ${option.disabled ? '' : 'cursor-pointer hover:bg-subtle'}`}
                    >
                        <input
                            type="radio"
                            name={name}
                            className="mt-0.5 size-4 shrink-0 accent-brand"
                            aria-invalid={Boolean(error)}
                            disabled={option.disabled}
                            checked={option.value === value}
                            onChange={() => onChange(option.value)}
                        />
                        <span className="min-w-0">
                            <span className="block font-medium">
                                {option.label}
                            </span>
                            <span className="mt-0.5 block text-xs text-muted-foreground">
                                {option.hint}
                            </span>
                        </span>
                    </label>
                ))}
            </div>
            {error && (
                <p role="alert" className="text-sm text-destructive">
                    {error}
                </p>
            )}
        </div>
    );
}

export function Check({
    label,
    hint,
    checked,
    onChange,
    error,
    disabled = false,
}: {
    label: string;
    hint?: string;
    checked: boolean;
    onChange: (checked: boolean) => void;
    error?: string;
    disabled?: boolean;
}) {
    return (
        <div className="col-span-full">
            <label className="flex min-h-8 items-start gap-2 text-sm">
                <input
                    type="checkbox"
                    className="mt-0.5 size-4 shrink-0"
                    checked={checked}
                    disabled={disabled}
                    onChange={(event) => onChange(event.target.checked)}
                />
                <span>
                    <span className="font-medium">{label}</span>
                    {hint && (
                        <span className="block text-muted-foreground">
                            {hint}
                        </span>
                    )}
                </span>
            </label>
            {error && (
                <p role="alert" className="mt-1 text-sm text-destructive">
                    {error}
                </p>
            )}
        </div>
    );
}

/** Teachers of the branch, and those who belong to no branch. */
export function TeacherSelect({
    label,
    hint,
    error,
    value,
    onChange,
    teachers,
    branchId = null,
    without = '',
    nobody,
    current,
    className,
}: {
    label: string;
    hint?: string;
    error?: string;
    value: string;
    onChange: (value: string) => void;
    teachers: TeacherOption[];
    branchId?: number | null;
    /** Someone who already has the other role. */
    without?: string;
    /** What it means when nobody is chosen. */
    nobody?: string;
    /** The teacher now, who may no longer be on the list. */
    current?: { id: number | null; name: string | null };
    className?: string;
}) {
    const { t } = useI18n();
    const offered = teachers.filter(
        (teacher) =>
            String(teacher.id) === value ||
            ((branchId === null ||
                teacher.branch_id === null ||
                teacher.branch_id === branchId) &&
                String(teacher.id) !== without),
    );
    const missing =
        current?.id != null &&
        String(current.id) === value &&
        !offered.some((teacher) => teacher.id === current.id);

    return (
        <Field
            label={label}
            hint={
                hint ??
                (teachers.length === 0 ? t('academics.noStaff') : undefined)
            }
            error={error}
            className={className}
        >
            <select
                className={inputClass}
                aria-invalid={Boolean(error)}
                value={value}
                onChange={(event) => onChange(event.target.value)}
            >
                <option value="">
                    {nobody ?? t('academics.form.nobodyYet')}
                </option>
                {missing && <option value={value}>{current?.name}</option>}
                {offered.map((teacher) => (
                    <option key={teacher.id} value={teacher.id}>
                        {teacher.name}
                    </option>
                ))}
            </select>
        </Field>
    );
}

/** Many of a list, with a search once the list is long. */
export function CheckList({
    label,
    items,
    chosen,
    onChange,
    empty,
    needed = false,
    hint,
    error,
}: {
    label: string;
    items: {
        id: number;
        name: string;
        note?: string;
        locked?: boolean;
        /** Items of one group stand together under its name. */
        group?: string;
    }[];
    chosen: number[];
    onChange: (ids: number[]) => void;
    empty: string;
    /** At least one has to be chosen. */
    needed?: boolean;
    hint?: string;
    error?: string;
}) {
    const { t, n } = useI18n();
    const [words, setWords] = useState('');
    const shown = items.filter((item) =>
        `${item.name} ${item.note ?? ''} ${item.group ?? ''}`
            .toLowerCase()
            .includes(words.trim().toLowerCase()),
    );

    return (
        <div role="group" aria-label={label} className="col-span-full min-w-0">
            <div className="mb-1 flex flex-wrap items-baseline justify-between gap-2 text-sm">
                <span className="font-medium">
                    {label}
                    {needed && (
                        <span aria-hidden="true" className="text-destructive">
                            {' *'}
                        </span>
                    )}
                </span>
                <span className="text-muted-foreground">
                    {t('academics.chosen', { count: n(chosen.length) })}
                </span>
            </div>
            {items.length > 8 && (
                <input
                    type="search"
                    aria-label={t('academics.searchIn', { name: label })}
                    placeholder={t('academics.searchIn', { name: label })}
                    className={`${inputClass} mb-2`}
                    value={words}
                    onChange={(event) => setWords(event.target.value)}
                    onKeyDown={(event) =>
                        event.key === 'Enter' && event.preventDefault()
                    }
                />
            )}
            <div className="max-h-64 overflow-y-auto rounded-lg border border-border">
                {shown.length === 0 && (
                    <p className="p-3 text-sm text-muted-foreground">
                        {items.length === 0 ? empty : t('classwork.noMatches')}
                    </p>
                )}
                {shown.map((item, place) => (
                    <Fragment key={item.id}>
                        {item.group !== undefined &&
                            item.group !== shown[place - 1]?.group && (
                                <p className="border-b border-border bg-subtle px-3 py-1.5 text-xs font-semibold text-muted-foreground">
                                    <bdi>{item.group}</bdi>
                                </p>
                            )}
                        <label
                            className={`flex min-h-10 items-center gap-2.5 border-b border-border px-3 py-1.5 text-sm last:border-b-0 ${item.locked ? '' : 'cursor-pointer hover:bg-subtle'}`}
                        >
                            <input
                                type="checkbox"
                                className="size-4 shrink-0 accent-brand"
                                aria-invalid={Boolean(error)}
                                disabled={item.locked}
                                checked={
                                    item.locked || chosen.includes(item.id)
                                }
                                onChange={(event) =>
                                    onChange(
                                        event.target.checked
                                            ? [...chosen, item.id]
                                            : chosen.filter(
                                                  (id) => id !== item.id,
                                              ),
                                    )
                                }
                            />
                            <span className="min-w-0 break-words">
                                <bdi>{item.name}</bdi>
                                {item.note && (
                                    <span className="text-muted-foreground">
                                        {' '}
                                        — <bdi>{item.note}</bdi>
                                    </span>
                                )}
                            </span>
                        </label>
                    </Fragment>
                ))}
            </div>
            {hint && (
                <p className="mt-1 text-xs text-muted-foreground">{hint}</p>
            )}
            {error && (
                <p role="alert" className="mt-1 text-sm text-destructive">
                    {error}
                </p>
            )}
        </div>
    );
}

export type Question = {
    title: string;
    text: string;
    action: string;
    url: string;
    method?: 'post' | 'patch' | 'delete';
    data?: Record<string, string | number | boolean | string[]>;
    destructive?: boolean;
};

/**
 * Asks before a step that is not a form, then carries it out. A refusal of the
 * server is shown in the same dialog.
 */
export function useQuestion() {
    const [question, setQuestion] = useState<Question | null>(null);
    const [refusal, setRefusal] = useState<string | null>(null);
    const { processing, options } = useSave();
    const close = () => {
        setQuestion(null);
        setRefusal(null);
    };
    const dialog = question && (
        <ConfirmDialog
            title={question.title}
            text={refusal ?? question.text}
            action={question.action}
            processing={processing}
            destructive={question.destructive ?? false}
            onClose={close}
            onConfirm={() =>
                router.visit(question.url, {
                    method: question.method ?? 'post',
                    data: question.data ?? {},
                    ...options(close),
                    onError: (errors: Record<string, string>) =>
                        setRefusal(Object.values(errors).join(' ')),
                })
            }
        />
    );

    return { ask: setQuestion, dialog };
}

import { Link, router } from '@inertiajs/react';
import { useState, type FormEvent, type ReactNode } from 'react';
import type { TeacherOption } from '@/components/academics/types';
import { ConfirmDialog, Field, useSave } from '@/components/classwork/shared';
import { cardClass, inputClass } from '@/components/exams/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';

/** A titled part of a long form. */
export function FormSection({
    title,
    hint,
    children,
}: {
    title: string;
    hint?: string;
    children: ReactNode;
}) {
    return (
        <fieldset className={`${cardClass} min-w-0`}>
            <legend className="sr-only">{title}</legend>
            <h2 aria-hidden="true" className="text-lg font-semibold">
                {title}
            </h2>
            {hint && <p className="text-sm text-muted-foreground">{hint}</p>}
            <div className="mt-4 grid gap-4 sm:grid-cols-2">{children}</div>
        </fieldset>
    );
}

/** A form on its own page. It saves once, however often the button is pressed. */
export function PageForm({
    onSubmit,
    processing,
    label,
    cancel,
    children,
}: {
    onSubmit: () => void;
    processing: boolean;
    label: string;
    /** The address to go back to. */
    cancel: string;
    children: ReactNode;
}) {
    const { t } = useI18n();

    return (
        <form
            className="grid max-w-4xl gap-5"
            onSubmit={(event: FormEvent) => {
                event.preventDefault();
                if (!processing) onSubmit();
            }}
        >
            {children}
            <div className="flex flex-wrap justify-end gap-2">
                <Button asChild variant="outline">
                    <Link href={cancel}>{t('classwork.cancel')}</Link>
                </Button>
                <Button type="submit" disabled={processing}>
                    {processing ? t('classwork.saving') : label}
                </Button>
            </div>
        </form>
    );
}

export function Check({
    label,
    hint,
    checked,
    onChange,
    error,
}: {
    label: string;
    hint?: string;
    checked: boolean;
    onChange: (checked: boolean) => void;
    error?: string;
}) {
    return (
        <div className="col-span-full">
            <label className="flex min-h-8 items-start gap-2 text-sm">
                <input
                    type="checkbox"
                    className="mt-0.5 size-4 shrink-0"
                    checked={checked}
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
    current,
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
    /** The teacher now, who may no longer be on the list. */
    current?: { id: number | null; name: string | null };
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
        <Field label={label} hint={hint} error={error}>
            <select
                className={inputClass}
                value={value}
                onChange={(event) => onChange(event.target.value)}
            >
                <option value="">{t('academics.nobody')}</option>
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
    error,
}: {
    label: string;
    items: { id: number; name: string; note?: string; locked?: boolean }[];
    chosen: number[];
    onChange: (ids: number[]) => void;
    empty: string;
    error?: string;
}) {
    const { t, n } = useI18n();
    const [words, setWords] = useState('');
    const shown = items.filter((item) =>
        `${item.name} ${item.note ?? ''}`
            .toLowerCase()
            .includes(words.trim().toLowerCase()),
    );

    return (
        <div role="group" aria-label={label} className="col-span-full min-w-0">
            <div className="mb-1 flex flex-wrap items-baseline justify-between gap-2 text-sm">
                <span className="font-medium">{label}</span>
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
                {shown.map((item) => (
                    <label
                        key={item.id}
                        className="flex min-h-10 items-center gap-2 border-b border-border px-3 text-sm last:border-b-0"
                    >
                        <input
                            type="checkbox"
                            className="size-4 shrink-0"
                            disabled={item.locked}
                            checked={item.locked || chosen.includes(item.id)}
                            onChange={(event) =>
                                onChange(
                                    event.target.checked
                                        ? [...chosen, item.id]
                                        : chosen.filter((id) => id !== item.id),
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
                ))}
            </div>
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
    method?: 'post' | 'delete';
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

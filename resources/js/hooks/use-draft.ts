import { router, usePage } from '@inertiajs/react';
import { useRef, useState } from 'react';
import { useSave } from '@/components/classwork/shared';
import { useErrors } from '@/components/finance/dialogs';
import { useUnsaved } from '@/hooks/use-unsaved';
import { useI18n } from '@/lib/i18n';

/** Lists count as the same in any order. */
const written = (values: object) =>
    JSON.stringify(values, (_, value: unknown) =>
        Array.isArray(value)
            ? value.map(String).sort((a, b) => a.localeCompare(b))
            : value,
    );

/**
 * The values of a form on its own page. It knows what is not saved yet, asks
 * before that is lost, and leads to the field that the server refused.
 */
export function useDraft<Values extends object>(start: Values) {
    const { t } = useI18n();
    const errors = useErrors();
    const { component } = usePage();
    const { processing, options } = useSave();
    const fields = useRef<HTMLDivElement>(null);
    const [before, setBefore] = useState(start);
    const [form, setForm] = useState(before);
    const [sent, setSent] = useState<Values | null>(null);
    const changed = written(form) !== written(before);
    useUnsaved(changed && !processing, t('academics.form.leave'));

    return {
        form,
        set: (change: Partial<Values>) =>
            setForm((now) => ({ ...now, ...change })),
        changed,
        processing,
        /** Goes around the fields, to find the refused one. */
        fields,
        /** What the server said, until one of the values it was about is changed. */
        refused: (
            key: string,
            about: (keyof Values)[] = [key as keyof Values],
        ): string | undefined =>
            sent === null || about.every((field) => sent[field] === form[field])
                ? (errors[key] ??
                  Object.entries(errors).find(([name]) =>
                      name.startsWith(`${key}.`),
                  )?.[1])
                : undefined,
        save: (
            method: 'post' | 'patch',
            url: string,
            data: Parameters<typeof router.post>[1],
            /** What the same form begins with again, to add another one. */
            next?: Values,
        ) => {
            const answers = options();
            setSent(form);
            router[method](url, data, {
                ...answers,
                // Saving often leads to another page, and that one begins at its top.
                preserveScroll: (page) =>
                    next === undefined && page.component === component,
                onSuccess: (page) => {
                    answers.onSuccess(page);
                    if (next === undefined) return;
                    setBefore(next);
                    setForm(next);
                    setSent(null);
                    requestAnimationFrame(() =>
                        fields.current
                            ?.querySelector<HTMLElement>('[data-start]')
                            ?.focus(),
                    );
                },
                onError: (failed: Record<string, string>) => {
                    answers.onError(failed);
                    // The buttons are always in view, so the refused field may not be.
                    requestAnimationFrame(() => {
                        const around = fields.current;
                        const field = around?.querySelector<HTMLElement>(
                            '[aria-invalid="true"]',
                        );
                        if (field) field.focus();
                        else
                            around
                                ?.querySelector('[role="alert"]')
                                ?.scrollIntoView({ block: 'center' });
                    });
                },
            });
        },
    };
}

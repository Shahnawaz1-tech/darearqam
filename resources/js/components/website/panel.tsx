import { useForm } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import { useSave } from '@/components/classwork/shared';
import { cardClass } from '@/components/exams/shared';
import { useLeaveGuard } from '@/components/exams/use-leave-guard';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import { settings as saveSettings } from '@/routes/admin/homepage';
import { firstLanguage, LanguageBar, refusedLanguage } from './fields';
import type { Errors, Settings, Words } from './types';

type ListGroup = 'nav' | 'sections';
type BoxGroup = Exclude<keyof Settings, ListGroup>;

/**
 * One part of the website settings. It sends only its own groups, so saving it
 * never touches another part.
 */
export function usePanel(
    settings: Settings,
    groups: (keyof Settings)[],
    wordsOf: (data: Settings) => (Words | null | undefined)[],
) {
    const form = useForm<Settings>(settings);
    const { processing, options } = useSave();
    const values = wordsOf(form.data);
    const [lang, setLang] = useState(() => firstLanguage(values));
    useLeaveGuard(form.isDirty && !processing);

    function submit(event: FormEvent) {
        event.preventDefault();
        const save = options();
        form.transform((data) =>
            Object.fromEntries(groups.map((group) => [group, data[group]])),
        );
        form.put(saveSettings.url(), {
            ...save,
            onSuccess: (page) => {
                save.onSuccess(page);
                form.setDefaults();
            },
            onError: (failed) => {
                setLang((open) => refusedLanguage(failed, open));
                save.onError(failed);
            },
        });
    }

    return {
        data: form.data,
        errors: form.errors as Errors,
        /** Changes some boxes of one group. */
        change: <G extends BoxGroup>(group: G, next: Partial<Settings[G]>) =>
            form.setData((now) => ({
                ...now,
                [group]: { ...now[group], ...next },
            })),
        /** Replaces a group that is a list. */
        replace: <G extends ListGroup>(group: G, next: Settings[G]) =>
            form.setData((now) => ({ ...now, [group]: next })),
        lang,
        frame: {
            submit,
            processing,
            dirty: form.isDirty,
            errors: form.errors as Errors,
            language: { lang, onChange: setLang, values },
        },
    };
}

/** The title, the language to write in, the boxes, and the button to save them. */
export function PanelForm({
    title,
    hint,
    frame,
    actions,
    children,
}: {
    title: string;
    hint?: string;
    frame: ReturnType<typeof usePanel>['frame'];
    actions?: ReactNode;
    children: ReactNode;
}) {
    const { t } = useI18n();
    const form = useRef<HTMLFormElement>(null);
    const message = Object.values(frame.errors)[0];

    // Leads to the first box that was refused, wherever it is on the page.
    useEffect(() => {
        form.current
            ?.querySelector<HTMLElement>('[aria-invalid="true"]')
            ?.focus();
    }, [frame.errors]);

    return (
        <form
            ref={form}
            onSubmit={frame.submit}
            aria-labelledby="website-part"
            className="space-y-4"
        >
            <header className="flex flex-wrap items-start justify-between gap-3">
                <div className="min-w-0 flex-1 basis-64">
                    <h2 id="website-part" className="text-lg font-semibold">
                        {title}
                    </h2>
                    {hint && (
                        <p className="mt-0.5 text-sm text-muted-foreground">
                            {hint}
                        </p>
                    )}
                </div>
                {actions}
            </header>
            <LanguageBar {...frame.language} />
            {message && (
                <p
                    role="alert"
                    className="rounded-xl border border-danger-border bg-danger-soft p-3 text-sm text-danger-ink"
                >
                    {t('homepage.notSavedValue', { value: message })}
                </p>
            )}
            {children}
            <div className="sticky bottom-20 z-10 flex flex-wrap items-center justify-end gap-3 rounded-2xl border border-border bg-card px-4 py-3 shadow-lg md:bottom-3">
                <p
                    aria-live="polite"
                    className="me-auto text-sm text-muted-foreground"
                >
                    {t(
                        frame.dirty
                            ? 'websiteEditor.unsaved'
                            : 'websiteEditor.allSaved',
                    )}
                </p>
                <Button
                    type="submit"
                    disabled={frame.processing || !frame.dirty}
                >
                    {t(
                        frame.processing
                            ? 'classwork.saving'
                            : 'websiteEditor.save',
                    )}
                </Button>
            </div>
        </form>
    );
}

/** A titled card of boxes inside a part. */
export function Group({
    title,
    hint,
    children,
}: {
    title?: string;
    hint?: string;
    children: ReactNode;
}) {
    return (
        <fieldset className={`${cardClass} min-w-0`}>
            {title && (
                <>
                    <legend className="sr-only">{title}</legend>
                    <h3 aria-hidden="true" className="font-semibold">
                        {title}
                    </h3>
                </>
            )}
            {hint && (
                <p className="mt-1 text-sm text-muted-foreground">{hint}</p>
            )}
            <div
                className={`grid gap-x-4 gap-y-5 sm:grid-cols-2 ${title || hint ? 'mt-4' : ''}`}
            >
                {children}
            </div>
        </fieldset>
    );
}

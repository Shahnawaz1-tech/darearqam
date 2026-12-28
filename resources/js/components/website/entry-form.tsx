import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { Field, useSave } from '@/components/classwork/shared';
import { inputClass } from '@/components/exams/shared';
import { useLeaveGuard } from '@/components/exams/use-leave-guard';
import InputError from '@/components/input-error';
import { SERVICE_ICONS } from '@/components/madrasa/cards';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import { store, update } from '@/routes/admin/homepage/entries';
import {
    areaClass,
    CheckField,
    firstLanguage,
    LanguageBar,
    LinkField,
    refusedLanguage,
    UploadField,
    words,
    WordsField,
} from './fields';
import type {
    ContentType,
    Entry,
    Errors,
    FieldDefinition,
    Words,
} from './types';
import { useCodeName } from './words';

type Value = string | number | boolean | File | null | Words;

/** What a box is for, where its name alone does not say it. */
const HINTS: Record<string, TranslationKey> = {
    'slide.image': 'websiteEditor.hint.slideImage',
    'slide.url': 'websiteEditor.hint.slideButton',
    'holder.image': 'websiteEditor.hint.holderImage',
    'book.image': 'websiteEditor.hint.bookImage',
    'department.is_featured': 'websiteEditor.hint.featuredDepartment',
    'news.is_featured': 'websiteEditor.hint.featuredNews',
    'question.is_featured': 'websiteEditor.hint.featuredQuestion',
    'holder.is_featured': 'websiteEditor.hint.featuredHolder',
    'question.approved_by': 'websiteEditor.hint.approvedBy',
    'stat.source': 'websiteEditor.hint.source',
    published_at: 'websiteEditor.hint.publishedAt',
    is_published: 'websiteEditor.hint.published',
};

const isWords = (field: FieldDefinition) =>
    field.kind === 'i18n' || field.kind === 'i18n_long';

function start(type: string, definition: ContentType, entry: Entry | null) {
    const data: Record<string, Value> = {};

    for (const field of definition.fields) {
        const stored = entry?.[field.key];

        if (field.kind === 'image' || field.kind === 'file') {
            data[field.key] = null;
            data[`remove_${field.key}`] = false;
        } else if (isWords(field)) {
            data[field.key] = words(stored as Partial<Words> | undefined);
        } else if (field.kind === 'bool') {
            // Whoever adds something wants it seen. An answer waits for its scholar.
            data[field.key] = entry
                ? Boolean(stored)
                : field.key === 'is_published' && type !== 'question';
        } else if (field.kind === 'select') {
            data[field.key] =
                (stored as string | null | undefined) ??
                (field.required ? (field.options?.[0] ?? '') : '');
        } else {
            data[field.key] = (stored as string | number | null) ?? '';
        }
    }

    return data;
}

/** Adds or changes one entry of any kind. The server says which boxes a kind has. */
export function EntryForm({
    type,
    definition,
    entry,
    onClose,
}: {
    type: string;
    definition: ContentType;
    entry: Entry | null;
    onClose: () => void;
}) {
    const { t } = useI18n();
    const codeName = useCodeName();
    const { processing, options } = useSave();
    const form = useForm<Record<string, Value>>(start(type, definition, entry));
    const errors = form.errors as Errors;
    const { data } = form;
    useLeaveGuard(form.isDirty && !processing);

    const texts = definition.fields.filter(isWords);
    const values = texts.map((field) => data[field.key] as Words);
    const [lang, setLang] = useState(() => firstLanguage(values));
    const set = (key: string, value: Value) => form.setData(key, value);

    function hintOf(key: string) {
        const hint = HINTS[`${type}.${key}`] ?? HINTS[key];

        return hint && t(hint);
    }

    function leave() {
        if (!form.isDirty || window.confirm(t('exams.leaveUnsaved'))) onClose();
    }

    function submit(event: FormEvent) {
        event.preventDefault();
        const save = options(onClose);
        form.post(
            entry ? update.url({ type, id: entry.id }) : store.url({ type }),
            {
                ...save,
                forceFormData: true,
                onError: (failed) => {
                    setLang((open) => refusedLanguage(failed, open));
                    save.onError(failed);
                },
            },
        );
    }

    function box(field: FieldDefinition) {
        const { key, label } = field;
        const value = data[key];
        const typed =
            typeof value === 'string' || typeof value === 'number'
                ? String(value)
                : '';
        const error = errors[key];
        const hint = hintOf(key);
        const needed = field.required;

        // A counted figure needs no number typed by hand.
        if (type === 'stat' && key === 'value' && data.source !== 'manual')
            return null;

        if (isWords(field)) {
            return (
                <WordsField
                    key={key}
                    name={key}
                    label={label}
                    lang={lang}
                    value={value as Words}
                    onChange={(next) => set(key, next)}
                    errors={errors}
                    rows={
                        field.kind === 'i18n'
                            ? undefined
                            : key === 'body'
                              ? 10
                              : 3
                    }
                    maxLength={
                        field.max ?? (field.kind === 'i18n' ? 200 : 1000)
                    }
                    hint={hint}
                    needed={needed}
                    className="sm:col-span-2"
                />
            );
        }

        if (field.kind === 'image' || field.kind === 'file') {
            return (
                <div key={key} className="sm:col-span-2">
                    <UploadField
                        label={label}
                        kind={field.kind}
                        current={
                            (field.kind === 'image'
                                ? entry?.image_url
                                : entry?.has_file) ?? null
                        }
                        onPick={(file) =>
                            form.setData((now) => ({
                                ...now,
                                [key]: file,
                                [`remove_${key}`]: false,
                            }))
                        }
                        onRemove={
                            needed
                                ? undefined
                                : () =>
                                      form.setData((now) => ({
                                          ...now,
                                          [key]: null,
                                          [`remove_${key}`]: true,
                                      }))
                        }
                        error={error}
                        hint={hint}
                        needed={needed}
                    />
                </div>
            );
        }

        if (field.kind === 'url') {
            return (
                <LinkField
                    key={key}
                    label={label}
                    value={typed}
                    onChange={(next) => set(key, next)}
                    error={error}
                    needed={needed}
                />
            );
        }

        if (key === 'icon') {
            return (
                <fieldset key={key} className="sm:col-span-2">
                    <legend className="mb-1.5 text-sm font-medium">
                        {label}
                    </legend>
                    <div className="flex flex-wrap gap-2">
                        {field.options?.map((name) => {
                            const Icon =
                                SERVICE_ICONS[
                                    name as keyof typeof SERVICE_ICONS
                                ];

                            return (
                                <button
                                    key={name}
                                    type="button"
                                    aria-pressed={value === name}
                                    aria-label={codeName(name)}
                                    title={codeName(name)}
                                    onClick={() => set(key, name)}
                                    className={`flex size-11 items-center justify-center rounded-lg border outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50 ${value === name ? 'border-brand bg-brand text-white' : 'border-border bg-card hover:bg-subtle'}`}
                                >
                                    <Icon className="size-5" />
                                </button>
                            );
                        })}
                    </div>
                    <InputError message={error} className="mt-1" />
                </fieldset>
            );
        }

        const common = {
            className: inputClass,
            'aria-invalid': error ? true : undefined,
            required: needed,
            value: typed,
            onChange: (event: { target: { value: string } }) =>
                set(key, event.target.value),
        };

        return (
            <Field
                key={key}
                label={label}
                error={error}
                hint={hint}
                needed={needed}
                className={field.kind === 'long' ? 'sm:col-span-2' : ''}
            >
                {field.kind === 'select' ? (
                    <select {...common}>
                        {!needed && <option value="">—</option>}
                        {field.options?.map((option) => (
                            <option key={option} value={option}>
                                {codeName(option)}
                            </option>
                        ))}
                    </select>
                ) : field.kind === 'long' ? (
                    <textarea
                        {...common}
                        rows={3}
                        maxLength={1000}
                        className={areaClass}
                    />
                ) : (
                    <input
                        {...common}
                        type={
                            field.kind === 'number'
                                ? 'number'
                                : field.kind === 'datetime'
                                  ? // A notice has a day and no hour.
                                    type === 'news'
                                      ? 'date'
                                      : 'datetime-local'
                                  : 'text'
                        }
                        dir="auto"
                        maxLength={field.kind === 'string' ? 200 : undefined}
                        min={
                            field.kind === 'number'
                                ? (field.min ?? 0)
                                : undefined
                        }
                        max={field.kind === 'number' ? field.max : undefined}
                    />
                )}
            </Field>
        );
    }

    const checks = definition.fields.filter((field) => field.kind === 'bool');

    return (
        <Dialog open onOpenChange={(open) => !open && leave()}>
            <DialogContent
                className="flex max-h-[92dvh] flex-col gap-0 overflow-hidden p-0 sm:max-w-3xl"
                onInteractOutside={(event) => event.preventDefault()}
            >
                <DialogHeader className="border-b border-border p-4 pe-12 sm:p-5 sm:pe-12">
                    <DialogTitle className="leading-normal">
                        {t(
                            entry
                                ? 'websiteEditor.editIn'
                                : 'websiteEditor.addTo',
                            { value: definition.label },
                        )}
                    </DialogTitle>
                    <DialogDescription className="sr-only">
                        {t('websiteEditor.languageHint')}
                    </DialogDescription>
                </DialogHeader>
                <form
                    onSubmit={submit}
                    className="flex min-h-0 flex-1 flex-col"
                >
                    <div className="relative min-h-0 flex-1 space-y-5 overflow-y-auto p-4 sm:p-5">
                        {texts.length > 0 && (
                            <LanguageBar
                                lang={lang}
                                onChange={setLang}
                                values={values}
                            />
                        )}
                        <div className="grid gap-x-4 gap-y-5 sm:grid-cols-2">
                            {definition.fields
                                .filter((field) => field.kind !== 'bool')
                                .map(box)}
                        </div>
                        <div className="space-y-4 rounded-xl border border-border bg-card p-4">
                            {checks.map((field) => (
                                <div key={field.key}>
                                    <CheckField
                                        label={
                                            field.key === 'is_published'
                                                ? t('websiteEditor.show')
                                                : field.label
                                        }
                                        hint={hintOf(field.key)}
                                        checked={Boolean(data[field.key])}
                                        onChange={(value) =>
                                            set(field.key, value)
                                        }
                                    />
                                    <InputError message={errors[field.key]} />
                                </div>
                            ))}
                        </div>
                    </div>
                    <div className="flex flex-wrap items-center justify-end gap-2 border-t border-border p-4">
                        {Object.keys(errors).length > 0 && (
                            <p
                                role="alert"
                                className="me-auto text-sm text-danger-ink"
                            >
                                {t('websiteEditor.checkBoxes')}
                            </p>
                        )}
                        <Button type="button" variant="outline" onClick={leave}>
                            {t('classwork.cancel')}
                        </Button>
                        <Button type="submit" disabled={processing}>
                            {processing
                                ? t('classwork.saving')
                                : t(
                                      entry
                                          ? 'websiteEditor.save'
                                          : 'homepage.add',
                                  )}
                        </Button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}

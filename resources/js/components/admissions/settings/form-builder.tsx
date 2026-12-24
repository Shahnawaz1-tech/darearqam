import { router, usePage } from '@inertiajs/react';
import { ArrowDown, ArrowUp, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { Field, formatDateTime, useSave } from '@/components/classwork/shared';
import { cardClass, inputClass } from '@/components/exams/shared';
import { Button } from '@/components/ui/button';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import { form as saveForm } from '@/routes/admin/admission-settings';
import {
    Check,
    NO_TEXTS,
    ThreeTexts,
    type Payload,
    type Texts,
} from './shared';
import { isolate } from '@/components/admissions/isolate';

type Visibility = 'everyone' | 'office' | 'hidden';
type BuilderField = {
    /** Null: added here and not saved yet. */
    key: string | null;
    system: boolean;
    type: string;
    fixed?: boolean;
    auto?: boolean;
    visibility: Visibility;
    required: boolean;
    label: Texts | null;
    help: Texts | null;
    options?: { value: string | null; label: Texts }[];
    min?: number | null;
    max?: number | null;
    kinds?: string[];
    max_kb?: number;
};
type BuilderSection = {
    key: string | null;
    system: boolean;
    title: Texts | null;
    note: Texts | null;
    fields: BuilderField[];
};
export type SavedForm = {
    version: number | null;
    saved_at: string | null;
    sections: BuilderSection[];
};

const KINDS = ['jpg', 'jpeg', 'png', 'pdf'];
const move = <T,>(items: T[], from: number, to: number): T[] => {
    const next = [...items];
    next.splice(to, 0, ...next.splice(from, 1));

    return next;
};
const inLocale = (texts: Texts | null, locale: string) =>
    texts && (texts[locale as keyof Texts] || texts.en || texts.ur || texts.ar);

/**
 * What the application form asks: the software's questions can be renamed,
 * moved, hidden or required, and the madrasa adds its own. Saving makes a new
 * version; applications already sent keep the questions they were sent with.
 */
export function FormBuilder({
    saved,
    types,
    canEdit,
}: {
    saved: SavedForm;
    types: string[];
    canEdit: boolean;
}) {
    const { t, locale } = useI18n();
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const { processing, options } = useSave();
    const [sections, setSections] = useState(saved.sections);
    const [open, setOpen] = useState<BuilderField | BuilderSection | null>(
        null,
    );
    const changed = sections !== saved.sections;

    const setSection = (at: number, change: Partial<BuilderSection>) => {
        const next = { ...sections[at], ...change };
        if (open === sections[at]) setOpen(next);
        setSections(sections.map((one, index) => (index === at ? next : one)));
    };
    const setField = (
        at: number,
        index: number,
        change: Partial<BuilderField>,
    ) => {
        const field = sections[at].fields[index];
        const next = { ...field, ...change };
        if (open === field) setOpen(next);
        setSection(at, {
            fields: sections[at].fields.map((one, i) =>
                i === index ? next : one,
            ),
        });
    };
    /** To the last place of another part. */
    const sendTo = (at: number, index: number, to: number) => {
        const field = sections[at].fields[index];
        setSections(
            sections.map((section, i) =>
                i === at
                    ? {
                          ...section,
                          fields: section.fields.filter((one) => one !== field),
                      }
                    : i === to
                      ? { ...section, fields: [...section.fields, field] }
                      : section,
            ),
        );
    };
    const add = (at: number) => {
        const field: BuilderField = {
            key: null,
            system: false,
            type: 'text',
            visibility: 'everyone',
            required: false,
            label: NO_TEXTS,
            help: null,
        };
        setSection(at, { fields: [...sections[at].fields, field] });
        setOpen(field);
    };

    const sectionName = (section: BuilderSection) =>
        inLocale(section.title, locale) ||
        (section.system
            ? t(`apply.section.${section.key}` as TranslationKey)
            : t('admissionSetup.newPart'));
    const fieldName = (field: BuilderField) =>
        inLocale(field.label, locale) ||
        (field.system
            ? t(`apply.${field.key}` as TranslationKey)
            : t('admissionSetup.newQuestion'));
    const save = () =>
        router.put(saveForm.url(), { sections } as unknown as Payload, {
            ...options(),
            // The saved form has the keys of new questions.
            preserveState: 'errors',
        });
    const saveBar = canEdit && (
        <div className="flex flex-wrap items-center justify-end gap-3">
            {errors.form && (
                <p role="alert" className="text-sm text-destructive">
                    {errors.form}
                </p>
            )}
            {!errors.form && Object.keys(errors).length > 0 && (
                <p role="alert" className="text-sm text-destructive">
                    {Object.values(errors)[0]}
                </p>
            )}
            {changed && (
                <Button
                    type="button"
                    variant="outline"
                    onClick={() => setSections(saved.sections)}
                >
                    {t('admissionSetup.undo')}
                </Button>
            )}
            <Button
                type="button"
                disabled={processing || !changed}
                onClick={save}
            >
                {t(processing ? 'classwork.saving' : 'admissionSetup.saveForm')}
            </Button>
        </div>
    );

    return (
        <div className="grid gap-4">
            <section className={`${cardClass} grid gap-3`}>
                <div>
                    <h2 className="font-semibold">
                        {t('admissionSetup.form')}
                    </h2>
                    <p className="mt-1 text-sm text-muted-foreground">
                        {t('admissionSetup.formHint')}
                    </p>
                    {saved.version !== null && saved.saved_at && (
                        <p className="mt-1 text-sm text-muted-foreground">
                            {t('admissionSetup.version', {
                                version: saved.version,
                                time: formatDateTime(saved.saved_at, locale),
                            })}
                        </p>
                    )}
                </div>
                {saveBar}
            </section>
            {sections.map((section, at) => (
                <section
                    key={section.key ?? `new-${at}`}
                    className={cardClass}
                    aria-label={sectionName(section)}
                >
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <h3 className="font-semibold">
                            {sectionName(section)}
                        </h3>
                        {canEdit && (
                            <div className="flex flex-wrap gap-1">
                                <MoveButtons
                                    name={sectionName(section)}
                                    first={at === 0}
                                    last={at === sections.length - 1}
                                    onMove={(step) =>
                                        setSections(
                                            move(sections, at, at + step),
                                        )
                                    }
                                />
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    aria-expanded={open === section}
                                    onClick={() =>
                                        setOpen(
                                            open === section ? null : section,
                                        )
                                    }
                                >
                                    {t('admissionSetup.edit')}
                                </Button>
                                {!section.system &&
                                    section.fields.length === 0 && (
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            className="text-destructive"
                                            onClick={() =>
                                                setSections(
                                                    sections.filter(
                                                        (one) =>
                                                            one !== section,
                                                    ),
                                                )
                                            }
                                        >
                                            {t('admissionSetup.remove')}
                                        </Button>
                                    )}
                            </div>
                        )}
                    </div>
                    {open === section && (
                        <div className="mt-3 grid gap-3 rounded-lg border border-border p-3">
                            <ThreeTexts
                                label={t('admissionSetup.partTitle')}
                                hint={
                                    section.system
                                        ? t('admissionSetup.emptyIsStandard')
                                        : undefined
                                }
                                max={120}
                                value={section.title}
                                onChange={(title) => setSection(at, { title })}
                            />
                            <ThreeTexts
                                label={t('admissionSetup.partNote')}
                                max={500}
                                value={section.note}
                                onChange={(note) => setSection(at, { note })}
                            />
                        </div>
                    )}
                    <ul className="mt-3 divide-y divide-border border-t border-border">
                        {section.fields.map((field, index) => (
                            <li
                                key={field.key ?? `new-${index}`}
                                className="py-2"
                            >
                                <div
                                    className={`flex flex-wrap items-center gap-2 ${field.visibility === 'hidden' ? 'text-muted-foreground' : ''}`}
                                >
                                    <div className="min-w-0 flex-1 basis-48">
                                        <p className="font-medium break-words">
                                            {fieldName(field)}
                                            {field.required && (
                                                <span className="text-destructive">
                                                    {' '}
                                                    *
                                                </span>
                                            )}
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            {[
                                                t(
                                                    `admissionSetup.type.${field.type}` as TranslationKey,
                                                ),
                                                field.fixed &&
                                                    t(
                                                        'admissionSetup.alwaysAsked',
                                                    ),
                                                field.auto &&
                                                    t(
                                                        'admissionSetup.askedWhenChoices',
                                                    ),
                                                !field.system &&
                                                    t(
                                                        'admissionSetup.ownQuestion',
                                                    ),
                                            ]
                                                .filter(Boolean)
                                                .map(isolate)
                                                .join(' · ')}
                                        </p>
                                    </div>
                                    {!field.fixed && (
                                        <>
                                            <div className="w-44">
                                                <select
                                                    aria-label={t(
                                                        'admissionSetup.whoSees',
                                                        {
                                                            name: fieldName(
                                                                field,
                                                            ),
                                                        },
                                                    )}
                                                    disabled={!canEdit}
                                                    className={inputClass}
                                                    value={field.visibility}
                                                    onChange={(event) =>
                                                        setField(at, index, {
                                                            visibility: event
                                                                .target
                                                                .value as Visibility,
                                                        })
                                                    }
                                                >
                                                    {(
                                                        [
                                                            'everyone',
                                                            'office',
                                                            'hidden',
                                                        ] as const
                                                    ).map((value) => (
                                                        <option
                                                            key={value}
                                                            value={value}
                                                        >
                                                            {t(
                                                                `admissionSetup.see.${value}`,
                                                            )}
                                                        </option>
                                                    ))}
                                                </select>
                                            </div>
                                            {field.type !== 'yesno' && (
                                                <label className="flex min-h-9 items-center gap-2 text-sm">
                                                    <input
                                                        type="checkbox"
                                                        className="size-4"
                                                        disabled={
                                                            !canEdit ||
                                                            field.visibility ===
                                                                'hidden'
                                                        }
                                                        checked={field.required}
                                                        onChange={(event) =>
                                                            setField(
                                                                at,
                                                                index,
                                                                {
                                                                    required:
                                                                        event
                                                                            .target
                                                                            .checked,
                                                                },
                                                            )
                                                        }
                                                    />
                                                    {t(
                                                        'admissionSetup.required',
                                                    )}
                                                    <span className="sr-only">
                                                        {fieldName(field)}
                                                    </span>
                                                </label>
                                            )}
                                        </>
                                    )}
                                    {canEdit && (
                                        <div className="flex gap-1">
                                            <MoveButtons
                                                name={fieldName(field)}
                                                first={index === 0}
                                                last={
                                                    index ===
                                                    section.fields.length - 1
                                                }
                                                onMove={(step) =>
                                                    setSection(at, {
                                                        fields: move(
                                                            section.fields,
                                                            index,
                                                            index + step,
                                                        ),
                                                    })
                                                }
                                            />
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                aria-expanded={open === field}
                                                aria-label={`${t('admissionSetup.edit')} ${fieldName(field)}`}
                                                onClick={() =>
                                                    setOpen(
                                                        open === field
                                                            ? null
                                                            : field,
                                                    )
                                                }
                                            >
                                                {t('admissionSetup.edit')}
                                            </Button>
                                        </div>
                                    )}
                                </div>
                                {open === field && (
                                    <FieldEditor
                                        field={field}
                                        types={types}
                                        sections={sections.map(sectionName)}
                                        at={at}
                                        onChange={(change) =>
                                            setField(at, index, change)
                                        }
                                        onSendTo={(to) => sendTo(at, index, to)}
                                        onRemove={
                                            field.system
                                                ? undefined
                                                : () => {
                                                      setOpen(null);
                                                      setSection(at, {
                                                          fields: section.fields.filter(
                                                              (one) =>
                                                                  one !== field,
                                                          ),
                                                      });
                                                  }
                                        }
                                    />
                                )}
                            </li>
                        ))}
                    </ul>
                    {canEdit && (
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            className="mt-3"
                            onClick={() => add(at)}
                        >
                            <Plus className="size-4" aria-hidden="true" />
                            {t('admissionSetup.addQuestion')}
                        </Button>
                    )}
                </section>
            ))}
            {canEdit && (
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => {
                            const section: BuilderSection = {
                                key: null,
                                system: false,
                                title: NO_TEXTS,
                                note: null,
                                fields: [],
                            };
                            setSections([...sections, section]);
                            setOpen(section);
                        }}
                    >
                        <Plus className="size-4" aria-hidden="true" />
                        {t('admissionSetup.addPartOfForm')}
                    </Button>
                    {saveBar}
                </div>
            )}
        </div>
    );
}

function MoveButtons({
    name,
    first,
    last,
    onMove,
}: {
    name: string;
    first: boolean;
    last: boolean;
    onMove: (step: 1 | -1) => void;
}) {
    const { t } = useI18n();

    return (
        <>
            <Button
                type="button"
                size="sm"
                variant="outline"
                disabled={first}
                aria-label={t('admissionSetup.moveUp', { name })}
                onClick={() => onMove(-1)}
            >
                <ArrowUp className="size-4" aria-hidden="true" />
            </Button>
            <Button
                type="button"
                size="sm"
                variant="outline"
                disabled={last}
                aria-label={t('admissionSetup.moveDown', { name })}
                onClick={() => onMove(1)}
            >
                <ArrowDown className="size-4" aria-hidden="true" />
            </Button>
        </>
    );
}

function FieldEditor({
    field,
    types,
    sections,
    at,
    onChange,
    onSendTo,
    onRemove,
}: {
    field: BuilderField;
    types: string[];
    sections: string[];
    at: number;
    onChange: (change: Partial<BuilderField>) => void;
    onSendTo: (section: number) => void;
    onRemove?: () => void;
}) {
    const { t } = useI18n();
    const hasChoices =
        !field.system && ['select', 'radio', 'checkbox'].includes(field.type);
    const hasLimits =
        !field.system && ['text', 'textarea', 'number'].includes(field.type);
    const choices = field.options ?? [];

    return (
        <div className="mt-2 grid gap-3 rounded-lg border border-border p-3">
            <ThreeTexts
                label={t('admissionSetup.question')}
                hint={
                    field.system
                        ? t('admissionSetup.emptyIsStandard')
                        : undefined
                }
                max={200}
                value={field.label}
                onChange={(label) => onChange({ label })}
            />
            <ThreeTexts
                label={t('admissionSetup.help')}
                max={300}
                value={field.help}
                onChange={(help) => onChange({ help })}
            />
            <div className="grid gap-3 sm:grid-cols-2">
                {!field.system && (
                    <Field
                        label={t('admissionSetup.answerKind')}
                        hint={
                            field.key !== null
                                ? t('admissionSetup.kindFixed')
                                : undefined
                        }
                    >
                        <select
                            className={inputClass}
                            disabled={field.key !== null}
                            value={field.type}
                            onChange={(event) =>
                                onChange({
                                    type: event.target.value,
                                    options: [],
                                    min: null,
                                    max: null,
                                    ...(event.target.value === 'file'
                                        ? { kinds: KINDS, max_kb: 5120 }
                                        : {}),
                                })
                            }
                        >
                            {types.map((type) => (
                                <option key={type} value={type}>
                                    {t(
                                        `admissionSetup.type.${type}` as TranslationKey,
                                    )}
                                </option>
                            ))}
                        </select>
                    </Field>
                )}
                <Field label={t('admissionSetup.inPart')}>
                    <select
                        className={inputClass}
                        value={at}
                        onChange={(event) =>
                            onSendTo(Number(event.target.value))
                        }
                    >
                        {sections.map((name, index) => (
                            <option key={index} value={index}>
                                {name}
                            </option>
                        ))}
                    </select>
                </Field>
                {hasLimits &&
                    (['min', 'max'] as const).map((key) => (
                        <Field
                            key={key}
                            label={t(
                                `admissionSetup.${key}${field.type === 'number' ? 'Number' : 'Letters'}`,
                            )}
                        >
                            <input
                                type="number"
                                className={inputClass}
                                value={field[key] ?? ''}
                                onChange={(event) =>
                                    onChange({
                                        [key]:
                                            event.target.value === ''
                                                ? null
                                                : Number(event.target.value),
                                    })
                                }
                            />
                        </Field>
                    ))}
                {field.type === 'file' && (
                    <>
                        <fieldset>
                            <legend className="text-sm font-medium">
                                {t('admissionSettings.allowedFileTypes')}
                            </legend>
                            <div className="flex flex-wrap gap-x-4">
                                {KINDS.map((kind) => (
                                    <Check
                                        key={kind}
                                        label={kind.toUpperCase()}
                                        checked={(field.kinds ?? []).includes(
                                            kind,
                                        )}
                                        onChange={(on) =>
                                            onChange({
                                                kinds: KINDS.filter((one) =>
                                                    one === kind
                                                        ? on
                                                        : field.kinds?.includes(
                                                              one,
                                                          ),
                                                ),
                                            })
                                        }
                                    />
                                ))}
                            </div>
                        </fieldset>
                        <Field label={t('admissionSettings.maximumSizeKb')}>
                            <input
                                type="number"
                                min={100}
                                max={10240}
                                className={inputClass}
                                value={field.max_kb ?? 5120}
                                onChange={(event) =>
                                    onChange({
                                        max_kb: Number(event.target.value),
                                    })
                                }
                            />
                        </Field>
                    </>
                )}
            </div>
            {hasChoices && (
                <div className="grid gap-2">
                    <p className="text-sm font-medium">
                        {t('admissionSetup.choices')}
                    </p>
                    {field.type === 'checkbox' && (
                        <p className="text-xs text-muted-foreground">
                            {t('admissionSetup.checkboxHint')}
                        </p>
                    )}
                    {choices.map((choice, index) => (
                        <div
                            key={choice.value ?? `new-${index}`}
                            className="flex items-end gap-2"
                        >
                            <div className="min-w-0 flex-1">
                                <ThreeTexts
                                    label={t('admissionSetup.choice', {
                                        number: index + 1,
                                    })}
                                    max={120}
                                    value={choice.label}
                                    onChange={(label) =>
                                        onChange({
                                            options: choices.map((one, i) =>
                                                i === index
                                                    ? { ...one, label }
                                                    : one,
                                            ),
                                        })
                                    }
                                />
                            </div>
                            <Button
                                type="button"
                                size="icon"
                                variant="outline"
                                aria-label={t('admissionSetup.removeChoice', {
                                    number: index + 1,
                                })}
                                onClick={() =>
                                    onChange({
                                        options: choices.filter(
                                            (_, i) => i !== index,
                                        ),
                                    })
                                }
                            >
                                <Trash2 className="size-4" aria-hidden="true" />
                            </Button>
                        </div>
                    ))}
                    {choices.length < 60 && (
                        <div>
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={() =>
                                    onChange({
                                        options: [
                                            ...choices,
                                            { value: null, label: NO_TEXTS },
                                        ],
                                    })
                                }
                            >
                                <Plus className="size-4" aria-hidden="true" />
                                {t('admissionSetup.addChoice')}
                            </Button>
                        </div>
                    )}
                </div>
            )}
            {onRemove && (
                <div className="flex flex-wrap items-center gap-3">
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        className="text-destructive"
                        onClick={onRemove}
                    >
                        <Trash2 className="size-4" aria-hidden="true" />
                        {t('admissionSetup.removeQuestion')}
                    </Button>
                    {field.key !== null && (
                        <span className="text-xs text-muted-foreground">
                            {t('admissionSetup.removeQuestionHint')}
                        </span>
                    )}
                </div>
            )}
        </div>
    );
}

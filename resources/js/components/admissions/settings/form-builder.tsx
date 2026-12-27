import {
    ArrowDown,
    ArrowUp,
    ChevronDown,
    ExternalLink,
    Pencil,
    Plus,
    Trash2,
} from 'lucide-react';
import { use, useState } from 'react';
import { Field, formatDateTime } from '@/components/classwork/shared';
import { cardClass, inputClass } from '@/components/exams/shared';
import { Button } from '@/components/ui/button';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import { form as saveForm } from '@/routes/admin/admission-settings';
import {
    Check,
    NO_TEXTS,
    SaveBar,
    SettingsPage,
    SizeSelect,
    ThreeTexts,
    useEdited,
    useSend,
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
    seenAt,
}: {
    saved: SavedForm;
    types: string[];
    /** Where families see the form, while it is open. */
    seenAt: string | null;
}) {
    const { t, n, locale } = useI18n();
    const { canEdit } = use(SettingsPage);
    const {
        values: sections,
        setValues: setSections,
        changed,
        undo,
        take,
    } = useEdited('form', saved.sections);
    const { processing, errors, clear, send } = useSend();
    const [open, setOpen] = useState<BuilderField | BuilderSection | null>(
        null,
    );
    /** Folded parts, by key. A new part has no key yet and stays open. */
    const [folded, setFolded] = useState<(string | null)[]>(() =>
        saved.sections.slice(1).map((section) => section.key),
    );
    const unfold = (key: string | null) =>
        setFolded((now) => now.filter((one) => one !== key));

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
        unfold(sections[to].key);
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
        send(
            'put',
            saveForm.url(),
            { sections } as unknown as Payload,
            // The saved form has the keys of new questions.
            (props) => take((props.form as SavedForm).sections),
        );

    return (
        <div className="grid gap-4">
            <div className="flex flex-wrap items-center justify-between gap-3 text-sm text-muted-foreground">
                <p>
                    {saved.version !== null && saved.saved_at
                        ? t('admissionSetup.version', {
                              version: n(saved.version),
                              time: formatDateTime(saved.saved_at, locale),
                          })
                        : t('admissionSetup.standardForm')}
                </p>
                {seenAt && (
                    <Button asChild size="sm" variant="outline">
                        <a href={seenAt} target="_blank" rel="noopener">
                            <ExternalLink aria-hidden="true" />
                            {t('admissionSetup.seeForm')}
                        </a>
                    </Button>
                )}
            </div>
            {sections.map((section, at) => {
                const shut =
                    section.key !== null && folded.includes(section.key);
                const asked = section.fields.filter(
                    (field) => field.visibility !== 'hidden',
                );

                return (
                    <section
                        key={section.key ?? `new-${at}`}
                        className={cardClass}
                        aria-label={sectionName(section)}
                    >
                        <div className="flex flex-wrap items-center gap-2">
                            <button
                                type="button"
                                aria-expanded={!shut}
                                disabled={section.key === null}
                                onClick={() =>
                                    shut
                                        ? unfold(section.key)
                                        : setFolded([...folded, section.key])
                                }
                                className="flex min-h-10 min-w-0 flex-1 basis-32 items-center gap-2 rounded-lg text-start outline-none focus-visible:ring-2 focus-visible:ring-ring/40"
                            >
                                <ChevronDown
                                    aria-hidden="true"
                                    className={`size-4 shrink-0 text-muted-foreground transition-transform ${shut ? '-rotate-90 rtl:rotate-90' : ''}`}
                                />
                                <span className="min-w-0">
                                    <span className="block font-semibold break-words">
                                        {sectionName(section)}
                                    </span>
                                    <span className="block text-xs text-muted-foreground">
                                        {[
                                            t('admissionSetup.now.questions', {
                                                count: n(asked.length),
                                            }),
                                            t('admissionSetup.now.required', {
                                                count: n(
                                                    asked.filter(
                                                        (field) =>
                                                            field.required,
                                                    ).length,
                                                ),
                                            }),
                                        ]
                                            .map(isolate)
                                            .join(' · ')}
                                    </span>
                                </span>
                            </button>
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
                                    <EditButton
                                        name={sectionName(section)}
                                        open={open === section}
                                        onClick={() => {
                                            unfold(section.key);
                                            setOpen(
                                                open === section
                                                    ? null
                                                    : section,
                                            );
                                        }}
                                    />
                                    {!section.system &&
                                        section.fields.length === 0 && (
                                            <Button
                                                type="button"
                                                size="icon"
                                                variant="ghost"
                                                className="size-10 text-danger-ink hover:bg-danger-soft hover:text-danger-ink"
                                                aria-label={`${t('admissionSetup.remove')}: ${sectionName(section)}`}
                                                onClick={() =>
                                                    setSections(
                                                        sections.filter(
                                                            (one) =>
                                                                one !== section,
                                                        ),
                                                    )
                                                }
                                            >
                                                <Trash2 aria-hidden="true" />
                                            </Button>
                                        )}
                                </div>
                            )}
                        </div>
                        <div hidden={shut}>
                            {open === section && (
                                <div className="mt-3 grid gap-4 rounded-xl border border-border bg-subtle/50 p-3">
                                    <ThreeTexts
                                        label={t('admissionSetup.partTitle')}
                                        hint={
                                            section.system
                                                ? t(
                                                      'admissionSetup.emptyIsStandard',
                                                  )
                                                : undefined
                                        }
                                        max={120}
                                        value={section.title}
                                        onChange={(title) =>
                                            setSection(at, { title })
                                        }
                                    />
                                    <ThreeTexts
                                        label={t('admissionSetup.partNote')}
                                        max={500}
                                        value={section.note}
                                        onChange={(note) =>
                                            setSection(at, { note })
                                        }
                                    />
                                </div>
                            )}
                            <ul className="mt-3 divide-y divide-border border-t border-border">
                                {section.fields.map((field, index) => (
                                    <li
                                        key={field.key ?? `new-${index}`}
                                        className="py-2.5"
                                    >
                                        <div className="flex flex-wrap items-center gap-x-3 gap-y-2">
                                            <div
                                                className={`min-w-0 flex-1 basis-32 ${field.visibility === 'hidden' ? 'text-muted-foreground' : ''}`}
                                            >
                                                <p className="font-medium break-words">
                                                    {fieldName(field)}
                                                    {field.required && (
                                                        <span
                                                            aria-hidden="true"
                                                            className="text-destructive"
                                                        >
                                                            {' *'}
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
                                                <div className="flex items-center gap-3 max-sm:order-last max-sm:w-full">
                                                    <select
                                                        aria-label={t(
                                                            'admissionSetup.whoSees',
                                                            {
                                                                name: fieldName(
                                                                    field,
                                                                ),
                                                            },
                                                        )}
                                                        disabled={
                                                            !canEdit ||
                                                            processing
                                                        }
                                                        className={`${inputClass} min-w-0 max-sm:flex-1 sm:w-44`}
                                                        value={field.visibility}
                                                        onChange={(event) =>
                                                            setField(
                                                                at,
                                                                index,
                                                                {
                                                                    visibility:
                                                                        event
                                                                            .target
                                                                            .value as Visibility,
                                                                },
                                                            )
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
                                                    <span className="sm:w-24">
                                                        {field.type !==
                                                            'yesno' && (
                                                            <label className="flex min-h-10 items-center gap-2 text-sm">
                                                                <input
                                                                    type="checkbox"
                                                                    className="size-4.5 shrink-0 accent-brand"
                                                                    disabled={
                                                                        !canEdit ||
                                                                        processing ||
                                                                        field.visibility ===
                                                                            'hidden'
                                                                    }
                                                                    checked={
                                                                        field.required
                                                                    }
                                                                    onChange={(
                                                                        event,
                                                                    ) =>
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
                                                                    {fieldName(
                                                                        field,
                                                                    )}
                                                                </span>
                                                            </label>
                                                        )}
                                                    </span>
                                                </div>
                                            )}
                                            {canEdit && (
                                                <div className="flex shrink-0 gap-1">
                                                    <MoveButtons
                                                        name={fieldName(field)}
                                                        first={index === 0}
                                                        last={
                                                            index ===
                                                            section.fields
                                                                .length -
                                                                1
                                                        }
                                                        onMove={(step) =>
                                                            setSection(at, {
                                                                fields: move(
                                                                    section.fields,
                                                                    index,
                                                                    index +
                                                                        step,
                                                                ),
                                                            })
                                                        }
                                                    />
                                                    <EditButton
                                                        name={fieldName(field)}
                                                        open={open === field}
                                                        onClick={() =>
                                                            setOpen(
                                                                open === field
                                                                    ? null
                                                                    : field,
                                                            )
                                                        }
                                                    />
                                                </div>
                                            )}
                                        </div>
                                        {open === field && (
                                            <FieldEditor
                                                field={field}
                                                types={types}
                                                sections={sections.map(
                                                    sectionName,
                                                )}
                                                at={at}
                                                onChange={(change) =>
                                                    setField(at, index, change)
                                                }
                                                onSendTo={(to) =>
                                                    sendTo(at, index, to)
                                                }
                                                onRemove={
                                                    field.system
                                                        ? undefined
                                                        : () => {
                                                              setOpen(null);
                                                              setSection(at, {
                                                                  fields: section.fields.filter(
                                                                      (one) =>
                                                                          one !==
                                                                          field,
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
                                    variant="outline"
                                    className="mt-3"
                                    onClick={() => add(at)}
                                >
                                    <Plus aria-hidden="true" />
                                    {t('admissionSetup.addQuestion')}
                                </Button>
                            )}
                        </div>
                    </section>
                );
            })}
            {canEdit && (
                <>
                    <div>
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
                            <Plus aria-hidden="true" />
                            {t('admissionSetup.addPartOfForm')}
                        </Button>
                    </div>
                    <SaveBar
                        changed={changed}
                        processing={processing}
                        problem={errors.form ?? Object.values(errors)[0]}
                        label={t('admissionSetup.saveForm')}
                        onUndo={() => {
                            undo();
                            clear();
                            setOpen(null);
                        }}
                        onSave={save}
                    />
                </>
            )}
        </div>
    );
}

function EditButton({
    name,
    open,
    onClick,
}: {
    name: string;
    open: boolean;
    onClick: () => void;
}) {
    const { t } = useI18n();

    return (
        <Button
            type="button"
            size="icon"
            variant="ghost"
            className={`size-10 ${open ? 'bg-subtle' : ''}`}
            aria-expanded={open}
            aria-label={t('common.editName', { name })}
            onClick={onClick}
        >
            <Pencil aria-hidden="true" />
        </Button>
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
                size="icon"
                variant="ghost"
                className="size-10"
                disabled={first}
                aria-label={t('admissionSetup.moveUp', { name })}
                onClick={() => onMove(-1)}
            >
                <ArrowUp aria-hidden="true" />
            </Button>
            <Button
                type="button"
                size="icon"
                variant="ghost"
                className="size-10"
                disabled={last}
                aria-label={t('admissionSetup.moveDown', { name })}
                onClick={() => onMove(1)}
            >
                <ArrowDown aria-hidden="true" />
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
        <div className="mt-2 grid gap-4 rounded-xl border border-border bg-subtle/50 p-3">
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
                        <Field label={t('admissionSetup.largestFile')}>
                            <SizeSelect
                                value={field.max_kb ?? 5120}
                                onChange={(max_kb) => onChange({ max_kb })}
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

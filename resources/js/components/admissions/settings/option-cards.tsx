import {
    ChevronDown,
    ClipboardCheck,
    FileCheck,
    MessagesSquare,
    Plus,
    Trash2,
    Wallet,
} from 'lucide-react';
import { use, useId, useState, type ReactNode } from 'react';
import { FormSection } from '@/components/academics/form';
import { isolate } from '@/components/admissions/isolate';
import { Field, type Option } from '@/components/classwork/shared';
import { inputClass } from '@/components/exams/shared';
import { Button } from '@/components/ui/button';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import type { CatalogItem } from './catalogs';
import type { Template } from './tests';
import {
    Check,
    LANGUAGES,
    NO_TEXTS,
    Notice,
    OptionForm,
    SettingsPage,
    ThreeTexts,
    type Texts,
} from './shared';

export type Options = {
    general: {
        session_ids: number[];
        branch_ids: number[];
        department_ids: number[];
        min_age: number | null;
        max_age: number | null;
        rules: Texts;
    };
    online: {
        opens_on: string | null;
        closes_on: string | null;
        max_applications: number | null;
        documents_required: boolean;
        instructions: Texts;
        closed_message: Texts;
        declarations: { key: string | null; text: Texts }[];
    };
    numbers: {
        application_prefix: string;
        student_prefix: string | null;
        student_digits: number;
    };
    steps: Record<
        | 'documents_required'
        | 'assessment_required'
        | 'interview_required'
        | 'fee_required',
        boolean
    >;
    assessment: { place: string | null; instructions: Texts };
    interview: { place: string | null; instructions: Texts };
    messages: {
        channels: string[];
        events: Record<string, { enabled: boolean; text: Texts }>;
    };
};

/** What student numbers start with when no prefix is chosen, and the year of the current session. */
export type Numbering = { prefix: string; year: string };

const numberOrNull = (value: string) => (value === '' ? null : Number(value));

/** How the next admission number looks with these choices. */
export const exampleNumber = (
    values: Options['numbers'],
    { prefix, year }: Numbering,
) =>
    `${(values.student_prefix || prefix).toUpperCase()}-${year}-${'1'.padStart(values.student_digits || 3, '0')}`;

/** Everything, or only what is ticked. The server keeps "everything" as an empty list. */
function AllOrSome({
    label,
    all,
    items,
    chosen,
    onChange,
}: {
    label: string;
    all: string;
    items: { id: number; name: string; note?: string }[];
    chosen: number[];
    onChange: (chosen: number[]) => void;
}) {
    const { t } = useI18n();
    const name = useId();
    const [picking, setPicking] = useState(false);
    const some = picking || chosen.length > 0;

    return (
        <fieldset className="col-span-full min-w-0">
            <legend className="mb-1.5 text-sm font-medium">{label}</legend>
            <div className="flex flex-wrap gap-2">
                {[false, true].map((value) => (
                    <label
                        key={String(value)}
                        className={`inline-flex min-h-10 cursor-pointer items-center gap-2 rounded-xl border px-3.5 py-1.5 text-sm font-medium has-focus-visible:ring-2 has-focus-visible:ring-ring/40 has-disabled:cursor-default ${value === some ? 'border-brand-ink bg-subtle' : 'border-border hover:bg-subtle'}`}
                    >
                        <input
                            type="radio"
                            name={name}
                            className="size-4 shrink-0 accent-brand"
                            checked={value === some}
                            onChange={() => {
                                setPicking(value);
                                if (!value) onChange([]);
                            }}
                        />
                        {value ? t('admissionSetup.onlyThese') : all}
                    </label>
                ))}
            </div>
            {some && (
                <div className="mt-2 grid gap-x-4 rounded-xl border border-border px-3 py-1 sm:grid-cols-2">
                    {items.map((item) => (
                        <Check
                            key={item.id}
                            label={<bdi>{item.name}</bdi>}
                            hint={item.note}
                            checked={chosen.includes(item.id)}
                            onChange={(on) =>
                                onChange(
                                    on
                                        ? [...chosen, item.id]
                                        : chosen.filter((id) => id !== item.id),
                                )
                            }
                        />
                    ))}
                </div>
            )}
            {some && chosen.length === 0 && (
                <p role="status" className="mt-1.5 text-xs text-warning-ink">
                    {t('admissionSetup.noneChosen')}
                </p>
            )}
        </fieldset>
    );
}

export function GeneralForm({
    options,
    sessions,
    branches,
    departments,
}: {
    options: Options['general'];
    sessions: { id: number; name: string; current: boolean; open: boolean }[];
    branches: Option[];
    departments: CatalogItem[];
}) {
    const { t } = useI18n();
    const offered = departments.filter((item) => item.is_active);
    const current = sessions.find((session) => session.current);

    return (
        <OptionForm section="general" start={options}>
            {(values, set, errors) => (
                <>
                    {(sessions.length > 0 ||
                        branches.length > 1 ||
                        offered.length > 0) && (
                        <FormSection
                            title={t('admissionSetup.offer')}
                            hint={t('admissionSetup.offerHint')}
                        >
                            {sessions.length > 0 && (
                                <AllOrSome
                                    label={t('admissionSetup.sessions')}
                                    all={[
                                        t('admissionSetup.currentSession'),
                                        current && isolate(current.name),
                                    ]
                                        .filter(Boolean)
                                        .join(': ')}
                                    items={sessions.map((session) => ({
                                        ...session,
                                        note: [
                                            session.current &&
                                                t(
                                                    'admissionSetup.currentSession',
                                                ),
                                            !session.open &&
                                                t(
                                                    'admissionSetup.sessionClosed',
                                                ),
                                        ]
                                            .filter(Boolean)
                                            .map(isolate)
                                            .join(' · '),
                                    }))}
                                    chosen={values.session_ids}
                                    onChange={(session_ids) =>
                                        set({ session_ids })
                                    }
                                />
                            )}
                            {branches.length > 1 && (
                                <AllOrSome
                                    label={t('admissionSetup.branches')}
                                    all={t('admissionSetup.allBranches')}
                                    items={branches}
                                    chosen={values.branch_ids}
                                    onChange={(branch_ids) =>
                                        set({ branch_ids })
                                    }
                                />
                            )}
                            {offered.length > 0 && (
                                <AllOrSome
                                    label={t('admissionSetup.departments')}
                                    all={t('admissionSetup.allDepartments')}
                                    items={offered.map((item) => ({
                                        id: item.id,
                                        name: item.label,
                                    }))}
                                    chosen={values.department_ids}
                                    onChange={(department_ids) =>
                                        set({ department_ids })
                                    }
                                />
                            )}
                        </FormSection>
                    )}
                    <FormSection
                        title={t('admissionSetup.age')}
                        hint={t('admissionSetup.ageHint')}
                    >
                        {(['min_age', 'max_age'] as const).map((key) => (
                            <Field
                                key={key}
                                label={t(`admissionSetup.${key}`)}
                                error={errors[key]}
                            >
                                <input
                                    type="number"
                                    inputMode="numeric"
                                    min={2}
                                    max={99}
                                    className={inputClass}
                                    aria-invalid={Boolean(errors[key])}
                                    value={values[key] ?? ''}
                                    onChange={(event) =>
                                        set({
                                            [key]: numberOrNull(
                                                event.target.value,
                                            ),
                                        })
                                    }
                                />
                            </Field>
                        ))}
                    </FormSection>
                    <FormSection title={t('admissionSetup.rules')}>
                        <ThreeTexts
                            long
                            name="rules"
                            errors={errors}
                            max={3000}
                            label={t('admissionSetup.rulesText')}
                            hint={t('admissionSetup.rulesHint')}
                            value={values.rules}
                            onChange={(rules) => set({ rules })}
                        />
                    </FormSection>
                </>
            )}
        </OptionForm>
    );
}

export function OnlineForm({
    options,
    received,
}: {
    options: Options['online'];
    received: number;
}) {
    const { t, n } = useI18n();
    const { canEdit } = use(SettingsPage);

    return (
        <OptionForm section="online" start={options}>
            {(values, set, errors) => (
                <>
                    <FormSection
                        title={t('admissionSetup.when')}
                        hint={t('admissionSetup.onlineHint')}
                    >
                        {(['opens_on', 'closes_on'] as const).map((key) => (
                            <Field
                                key={key}
                                label={t(`admissionSetup.${key}`)}
                                error={errors[key]}
                                hint={t('admissionSetup.dayHint')}
                            >
                                <input
                                    type="date"
                                    className={inputClass}
                                    aria-invalid={Boolean(errors[key])}
                                    value={values[key] ?? ''}
                                    onChange={(event) =>
                                        set({
                                            [key]: event.target.value || null,
                                        })
                                    }
                                />
                            </Field>
                        ))}
                        <Field
                            label={t('admissionSetup.max_applications')}
                            error={errors.max_applications}
                            hint={t('admissionSetup.maxHint', {
                                total: n(received),
                            })}
                        >
                            <input
                                type="number"
                                inputMode="numeric"
                                min={1}
                                className={inputClass}
                                aria-invalid={Boolean(errors.max_applications)}
                                value={values.max_applications ?? ''}
                                onChange={(event) =>
                                    set({
                                        max_applications: numberOrNull(
                                            event.target.value,
                                        ),
                                    })
                                }
                            />
                        </Field>
                        <div className="col-span-full">
                            <Check
                                label={t('admissionSetup.papersOnline')}
                                hint={t('admissionSetup.papersOnlineHint')}
                                checked={values.documents_required}
                                onChange={(documents_required) =>
                                    set({ documents_required })
                                }
                            />
                        </div>
                    </FormSection>
                    <FormSection title={t('admissionSetup.websiteTexts')}>
                        <ThreeTexts
                            long
                            name="instructions"
                            errors={errors}
                            max={3000}
                            label={t('admissionSetup.instructions')}
                            hint={t('admissionSetup.instructionsHint')}
                            value={values.instructions}
                            onChange={(instructions) => set({ instructions })}
                        />
                        <ThreeTexts
                            long
                            name="closed_message"
                            errors={errors}
                            max={1000}
                            label={t('admissionSetup.closedMessage')}
                            hint={t('admissionSetup.closedMessageHint')}
                            value={values.closed_message}
                            onChange={(closed_message) =>
                                set({ closed_message })
                            }
                        />
                    </FormSection>
                    <FormSection
                        title={t('admissionSetup.declarations')}
                        hint={t('admissionSetup.declarationsHint')}
                    >
                        {values.declarations.length === 0 && (
                            <p className="col-span-full text-sm text-muted-foreground">
                                {t('admissionSetup.noDeclarations')}
                            </p>
                        )}
                        {values.declarations.map((item, index) => (
                            <div
                                key={index}
                                className="col-span-full rounded-xl border border-border p-3"
                            >
                                <ThreeTexts
                                    long
                                    name={`declarations.${index}.text`}
                                    errors={errors}
                                    max={1000}
                                    label={t('admissionSetup.declaration', {
                                        number: n(index + 1),
                                    })}
                                    value={item.text}
                                    onChange={(text) =>
                                        set({
                                            declarations:
                                                values.declarations.map(
                                                    (one, at) =>
                                                        at === index
                                                            ? { ...one, text }
                                                            : one,
                                                ),
                                        })
                                    }
                                />
                                {canEdit && (
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        className="mt-2 text-destructive"
                                        aria-label={`${t('admissionSetup.remove')}: ${t('admissionSetup.declaration', { number: n(index + 1) })}`}
                                        onClick={() =>
                                            set({
                                                declarations:
                                                    values.declarations.filter(
                                                        (_, at) => at !== index,
                                                    ),
                                            })
                                        }
                                    >
                                        <Trash2 aria-hidden="true" />
                                        {t('admissionSetup.remove')}
                                    </Button>
                                )}
                            </div>
                        ))}
                        {canEdit && values.declarations.length < 10 && (
                            <div className="col-span-full">
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    onClick={() =>
                                        set({
                                            declarations: [
                                                ...values.declarations,
                                                { key: null, text: NO_TEXTS },
                                            ],
                                        })
                                    }
                                >
                                    <Plus aria-hidden="true" />
                                    {t('admissionSetup.addDeclaration')}
                                </Button>
                            </div>
                        )}
                    </FormSection>
                </>
            )}
        </OptionForm>
    );
}

function Example({ number }: { number: string }) {
    const { t } = useI18n();

    return (
        <p className="col-span-full rounded-xl bg-subtle px-3 py-2.5 text-sm">
            <span className="text-muted-foreground">
                {t('admissionSetup.looksLike')}
            </span>{' '}
            <bdi dir="ltr" className="font-mono text-base font-semibold">
                {number}
            </bdi>
        </p>
    );
}

export function NumbersForm({
    options,
    numbering,
}: {
    options: Options['numbers'];
    numbering: Numbering;
}) {
    const { t, n } = useI18n();
    const year = String(new Date().getFullYear());

    return (
        <OptionForm section="numbers" start={options}>
            {(values, set, errors) => (
                <>
                    <FormSection
                        title={t('admissionSetup.studentNumbers')}
                        hint={t('admissionSetup.studentNumbersHint')}
                    >
                        <Field
                            label={t('admissionSetup.student_prefix')}
                            error={errors.student_prefix}
                            hint={t('admissionSetup.prefixHint', {
                                letters: isolate(numbering.prefix),
                            })}
                        >
                            <input
                                maxLength={6}
                                dir="ltr"
                                className={`${inputClass} uppercase placeholder:normal-case`}
                                placeholder={numbering.prefix}
                                aria-invalid={Boolean(errors.student_prefix)}
                                value={values.student_prefix ?? ''}
                                onChange={(event) =>
                                    set({
                                        student_prefix:
                                            event.target.value || null,
                                    })
                                }
                            />
                        </Field>
                        <Field
                            label={t('admissionSetup.student_digits')}
                            error={errors.student_digits}
                            hint={t('admissionSetup.digitsHint')}
                        >
                            <select
                                className={inputClass}
                                aria-invalid={Boolean(errors.student_digits)}
                                value={values.student_digits}
                                onChange={(event) =>
                                    set({
                                        student_digits: Number(
                                            event.target.value,
                                        ),
                                    })
                                }
                            >
                                {[3, 4, 5, 6].map((digits) => (
                                    <option key={digits} value={digits}>
                                        {n(digits)}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <Example number={exampleNumber(values, numbering)} />
                    </FormSection>
                    <FormSection
                        title={t('admissionSetup.applicationNumbers')}
                        hint={t('admissionSetup.applicationNumbersHint')}
                    >
                        <Field
                            label={t('admissionSetup.application_prefix')}
                            error={errors.application_prefix}
                        >
                            <input
                                required
                                maxLength={5}
                                dir="ltr"
                                className={`${inputClass} uppercase`}
                                aria-invalid={Boolean(
                                    errors.application_prefix,
                                )}
                                value={values.application_prefix}
                                onChange={(event) =>
                                    set({
                                        application_prefix: event.target.value,
                                    })
                                }
                            />
                        </Field>
                        <Example
                            number={`${values.application_prefix.toUpperCase()}${year.slice(2)}-7K3M9Q`}
                        />
                    </FormSection>
                </>
            )}
        </OptionForm>
    );
}

export function StepsForm({
    options,
    papers,
    templates,
    onOpen,
}: {
    options: Options['steps'];
    papers: CatalogItem[];
    templates: Template[];
    onOpen: (part: 'documents' | 'tests') => void;
}) {
    const { t } = useI18n();
    const steps = [
        { key: 'documents_required', icon: FileCheck },
        { key: 'assessment_required', icon: ClipboardCheck },
        { key: 'interview_required', icon: MessagesSquare },
        { key: 'fee_required', icon: Wallet },
    ] as const;
    /** A step that is required although nothing for it was set up. */
    const gap = {
        documents_required: !papers.some(
            (paper) => paper.is_active && paper.is_required,
        ) && {
            text: t('admissionSetup.noRequiredPaper'),
            part: 'documents' as const,
        },
        assessment_required: !templates.some((one) => one.is_active) && {
            text: t('admissionSetup.noTestForStep'),
            part: 'tests' as const,
        },
        interview_required: false as const,
        fee_required: false as const,
    };

    return (
        <OptionForm section="steps" start={options}>
            {(values, set) => (
                <FormSection title={t('admissionSetup.steps')}>
                    <ol className="col-span-full divide-y divide-border">
                        {steps.map(({ key, icon: Icon }) => {
                            const missing = values[key] && gap[key];

                            return (
                                <li key={key} className="py-1.5">
                                    <div className="flex items-start gap-3">
                                        <span className="mt-1.5 flex size-9 shrink-0 items-center justify-center rounded-lg bg-brand/10 text-brand-ink">
                                            <Icon
                                                className="size-5"
                                                aria-hidden="true"
                                            />
                                        </span>
                                        <div className="min-w-0 flex-1">
                                            <Check
                                                label={t(
                                                    `admissionSetup.step.${key}`,
                                                )}
                                                hint={t(
                                                    `admissionSetup.stepOff.${key}`,
                                                )}
                                                checked={values[key]}
                                                onChange={(on) =>
                                                    set({ [key]: on })
                                                }
                                            />
                                        </div>
                                    </div>
                                    {missing && (
                                        <div className="mb-2 sm:ms-12">
                                            <Notice>
                                                {missing.text}{' '}
                                                <button
                                                    type="button"
                                                    className="font-medium underline underline-offset-4"
                                                    onClick={() =>
                                                        onOpen(missing.part)
                                                    }
                                                >
                                                    {t(
                                                        `admissionSetup.open.${missing.part}`,
                                                    )}
                                                </button>
                                            </Notice>
                                        </div>
                                    )}
                                </li>
                            );
                        })}
                    </ol>
                </FormSection>
            )}
        </OptionForm>
    );
}

/** Where tests or interviews are held, and what the family is told about them. */
export function MeetingForm({
    kind,
    options,
}: {
    kind: 'assessment' | 'interview';
    options: Options['assessment'];
}) {
    const { t } = useI18n();

    return (
        <OptionForm section={kind} start={options} small>
            {(values, set, errors) => (
                <FormSection
                    title={t(
                        kind === 'assessment'
                            ? 'admissionSetup.testDay'
                            : 'admissionSetup.interviewDay',
                    )}
                >
                    <Field
                        label={t('applications.place')}
                        error={errors.place}
                        hint={t('admissionSetup.placeHint')}
                        className="col-span-full"
                    >
                        <input
                            maxLength={150}
                            dir="auto"
                            className={inputClass}
                            aria-invalid={Boolean(errors.place)}
                            value={values.place ?? ''}
                            onChange={(event) =>
                                set({ place: event.target.value || null })
                            }
                        />
                    </Field>
                    <ThreeTexts
                        long
                        name="instructions"
                        errors={errors}
                        max={500}
                        label={t('admissionSetup.whatToBring')}
                        hint={t('admissionSetup.whatToBringHint')}
                        value={values.instructions}
                        onChange={(instructions) => set({ instructions })}
                    />
                </FormSection>
            )}
        </OptionForm>
    );
}

/** Opens by itself when a text in it was refused, so the message is never hidden. */
function Fold({
    title,
    refused,
    children,
}: {
    title: string;
    refused: boolean;
    children: ReactNode;
}) {
    const [open, setOpen] = useState(false);

    return (
        // Not a button: a reader who may not change the settings can open it too.
        <details
            open={open || refused}
            onToggle={(event) => setOpen(event.currentTarget.open)}
            className="group"
        >
            <summary className="inline-flex min-h-9 cursor-pointer list-none items-center gap-1 rounded-md text-sm font-medium text-brand-ink outline-none focus-visible:ring-2 focus-visible:ring-ring/40 [&::-webkit-details-marker]:hidden">
                {title}
                <ChevronDown
                    aria-hidden="true"
                    className="size-4 transition-transform group-open:rotate-180"
                />
            </summary>
            <div className="pt-1 pb-3">{children}</div>
        </details>
    );
}

export function MessagesForm({
    options,
    channels,
    words,
    standardTexts,
}: {
    options: Options['messages'];
    channels: { key: string; ready: boolean }[];
    words: string[];
    standardTexts: Record<string, Texts>;
}) {
    const { t } = useI18n();
    const { canEdit } = use(SettingsPage);

    return (
        <OptionForm section="messages" start={options}>
            {(values, set, errors) => (
                <>
                    <FormSection title={t('admissionSetup.sendBy')}>
                        {values.channels.length === 0 && (
                            <Notice>{t('admissionSetup.noChannel')}</Notice>
                        )}
                        {channels.map((channel) => (
                            <Check
                                key={channel.key}
                                label={t(
                                    `applications.channel.${channel.key}` as TranslationKey,
                                )}
                                hint={t(
                                    channel.ready
                                        ? 'admissionSetup.channelReady'
                                        : 'admissionSetup.channelNotReady',
                                )}
                                checked={values.channels.includes(channel.key)}
                                onChange={(on) =>
                                    set({
                                        channels: on
                                            ? [...values.channels, channel.key]
                                            : values.channels.filter(
                                                  (key) => key !== channel.key,
                                              ),
                                    })
                                }
                            />
                        ))}
                    </FormSection>
                    <FormSection
                        title={t('admissionSetup.whichMessages')}
                        hint={t('admissionSetup.whichMessagesHint')}
                    >
                        <ul className="col-span-full divide-y divide-border">
                            {Object.entries(values.events).map(
                                ([event, item]) => {
                                    const change = (
                                        part: Partial<typeof item>,
                                    ) =>
                                        set({
                                            events: {
                                                ...values.events,
                                                [event]: { ...item, ...part },
                                            },
                                        });
                                    const standard = standardTexts[event];
                                    const own = LANGUAGES.some(
                                        (language) =>
                                            item.text[language] !== '' &&
                                            item.text[language] !==
                                                standard[language],
                                    );

                                    return (
                                        <li key={event} className="py-1.5">
                                            <Check
                                                label={t(
                                                    `applications.event.${event}` as TranslationKey,
                                                )}
                                                checked={item.enabled}
                                                onChange={(enabled) =>
                                                    change({ enabled })
                                                }
                                            />
                                            <div className="ms-8">
                                                <Fold
                                                    title={t(
                                                        canEdit
                                                            ? 'admissionSetup.showText'
                                                            : 'admissionSetup.text',
                                                    )}
                                                    refused={LANGUAGES.some(
                                                        (language) =>
                                                            errors[
                                                                `events.${event}.text.${language}`
                                                            ],
                                                    )}
                                                >
                                                    <ThreeTexts
                                                        long
                                                        name={`events.${event}.text`}
                                                        errors={errors}
                                                        max={900}
                                                        label={t(
                                                            'admissionSetup.text',
                                                        )}
                                                        hint={t(
                                                            'admissionSetup.textHint',
                                                        )}
                                                        value={item.text}
                                                        standard={standard}
                                                        words={words}
                                                        onChange={(text) =>
                                                            change({ text })
                                                        }
                                                    />
                                                    {canEdit && own && (
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="outline"
                                                            className="mt-2"
                                                            onClick={() =>
                                                                change({
                                                                    text: standard,
                                                                })
                                                            }
                                                        >
                                                            {t(
                                                                'admissionSetup.useStandard',
                                                            )}
                                                        </Button>
                                                    )}
                                                </Fold>
                                            </div>
                                        </li>
                                    );
                                },
                            )}
                        </ul>
                    </FormSection>
                </>
            )}
        </OptionForm>
    );
}

import { Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { Field, type Option } from '@/components/classwork/shared';
import { inputClass } from '@/components/exams/shared';
import { Button } from '@/components/ui/button';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import type { CatalogItem } from './catalogs';
import {
    Check,
    LANGUAGES,
    NO_TEXTS,
    OptionCard,
    ThreeTexts,
    type Texts,
} from './shared';
import { isolate } from '@/components/admissions/isolate';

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

const numberOrNull = (value: string) => (value === '' ? null : Number(value));

/** Nothing ticked means all of them. */
function Several({
    label,
    hint,
    items,
    chosen,
    onChange,
}: {
    label: string;
    hint: string;
    items: { id: number; name: string; note?: string }[];
    chosen: number[];
    onChange: (chosen: number[]) => void;
}) {
    return (
        <fieldset className="min-w-0">
            <legend className="text-sm font-medium">{label}</legend>
            <p className="text-xs text-muted-foreground">{hint}</p>
            <div className="flex flex-wrap gap-x-6">
                {items.map((item) => (
                    <Check
                        key={item.id}
                        label={item.name}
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
        </fieldset>
    );
}

export function GeneralCard({
    options,
    sessions,
    branches,
    departments,
    canEdit,
}: {
    options: Options['general'];
    sessions: { id: number; name: string; current: boolean; open: boolean }[];
    branches: Option[];
    departments: CatalogItem[];
    canEdit: boolean;
}) {
    const { t, locale } = useI18n();

    return (
        <OptionCard
            section="general"
            title={t('admissionSetup.general')}
            start={options}
            canEdit={canEdit}
        >
            {(values, set, errors) => (
                <>
                    {sessions.length > 0 && (
                        <Several
                            label={t('admissionSetup.sessions')}
                            hint={t('admissionSetup.sessionsHint')}
                            items={sessions.map((session) => ({
                                ...session,
                                note: [
                                    session.current &&
                                        t('admissionSetup.currentSession'),
                                    !session.open &&
                                        t('admissionSetup.sessionClosed'),
                                ]
                                    .filter(Boolean)
                                    .map(isolate)
                                    .join(' · '),
                            }))}
                            chosen={values.session_ids}
                            onChange={(session_ids) => set({ session_ids })}
                        />
                    )}
                    {branches.length > 1 && (
                        <Several
                            label={t('admissionSetup.branches')}
                            hint={t('admissionSetup.allWhenNone')}
                            items={branches}
                            chosen={values.branch_ids}
                            onChange={(branch_ids) => set({ branch_ids })}
                        />
                    )}
                    {departments.length > 0 && (
                        <Several
                            label={t('admissionSetup.departments')}
                            hint={t('admissionSetup.allWhenNone')}
                            items={departments
                                .filter((item) => item.is_active)
                                .map((item) => ({
                                    id: item.id,
                                    name:
                                        (locale === 'ur'
                                            ? item.name_ur
                                            : locale === 'ar'
                                              ? item.name_ar
                                              : null) || item.name,
                                }))}
                            chosen={values.department_ids}
                            onChange={(department_ids) =>
                                set({ department_ids })
                            }
                        />
                    )}
                    <div className="grid gap-3 sm:grid-cols-2">
                        {(['min_age', 'max_age'] as const).map((key) => (
                            <Field
                                key={key}
                                label={t(`admissionSetup.${key}`)}
                                error={errors[key]}
                                hint={t('admissionSetup.ageHint')}
                            >
                                <input
                                    type="number"
                                    min={2}
                                    max={99}
                                    className={inputClass}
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
                    </div>
                    <ThreeTexts
                        long
                        name="rules"
                        max={3000}
                        label={t('admissionSetup.rules')}
                        hint={t('admissionSetup.rulesHint')}
                        value={values.rules}
                        onChange={(rules) => set({ rules })}
                    />
                </>
            )}
        </OptionCard>
    );
}

export function OnlineCard({
    options,
    received,
    canEdit,
}: {
    options: Options['online'];
    received: number;
    canEdit: boolean;
}) {
    const { t } = useI18n();

    return (
        <OptionCard
            section="online"
            title={t('admissionSetup.online')}
            hint={t('admissionSetup.onlineHint')}
            start={options}
            canEdit={canEdit}
        >
            {(values, set, errors) => (
                <>
                    <div className="grid gap-3 sm:grid-cols-3">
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
                                total: received,
                            })}
                        >
                            <input
                                type="number"
                                min={1}
                                className={inputClass}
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
                    </div>
                    <Check
                        label={t('admissionSetup.papersOnline')}
                        hint={t('admissionSetup.papersOnlineHint')}
                        checked={values.documents_required}
                        onChange={(documents_required) =>
                            set({ documents_required })
                        }
                    />
                    <ThreeTexts
                        long
                        name="instructions"
                        max={3000}
                        label={t('admissionSetup.instructions')}
                        hint={t('admissionSetup.instructionsHint')}
                        value={values.instructions}
                        onChange={(instructions) => set({ instructions })}
                    />
                    <ThreeTexts
                        long
                        name="closed_message"
                        max={1000}
                        label={t('admissionSetup.closedMessage')}
                        hint={t('admissionSetup.closedMessageHint')}
                        value={values.closed_message}
                        onChange={(closed_message) => set({ closed_message })}
                    />
                    <div className="grid gap-3">
                        <div>
                            <h3 className="text-sm font-medium">
                                {t('admissionSetup.declarations')}
                            </h3>
                            <p className="text-xs text-muted-foreground">
                                {t('admissionSetup.declarationsHint')}
                            </p>
                        </div>
                        {values.declarations.map((item, index) => (
                            <div
                                key={index}
                                className="rounded-lg border border-border p-3"
                            >
                                <ThreeTexts
                                    long
                                    name={`declarations.${index}.text`}
                                    max={1000}
                                    label={t('admissionSetup.declaration', {
                                        number: index + 1,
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
                                        onClick={() =>
                                            set({
                                                declarations:
                                                    values.declarations.filter(
                                                        (_, at) => at !== index,
                                                    ),
                                            })
                                        }
                                    >
                                        <Trash2
                                            className="size-4"
                                            aria-hidden="true"
                                        />
                                        {t('admissionSetup.remove')}
                                    </Button>
                                )}
                            </div>
                        ))}
                        {canEdit && values.declarations.length < 10 && (
                            <div>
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
                                    <Plus
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                    {t('admissionSetup.addDeclaration')}
                                </Button>
                            </div>
                        )}
                    </div>
                </>
            )}
        </OptionCard>
    );
}

export function NumbersCard({
    options,
    numbering,
    canEdit,
}: {
    options: Options['numbers'];
    /** What student numbers start with when no prefix is chosen, and the year of the current session. */
    numbering: { prefix: string; year: string };
    canEdit: boolean;
}) {
    const { t } = useI18n();
    const year = String(new Date().getFullYear());

    return (
        <OptionCard
            section="numbers"
            title={t('admissionSetup.numbers')}
            hint={t('admissionSetup.numbersHint')}
            start={options}
            canEdit={canEdit}
        >
            {(values, set, errors) => (
                <div className="grid gap-3 sm:grid-cols-3">
                    <Field
                        label={t('admissionSetup.application_prefix')}
                        error={errors.application_prefix}
                        hint={t('admissionSetup.example', {
                            number: `${values.application_prefix.toUpperCase()}${year.slice(2)}-7K3M9Q`,
                        })}
                    >
                        <input
                            required
                            maxLength={5}
                            dir="ltr"
                            className={inputClass}
                            value={values.application_prefix}
                            onChange={(event) =>
                                set({ application_prefix: event.target.value })
                            }
                        />
                    </Field>
                    <Field
                        label={t('admissionSetup.student_prefix')}
                        error={errors.student_prefix}
                        hint={t('admissionSetup.example', {
                            number: `${(values.student_prefix || numbering.prefix).toUpperCase()}-${numbering.year}-${'1'.padStart(values.student_digits || 3, '0')}`,
                        })}
                    >
                        <input
                            maxLength={6}
                            dir="ltr"
                            className={inputClass}
                            value={values.student_prefix ?? ''}
                            onChange={(event) =>
                                set({
                                    student_prefix: event.target.value || null,
                                })
                            }
                        />
                    </Field>
                    <Field
                        label={t('admissionSetup.student_digits')}
                        error={errors.student_digits}
                    >
                        <input
                            type="number"
                            required
                            min={3}
                            max={6}
                            className={inputClass}
                            value={values.student_digits || ''}
                            onChange={(event) =>
                                set({
                                    student_digits: Number(event.target.value),
                                })
                            }
                        />
                    </Field>
                </div>
            )}
        </OptionCard>
    );
}

export function StepsCard({
    options,
    canEdit,
}: {
    options: Options['steps'];
    canEdit: boolean;
}) {
    const { t } = useI18n();

    return (
        <OptionCard
            section="steps"
            title={t('admissionSetup.steps')}
            hint={t('admissionSetup.stepsHint')}
            start={options}
            canEdit={canEdit}
        >
            {(values, set) => (
                <div>
                    {(
                        [
                            'documents_required',
                            'assessment_required',
                            'interview_required',
                            'fee_required',
                        ] as const
                    ).map((key) => (
                        <Check
                            key={key}
                            label={t(`admissionSetup.step.${key}`)}
                            checked={values[key]}
                            onChange={(on) => set({ [key]: on })}
                        />
                    ))}
                </div>
            )}
        </OptionCard>
    );
}

/** Where tests or interviews are held, and what the family is told about them. */
export function MeetingCard({
    kind,
    options,
    canEdit,
}: {
    kind: 'assessment' | 'interview';
    options: Options['assessment'];
    canEdit: boolean;
}) {
    const { t } = useI18n();

    return (
        <OptionCard
            section={kind}
            title={t(
                kind === 'assessment'
                    ? 'admissionSetup.testDay'
                    : 'admissionSetup.interviewDay',
            )}
            start={options}
            canEdit={canEdit}
        >
            {(values, set, errors) => (
                <>
                    <Field
                        label={t('applications.place')}
                        error={errors.place}
                        hint={t('admissionSetup.placeHint')}
                    >
                        <input
                            maxLength={150}
                            dir="auto"
                            className={inputClass}
                            value={values.place ?? ''}
                            onChange={(event) =>
                                set({ place: event.target.value || null })
                            }
                        />
                    </Field>
                    <ThreeTexts
                        long
                        name="instructions"
                        max={500}
                        label={t('admissionSetup.whatToBring')}
                        hint={t('admissionSetup.whatToBringHint')}
                        value={values.instructions}
                        onChange={(instructions) => set({ instructions })}
                    />
                </>
            )}
        </OptionCard>
    );
}

export function MessagesCard({
    options,
    channels,
    words,
    standardTexts,
    canEdit,
}: {
    options: Options['messages'];
    channels: { key: string; ready: boolean }[];
    words: string[];
    standardTexts: Record<string, Texts>;
    canEdit: boolean;
}) {
    const { t } = useI18n();
    const [open, setOpen] = useState<string | null>(null);

    return (
        <OptionCard
            section="messages"
            title={t('admissionSetup.messages')}
            hint={t('admissionSetup.messagesHint')}
            start={options}
            canEdit={canEdit}
        >
            {(values, set, errors) => (
                <>
                    <fieldset>
                        <legend className="text-sm font-medium">
                            {t('admissionSetup.sendBy')}
                        </legend>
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
                    </fieldset>
                    <p className="text-sm">
                        {t('admissionSetup.wordsHint')}{' '}
                        <bdi dir="ltr" className="font-mono text-xs">
                            {words.map((word) => `{${word}}`).join(' ')}
                        </bdi>
                    </p>
                    <ul className="divide-y divide-border">
                        {Object.entries(values.events).map(([event, item]) => {
                            const change = (part: Partial<typeof item>) =>
                                set({
                                    events: {
                                        ...values.events,
                                        [event]: { ...item, ...part },
                                    },
                                });
                            const wrong = LANGUAGES.some(
                                (language) =>
                                    errors[`events.${event}.text.${language}`],
                            );

                            return (
                                <li key={event} className="py-2">
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <Check
                                            label={t(
                                                `applications.event.${event}` as TranslationKey,
                                            )}
                                            checked={item.enabled}
                                            onChange={(enabled) =>
                                                change({ enabled })
                                            }
                                        />
                                        <button
                                            type="button"
                                            aria-expanded={
                                                open === event || wrong
                                            }
                                            className="min-h-9 text-sm text-brand-ink underline underline-offset-4"
                                            onClick={() =>
                                                setOpen(
                                                    open === event
                                                        ? null
                                                        : event,
                                                )
                                            }
                                        >
                                            {t('admissionSetup.showText')}
                                        </button>
                                    </div>
                                    {(open === event || wrong) && (
                                        <ThreeTexts
                                            long
                                            name={`events.${event}.text`}
                                            max={900}
                                            label={t('admissionSetup.text')}
                                            hint={t('admissionSetup.textHint')}
                                            value={item.text}
                                            standard={standardTexts[event]}
                                            onChange={(text) =>
                                                change({ text })
                                            }
                                        />
                                    )}
                                </li>
                            );
                        })}
                    </ul>
                </>
            )}
        </OptionCard>
    );
}

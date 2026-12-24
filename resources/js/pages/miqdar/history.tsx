import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import { isolate } from '@/components/admissions/isolate';
import {
    EmptyCard,
    Field,
    FormButtons,
    Pager,
    useSave,
    type Paginated,
} from '@/components/classwork/shared';
import { cardClass, formatDate, inputClass } from '@/components/exams/shared';
import {
    CancelDialog,
    FormDialog,
    useErrors,
} from '@/components/finance/dialogs';
import { Pill } from '@/components/finance/shared';
import {
    AmountFields,
    DetailFields,
    KindField,
    type EntryForm,
} from '@/components/miqdar/entry-fields';
import { MiqdarFilters } from '@/components/miqdar/filters';
import { ChangeLines, MiqdarPage } from '@/components/miqdar/shared';
import type {
    Change,
    Choices,
    Entry,
    FilterValues,
} from '@/components/miqdar/types';
import { useWords } from '@/components/miqdar/words';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';

type Row = Entry & {
    kinds: string[];
    has_quality: boolean;
    first_unit: number;
    last_unit: number;
    /** An older version of the syllabus it was taught from. */
    version: number | null;
    can_change: boolean;
    changes: Change[];
};

/** Every lesson that was recorded, with its corrections. */
export default function MiqdarHistory({
    entries,
    filters,
    choices,
    kinds,
    base,
    today,
}: {
    entries: Paginated<Row>;
    filters: FilterValues & { kind: string; cancelled: string };
    choices: Choices;
    kinds: string[];
    base: string;
    today: string;
}) {
    const { t, n } = useI18n();
    const words = useWords();
    const [open, setOpen] = useState<{
        type: 'correct' | 'cancel';
        entry: Row;
    } | null>(null);

    return (
        <MiqdarPage
            base={base}
            title={t('miqdar.history')}
            hint={t('miqdar.historyHint')}
        >
            <Head title={t('miqdar.history')} />
            <MiqdarFilters
                url={`${base}/history`}
                values={filters}
                choices={choices}
                without={['status']}
                period
                more={[
                    {
                        name: 'kind',
                        label: t('miqdar.whatKind'),
                        options: kinds.map((kind) => ({
                            value: kind,
                            label: words.kind(kind),
                        })),
                    },
                    {
                        name: 'cancelled',
                        label: t('miqdar.cancelledLessons'),
                        options: [{ value: '1', label: t('miqdar.showThem') }],
                    },
                ]}
            />
            {entries.data.length === 0 ? (
                <EmptyCard>{t('miqdar.noEntries')}</EmptyCard>
            ) : (
                <>
                    <p className="text-sm text-muted-foreground">
                        {t('academics.found', { count: n(entries.total) })}
                    </p>
                    <ul className="grid gap-3">
                        {entries.data.map((entry) => (
                            <EntryCard
                                key={entry.id}
                                entry={entry}
                                onCorrect={() =>
                                    setOpen({ type: 'correct', entry })
                                }
                                onCancel={() =>
                                    setOpen({ type: 'cancel', entry })
                                }
                            />
                        ))}
                    </ul>
                    <Pager links={entries.links} />
                </>
            )}
            {open?.type === 'correct' && (
                <CorrectDialog
                    entry={open.entry}
                    base={base}
                    today={today}
                    onClose={() => setOpen(null)}
                />
            )}
            {open?.type === 'cancel' && (
                <CancelDialog
                    url={`${base}/entries/${open.entry.id}/cancel`}
                    title={t('miqdar.cancelEntry')}
                    text={t('miqdar.cancelEntryText', {
                        topic: open.entry.topic,
                    })}
                    action={t('miqdar.cancelEntry')}
                    onClose={() => setOpen(null)}
                />
            )}
        </MiqdarPage>
    );
}

function EntryCard({
    entry,
    onCorrect,
    onCancel,
}: {
    entry: Row;
    onCorrect: () => void;
    onCancel: () => void;
}) {
    const { t, n, locale } = useI18n();
    const words = useWords();
    const [open, setOpen] = useState(false);
    const facts = [
        entry.periods !== null &&
            t('miqdar.periodCount', { count: n(entry.periods) }),
        entry.minutes !== null &&
            t('miqdar.minuteCount', { count: n(entry.minutes) }),
        entry.quality && words.quality(entry.quality),
        entry.reference && isolate(entry.reference),
    ].filter(Boolean);

    return (
        <li
            className={`${cardClass} grid gap-2 text-sm ${entry.is_cancelled ? 'opacity-70' : ''}`}
        >
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="min-w-0">
                    <p className="text-xs text-muted-foreground">
                        {[
                            formatDate(entry.taught_on, locale),
                            isolate(`${entry.class} · ${entry.subject}`),
                            entry.teacher && isolate(entry.teacher),
                        ]
                            .filter(Boolean)
                            .join(' · ')}
                    </p>
                    <p
                        className={`mt-0.5 break-words ${entry.is_cancelled ? 'line-through' : ''}`}
                    >
                        <bdi className="font-semibold">{entry.topic}</bdi>
                        {' — '}
                        <bdi>{words.taught(entry)}</bdi>
                    </p>
                    <p className="mt-1 flex flex-wrap items-center gap-2">
                        <Pill tone={entry.counts ? 'good' : 'quiet'}>
                            {words.kind(entry.kind)}
                        </Pill>
                        {entry.is_cancelled && (
                            <Pill tone="bad">{t('miqdar.cancelled')}</Pill>
                        )}
                        {entry.version !== null && (
                            <Pill tone="quiet">
                                {t('miqdar.versionNumber', {
                                    number: n(entry.version),
                                })}
                            </Pill>
                        )}
                        {facts.length > 0 && (
                            <span className="text-xs text-muted-foreground">
                                {facts.join(' · ')}
                            </span>
                        )}
                    </p>
                    {entry.remarks && (
                        <p className="mt-1 break-words whitespace-pre-line">
                            <bdi>{entry.remarks}</bdi>
                        </p>
                    )}
                    {entry.void_reason && (
                        <p className="mt-1 text-xs break-words">
                            {t('miqdar.reason')}: <bdi>{entry.void_reason}</bdi>
                        </p>
                    )}
                </div>
                {entry.can_change && (
                    <div className="flex gap-2">
                        <Button size="sm" variant="outline" onClick={onCorrect}>
                            {t('miqdar.correct')}
                        </Button>
                        <Button size="sm" variant="outline" onClick={onCancel}>
                            {t('miqdar.cancelEntry')}
                        </Button>
                    </div>
                )}
            </div>
            {entry.changes.length > 0 && (
                <div>
                    <Button
                        size="sm"
                        variant="ghost"
                        aria-expanded={open}
                        onClick={() => setOpen(!open)}
                    >
                        {t('miqdar.changesCount', {
                            count: n(entry.changes.length),
                        })}
                    </Button>
                    {open && (
                        <div className="mt-2 border-s-2 border-border ps-3">
                            <ChangeLines changes={entry.changes} empty="" />
                        </div>
                    )}
                </div>
            )}
        </li>
    );
}

function CorrectDialog({
    entry,
    base,
    today,
    onClose,
}: {
    entry: Row;
    base: string;
    today: string;
    onClose: () => void;
}) {
    const { t } = useI18n();
    const words = useWords();
    const errors = useErrors();
    const { processing, options } = useSave();
    const [reason, setReason] = useState('');
    const [form, setForm] = useState<EntryForm>({
        taught_on: entry.taught_on,
        kind: entry.kind,
        from: String(entry.from ?? ''),
        to: String(entry.to ?? ''),
        part: String(entry.part ?? ''),
        periods: String(entry.periods ?? ''),
        minutes: String(entry.minutes ?? ''),
        reference: entry.reference ?? '',
        quality: entry.quality ?? '',
        remarks: entry.remarks ?? '',
    });
    const set = (change: Partial<EntryForm>) =>
        setForm((current) => ({ ...current, ...change }));

    return (
        <FormDialog
            title={t('miqdar.correctTitle')}
            text={`${entry.topic} · ${entry.class} · ${entry.subject}`}
            onClose={onClose}
            onSubmit={() =>
                router.patch(
                    `${base}/entries/${entry.id}`,
                    { ...form, reason },
                    options(onClose),
                )
            }
        >
            <Field label={t('miqdar.taughtOn')} error={errors.taught_on}>
                <input
                    type="date"
                    required
                    max={today}
                    className={inputClass}
                    value={form.taught_on}
                    onChange={(event) => set({ taught_on: event.target.value })}
                />
            </Field>
            <KindField
                form={form}
                set={set}
                errors={errors}
                kinds={entry.kinds}
            />
            <AmountFields
                form={form}
                set={set}
                errors={errors}
                range={
                    entry.from === null
                        ? null
                        : {
                              first: entry.first_unit,
                              last: entry.last_unit,
                              unit: words.unit(entry.measure, entry.unit_label),
                          }
                }
            />
            <DetailFields
                form={form}
                set={set}
                errors={errors}
                hasQuality={entry.has_quality}
            />
            <Field
                label={t('miqdar.whyCorrect')}
                error={errors.reason ?? errors.item_id}
            >
                <input
                    className={inputClass}
                    required
                    minLength={3}
                    maxLength={255}
                    dir="auto"
                    value={reason}
                    onChange={(event) => setReason(event.target.value)}
                />
            </Field>
            <FormButtons
                label={t('classwork.save')}
                processing={processing}
                onCancel={onClose}
            />
        </FormDialog>
    );
}

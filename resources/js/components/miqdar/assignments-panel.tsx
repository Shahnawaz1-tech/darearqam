import { router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import { useQuestion } from '@/components/academics/form';
import {
    Field,
    FormButtons,
    useSave,
    type Option,
} from '@/components/classwork/shared';
import { formatDate, inputClass } from '@/components/exams/shared';
import { FormDialog, useErrors } from '@/components/finance/dialogs';
import { Panel, Pill } from '@/components/finance/shared';
import { Meter, StatusPill, Title } from '@/components/miqdar/shared';
import type { TrackRow } from '@/components/miqdar/types';
import { placeName } from '@/components/miqdar/words';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';

export type Assignment = {
    id: number;
    class: string;
    section: string | null;
    subject: string;
    /** Every section has its own progress in the one syllabus. */
    by_section: boolean;
    status: 'active' | 'ended';
    ended_on: string | null;
    starts_on: string | null;
    target_on: string | null;
    has_entries: boolean;
    tracks: TrackRow[];
};
export type ClassChoice = {
    id: number;
    name: string;
    department_id: number | null;
    sections: Option[];
    subjects: Option[];
};
type Dates = { starts_on: string; target_on: string };

/** The classes that follow a syllabus, each with how far it is. */
export function AssignmentsPanel({
    assignments,
    classes,
    syllabusId,
    isOpen,
    base,
}: {
    assignments: Assignment[];
    classes: ClassChoice[];
    syllabusId: number;
    /** An archived syllabus is not given to classes. */
    isOpen: boolean;
    base: string;
}) {
    const { t, locale } = useI18n();
    const { ask, dialog } = useQuestion();
    const [adding, setAdding] = useState(false);
    const [dating, setDating] = useState<Assignment | null>(null);

    return (
        <Panel
            title={t('miqdar.followedBy')}
            hint={t('miqdar.followedByHint')}
            actions={
                isOpen &&
                classes.length > 0 && (
                    <Button size="sm" onClick={() => setAdding(true)}>
                        <Plus className="size-4" aria-hidden="true" />
                        {t('miqdar.assign')}
                    </Button>
                )
            }
        >
            {isOpen && classes.length === 0 && (
                <p className="text-sm text-muted-foreground">
                    {t('miqdar.noClasses')}
                </p>
            )}
            {assignments.length === 0 && classes.length > 0 && (
                <p className="text-sm text-muted-foreground">
                    {t('miqdar.notAssigned')}
                </p>
            )}
            <ul className="divide-y divide-border text-sm empty:hidden">
                {assignments.map((item) => (
                    <li
                        key={item.id}
                        className="grid gap-2 py-3 first:pt-0 last:pb-0"
                    >
                        <div className="flex flex-wrap items-start justify-between gap-2">
                            <div className="min-w-0">
                                <p className="font-medium break-words">
                                    <bdi>{placeName(item)}</bdi>
                                    {' · '}
                                    <bdi>{item.subject}</bdi>{' '}
                                    {item.status === 'ended' && (
                                        <Pill tone="quiet">
                                            {t('miqdar.endedOn', {
                                                date: formatDate(
                                                    item.ended_on,
                                                    locale,
                                                ),
                                            })}
                                        </Pill>
                                    )}
                                </p>
                                {(item.starts_on || item.target_on) && (
                                    <p className="text-xs text-muted-foreground">
                                        {t('miqdar.ownDates', {
                                            from: formatDate(
                                                item.starts_on,
                                                locale,
                                            ),
                                            to: formatDate(
                                                item.target_on,
                                                locale,
                                            ),
                                        })}
                                    </p>
                                )}
                            </div>
                            <div className="flex flex-wrap gap-2">
                                {item.status === 'active' ? (
                                    <>
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            onClick={() => setDating(item)}
                                        >
                                            {t('miqdar.dates')}
                                        </Button>
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            onClick={() =>
                                                ask({
                                                    title: t('miqdar.end'),
                                                    text: t(
                                                        item.has_entries
                                                            ? 'miqdar.endText'
                                                            : 'miqdar.endEmptyText',
                                                        {
                                                            class: placeName(
                                                                item,
                                                            ),
                                                            subject:
                                                                item.subject,
                                                        },
                                                    ),
                                                    action: t('miqdar.end'),
                                                    url: `${base}/assignments/${item.id}/end`,
                                                    destructive: true,
                                                })
                                            }
                                        >
                                            {t('miqdar.end')}
                                        </Button>
                                    </>
                                ) : (
                                    isOpen && (
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            onClick={() =>
                                                ask({
                                                    title: t('miqdar.reopen'),
                                                    text: t(
                                                        'miqdar.reopenText',
                                                        {
                                                            class: placeName(
                                                                item,
                                                            ),
                                                            subject:
                                                                item.subject,
                                                        },
                                                    ),
                                                    action: t('miqdar.reopen'),
                                                    url: `${base}/assignments/${item.id}/reopen`,
                                                })
                                            }
                                        >
                                            {t('miqdar.reopen')}
                                        </Button>
                                    )
                                )}
                            </div>
                        </div>
                        <ul className="grid gap-2 empty:hidden">
                            {item.tracks.map((track) => (
                                <li
                                    key={track.key}
                                    className="flex flex-wrap items-center justify-between gap-3 rounded-lg bg-muted/40 px-3 py-2"
                                >
                                    <span className="min-w-24 font-medium">
                                        <Title
                                            href={`${base}/progress/${track.assignment_id}${track.section_id ? `/${track.section_id}` : ''}`}
                                        >
                                            {track.section ?? track.class}
                                        </Title>
                                    </span>
                                    <span className="min-w-36 flex-1">
                                        <Meter
                                            percent={track.percent}
                                            planned={track.planned_percent}
                                        />
                                    </span>
                                    <StatusPill status={track.status} />
                                </li>
                            ))}
                        </ul>
                    </li>
                ))}
            </ul>
            {adding && (
                <AssignDialog
                    classes={classes}
                    url={`${base}/syllabi/${syllabusId}/classes`}
                    onClose={() => setAdding(false)}
                />
            )}
            {dating && (
                <DatesDialog
                    item={dating}
                    url={`${base}/assignments/${dating.id}`}
                    onClose={() => setDating(null)}
                />
            )}
            {dialog}
        </Panel>
    );
}

function DateFields({
    form,
    set,
    errors,
}: {
    form: Dates;
    set: (change: Partial<Dates>) => void;
    errors: Record<string, string>;
}) {
    const { t } = useI18n();

    return (
        <>
            <div className="grid gap-3 sm:grid-cols-2">
                <Field label={t('miqdar.startsOn')} error={errors.starts_on}>
                    <input
                        type="date"
                        className={inputClass}
                        value={form.starts_on}
                        onChange={(event) =>
                            set({ starts_on: event.target.value })
                        }
                    />
                </Field>
                <Field label={t('miqdar.targetOn')} error={errors.target_on}>
                    <input
                        type="date"
                        className={inputClass}
                        min={form.starts_on || undefined}
                        value={form.target_on}
                        onChange={(event) =>
                            set({ target_on: event.target.value })
                        }
                    />
                </Field>
            </div>
            <p className="text-xs text-muted-foreground">
                {t('miqdar.ownDatesHint')}
            </p>
        </>
    );
}

function AssignDialog({
    classes,
    url,
    onClose,
}: {
    classes: ClassChoice[];
    url: string;
    onClose: () => void;
}) {
    const { t } = useI18n();
    const errors = useErrors();
    const { processing, options } = useSave();
    const [form, setForm] = useState({
        class_id: '',
        subject_id: '',
        /** A section, "all" for the class as one, "each" for every section apart. */
        section: 'all',
        starts_on: '',
        target_on: '',
    });
    const set = (change: Partial<typeof form>) =>
        setForm((current) => ({ ...current, ...change }));
    const chosen = classes.find((item) => String(item.id) === form.class_id);

    return (
        <FormDialog
            title={t('miqdar.assign')}
            text={t('miqdar.assignHint')}
            onClose={onClose}
            onSubmit={() =>
                router.post(
                    url,
                    {
                        class_id: form.class_id,
                        subject_id: form.subject_id,
                        section_id: ['all', 'each'].includes(form.section)
                            ? ''
                            : form.section,
                        by_section: form.section === 'each',
                        starts_on: form.starts_on,
                        target_on: form.target_on,
                    },
                    options(onClose),
                )
            }
        >
            <Field label={t('classwork.class')} error={errors.class_id}>
                <select
                    className={inputClass}
                    required
                    value={form.class_id}
                    onChange={(event) =>
                        set({
                            class_id: event.target.value,
                            subject_id: '',
                            section: 'all',
                        })
                    }
                >
                    <option value="">{t('miqdar.chooseClass')}</option>
                    {classes.map((item) => (
                        <option key={item.id} value={item.id}>
                            {item.name}
                        </option>
                    ))}
                </select>
            </Field>
            <Field
                label={t('miqdar.subject')}
                hint={
                    chosen?.subjects.length === 0
                        ? t('miqdar.noSubjects')
                        : undefined
                }
                error={errors.subject_id}
            >
                <select
                    className={inputClass}
                    required
                    disabled={!chosen}
                    value={form.subject_id}
                    onChange={(event) =>
                        set({ subject_id: event.target.value })
                    }
                >
                    <option value="">{t('miqdar.chooseSubject')}</option>
                    {chosen?.subjects.map((item) => (
                        <option key={item.id} value={item.id}>
                            {item.name}
                        </option>
                    ))}
                </select>
            </Field>
            {chosen && chosen.sections.length > 0 && (
                <Field
                    label={t('miqdar.whoFollows')}
                    hint={
                        form.section === 'each'
                            ? t('miqdar.eachSectionHint')
                            : undefined
                    }
                    error={errors.section_id ?? errors.by_section}
                >
                    <select
                        className={inputClass}
                        value={form.section}
                        onChange={(event) =>
                            set({ section: event.target.value })
                        }
                    >
                        <option value="all">{t('miqdar.wholeClass')}</option>
                        <option value="each">{t('miqdar.eachSection')}</option>
                        {chosen.sections.map((item) => (
                            <option key={item.id} value={item.id}>
                                {t('miqdar.onlySection', { name: item.name })}
                            </option>
                        ))}
                    </select>
                </Field>
            )}
            <DateFields form={form} set={set} errors={errors} />
            <FormButtons
                label={t('miqdar.assign')}
                processing={processing}
                onCancel={onClose}
            />
        </FormDialog>
    );
}

function DatesDialog({
    item,
    url,
    onClose,
}: {
    item: Assignment;
    url: string;
    onClose: () => void;
}) {
    const { t } = useI18n();
    const errors = useErrors();
    const { processing, options } = useSave();
    const [form, setForm] = useState<Dates>({
        starts_on: item.starts_on ?? '',
        target_on: item.target_on ?? '',
    });

    return (
        <FormDialog
            title={t('miqdar.dates')}
            text={`${placeName(item)} · ${item.subject}`}
            onClose={onClose}
            onSubmit={() => router.patch(url, form, options(onClose))}
        >
            <DateFields
                form={form}
                set={(change) => setForm({ ...form, ...change })}
                errors={errors}
            />
            <FormButtons
                label={t('classwork.save')}
                processing={processing}
                onCancel={onClose}
            />
        </FormDialog>
    );
}

import { router } from '@inertiajs/react';
import {
    CalendarSearch,
    CheckCheck,
    ChevronDown,
    PencilLine,
    Search,
    Trash2,
    Undo2,
} from 'lucide-react';
import { useState } from 'react';
import { useQuestion } from '@/components/academics/form';
import {
    CorrectionDialog,
    MonthDialog,
} from '@/components/attendance/person-dialogs';
import { Figures } from '@/components/attendance/figures';
import {
    Face,
    StatusPill,
    useAttendanceWords,
} from '@/components/attendance/shared';
import {
    CHOSEN,
    COMMON,
    STATUSES,
    type Session,
    type Status,
} from '@/components/attendance/types';
import {
    EmptyCard,
    Field,
    FormButtons,
    formatDateTime,
    useSave,
} from '@/components/classwork/shared';
import { cardClass, formatDate, inputClass } from '@/components/exams/shared';
import { FormDialog, useErrors } from '@/components/finance/dialogs';
import { Pill } from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { useUnsaved } from '@/hooks/use-unsaved';
import { useI18n } from '@/lib/i18n';
import { isolate } from '@/lib/utils';

export type Person = {
    id: number;
    name: string;
    /** Roll number, class and so on. */
    about: string;
    /** Also found by these words. */
    words: string;
    photo: string | null;
    on_leave: boolean;
    status: Status | null;
    attendance_id: number | null;
    note: string | null;
    check_in: string | null;
    check_out: string | null;
    marked_at: string | null;
    marked_by: string | null;
    class_id?: number;
    section_id?: number | null;
};

export type RegisterRules = {
    /** Why nothing can be saved for this day. */
    closed: string | null;
    /** Handed in, and only the office may still change it. */
    locked: boolean;
    unmarked: 'keep' | 'block' | 'absent';
    reason_required: boolean;
    bulk_absent: boolean;
    corrections: boolean;
};

/** So few are seen at once; nobody has to search for them. */
const FEW = 8;

type Entry = Pick<Person, 'status' | 'note' | 'check_in' | 'check_out'>;

/**
 * The people of one register. Only what was changed here is kept in the page
 * and sent, so a refresh brings in what others saved without losing anything.
 */
export function Register({
    kind,
    people,
    date,
    session,
    sessions,
    rules,
    base,
    saveUrl,
    place = null,
    canRemove,
}: {
    kind: 'student' | 'staff';
    people: Person[];
    date: string;
    session: string;
    sessions: Session[];
    rules: RegisterRules;
    base: string;
    saveUrl: string;
    /** The class whose register can be handed in. */
    place?: {
        class_id: number;
        section_id: number | null;
        name: string;
    } | null;
    canRemove: boolean;
}) {
    const { t, n, locale } = useI18n();
    const words = useAttendanceWords();
    const errors = useErrors();
    const { processing, options } = useSave();
    const { ask, dialog } = useQuestion();
    const [changes, setChanges] = useState<Record<number, Partial<Entry>>>({});
    const [reason, setReason] = useState('');
    const [search, setSearch] = useState('');
    const [openOnly, setOpenOnly] = useState(false);
    const [opened, setOpened] = useState<number | null>(null);
    const [month, setMonth] = useState<Person | null>(null);
    const [correct, setCorrect] = useState<Person | null>(null);
    const [review, setReview] = useState(false);
    const closed = rules.closed !== null || rules.locked;

    const entries = people.map((person) => ({
        ...person,
        ...changes[person.id],
        saved: person,
    }));
    const changed = entries.filter(
        (entry) =>
            entry.status !== null &&
            (entry.status !== entry.saved.status ||
                (entry.note ?? '') !== (entry.saved.note ?? '') ||
                (entry.check_in ?? '') !== (entry.saved.check_in ?? '') ||
                (entry.check_out ?? '') !== (entry.saved.check_out ?? '')),
    );
    const rewritten = changed.filter(
        (entry) =>
            entry.saved.status !== null && entry.saved.status !== entry.status,
    );
    const count = (status: Status) =>
        entries.filter((entry) => entry.status === status).length;
    const unmarked = entries.filter((entry) => entry.status === null).length;
    const query = search.trim().toLocaleLowerCase();
    const shown = entries.filter(
        (entry) =>
            (query === '' ||
                `${entry.name} ${entry.words}`
                    .toLocaleLowerCase()
                    .includes(query)) &&
            (!openOnly ||
                entry.saved.status === null ||
                changes[entry.id] !== undefined),
    );
    useUnsaved(changed.length > 0 && !processing, t('attendance.leaveUnsaved'));

    const set = (id: number, change: Partial<Entry>) =>
        setChanges((current) => ({
            ...current,
            [id]: { ...current[id], ...change },
        }));
    /** Leave that was approved stays leave, whatever everybody else is. */
    const mark = (status: Status, onlyOpen: boolean) =>
        setChanges((current) => ({
            ...current,
            ...Object.fromEntries(
                entries
                    .filter((entry) => !onlyOpen || entry.status === null)
                    .map((entry) => [
                        entry.id,
                        {
                            ...current[entry.id],
                            status: entry.on_leave
                                ? ('leave' as const)
                                : status,
                        },
                    ]),
            ),
        }));

    function save(submit = false) {
        if (processing) return;
        const data = {
            date,
            session,
            reason,
            attendance: changed.map((entry) => ({
                [kind === 'student' ? 'student_id' : 'user_id']: entry.id,
                ...(kind === 'student' && {
                    class_id: entry.class_id,
                    section_id: entry.section_id,
                }),
                status: entry.status,
                note: entry.note,
                check_in: entry.check_in || null,
                check_out: entry.check_out || null,
            })),
            ...(submit &&
                place && {
                    submit: true,
                    confirm_unmarked: true,
                    class_id: place.class_id,
                    section_id: place.section_id,
                }),
        };
        router.post(
            saveUrl,
            data,
            options(() => {
                setChanges({});
                setReason('');
                setReview(false);
            }),
        );
    }

    if (people.length === 0) {
        return <EmptyCard>{t('attendance.nobodyHere')}</EmptyCard>;
    }

    const problems = [...new Set(Object.values(errors))];
    const needsReason = rules.reason_required && rewritten.length > 0;
    const problem = problems.length > 0 && (
        <div
            role="alert"
            className="rounded-xl border border-danger-border bg-danger-soft p-3 text-sm text-danger-ink"
        >
            {problems.map((message) => (
                <p key={message}>{message}</p>
            ))}
        </div>
    );
    const reasonField = needsReason && (
        <Field label={t('attendance.whyChanged')}>
            <input
                className={inputClass}
                dir="auto"
                maxLength={500}
                value={reason}
                onChange={(event) => setReason(event.target.value)}
            />
        </Field>
    );

    return (
        <section aria-label={t('attendance.register')} className="grid gap-3">
            <Figures
                label={t(
                    kind === 'student'
                        ? 'attendance.view.students'
                        : 'attendance.view.team',
                )}
                people={entries.length}
                counts={Object.fromEntries(
                    STATUSES.map((status) => [status, count(status)]),
                )}
            />
            <div
                className={`${cardClass} flex flex-wrap gap-2 !p-3 ${people.length <= FEW && closed ? 'hidden' : ''}`}
            >
                {people.length > FEW && (
                    <div className="flex min-w-0 flex-1 basis-80 flex-wrap items-center gap-2">
                        <label className="relative min-w-0 flex-1 basis-48">
                            <span className="sr-only">
                                {t('attendance.findInList')}
                            </span>
                            <Search
                                aria-hidden="true"
                                className="absolute start-3 top-3 size-4 text-muted-foreground"
                            />
                            <input
                                type="search"
                                className={`${inputClass} ps-9`}
                                placeholder={t('attendance.findInList')}
                                value={search}
                                onChange={(event) =>
                                    setSearch(event.target.value)
                                }
                            />
                        </label>
                        <Button
                            type="button"
                            variant={openOnly ? 'default' : 'outline'}
                            aria-pressed={openOnly}
                            onClick={() => setOpenOnly(!openOnly)}
                        >
                            {t('attendance.onlyOpen')}
                        </Button>
                    </div>
                )}
                {!closed && (
                    <div className="flex flex-wrap gap-2 max-sm:w-full max-sm:*:flex-1">
                        <Button
                            type="button"
                            disabled={unmarked === 0}
                            onClick={() => mark('present', true)}
                        >
                            <CheckCheck aria-hidden="true" />
                            {t('attendance.restPresent')}
                        </Button>
                        {rules.bulk_absent && (
                            <Button
                                type="button"
                                variant="outline"
                                disabled={unmarked === 0}
                                onClick={() => mark('absent', true)}
                            >
                                {t('attendance.restAbsent')}
                            </Button>
                        )}
                        {Object.keys(changes).length > 0 && (
                            <Button
                                type="button"
                                variant="ghost"
                                onClick={() => setChanges({})}
                            >
                                <Undo2 className="size-4" aria-hidden="true" />
                                {t('attendance.undo')}
                            </Button>
                        )}
                    </div>
                )}
            </div>

            {shown.length === 0 && (
                <EmptyCard>{t('classwork.noMatches')}</EmptyCard>
            )}
            <ul
                className={`${cardClass} divide-y divide-border overflow-hidden !p-0 empty:hidden`}
            >
                {shown.map((entry) => {
                    const isOpen = opened === entry.id;
                    const isChanged = changed.some(
                        (one) => one.id === entry.id,
                    );
                    const button = (status: Status) => (
                        <button
                            key={status}
                            type="button"
                            aria-pressed={entry.status === status}
                            onClick={() => set(entry.id, { status })}
                            className={`min-h-11 rounded-lg border px-1.5 text-xs font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand sm:min-h-9 sm:px-3 ${entry.status === status ? CHOSEN[status] : 'border-input bg-background text-foreground-secondary hover:border-border-strong hover:bg-subtle'}`}
                        >
                            {words.status(status)}
                        </button>
                    );
                    // A rare status shows itself once it is chosen.
                    const offered = STATUSES.filter(
                        (status) =>
                            COMMON.includes(status) || status === entry.status,
                    );

                    return (
                        <li
                            key={entry.id}
                            className={`grid gap-3 p-3 ${isChanged ? 'bg-brand/5' : ''}`}
                        >
                            <div className="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-2 gap-y-3 lg:grid-cols-[minmax(0,1fr)_auto_auto]">
                                <div className="flex min-w-0 items-center gap-3">
                                    <Face
                                        name={entry.name}
                                        photo={entry.photo}
                                    />
                                    <div className="min-w-0">
                                        <p className="font-semibold break-words">
                                            <bdi>{entry.name}</bdi>{' '}
                                            {entry.on_leave && (
                                                <Pill tone="info">
                                                    {t('attendance.onLeave')}
                                                </Pill>
                                            )}
                                        </p>
                                        <p className="text-xs break-words text-muted-foreground">
                                            <bdi>
                                                {[
                                                    entry.about,
                                                    words.times(
                                                        entry.saved.check_in,
                                                        entry.saved.check_out,
                                                    ),
                                                ]
                                                    .filter(Boolean)
                                                    .join(' · ')}
                                            </bdi>
                                        </p>
                                    </div>
                                </div>
                                <div
                                    className={
                                        closed
                                            ? undefined
                                            : 'col-span-2 row-start-2 lg:col-span-1 lg:row-start-auto'
                                    }
                                >
                                    {closed ? (
                                        <StatusPill status={entry.status} />
                                    ) : (
                                        <div
                                            role="group"
                                            aria-label={t(
                                                'attendance.statusOf',
                                                { name: entry.name },
                                            )}
                                            className={`grid gap-1.5 lg:flex ${offered.length > 4 ? 'grid-cols-5' : 'grid-cols-4'}`}
                                        >
                                            {offered.map(button)}
                                        </div>
                                    )}
                                </div>
                                <Button
                                    type="button"
                                    size="icon"
                                    variant="ghost"
                                    className={`size-11 shrink-0 sm:size-9 ${closed ? 'max-lg:col-start-2 max-lg:row-start-1' : ''}`}
                                    aria-expanded={isOpen}
                                    aria-label={t('attendance.moreAbout', {
                                        name: entry.name,
                                    })}
                                    onClick={() =>
                                        setOpened(isOpen ? null : entry.id)
                                    }
                                >
                                    <ChevronDown
                                        aria-hidden="true"
                                        className={`size-4 transition-transform ${isOpen ? 'rotate-180' : ''}`}
                                    />
                                </Button>
                            </div>
                            {isOpen && (
                                <div className="grid gap-3 rounded-xl bg-subtle p-3">
                                    {!closed && (
                                        <div
                                            role="group"
                                            aria-label={t(
                                                'attendance.otherMarks',
                                            )}
                                            className="flex flex-wrap items-center gap-2"
                                        >
                                            <span className="text-sm font-medium">
                                                {t('attendance.otherMarks')}
                                            </span>
                                            {STATUSES.filter(
                                                (status) =>
                                                    !COMMON.includes(status),
                                            ).map(button)}
                                        </div>
                                    )}
                                    {!closed && (
                                        <div className="grid grid-cols-2 gap-3 sm:grid-cols-[1fr_1fr_2fr]">
                                            <Field
                                                label={t('attendance.checkIn')}
                                            >
                                                <input
                                                    type="time"
                                                    className={inputClass}
                                                    value={entry.check_in ?? ''}
                                                    onChange={(event) =>
                                                        set(entry.id, {
                                                            check_in:
                                                                event.target
                                                                    .value ||
                                                                null,
                                                        })
                                                    }
                                                />
                                            </Field>
                                            <Field
                                                label={t('attendance.checkOut')}
                                            >
                                                <input
                                                    type="time"
                                                    className={inputClass}
                                                    value={
                                                        entry.check_out ?? ''
                                                    }
                                                    onChange={(event) =>
                                                        set(entry.id, {
                                                            check_out:
                                                                event.target
                                                                    .value ||
                                                                null,
                                                        })
                                                    }
                                                />
                                            </Field>
                                            <Field
                                                label={t('attendance.note')}
                                                hint={
                                                    entry.status === null
                                                        ? t(
                                                              'attendance.statusFirst',
                                                          )
                                                        : undefined
                                                }
                                                className="col-span-2 sm:col-span-1"
                                            >
                                                <input
                                                    className={inputClass}
                                                    dir="auto"
                                                    maxLength={200}
                                                    value={entry.note ?? ''}
                                                    onChange={(event) =>
                                                        set(entry.id, {
                                                            note:
                                                                event.target
                                                                    .value ||
                                                                null,
                                                        })
                                                    }
                                                />
                                            </Field>
                                        </div>
                                    )}
                                    {closed && entry.note && (
                                        <p className="text-sm">
                                            <bdi>{entry.note}</bdi>
                                        </p>
                                    )}
                                    {entry.marked_at && (
                                        <p className="text-xs text-muted-foreground">
                                            {t('attendance.markedBy', {
                                                name: isolate(
                                                    entry.marked_by ?? '—',
                                                ),
                                                time: formatDateTime(
                                                    entry.marked_at,
                                                    locale,
                                                ),
                                            })}
                                        </p>
                                    )}
                                    <div className="flex flex-wrap gap-2">
                                        {kind === 'student' && (
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                onClick={() => setMonth(entry)}
                                            >
                                                <CalendarSearch
                                                    className="size-4"
                                                    aria-hidden="true"
                                                />
                                                {t('attendance.monthOf')}
                                            </Button>
                                        )}
                                        {rules.corrections && (
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                onClick={() =>
                                                    setCorrect(entry)
                                                }
                                            >
                                                <PencilLine
                                                    className="size-4"
                                                    aria-hidden="true"
                                                />
                                                {t('attendance.askCorrection')}
                                            </Button>
                                        )}
                                        {canRemove &&
                                            !closed &&
                                            entry.attendance_id !== null && (
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="outline"
                                                    onClick={() =>
                                                        ask({
                                                            title: t(
                                                                'attendance.remove',
                                                            ),
                                                            text: t(
                                                                'attendance.removeText',
                                                                {
                                                                    name: isolate(
                                                                        entry.name,
                                                                    ),
                                                                    date: formatDate(
                                                                        date,
                                                                        locale,
                                                                    ),
                                                                },
                                                            ),
                                                            action: t(
                                                                'attendance.remove',
                                                            ),
                                                            url: `${base}/${kind === 'staff' ? 'staff/' : ''}${entry.attendance_id}`,
                                                            method: 'delete',
                                                            destructive: true,
                                                        })
                                                    }
                                                >
                                                    <Trash2
                                                        className="size-4"
                                                        aria-hidden="true"
                                                    />
                                                    {t('attendance.remove')}
                                                </Button>
                                            )}
                                    </div>
                                </div>
                            )}
                        </li>
                    );
                })}
            </ul>

            {!closed && (
                <div className="sticky bottom-20 z-10 grid gap-3 rounded-2xl border border-border bg-card p-3 shadow-lg md:bottom-3">
                    {!review && problem}
                    {!review && reasonField}
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <p
                            role="status"
                            className={`text-sm font-medium ${changed.length === 0 ? 'max-sm:sr-only' : ''}`}
                        >
                            {changed.length === 0
                                ? t('attendance.nothingChanged')
                                : t('attendance.changedCount', {
                                      count: n(changed.length),
                                  })}
                        </p>
                        <div className="flex flex-wrap gap-2 max-sm:w-full max-sm:*:flex-1">
                            <Button
                                type="button"
                                variant={place ? 'outline' : 'default'}
                                className="h-11 sm:h-9"
                                disabled={processing || changed.length === 0}
                                onClick={() => save()}
                            >
                                {processing
                                    ? t('classwork.saving')
                                    : t('attendance.save')}
                            </Button>
                            {place && (
                                <Button
                                    type="button"
                                    className="h-11 sm:h-9"
                                    disabled={processing}
                                    onClick={() => setReview(true)}
                                >
                                    {t('attendance.reviewSubmit')}
                                </Button>
                            )}
                        </div>
                    </div>
                </div>
            )}

            {review && place && (
                <FormDialog
                    title={t('attendance.submitTitle', { place: place.name })}
                    text={`${formatDate(date, locale)} · ${sessions.find((one) => one.key === session)?.name ?? session}`}
                    onClose={() => setReview(false)}
                    onSubmit={() => save(true)}
                >
                    <dl className="grid grid-cols-2 gap-2 text-sm sm:grid-cols-3">
                        {[...STATUSES, null].map((status) => (
                            <div
                                key={status ?? 'open'}
                                className="flex items-center justify-between gap-2 rounded-lg border border-border px-3 py-2"
                            >
                                <dt>{words.status(status)}</dt>
                                <dd className="font-bold tabular-nums">
                                    {n(
                                        status === null
                                            ? unmarked
                                            : count(status),
                                    )}
                                </dd>
                            </div>
                        ))}
                    </dl>
                    {count('absent') > 0 && (
                        <p className="text-sm break-words">
                            <span className="font-medium">
                                {t('attendance.absentees')}
                            </span>{' '}
                            <bdi>
                                {entries
                                    .filter(
                                        (entry) => entry.status === 'absent',
                                    )
                                    .map((entry) => entry.name)
                                    .join(locale === 'en' ? ', ' : '، ')}
                            </bdi>
                        </p>
                    )}
                    {unmarked > 0 && (
                        <p className="rounded-lg bg-warning-soft p-3 text-sm text-warning-ink">
                            {t(`attendance.open.${rules.unmarked}`, {
                                count: n(unmarked),
                            })}
                        </p>
                    )}
                    {reasonField}
                    {problem}
                    <FormButtons
                        label={t('attendance.submit')}
                        processing={processing}
                        disabled={unmarked > 0 && rules.unmarked === 'block'}
                        onCancel={() => setReview(false)}
                    />
                </FormDialog>
            )}
            {month && (
                <MonthDialog
                    base={base}
                    person={month}
                    month={date.slice(0, 7)}
                    onClose={() => setMonth(null)}
                />
            )}
            {correct && (
                <CorrectionDialog
                    url={`${base}/corrections`}
                    person={{ kind, id: correct.id, name: correct.name }}
                    sessions={sessions}
                    values={{
                        date,
                        session,
                        check_in: correct.check_in,
                        check_out: correct.check_out,
                    }}
                    onClose={() => setCorrect(null)}
                />
            )}
            {dialog}
        </section>
    );
}

import { router } from '@inertiajs/react';
import { CheckCheck, Search, Undo2, UserX, X } from 'lucide-react';
import { useState } from 'react';
import { useQuestion } from '@/components/academics/form';
import {
    CorrectionDialog,
    MonthDialog,
} from '@/components/attendance/person-dialogs';
import { Figures } from '@/components/attendance/figures';
import {
    RegisterTable,
    StatusButton,
    type Entry,
} from '@/components/attendance/register-table';
import { useAttendanceWords } from '@/components/attendance/shared';
import {
    STATUSES,
    type Session,
    type Status,
} from '@/components/attendance/types';
import {
    EmptyCard,
    Field,
    FormButtons,
    useSave,
} from '@/components/classwork/shared';
import { cardClass, formatDate, inputClass } from '@/components/exams/shared';
import { FormDialog, useErrors } from '@/components/finance/dialogs';
import { Button } from '@/components/ui/button';
import { useUnsaved } from '@/hooks/use-unsaved';
import { useI18n } from '@/lib/i18n';
import { isolate } from '@/lib/utils';

export type Person = {
    id: number;
    name: string;
    /** Admission number, father, class and so on. */
    about: string;
    roll_number?: string | null;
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
    const [picked, setPicked] = useState<number[]>([]);
    /** A status for the whole class that waits for a yes. */
    const [forAll, setForAll] = useState<Status | null>(null);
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
    const mark = (status: Status, which: (entry: Entry & Person) => boolean) =>
        setChanges((current) => ({
            ...current,
            ...Object.fromEntries(
                entries.filter(which).map((entry) => [
                    entry.id,
                    {
                        ...current[entry.id],
                        status: entry.on_leave ? ('leave' as const) : status,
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
                setPicked([]);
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
                            onClick={() =>
                                // Nothing is replaced, so there is nothing to ask.
                                unmarked === entries.length
                                    ? mark('present', () => true)
                                    : setForAll('present')
                            }
                        >
                            <CheckCheck aria-hidden="true" />
                            {t('attendance.allPresent')}
                        </Button>
                        {rules.bulk_absent && (
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setForAll('absent')}
                            >
                                <UserX aria-hidden="true" />
                                {t('attendance.allAbsent')}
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
            {shown.length > 0 && (
                <RegisterTable
                    kind={kind}
                    rows={shown}
                    label={place?.name ?? t('attendance.register')}
                    date={date}
                    closed={closed}
                    rules={rules}
                    canRemove={canRemove}
                    isChanged={(id) => changed.some((one) => one.id === id)}
                    picked={picked}
                    onPick={setPicked}
                    opened={opened}
                    onOpen={setOpened}
                    onSet={set}
                    onMonth={setMonth}
                    onCorrect={setCorrect}
                    onRemove={(row) =>
                        ask({
                            title: t('attendance.remove'),
                            text: t('attendance.removeText', {
                                name: isolate(row.name),
                                date: formatDate(date, locale),
                            }),
                            action: t('attendance.remove'),
                            url: `${base}/${kind === 'staff' ? 'staff/' : ''}${row.attendance_id}`,
                            method: 'delete',
                            destructive: true,
                        })
                    }
                />
            )}

            {!closed && (
                <div className="sticky bottom-20 z-10 grid gap-3 rounded-2xl border border-border bg-card p-3 shadow-lg md:bottom-3">
                    {/* Down here, so that the list does not move under the finger. */}
                    {picked.length > 0 && (
                        <div
                            role="group"
                            aria-label={t('attendance.pickedCount', {
                                count: n(picked.length),
                            })}
                            className="flex flex-wrap items-center gap-2 border-b border-border pb-3"
                        >
                            <span className="text-sm font-semibold max-sm:w-full">
                                {t('attendance.pickedCount', {
                                    count: n(picked.length),
                                })}
                            </span>
                            <div className="grid grid-cols-3 gap-1.5 max-sm:w-full sm:flex sm:flex-wrap">
                                {STATUSES.map((status) => (
                                    <StatusButton
                                        key={status}
                                        status={status}
                                        onClick={() => {
                                            mark(status, (entry) =>
                                                picked.includes(entry.id),
                                            );
                                            setPicked([]);
                                        }}
                                    />
                                ))}
                            </div>
                            <Button
                                type="button"
                                size="sm"
                                variant="ghost"
                                className="ms-auto"
                                onClick={() => setPicked([])}
                            >
                                <X aria-hidden="true" />
                                {t('attendance.pickNone')}
                            </Button>
                        </div>
                    )}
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
            {forAll && (
                <FormDialog
                    title={t(
                        forAll === 'absent'
                            ? 'attendance.allAbsent'
                            : 'attendance.allPresent',
                    )}
                    text={t('attendance.forAllText', {
                        status: words.status(forAll),
                        count: n(entries.length),
                    })}
                    onClose={() => setForAll(null)}
                    onSubmit={() => {
                        mark(forAll, () => true);
                        setForAll(null);
                    }}
                >
                    {unmarked < entries.length && (
                        <p className="rounded-lg bg-warning-soft p-3 text-sm text-warning-ink">
                            {t('attendance.forAllMarked', {
                                count: n(entries.length - unmarked),
                            })}
                        </p>
                    )}
                    {entries.some((entry) => entry.on_leave) && (
                        <p className="text-sm text-muted-foreground">
                            {t('attendance.leaveStays')}
                        </p>
                    )}
                    <div className="flex flex-wrap justify-end gap-2 max-sm:flex-col-reverse">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setForAll(null)}
                        >
                            {t('common.cancel')}
                        </Button>
                        {unmarked > 0 && unmarked < entries.length && (
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => {
                                    mark(
                                        forAll,
                                        (entry) => entry.status === null,
                                    );
                                    setForAll(null);
                                }}
                            >
                                {t('attendance.onlyRest', {
                                    count: n(unmarked),
                                })}
                            </Button>
                        )}
                        <Button type="submit">
                            {t('attendance.everybody', {
                                count: n(entries.length),
                            })}
                        </Button>
                    </div>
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

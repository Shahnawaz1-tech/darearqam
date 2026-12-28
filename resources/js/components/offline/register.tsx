import {
    CalendarOff,
    CheckCheck,
    CircleCheck,
    Ellipsis,
    Search,
    Send,
    Undo2,
} from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import {
    BARS,
    CHOSEN,
    COMMON,
    STATUSES,
    type Status,
} from '@/components/attendance/types';
import { cardClass, inputClass } from '@/components/exams/shared';
import { Pill } from '@/components/finance/shared';
import { StateBadge, StatusBadge } from '@/components/offline/badges';
import { Notice } from '@/components/offline/parts';
import { useOfflineWords } from '@/components/offline/words';
import { Button } from '@/components/ui/button';
import type { OfflineWorkspace } from '@/hooks/use-offline-workspace';
import {
    canMark,
    currentSession,
    inSession,
    openDays,
    registerRow,
    schoolClock,
    schoolDay,
    sessionsFor,
    syncState,
    type RegisterRow,
} from '@/lib/offline-attendance';
import type { OfflineSnapshot, OfflineStudent } from '@/lib/offline-store';

/** Which register is open. The sending list leads here too. */
export type Place = {
    classId: number;
    date: string;
    session: string;
    search: string;
};

const FEW = 8;

/** One class on one day and session. Every tap is kept on the device at once. */
export function Register({
    snapshot,
    work,
    place,
    onPlace,
}: {
    snapshot: OfflineSnapshot;
    work: OfflineWorkspace;
    place: Place;
    onPlace: (change: Partial<Place>) => void;
}) {
    const { t, n, word, day, dayOfMonth } = useOfflineWords(snapshot.timezone);
    const [openOnly, setOpenOnly] = useState(false);
    const { queue, canRecord, isOver, working, sending, online } = work;

    const today = schoolDay(snapshot.timezone);
    const days = openDays(today, snapshot.daysBack);
    const date = days.includes(place.date) ? place.date : today;
    const group =
        snapshot.classes.find((item) => item.id === place.classId) ??
        snapshot.classes[0];
    const sessions = sessionsFor(snapshot, group.id);
    // A class without the chosen session starts with the one that runs now.
    const session =
        sessions.find((item) => item.key === place.session)?.key ??
        currentSession(sessions, schoolClock(snapshot.timezone));
    const dayOff = group.daysOff?.[date];
    const isClosed = dayOff !== undefined && snapshot.closesDaysOff === true;
    const isOpen = canRecord && !isOver && !isClosed;

    const roster = snapshot.students
        .filter(
            (student) =>
                student.classId === group.id &&
                inSession(snapshot, session, student),
        )
        .map((student) => ({
            student,
            row: registerRow(snapshot, queue, student.id, date, session),
        }));
    const unmarked = roster.filter(({ row }) => row.status === null);
    const rest = unmarked.filter(({ row }) => !row.onLeave);
    const marked = roster.length - unmarked.length;
    const words = place.search.trim().toLocaleLowerCase();
    const shown = roster.filter(
        ({ student, row }) =>
            (!openOnly || row.status === null) &&
            [student.name, student.rollNumber, student.admissionNumber].some(
                (value) => value?.toLocaleLowerCase().includes(words),
            ),
    );

    const mark = (students: OfflineStudent[], status: Status) =>
        work.mark(
            students.map((student) => ({
                student_id: student.id,
                class_id: group.id,
                date,
                session,
                status,
            })),
        );

    async function markRest() {
        const ids = await mark(
            rest.map(({ student }) => student),
            'present',
        );
        if (ids.length > 0)
            toast.success(t('offline.restDone', { count: n(ids.length) }), {
                action: {
                    label: t('offline.undo'),
                    onClick: () => void work.remove(ids),
                },
            });
    }

    return (
        <div className="grid min-w-0 gap-4">
            <section className={`${cardClass} grid gap-4`}>
                <div className="grid grid-cols-2 gap-3 lg:grid-cols-[1fr_1fr_2fr]">
                    <label className="grid min-w-0 gap-1.5 text-sm font-medium">
                        {t('offline.chooseClass')}
                        <select
                            className={`${inputClass} h-11`}
                            value={group.id}
                            onChange={(event) =>
                                onPlace({ classId: Number(event.target.value) })
                            }
                        >
                            {snapshot.classes.map((item) => (
                                <option key={item.id} value={item.id}>
                                    {item.name}
                                </option>
                            ))}
                        </select>
                    </label>
                    <label className="grid min-w-0 gap-1.5 text-sm font-medium">
                        {t('offline.day')}
                        <select
                            className={`${inputClass} h-11`}
                            value={date}
                            onChange={(event) =>
                                onPlace({ date: event.target.value })
                            }
                        >
                            {days.map((item) => (
                                <option key={item} value={item}>
                                    {item === today
                                        ? `${t('attendance.todayTitle')}, ${dayOfMonth(item)}`
                                        : day(item)}
                                </option>
                            ))}
                        </select>
                    </label>
                    {sessions.length > 0 && (
                        <div
                            role="radiogroup"
                            aria-label={t('offline.session')}
                            className="col-span-2 min-w-0 lg:col-span-1"
                        >
                            <p className="mb-1.5 text-sm font-medium">
                                {t('offline.session')}
                            </p>
                            <div className="flex flex-wrap gap-2">
                                {sessions.map((item) => (
                                    <label
                                        key={item.key}
                                        className={`relative inline-flex min-h-11 cursor-pointer items-center rounded-xl border px-4 text-sm font-medium has-focus-visible:ring-2 has-focus-visible:ring-ring/40 ${item.key === session ? 'border-brand bg-brand text-white' : 'border-input bg-background hover:bg-subtle'}`}
                                    >
                                        <input
                                            type="radio"
                                            name="session"
                                            className="absolute inset-0 size-full cursor-pointer opacity-0"
                                            checked={item.key === session}
                                            onChange={() =>
                                                onPlace({ session: item.key })
                                            }
                                        />
                                        <bdi>{item.name ?? word(item.key)}</bdi>
                                    </label>
                                ))}
                            </div>
                        </div>
                    )}
                </div>
                {roster.length > 0 && session !== '' && (
                    <Totals
                        rows={roster.map(({ row }) => row)}
                        marked={marked}
                    />
                )}
            </section>
            {dayOff !== undefined && (
                <Notice
                    tone={isClosed ? 'wait' : 'info'}
                    icon={CalendarOff}
                    title={
                        dayOff === ''
                            ? t('offline.weeklyOff')
                            : t('offline.holiday', { name: dayOff })
                    }
                >
                    {isClosed && <p>{t('offline.dayClosed')}</p>}
                </Notice>
            )}
            {sessions.length === 0 ? (
                <Empty>{t('offline.noSession')}</Empty>
            ) : roster.length === 0 ? (
                <Empty>{t('offline.noRoster')}</Empty>
            ) : (
                <section
                    aria-label={t('offline.register')}
                    className={`${cardClass} overflow-hidden !p-0`}
                >
                    <div className="flex flex-wrap items-center gap-2 border-b border-border bg-subtle p-3">
                        {(roster.length > FEW || words !== '') && (
                            <label className="relative min-w-0 flex-1 basis-48">
                                <span className="sr-only">
                                    {t('offline.search')}
                                </span>
                                <Search
                                    aria-hidden="true"
                                    className="pointer-events-none absolute inset-y-0 start-3 my-auto size-4 text-muted-foreground"
                                />
                                <input
                                    type="search"
                                    className={`${inputClass} h-11 bg-card ps-9`}
                                    placeholder={t('offline.search')}
                                    value={place.search}
                                    onChange={(event) =>
                                        onPlace({ search: event.target.value })
                                    }
                                />
                            </label>
                        )}
                        <Button
                            type="button"
                            variant={openOnly ? 'default' : 'outline'}
                            aria-pressed={openOnly}
                            className="h-11"
                            onClick={() => setOpenOnly(!openOnly)}
                        >
                            {t('offline.onlyUnmarked', {
                                count: n(unmarked.length),
                            })}
                        </Button>
                    </div>
                    {shown.length === 0 ? (
                        <p className="p-6 text-center text-sm text-muted-foreground">
                            {t(
                                openOnly && words === ''
                                    ? 'offline.allMarked'
                                    : 'offline.nobodyFound',
                            )}
                        </p>
                    ) : (
                        <ul className="divide-y divide-border">
                            {shown.map(({ student, row }) => (
                                <Line
                                    key={student.id}
                                    student={student}
                                    row={row}
                                    isOpen={isOpen}
                                    busy={working || sending}
                                    sending={sending}
                                    onMark={(status) =>
                                        void mark([student], status)
                                    }
                                    onRemove={() =>
                                        void work.remove([
                                            row.queued!.operation_id,
                                        ])
                                    }
                                />
                            ))}
                        </ul>
                    )}
                </section>
            )}
            {isOpen &&
                roster.length > 0 &&
                (rest.length > 0 || work.waiting > 0) && (
                    <div className="sticky bottom-3 z-10 flex flex-wrap items-center justify-end gap-2 rounded-2xl border border-border bg-card p-3 shadow-lg">
                        <p
                            role="status"
                            className={`me-auto text-sm text-muted-foreground ${work.waiting === 0 ? 'max-sm:sr-only' : rest.length > 0 ? 'max-sm:w-full' : 'max-sm:min-w-0 max-sm:flex-1'}`}
                        >
                            {work.waiting === 0
                                ? t('offline.markedCount', {
                                      marked: n(marked),
                                      total: n(roster.length),
                                  })
                                : t(
                                      sending
                                          ? 'offline.syncing'
                                          : online
                                            ? 'offline.goesOut'
                                            : 'offline.waitsHere',
                                      { count: n(work.waiting) },
                                  )}
                        </p>
                        {rest.length > 0 && (
                            <Button
                                type="button"
                                variant="outline"
                                className="h-11 max-sm:flex-1"
                                disabled={working || sending}
                                onClick={() => void markRest()}
                            >
                                <CheckCheck aria-hidden="true" />
                                {t('offline.restPresent')}
                            </Button>
                        )}
                        {work.waiting > 0 && online && (
                            <Button
                                type="button"
                                className="h-11 max-sm:flex-1"
                                disabled={sending}
                                onClick={() => void work.send()}
                            >
                                <Send aria-hidden="true" />
                                {t('offline.sync')}
                            </Button>
                        )}
                    </div>
                )}
        </div>
    );
}

/** How far the register is, and how many there are of each status. */
function Totals({ rows, marked }: { rows: RegisterRow[]; marked: number }) {
    const { t, n, word } = useOfflineWords();
    const counts = STATUSES.map((status) => ({
        status,
        count: rows.filter((row) => row.status === status).length,
    })).filter(({ count }) => count > 0);

    return (
        <div className="grid gap-2">
            <div className="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm">
                <span className="font-semibold">
                    {t('offline.markedCount', {
                        marked: n(marked),
                        total: n(rows.length),
                    })}
                </span>
                {counts.map(({ status, count }) => (
                    <span
                        key={status}
                        className="inline-flex items-center gap-1.5 text-muted-foreground"
                    >
                        <span
                            aria-hidden="true"
                            className={`size-2.5 rounded-full ${BARS[status]}`}
                        />
                        {word(status)}: {n(count)}
                    </span>
                ))}
            </div>
            <div
                aria-hidden="true"
                className="flex h-2 overflow-hidden rounded-full bg-subtle-strong"
            >
                {counts.map(({ status, count }) => (
                    <span
                        key={status}
                        className={BARS[status]}
                        style={{ width: `${(count / rows.length) * 100}%` }}
                    />
                ))}
            </div>
        </div>
    );
}

function Line({
    student,
    row,
    isOpen,
    busy,
    sending,
    onMark,
    onRemove,
}: {
    student: OfflineStudent;
    row: RegisterRow;
    /** Whether anything can be marked on this day. */
    isOpen: boolean;
    busy: boolean;
    sending: boolean;
    onMark: (status: Status) => void;
    onRemove: () => void;
}) {
    const { t, word } = useOfflineWords();
    const [hasMore, setHasMore] = useState(false);
    const isMarkable = isOpen && canMark(row);
    const offered = STATUSES.filter(
        (status) => hasMore || COMMON.includes(status) || status === row.status,
    );
    const about = [
        student.rollNumber &&
            t('attendance.roll', { number: student.rollNumber }),
        student.sectionName,
    ].filter(Boolean);

    return (
        <li className="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-3 gap-y-2.5 p-3 sm:px-4 lg:grid-cols-[minmax(0,1fr)_auto_11rem]">
            <div className="flex min-w-0 items-center gap-3">
                <span
                    aria-hidden="true"
                    className="flex size-10 shrink-0 items-center justify-center rounded-full bg-brand/10 text-sm font-bold text-brand-ink"
                >
                    {student.name.trim().slice(0, 1).toLocaleUpperCase()}
                </span>
                <div className="min-w-0">
                    <p className="font-semibold break-words">
                        <bdi>{student.name}</bdi>{' '}
                        {row.onLeave && (
                            <Pill tone="info">{t('offline.onLeave')}</Pill>
                        )}
                    </p>
                    {about.length > 0 && (
                        <p className="text-xs text-muted-foreground">
                            <bdi>{about.join(' · ')}</bdi>
                        </p>
                    )}
                </div>
            </div>
            <div className="flex min-w-0 flex-wrap items-center justify-end gap-1.5 lg:order-last">
                {row.isSaved ? (
                    <span className="inline-flex items-center gap-1 text-xs text-muted-foreground">
                        <CircleCheck
                            aria-hidden="true"
                            className="size-3.5 text-success-ink"
                        />
                        {t('offline.alreadySaved')}
                    </span>
                ) : (
                    row.queued && (
                        <>
                            <StateBadge
                                state={syncState(
                                    row.queued,
                                    sending && !row.queued.result,
                                )}
                            />
                            {isMarkable && (
                                <Button
                                    type="button"
                                    size="icon"
                                    variant="ghost"
                                    className="max-sm:size-11"
                                    disabled={busy}
                                    aria-label={t('offline.removeMark', {
                                        name: student.name,
                                    })}
                                    title={t('offline.undo')}
                                    onClick={onRemove}
                                >
                                    <Undo2 aria-hidden="true" />
                                </Button>
                            )}
                        </>
                    )
                )}
            </div>
            {isMarkable ? (
                <div
                    role="group"
                    aria-label={t('attendance.statusOf', {
                        name: student.name,
                    })}
                    className="col-span-2 grid grid-cols-[repeat(4,minmax(0,1fr))_auto] gap-1.5 sm:flex sm:flex-wrap lg:col-span-1"
                >
                    {offered.map((status) => (
                        <button
                            key={status}
                            type="button"
                            aria-pressed={status === row.status}
                            disabled={busy}
                            onClick={() => onMark(status)}
                            className={`min-h-11 rounded-lg border px-1.5 text-xs font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand sm:px-3.5 ${status === row.status ? CHOSEN[status] : 'border-input bg-background text-foreground-secondary hover:border-border-strong hover:bg-subtle'}`}
                        >
                            {word(status)}
                        </button>
                    ))}
                    {!hasMore && (
                        <button
                            type="button"
                            aria-label={t('offline.moreOf', {
                                name: student.name,
                            })}
                            onClick={() => setHasMore(true)}
                            className="flex min-h-11 min-w-10 items-center justify-center rounded-lg border border-input bg-background text-foreground-secondary hover:bg-subtle focus-visible:outline-2 focus-visible:outline-brand"
                        >
                            <Ellipsis aria-hidden="true" className="size-4" />
                        </button>
                    )}
                </div>
            ) : (
                <div className="max-lg:col-span-2 max-lg:ps-13">
                    <StatusBadge status={row.status} />
                </div>
            )}
        </li>
    );
}

export function Empty({ children }: { children: string }) {
    return (
        <p
            className={`${cardClass} py-10 text-center text-sm text-muted-foreground`}
        >
            {children}
        </p>
    );
}

import type {
    OfflineSnapshot,
    OfflineStudent,
    QueuedAttendance,
} from '@/lib/offline-store';

/** The rules of the offline register, apart from the screen and the storage. */

export type SyncState =
    | 'pending'
    | 'syncing'
    | 'synced'
    | 'failed'
    | 'conflict';

/** What became of one record. A failed sending is tried again by itself; a refused record is not. */
export function syncState(row: QueuedAttendance, sending = false): SyncState {
    if (row.result)
        return row.result.status === 'accepted'
            ? 'synced'
            : row.result.status === 'conflict'
              ? 'conflict'
              : 'failed';
    if (sending) return 'syncing';

    return row.lastError ? 'failed' : 'pending';
}

/** The server is still busy with a record that has another answer than these. */
export const isFinal = (status: string) =>
    ['accepted', 'conflict', 'rejected'].includes(status);

/** The day at the madrasa, whatever the clock zone of the phone. */
export function schoolDay(timezone: string, now = new Date()): string {
    const parts = new Intl.DateTimeFormat('en-CA', {
        timeZone: timezone,
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
        numberingSystem: 'latn',
        calendar: 'gregory',
    }).formatToParts(now);
    const part = (type: string) =>
        parts.find((item) => item.type === type)?.value ?? '';

    return `${part('year')}-${part('month')}-${part('day')}`;
}

/** The hour at the madrasa, as "08:30". */
export function schoolClock(timezone: string, now = new Date()): string {
    return new Intl.DateTimeFormat('en-GB', {
        timeZone: timezone,
        hour: '2-digit',
        minute: '2-digit',
        hourCycle: 'h23',
        numberingSystem: 'latn',
    }).format(now);
}

/** The days that can be marked here, today first. An older copy knows only today. */
export function openDays(today: string, daysBack = 0): string[] {
    const [year, month, day] = today.split('-').map(Number);

    return Array.from({ length: daysBack + 1 }, (_, back) =>
        new Date(Date.UTC(year, month - 1, day - back))
            .toISOString()
            .slice(0, 10),
    );
}

/**
 * The session that runs now, or else the next one, or else the last one of the
 * day. The same rule as SessionClock::current on the server.
 */
export function currentSession(
    sessions: { key: string; starts?: string | null; ends?: string | null }[],
    clock: string,
): string {
    const timed = sessions
        .filter((session) => session.starts && session.ends)
        .sort((a, b) => a.starts!.localeCompare(b.starts!));
    if (timed.length > 0)
        return (
            timed.find((session) => clock <= session.ends!) ?? timed.at(-1)!
        ).key;

    return (
        sessions[Math.floor((Number(clock.slice(0, 2)) * sessions.length) / 24)]
            ?.key ?? ''
    );
}

/** The sessions a class takes part in. Copies from before there were settings know morning and evening. */
type Chosen = NonNullable<OfflineSnapshot['sessions']>[number];
const isForAll = (session: Chosen) =>
    session.class_ids.length + (session.section_ids ?? []).length === 0;

/** The sessions of a class. One that is only for some of its sections is among them. */
export function sessionsFor(
    snapshot: Pick<OfflineSnapshot, 'sessions'>,
    classId: number,
): {
    key: string;
    name: string | null;
    starts?: string | null;
    ends?: string | null;
}[] {
    if (!snapshot.sessions)
        return [
            { key: 'morning', name: null },
            { key: 'evening', name: null },
        ];

    return snapshot.sessions.filter(
        (session) =>
            isForAll(session) ||
            session.class_ids.includes(classId) ||
            (session.section_classes ?? []).includes(classId),
    );
}

/** Whether a student takes part: a session can be for some sections of a class only. */
export function inSession(
    snapshot: Pick<OfflineSnapshot, 'sessions'>,
    key: string,
    student: Pick<OfflineStudent, 'classId' | 'sectionId'>,
): boolean {
    const session = snapshot.sessions?.find((one) => one.key === key);
    if (!session || isForAll(session)) return true;

    return (
        (student.classId !== null &&
            session.class_ids.includes(student.classId)) ||
        (student.sectionId != null &&
            (session.section_ids ?? []).includes(student.sectionId))
    );
}

export type RegisterRow = {
    /** The status that counts here, or none. */
    status: string | null;
    /** Already at the madrasa when this copy was made. Only the register there can change it. */
    isSaved: boolean;
    onLeave: boolean;
    queued: QueuedAttendance | null;
};

/** One student on one day and session: what the copy says, then what was marked here. */
export function registerRow(
    snapshot: Pick<OfflineSnapshot, 'attendance' | 'leave'>,
    queue: QueuedAttendance[],
    studentId: number,
    date: string,
    session: string,
): RegisterRow {
    const queued =
        queue.findLast(
            (item) =>
                item.student_id === studentId &&
                item.date === date &&
                item.session === session,
        ) ?? null;
    const saved = snapshot.attendance.find(
        (item) =>
            item.studentId === studentId &&
            item.date === date &&
            item.session === session,
    );

    return {
        status: saved?.status ?? queued?.status ?? null,
        isSaved: saved !== undefined,
        onLeave: (snapshot.leave ?? []).some(
            (leave) =>
                leave.studentId === studentId &&
                leave.from <= date &&
                leave.to >= date,
        ),
        queued,
    };
}

/**
 * Answered records that can leave the list. One that was taken in stays until
 * the copy shows it, or for a day, so that nobody marks the student again.
 */
export function finished(
    snapshot: Pick<OfflineSnapshot, 'attendance'>,
    queue: QueuedAttendance[],
    now = Date.now(),
): string[] {
    const yesterday = new Date(now - 86_400_000).toISOString();

    return queue
        .filter(
            (item) =>
                item.result &&
                (item.result.status !== 'accepted' ||
                    item.client_recorded_at < yesterday ||
                    snapshot.attendance.some(
                        (saved) =>
                            saved.studentId === item.student_id &&
                            saved.date === item.date &&
                            saved.session === item.session,
                    )),
        )
        .map((item) => item.operation_id);
}

/** A record can be marked until the madrasa has it. Refused ones are marked again. */
export const canMark = (row: RegisterRow) =>
    !row.isSaved &&
    (row.queued === null ||
        !row.queued.result ||
        row.queued.result.status === 'rejected');

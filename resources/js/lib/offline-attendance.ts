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

/** The sessions a class takes part in. Copies from before there were settings know morning and evening. */
type Chosen = NonNullable<OfflineSnapshot['sessions']>[number];
const isForAll = (session: Chosen) =>
    session.class_ids.length + (session.section_ids ?? []).length === 0;

/** The sessions of a class. One that is only for some of its sections is among them. */
export function sessionsFor(
    snapshot: Pick<OfflineSnapshot, 'sessions'>,
    classId: number,
): { key: string; name: string | null }[] {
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

/** A record can be marked until the madrasa has it. Refused ones are marked again. */
export const canMark = (row: RegisterRow) =>
    !row.isSaved &&
    (row.queued === null ||
        !row.queued.result ||
        row.queued.result.status === 'rejected');

import { describe, expect, test } from 'vite-plus/test';
import { daysLeft, validity } from '@/components/offline/parts';
import {
    canMark,
    currentSession,
    finished,
    isFinal,
    openDays,
    registerRow,
    schoolClock,
    schoolDay,
    inSession,
    sessionsFor,
    syncState,
} from '@/lib/offline-attendance';
import { guessDeviceName } from '@/lib/offline-device';
import type { QueuedAttendance } from '@/lib/offline-store';

const record = (more: Partial<QueuedAttendance> = {}): QueuedAttendance => ({
    operation_id: 'a',
    student_id: 1,
    class_id: 1,
    date: '2026-03-10',
    session: 'morning',
    status: 'present',
    client_recorded_at: '2026-03-10T03:05:00Z',
    ...more,
});
const answered = (status: string) => record({ result: { status, detail: '' } });
const snapshot = {
    attendance: [
        {
            studentId: 2,
            classId: 1,
            date: '2026-03-10',
            session: 'morning',
            status: 'late',
        },
    ],
    leave: [{ studentId: 1, from: '2026-03-10', to: '2026-03-11' }],
};
const row = (queue: QueuedAttendance[], student = 1, date = '2026-03-10') =>
    registerRow(snapshot, queue, student, date, 'morning');

describe('attendance without a connection', () => {
    test('a record is in one of five states', () => {
        expect(syncState(record())).toBe('pending');
        expect(syncState(record(), true)).toBe('syncing');
        expect(syncState(record({ lastError: 'offline' }))).toBe('failed');
        expect(syncState(answered('accepted'))).toBe('synced');
        expect(syncState(answered('conflict'))).toBe('conflict');
        expect(syncState(answered('rejected'))).toBe('failed');
    });

    test('an answer that is not final is asked for again', () => {
        expect(['accepted', 'conflict', 'rejected'].every(isFinal)).toBe(true);
        expect(isFinal('processing')).toBe(false);
    });

    test('the day is that of the madrasa, not of the phone', () => {
        const late = new Date('2026-03-10T20:30:00Z');

        expect(schoolDay('Asia/Karachi', late)).toBe('2026-03-11');
        expect(schoolDay('UTC', late)).toBe('2026-03-10');
    });

    test('a class sees its own sessions, and an old copy the former two', () => {
        const sessions = [
            { key: 'morning', name: 'Morning', class_ids: [] },
            { key: 'session_1', name: 'After Asr', class_ids: [7] },
        ];

        expect(sessionsFor({ sessions }, 1).map(({ key }) => key)).toEqual([
            'morning',
        ]);
        expect(sessionsFor({ sessions }, 7)).toHaveLength(2);
        expect(
            sessionsFor({ sessions: undefined }, 1).map(({ key }) => key),
        ).toEqual(['morning', 'evening']);
    });

    test('a session for one section is only for its students', () => {
        const sessions = [
            {
                key: 'morning',
                name: 'Morning',
                class_ids: [],
                section_ids: [3],
                section_classes: [7],
            },
        ];
        const student = (classId: number, sectionId: number | null) =>
            inSession({ sessions }, 'morning', { classId, sectionId });

        expect(sessionsFor({ sessions }, 7)).toHaveLength(1);
        expect(sessionsFor({ sessions }, 1)).toHaveLength(0);
        expect(student(7, 3)).toBe(true);
        expect(student(7, 4)).toBe(false);
        expect(student(7, null)).toBe(false);
    });

    test('what the madrasa already has cannot be marked here', () => {
        expect(row([], 2)).toMatchObject({ status: 'late', isSaved: true });
        expect(canMark(row([], 2))).toBe(false);
        expect(canMark(row([]))).toBe(true);
        expect(canMark(row([record()]))).toBe(true);
        expect(canMark(row([answered('accepted')]))).toBe(false);
        expect(canMark(row([answered('conflict')]))).toBe(false);
        // Refused, for example because the day was closed: it may be sent again.
        expect(canMark(row([answered('rejected')]))).toBe(true);
    });

    test('the last mark counts, and leave is shown on its days only', () => {
        const queue = [record(), record({ status: 'absent' })];

        expect(row(queue)).toMatchObject({ status: 'absent', onLeave: true });
        expect(row(queue, 1, '2026-03-12')).toMatchObject({
            status: null,
            onLeave: false,
        });
    });

    test('the open days go back over the end of a month, today first', () => {
        expect(openDays('2026-03-02', 3)).toEqual([
            '2026-03-02',
            '2026-03-01',
            '2026-02-28',
            '2026-02-27',
        ]);
        // A copy from before this knows only today.
        expect(openDays('2026-03-02')).toEqual(['2026-03-02']);
    });

    test('the register opens on the session that runs now', () => {
        const session = (key: string, starts: string, ends: string) => ({
            key,
            starts,
            ends,
        });
        const sessions = [
            session('evening', '16:00', '18:00'),
            session('morning', '08:00', '12:30'),
        ];

        expect(currentSession(sessions, '07:00')).toBe('morning');
        expect(currentSession(sessions, '12:30')).toBe('morning');
        expect(currentSession(sessions, '14:00')).toBe('evening');
        expect(currentSession(sessions, '21:00')).toBe('evening');
        // Without hours the day is shared out among them.
        const plain = [{ key: 'morning' }, { key: 'evening' }];
        expect(currentSession(plain, '09:00')).toBe('morning');
        expect(currentSession(plain, '19:00')).toBe('evening');
        expect(currentSession([], '09:00')).toBe('');
        expect(
            schoolClock('Asia/Karachi', new Date('2026-03-10T20:30:00Z')),
        ).toBe('01:30');
    });

    test('a device asks to be updated before its time is over', () => {
        const now = Date.parse('2026-03-10T08:00:00Z');

        expect(daysLeft('2026-03-20T08:00:00Z', now)).toBe(10);
        expect(daysLeft('2026-03-01T08:00:00Z', now)).toBe(0);
        expect(validity('2026-03-20T08:00:00Z', now)).toBe('ready');
        expect(validity('2026-03-13T08:00:00Z', now)).toBe('soon');
        expect(validity('2026-03-10T08:00:00Z', now)).toBe('over');
        expect(validity(null, now)).toBe('over');
    });

    test('a device gets a name that a person knows it by', () => {
        const webkit = 'AppleWebKit/537.36 (KHTML, like Gecko)';

        expect(
            guessDeviceName(
                `Mozilla/5.0 (Linux; Android 14) ${webkit} Chrome/126.0 Mobile Safari/537.36`,
            ),
        ).toBe('Chrome · Android');
        expect(
            guessDeviceName(
                `Mozilla/5.0 (Windows NT 10.0; Win64) ${webkit} Chrome/126.0 Safari/537.36 Edg/126.0`,
            ),
        ).toBe('Edge · Windows');
        expect(
            guessDeviceName(
                'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1 Version/17.5 Mobile Safari/604.1',
            ),
        ).toBe('Safari · iPhone');
        expect(guessDeviceName('')).toBe('');
    });

    test('a saved mark leaves the list once the copy shows it', () => {
        const now = Date.parse('2026-03-10T09:00:00Z');
        const ids = (queue: QueuedAttendance[]) =>
            finished(snapshot, queue, now);

        // Waiting ones never go, and what was not taken in can go at once.
        expect(ids([record()])).toEqual([]);
        expect(ids([answered('conflict')])).toEqual(['a']);
        expect(ids([answered('rejected')])).toEqual(['a']);
        // Taken in, but this copy is older: marked again, it would clash.
        expect(ids([answered('accepted')])).toEqual([]);
        expect(ids([{ ...answered('accepted'), student_id: 2 }])).toEqual([
            'a',
        ]);
        expect(
            ids([
                {
                    ...answered('accepted'),
                    client_recorded_at: '2026-03-08T03:05:00Z',
                },
            ]),
        ).toEqual(['a']);
    });
});

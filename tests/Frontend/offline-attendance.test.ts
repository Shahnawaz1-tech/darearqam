import { describe, expect, test } from 'vite-plus/test';
import {
    canMark,
    isFinal,
    registerRow,
    schoolDay,
    inSession,
    sessionsFor,
    syncState,
} from '@/lib/offline-attendance';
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
});

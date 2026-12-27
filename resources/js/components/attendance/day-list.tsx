import { StatusPill, useAttendanceWords } from '@/components/attendance/shared';
import { formatDate } from '@/components/exams/shared';
import { useI18n } from '@/lib/i18n';

export type AttendanceDay = {
    id: number;
    date: string;
    session: string;
    status: string;
    check_in: string | null;
    check_out: string | null;
};

/** Day by day, the newest first. The sessions of one day stand together. */
export function AttendanceDays({ days }: { days: AttendanceDay[] }) {
    const { t, locale } = useI18n();
    const words = useAttendanceWords();
    const byDate = new Map<string, AttendanceDay[]>();
    for (const day of days)
        byDate.set(day.date, [...(byDate.get(day.date) ?? []), day]);

    if (days.length === 0)
        return (
            <p className="py-3 text-sm text-muted-foreground">
                {t('parent.noAttendance')}
            </p>
        );

    return (
        <ul className="divide-y divide-border text-sm">
            {[...byDate].map(([date, sessions]) => (
                <li
                    key={date}
                    className="flex flex-wrap items-start justify-between gap-x-4 gap-y-1.5 py-2.5 first:pt-0"
                >
                    <p className="font-medium">{formatDate(date, locale)}</p>
                    <ul className="grid gap-1.5">
                        {sessions.map((session) => (
                            <li
                                key={session.id}
                                className="flex flex-wrap items-center justify-end gap-2 text-xs"
                            >
                                <span className="text-muted-foreground">
                                    <bdi>{session.session}</bdi>
                                    {(session.check_in ||
                                        session.check_out) && (
                                        <>
                                            {' · '}
                                            <bdi>
                                                {words.times(
                                                    session.check_in,
                                                    session.check_out,
                                                )}
                                            </bdi>
                                        </>
                                    )}
                                </span>
                                <StatusPill status={session.status} />
                            </li>
                        ))}
                    </ul>
                </li>
            ))}
        </ul>
    );
}

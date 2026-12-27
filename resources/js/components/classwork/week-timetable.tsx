import { Video } from 'lucide-react';
import { formatClock, WEEK, weekdayName } from '@/components/classwork/shared';
import { useI18n } from '@/lib/i18n';

export type Period = {
    id: number;
    weekday: number;
    startsAt: string;
    endsAt: string;
    subject: string | null;
    /** Only where a period is for one section of the class. */
    section?: string | null;
    teacher: string | null;
    room: string | null;
    liveUrl: string | null;
};

/** A week to read, of one student or a class. Days without a period are left out. */
export function WeekTimetable({
    periods,
    sections = false,
}: {
    periods: Period[];
    /** Say which section a period is for. A student knows the own one. */
    sections?: boolean;
}) {
    const { t, locale } = useI18n();
    const days = WEEK.map((weekday) => ({
        weekday,
        periods: periods.filter((period) => period.weekday === weekday),
    })).filter((day) => day.periods.length > 0);

    if (days.length === 0)
        return (
            <p className="py-3 text-sm text-muted-foreground">
                {t('parent.noTimetable')}
            </p>
        );

    return (
        <div className="grid gap-x-6 gap-y-4 sm:grid-cols-2 xl:grid-cols-3">
            {days.map((day) => (
                <section key={day.weekday} className="min-w-0">
                    <h3 className="border-b border-border pb-1.5 text-sm font-semibold">
                        {weekdayName(day.weekday, locale)}
                    </h3>
                    <ul className="divide-y divide-border">
                        {day.periods.map((period) => (
                            <li key={period.id} className="py-2.5 text-sm">
                                <p className="text-xs text-muted-foreground">
                                    <bdi dir="ltr">
                                        {formatClock(period.startsAt, locale)}
                                        {' – '}
                                        {formatClock(period.endsAt, locale)}
                                    </bdi>
                                </p>
                                <p className="font-medium break-words">
                                    <bdi>{period.subject ?? '—'}</bdi>
                                </p>
                                <p className="text-xs break-words text-muted-foreground">
                                    {[
                                        sections ? period.section : null,
                                        period.teacher,
                                        period.room,
                                    ]
                                        .filter(Boolean)
                                        .map((text, index) => (
                                            <span key={index}>
                                                {index > 0 && ' · '}
                                                <bdi>{text}</bdi>
                                            </span>
                                        ))}
                                </p>
                                {period.liveUrl && (
                                    <a
                                        href={period.liveUrl}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        className="mt-1 inline-flex min-h-8 items-center gap-1 font-medium text-brand-ink underline"
                                    >
                                        <Video
                                            className="size-4"
                                            aria-hidden="true"
                                        />
                                        {t('timetable.online')}
                                    </a>
                                )}
                            </li>
                        ))}
                    </ul>
                </section>
            ))}
        </div>
    );
}

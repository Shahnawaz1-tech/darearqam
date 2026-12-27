import { formatClock } from '@/components/classwork/shared';
import { useI18n } from '@/lib/i18n';
import { cardClass, formatDate } from './shared';

export type Duty = {
    id: number;
    exam: string;
    className: string | null;
    subject: string;
    date: string;
    time: string | null;
    endsAt: string | null;
    hall: string | null;
};

/** From when until when, in the numbers of the reader. */
export function clockSpan(
    from: string | null,
    until: string | null,
    locale: string,
): string {
    return [from, until]
        .filter((time) => time !== null)
        .map((time) => formatClock(time, locale))
        .join(' – ');
}

/** The papers that a teacher watches over, the next one first. */
export function WatchDuties({ duties }: { duties: Duty[] }) {
    const { t, locale } = useI18n();

    return (
        <section className={cardClass} aria-labelledby="watch-duties">
            <h2 id="watch-duties" className="text-lg font-semibold">
                {t('examTimetable.duties')}
            </h2>
            <ul className="mt-2 divide-y divide-border">
                {duties.map((duty) => (
                    <li
                        key={duty.id}
                        className="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-0.5 py-2.5 last:pb-0"
                    >
                        <p className="min-w-0 break-words">
                            <bdi className="font-semibold">{duty.subject}</bdi>
                            <span className="block text-sm text-muted-foreground">
                                <bdi>{duty.className}</bdi> ·{' '}
                                <bdi>{duty.exam}</bdi>
                                {duty.hall && (
                                    <>
                                        {' '}
                                        · <bdi>{duty.hall}</bdi>
                                    </>
                                )}
                            </span>
                        </p>
                        <p className="text-sm">
                            {formatDate(duty.date, locale)}
                            {duty.time && (
                                <bdi className="ms-2 text-muted-foreground">
                                    {clockSpan(duty.time, duty.endsAt, locale)}
                                </bdi>
                            )}
                        </p>
                    </li>
                ))}
            </ul>
        </section>
    );
}

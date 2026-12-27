import { Link } from '@inertiajs/react';
import { Clock, MapPin } from 'lucide-react';
import { useI18n } from '@/lib/i18n';
import { cardClass } from './shared';
import { clockSpan } from './watch-duties';

export type ComingPaper = {
    id: number;
    examId: number;
    exam: string;
    subject: string;
    className: string | null;
    date: string;
    time: string | null;
    endsAt: string | null;
    hall: string | null;
};

/** The next papers as leaves of a calendar, today's first. */
export function ComingPapers({
    papers,
    today,
    base,
}: {
    papers: ComingPaper[];
    today: string;
    base: string;
}) {
    const { t, locale } = useI18n();
    const part = (date: string, options: Intl.DateTimeFormatOptions) =>
        new Intl.DateTimeFormat(locale === 'en' ? 'en-PK' : `${locale}-PK`, {
            ...options,
            numberingSystem: 'latn',
            calendar: 'gregory',
        }).format(new Date(`${date}T00:00:00`));

    return (
        <section aria-labelledby="coming-papers">
            <h2 id="coming-papers" className="mb-2 text-sm font-semibold">
                {t('exams.comingPapers')}
            </h2>
            {/* One row to swipe on a phone, so the exams below stay in reach. */}
            <ul className="-mx-1 flex snap-x gap-3 overflow-x-auto px-1 pb-1 sm:grid sm:grid-cols-2 xl:grid-cols-3">
                {papers.map((paper) => {
                    const now = paper.date === today;

                    return (
                        <li
                            key={paper.id}
                            className="w-64 max-w-[85%] shrink-0 snap-start sm:w-auto sm:max-w-none"
                        >
                            <Link
                                href={`${base}/${paper.examId}?tab=dateSheet`}
                                className={`${cardClass} flex h-full items-stretch gap-3 !p-3 transition-colors hover:border-brand/40 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring ${now ? '!border-brand' : ''}`}
                            >
                                <span
                                    className={`grid w-14 shrink-0 content-center justify-items-center rounded-xl py-1.5 text-center ${now ? 'bg-brand text-brand-foreground' : 'bg-subtle text-foreground'}`}
                                >
                                    <span className="text-xs">
                                        {part(paper.date, { weekday: 'short' })}
                                    </span>
                                    <span className="text-xl leading-tight font-bold tabular-nums">
                                        {part(paper.date, { day: 'numeric' })}
                                    </span>
                                    <span className="text-xs">
                                        {part(paper.date, { month: 'short' })}
                                    </span>
                                </span>
                                <span className="min-w-0 self-center">
                                    <span className="flex flex-wrap items-center gap-x-2">
                                        <bdi className="font-semibold break-words">
                                            {paper.subject}
                                        </bdi>
                                        {now && (
                                            <span className="rounded-full bg-brand/10 px-2 text-xs font-semibold text-brand-ink">
                                                {t('exams.today')}
                                            </span>
                                        )}
                                    </span>
                                    <span className="block text-sm text-muted-foreground">
                                        <bdi>{paper.className}</bdi> ·{' '}
                                        <bdi>{paper.exam}</bdi>
                                    </span>
                                    <span className="mt-0.5 flex flex-wrap gap-x-3 text-xs text-muted-foreground">
                                        {paper.time && (
                                            <span className="inline-flex items-center gap-1">
                                                <Clock
                                                    aria-hidden="true"
                                                    className="size-3.5"
                                                />
                                                <bdi>
                                                    {clockSpan(
                                                        paper.time,
                                                        paper.endsAt,
                                                        locale,
                                                    )}
                                                </bdi>
                                            </span>
                                        )}
                                        {paper.hall && (
                                            <span className="inline-flex items-center gap-1">
                                                <MapPin
                                                    aria-hidden="true"
                                                    className="size-3.5"
                                                />
                                                <bdi>{paper.hall}</bdi>
                                            </span>
                                        )}
                                    </span>
                                </span>
                            </Link>
                        </li>
                    );
                })}
            </ul>
        </section>
    );
}

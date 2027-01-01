import { FileText } from 'lucide-react';
import {
    StatusPill,
    type StudentResult,
} from '@/components/exams/family-results';
import { formatDate } from '@/components/exams/shared';
import { cardClass } from '@/components/exams/shared';
import { clockSpan } from '@/components/exams/watch-duties';
import { formatClock } from '@/components/classwork/shared';
import { Pill } from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { useI18n, type TranslationKey } from '@/lib/i18n';

export type StudentSubject = {
    id: number;
    name: string;
    code: string;
    description: string;
    status: string;
    totalMarks: number;
    passingMarks: number;
    teacher: string;
};

export function SubjectGrid({ items }: { items: StudentSubject[] }) {
    const { t, n } = useI18n();

    return (
        <ul className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
            {items.map((subject) => (
                <li key={subject.id} className={`${cardClass} min-w-0`}>
                    <h2 className="font-semibold break-words">
                        <bdi>{subject.name}</bdi>
                    </h2>
                    {subject.code && (
                        <p className="text-xs text-muted-foreground">
                            <bdi dir="ltr">{subject.code}</bdi>
                        </p>
                    )}
                    <dl className="mt-3 grid grid-cols-2 gap-3 border-t border-border pt-3 text-sm">
                        <div className="min-w-0">
                            <dt className="text-xs text-muted-foreground">
                                {t('academics.teacher')}
                            </dt>
                            <dd className="break-words">
                                <bdi>{subject.teacher || '—'}</bdi>
                            </dd>
                        </div>
                        <div className="min-w-0">
                            <dt className="text-xs text-muted-foreground">
                                {t('studentHome.passFrom')}
                            </dt>
                            <dd>
                                <bdi dir="ltr">
                                    {n(subject.passingMarks)} /{' '}
                                    {n(subject.totalMarks)}
                                </bdi>
                            </dd>
                        </div>
                    </dl>
                    {subject.description && (
                        <p className="mt-3 text-sm break-words whitespace-pre-line text-muted-foreground">
                            <bdi>{subject.description}</bdi>
                        </p>
                    )}
                </li>
            ))}
        </ul>
    );
}

/** One published exam, with the marks of each subject and the card to print. */
export function ResultCard({ result }: { result: StudentResult }) {
    const { t, n, locale } = useI18n();

    return (
        <div className="min-w-0 text-sm">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <div className="min-w-0">
                    <p className="font-semibold break-words">
                        <bdi>{result.exam}</bdi>
                    </p>
                    <p className="mt-1 flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                        {formatDate(result.date?.slice(0, 10) ?? null, locale)}
                        <StatusPill status={result.status} />
                        {result.grade && (
                            <Pill tone="info">
                                <bdi>{result.grade}</bdi>
                            </Pill>
                        )}
                        <bdi dir="ltr">
                            {n(result.marks)}/{n(result.total)}
                            {result.percent !== null &&
                                ` · ${n(result.percent)}%`}
                        </bdi>
                    </p>
                </div>
                {result.card && (
                    <Button asChild size="sm" variant="outline">
                        <a
                            href={`/student/result/${result.examId}/print`}
                            target="_blank"
                            rel="noreferrer"
                        >
                            <FileText aria-hidden="true" />
                            {t('exams.card')}
                        </a>
                    </Button>
                )}
            </div>
            <dl className="mt-3 divide-y divide-border border-t border-border">
                {result.subjects.map((subject) => (
                    <div
                        key={subject.name}
                        className="flex justify-between gap-3 py-1.5"
                    >
                        <dt className="min-w-0 break-words">
                            <bdi>{subject.name}</bdi>
                        </dt>
                        <dd className="shrink-0">
                            {subject.absent ? (
                                t('exams.absent')
                            ) : (
                                <bdi dir="ltr">
                                    {subject.marks === null
                                        ? '—'
                                        : n(subject.marks)}{' '}
                                    / {n(subject.total)}
                                </bdi>
                            )}
                        </dd>
                    </div>
                ))}
            </dl>
        </div>
    );
}

export type StudentExam = {
    id: number;
    title: string;
    date: string | null;
    subject: string | null;
    time: string | null;
    endsAt: string | null;
    hall: string | null;
};

export function ExamDates({ exams }: { exams: StudentExam[] }) {
    const { t, locale } = useI18n();

    if (exams.length === 0)
        return (
            <p className="py-3 text-sm text-muted-foreground">
                {t('studentHome.noExams')}
            </p>
        );

    return (
        <ul className="divide-y divide-border text-sm">
            {exams.map((exam, index) => (
                <li
                    key={`${exam.id}-${index}`}
                    className="flex flex-wrap items-start justify-between gap-x-3 gap-y-1 py-2.5 first:pt-0"
                >
                    <div className="min-w-0">
                        <p className="font-medium break-words">
                            <bdi>{exam.subject || exam.title}</bdi>
                        </p>
                        <p className="text-xs break-words text-muted-foreground">
                            {[exam.subject && exam.title, exam.hall]
                                .filter(Boolean)
                                .map((text, position) => (
                                    <span key={position}>
                                        {position > 0 && ' · '}
                                        <bdi>{text}</bdi>
                                    </span>
                                ))}
                        </p>
                    </div>
                    <p className="text-end">
                        {formatDate(exam.date?.slice(0, 10) ?? null, locale)}
                        {exam.time && (
                            <bdi className="block text-xs text-muted-foreground">
                                {/^\d\d:\d\d/.test(exam.time)
                                    ? clockSpan(
                                          exam.time.slice(0, 5),
                                          exam.endsAt?.slice(0, 5) ?? null,
                                          locale,
                                      )
                                    : exam.time}
                            </bdi>
                        )}
                    </p>
                </li>
            ))}
        </ul>
    );
}

export type StudyDay = {
    date: string;
    hours: number;
    lastWeekHours: number;
};

/** Lesson hours of the days the student was present, this week beside the last. */
export function HoursChart({
    days,
    thisWeek,
    lastWeek,
}: {
    days: StudyDay[];
    thisWeek: number;
    lastWeek: number;
}) {
    const { t, n, locale } = useI18n();
    const max = Math.max(
        1,
        ...days.flatMap((day) => [day.hours, day.lastWeekHours]),
    );
    const weekday = new Intl.DateTimeFormat(
        locale === 'en' ? 'en-PK' : `${locale}-PK`,
        { weekday: 'short' },
    );
    const legend = [
        {
            color: 'bg-brand',
            text: t('studentHome.hoursThisWeek', { count: n(thisWeek) }),
        },
        {
            color: 'bg-border-strong',
            text: t('studentHome.hoursLastWeek', { count: n(lastWeek) }),
        },
    ];

    return (
        <div>
            <ul className="mb-3 flex flex-wrap gap-x-4 gap-y-1 text-sm">
                {legend.map((item) => (
                    <li key={item.text} className="flex items-center gap-2">
                        <span
                            aria-hidden="true"
                            className={`size-2.5 rounded-full ${item.color}`}
                        />
                        {item.text}
                    </li>
                ))}
            </ul>
            <div
                aria-hidden="true"
                className="flex h-36 items-end justify-around gap-1"
            >
                {days.map((day) => (
                    <div
                        key={day.date}
                        className="flex h-full min-w-0 flex-1 flex-col items-center justify-end gap-2"
                    >
                        <div className="flex w-full max-w-9 flex-1 items-end gap-1">
                            <span
                                className="w-1/2 rounded-t bg-border-strong"
                                style={{
                                    height: `${Math.max(2, (day.lastWeekHours / max) * 100)}%`,
                                }}
                            />
                            <span
                                className="w-1/2 rounded-t bg-brand"
                                style={{
                                    height: `${Math.max(2, (day.hours / max) * 100)}%`,
                                }}
                            />
                        </div>
                        <span className="text-xs text-muted-foreground">
                            {weekday.format(new Date(`${day.date}T00:00:00`))}
                        </span>
                    </div>
                ))}
            </div>
        </div>
    );
}

export type Prayer = {
    city: string | null;
    hijri: string | null;
    times: { name: string; time: string }[];
};

/** The prayer times of today. Nothing until the madrasa has set its place. */
export function PrayerStrip({ prayer }: { prayer: Prayer }) {
    const { t, locale } = useI18n();

    if (prayer.times.length === 0) return null;

    return (
        <section
            className={`${cardClass} flex flex-wrap items-center justify-between gap-x-6 gap-y-3`}
        >
            <div className="min-w-0">
                <h2 className="text-sm font-semibold">
                    {t('madrasa.prayerTimes')}
                    {prayer.city && (
                        <>
                            {' · '}
                            <bdi>{prayer.city}</bdi>
                        </>
                    )}
                </h2>
                {prayer.hijri && (
                    <p className="text-xs text-muted-foreground">
                        <bdi>{prayer.hijri}</bdi>
                    </p>
                )}
            </div>
            <dl className="grid w-full grid-cols-3 gap-3 text-center text-xs sm:w-auto sm:grid-cols-5 sm:gap-4">
                {prayer.times.map((item) => (
                    <div key={item.name} className="min-w-0">
                        <dt className="text-muted-foreground">
                            {t(`madrasa.prayer.${item.name}` as TranslationKey)}
                        </dt>
                        <dd className="font-semibold">
                            <bdi>
                                {/^\d\d:\d\d$/.test(item.time)
                                    ? formatClock(item.time, locale)
                                    : item.time}
                            </bdi>
                        </dd>
                    </div>
                ))}
            </dl>
        </section>
    );
}

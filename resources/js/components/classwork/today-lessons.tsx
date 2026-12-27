import { Video } from 'lucide-react';
import { formatClock } from '@/components/classwork/shared';
import { Pill } from '@/components/finance/shared';
import { useI18n } from '@/lib/i18n';

export type TodayLesson = {
    id: number;
    title: string;
    /** Such as the class or the teacher, the room and the topic. */
    details: (string | null)[];
    /** On the clock of the madrasa, such as 09:30. */
    startsAt: string;
    endsAt: string;
    liveUrl: string | null;
    isPast: boolean;
    isCurrent: boolean;
};

/** The lessons of today in their order, for a teacher or a student. */
export function TodayLessons({
    lessons,
    empty,
}: {
    lessons: TodayLesson[];
    empty: string;
}) {
    const { t, locale } = useI18n();

    if (lessons.length === 0)
        return <p className="py-2 text-sm text-muted-foreground">{empty}</p>;

    return (
        <ul className="divide-y divide-border text-sm">
            {lessons.map((lesson) => (
                <li
                    key={lesson.id}
                    className={`flex items-start gap-3 py-2.5 first:pt-0 ${lesson.isPast ? 'opacity-60' : ''}`}
                >
                    <span className="w-20 shrink-0 text-xs leading-5 text-muted-foreground">
                        <bdi className="block">
                            {formatClock(lesson.startsAt, locale)}
                        </bdi>
                        <bdi className="block">
                            {formatClock(lesson.endsAt, locale)}
                        </bdi>
                    </span>
                    <div className="min-w-0 flex-1">
                        <p className="font-medium break-words">
                            <bdi>{lesson.title || '—'}</bdi>
                        </p>
                        <p className="text-xs break-words text-muted-foreground">
                            {lesson.details
                                .filter(Boolean)
                                .map((text, position) => (
                                    <span key={position}>
                                        {position > 0 && ' · '}
                                        <bdi>{text}</bdi>
                                    </span>
                                ))}
                        </p>
                    </div>
                    <div className="flex shrink-0 flex-col items-end gap-1">
                        {lesson.isCurrent && (
                            <Pill tone="good">{t('teacherHome.now')}</Pill>
                        )}
                        {lesson.liveUrl && !lesson.isPast && (
                            <a
                                href={lesson.liveUrl}
                                target="_blank"
                                rel="noopener noreferrer"
                                className="inline-flex min-h-8 items-center gap-1 text-xs font-medium text-brand-ink underline"
                            >
                                <Video className="size-4" aria-hidden="true" />
                                {t('timetable.online')}
                            </a>
                        )}
                    </div>
                </li>
            ))}
        </ul>
    );
}

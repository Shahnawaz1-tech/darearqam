import { formatDate } from '@/components/exams/shared';
import { Pill } from '@/components/finance/shared';
import { useI18n } from '@/lib/i18n';
import { useStatusWords } from '@/lib/status-words';

export type HifzLesson = {
    id: number;
    date: string;
    type: string;
    para: number | null;
    page_from: number | null;
    page_to: number | null;
    /** How it was written down before pages had their own fields. */
    surah?: string | null;
    sabaq_para?: string | null;
    sabaq_revision?: string | null;
    grade: string | null;
    remarks: string | null;
};

const TONE = { excellent: 'good', good: 'info', needs_work: 'wait' } as const;

export function HifzGrade({ grade }: { grade: string }) {
    const word = useStatusWords();

    return (
        <Pill tone={TONE[grade as keyof typeof TONE] ?? 'quiet'}>
            {word(grade)}
        </Pill>
    );
}

/** Where in the Quran it was, as far as it was written down. */
export function HifzPlace({
    lesson,
}: {
    lesson: Pick<HifzLesson, 'para' | 'page_from' | 'page_to'> &
        Partial<HifzLesson>;
}) {
    const { t, n } = useI18n();
    const { page_from: from, page_to: to } = lesson;

    return (
        <bdi>
            {[
                lesson.para && t('hifzDaily.para', { para: n(lesson.para) }),
                lesson.surah,
                lesson.sabaq_para,
                lesson.sabaq_revision,
                from &&
                    t('hifzDaily.pages', {
                        pages:
                            to && to !== from ? `${n(from)}–${n(to)}` : n(from),
                    }),
            ]
                .filter(Boolean)
                .join(' · ')}
        </bdi>
    );
}

/** The latest lessons of one student, for the student and the parents. */
export function HifzLessons({ lessons }: { lessons: HifzLesson[] }) {
    const { t, locale } = useI18n();
    const word = useStatusWords();

    if (lessons.length === 0)
        return (
            <p className="py-3 text-sm text-muted-foreground">
                {t('family.noHifz')}
            </p>
        );

    return (
        <ul className="divide-y divide-border">
            {lessons.map((lesson) => (
                <li key={lesson.id} className="py-2.5 text-sm first:pt-0">
                    <div className="flex items-start justify-between gap-3">
                        <p className="min-w-0 font-medium break-words">
                            {word(lesson.type)}
                            <span className="ms-2 text-xs font-normal text-muted-foreground">
                                {formatDate(lesson.date.slice(0, 10), locale)}
                            </span>
                        </p>
                        {lesson.grade && <HifzGrade grade={lesson.grade} />}
                    </div>
                    <p className="text-xs text-muted-foreground">
                        <HifzPlace lesson={lesson} />
                    </p>
                    {lesson.remarks && (
                        <p className="mt-0.5 break-words whitespace-pre-line">
                            <bdi>{lesson.remarks}</bdi>
                        </p>
                    )}
                </li>
            ))}
        </ul>
    );
}

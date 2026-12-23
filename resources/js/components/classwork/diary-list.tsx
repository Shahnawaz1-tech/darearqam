import type { ReactNode } from 'react';
import { formatDate } from '@/components/exams/shared';
import { useI18n } from '@/lib/i18n';

export type DiaryEntry = {
    id: number;
    date: string;
    topic: string | null;
    homework: string | null;
    teacher: string | null;
    className?: string | null;
};

export function DiaryList({
    entries,
    actions,
}: {
    entries: DiaryEntry[];
    actions?: (id: number) => ReactNode;
}) {
    const { t, locale } = useI18n();

    if (entries.length === 0)
        return (
            <p className="py-6 text-center text-sm text-muted-foreground">
                {t('diary.none')}
            </p>
        );

    return (
        <ul className="divide-y divide-border">
            {entries.map((entry) => (
                <li key={entry.id} className="py-3 first:pt-0 last:pb-0">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <p className="font-medium">
                            {formatDate(entry.date, locale)}
                            {(entry.className || entry.teacher) && (
                                <span className="ms-2 text-sm font-normal text-muted-foreground">
                                    <bdi>
                                        {[entry.className, entry.teacher]
                                            .filter(Boolean)
                                            .join(' · ')}
                                    </bdi>
                                </span>
                            )}
                        </p>
                        {actions?.(entry.id)}
                    </div>
                    {entry.topic && (
                        <p className="mt-1 text-sm break-words">
                            <span className="text-muted-foreground">
                                {t('diary.topic')}:
                            </span>{' '}
                            <bdi>{entry.topic}</bdi>
                        </p>
                    )}
                    {entry.homework && (
                        <p className="mt-1 text-sm break-words whitespace-pre-line">
                            <span className="text-muted-foreground">
                                {t('diary.homework')}:
                            </span>{' '}
                            <bdi>{entry.homework}</bdi>
                        </p>
                    )}
                </li>
            ))}
        </ul>
    );
}

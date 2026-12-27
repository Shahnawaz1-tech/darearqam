import type { ReactNode } from 'react';
import { isolate } from '@/components/admissions/isolate';
import { formatDate } from '@/components/exams/shared';
import { useI18n } from '@/lib/i18n';

export type DiaryEntry = {
    id: number;
    date: string;
    subject?: string | null;
    section?: string | null;
    topic: string | null;
    classwork?: string | null;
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
                            {entry.subject && (
                                <>
                                    {' · '}
                                    <bdi>{entry.subject}</bdi>
                                </>
                            )}
                            <span className="block text-sm font-normal text-muted-foreground">
                                {[entry.className, entry.section, entry.teacher]
                                    .filter(Boolean)
                                    .map((text) => isolate(String(text)))
                                    .join(' · ')}
                            </span>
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
                    {entry.classwork && (
                        <p className="mt-1 text-sm break-words whitespace-pre-line">
                            <span className="text-muted-foreground">
                                {t('diary.classwork')}:
                            </span>{' '}
                            <bdi>{entry.classwork}</bdi>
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

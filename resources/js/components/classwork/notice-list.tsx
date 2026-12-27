import { formatDate } from '@/components/exams/shared';
import { Pill } from '@/components/finance/shared';
import { useI18n } from '@/lib/i18n';

export type NoticeItem = {
    id: number;
    title: string;
    body: string | null;
    date: string | null;
    isNew?: boolean;
};

/** The notices of the madrasa, for students and parents. */
export function NoticeList({
    notices,
    short = false,
}: {
    notices: NoticeItem[];
    /** Only the first lines, where the whole text is a click away. */
    short?: boolean;
}) {
    const { t, locale } = useI18n();

    if (notices.length === 0)
        return (
            <p className="py-3 text-sm text-muted-foreground">
                {t('teacherHome.noNotices')}
            </p>
        );

    return (
        <ul className="divide-y divide-border">
            {notices.map((notice) => (
                <li key={notice.id} className="py-3 text-sm first:pt-0">
                    <div className="flex items-start justify-between gap-3">
                        <p className="min-w-0 font-medium break-words">
                            <bdi>{notice.title}</bdi>
                        </p>
                        {notice.isNew && (
                            <Pill tone="info">{t('parent.new')}</Pill>
                        )}
                    </div>
                    <p className="text-xs text-muted-foreground">
                        {formatDate(notice.date?.slice(0, 10) ?? null, locale)}
                    </p>
                    {notice.body && (
                        <p
                            className={`mt-1 break-words whitespace-pre-line ${short ? 'line-clamp-2' : ''}`}
                        >
                            <bdi>{notice.body}</bdi>
                        </p>
                    )}
                </li>
            ))}
        </ul>
    );
}

import type { ReactNode } from 'react';
import { formatDate } from '@/components/exams/shared';
import { useI18n, type TranslationKey } from '@/lib/i18n';

export type Remark = {
    id: number;
    category: string;
    body: string;
    date: string;
    teacher: string | null;
};

const KNOWN = ['praise', 'progress', 'behaviour', 'attention', 'other'];

/** Older remarks may hold free text instead of one of the known kinds. */
export function RemarkCategory({ value }: { value: string }) {
    const { t } = useI18n();

    return (
        <bdi>
            {KNOWN.includes(value)
                ? t(`remarks.category.${value}` as TranslationKey)
                : value}
        </bdi>
    );
}

export function RemarkList({
    remarks,
    actions,
}: {
    remarks: (Remark & {
        student?: string | null;
        className?: string | null;
    })[];
    actions?: (id: number) => ReactNode;
}) {
    const { t, locale } = useI18n();

    if (remarks.length === 0)
        return (
            <p className="py-6 text-center text-sm text-muted-foreground">
                {t('remarks.none')}
            </p>
        );

    return (
        <ul className="divide-y divide-border">
            {remarks.map((remark) => (
                <li key={remark.id} className="py-3 first:pt-0 last:pb-0">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <p className="font-medium break-words">
                            {remark.student && (
                                <>
                                    <bdi>{remark.student}</bdi>
                                    {' · '}
                                </>
                            )}
                            <RemarkCategory value={remark.category} />
                        </p>
                        {actions?.(remark.id)}
                    </div>
                    <p className="mt-1 text-sm break-words whitespace-pre-line">
                        <bdi>{remark.body}</bdi>
                    </p>
                    <p className="mt-1 text-xs text-muted-foreground">
                        <bdi>
                            {[
                                formatDate(remark.date, locale),
                                remark.className,
                                remark.teacher,
                            ]
                                .filter(Boolean)
                                .join(' · ')}
                        </bdi>
                    </p>
                </li>
            ))}
        </ul>
    );
}

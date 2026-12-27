import {
    EmptyCard,
    Pager,
    type Paginated,
} from '@/components/classwork/shared';
import { Filters } from '@/components/academics/filters';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import { cardClass, formatDateTime, MarkValue, type Paper } from './shared';

export type HistoryEntry = {
    id: number;
    action: string;
    by: string | null;
    at: string | null;
    reason: string | null;
    student: string | null;
    subject: string | null;
    old: number | 'absent' | null;
    new: number | 'absent' | null;
    attempt: number | null;
    students: number | null;
    /** Published although these students had marks missing. */
    incomplete: number | null;
};
export type HistoryFilters = { kind: string; subject: string; search: string };

const TONES: Record<string, string> = {
    publish: 'bg-success-ink',
    marks_submitted: 'bg-success-ink',
    reopen: 'bg-info-ink',
    marks_reopened: 'bg-info-ink',
    recheck_corrected: 'bg-info-ink',
    post_publish_edit: 'bg-warning-ink',
    mark_changed: 'bg-warning-ink',
    mark_removed: 'bg-danger-ink',
    unpublish: 'bg-danger-ink',
    cancel: 'bg-danger-ink',
};

/** Who did what to the exam and its marks, when and why. Nobody can edit it. */
export function HistoryTab({
    url,
    history,
    filters,
    papers,
}: {
    url: string;
    history: Paginated<HistoryEntry>;
    filters: HistoryFilters;
    papers: Paper[];
}) {
    const { t } = useI18n();
    const values = {
        history_kind: filters.kind,
        history_subject: filters.subject,
        search: filters.search,
    };
    const used = Object.values(values).some(Boolean);

    return (
        <div className="grid gap-3">
            {(used || history.data.length > 0) && (
                <Filters
                    url={url}
                    values={values}
                    keep={{ tab: 'history' }}
                    search={t('exams.findStudent')}
                    fields={[
                        {
                            name: 'history_kind',
                            label: t('exams.historyKind'),
                            options: [
                                {
                                    value: 'marks',
                                    label: t('exams.historyMarks'),
                                },
                                {
                                    value: 'exam',
                                    label: t('exams.historyExam'),
                                },
                            ],
                        },
                        {
                            name: 'history_subject',
                            label: t('exams.chooseSubject'),
                            options: papers.map((paper) => ({
                                value: paper.subject_id,
                                label: paper.name,
                            })),
                        },
                    ]}
                />
            )}
            {history.data.length === 0 ? (
                <EmptyCard>
                    {t(used ? 'classwork.noMatches' : 'exams.historyEmpty')}
                </EmptyCard>
            ) : (
                <AuditList entries={history.data} />
            )}
            <Pager links={history.links} />
        </div>
    );
}

export function AuditList({
    entries,
    plain = false,
}: {
    entries: HistoryEntry[];
    /** Inside a dialog that names the student already. */
    plain?: boolean;
}) {
    const { t, n, locale } = useI18n();

    return (
        <ol className={plain ? 'grid ps-1' : `${cardClass} grid`}>
            {entries.map((entry) => (
                <li
                    key={entry.id}
                    className="relative border-s border-border ps-5 pb-5 text-sm last:border-transparent last:pb-0"
                >
                    <span
                        aria-hidden="true"
                        className={`absolute -start-[5px] top-1.5 size-2.5 rounded-full ring-4 ring-card ${TONES[entry.action] ?? 'bg-brand'}`}
                    />
                    <p className="font-semibold">
                        {t(`exams.history.${entry.action}` as TranslationKey)}
                        {!plain && entry.student && (
                            <>
                                {': '}
                                <bdi>{entry.student}</bdi>
                            </>
                        )}
                        {!plain && entry.subject && (
                            <>
                                {entry.student ? ' · ' : ': '}
                                <bdi>{entry.subject}</bdi>
                            </>
                        )}
                        {(entry.old !== null || entry.new !== null) && (
                            <>
                                {' ('}
                                <MarkValue value={entry.old} />{' '}
                                <span
                                    aria-hidden="true"
                                    className="inline-block rtl:-scale-x-100"
                                >
                                    →
                                </span>{' '}
                                <MarkValue value={entry.new} />
                                {')'}
                            </>
                        )}
                        {entry.attempt !== null && (
                            <>
                                {' · '}
                                {t('exams.attemptNo', {
                                    number: n(entry.attempt),
                                })}
                            </>
                        )}
                        {entry.students !== null && (
                            <>
                                {' · '}
                                {t('exams.studentCount', {
                                    count: n(entry.students),
                                })}
                            </>
                        )}
                    </p>
                    {entry.incomplete !== null && (
                        <p>
                            {t('exams.incomplete', { n: n(entry.incomplete) })}
                        </p>
                    )}
                    <p className="text-muted-foreground">
                        <bdi>{entry.by ?? '—'}</bdi>
                        {entry.at && (
                            <>
                                {' · '}
                                <bdi>{formatDateTime(entry.at, locale)}</bdi>
                            </>
                        )}
                    </p>
                    {entry.reason && (
                        <p className="mt-1 break-words">
                            <bdi>{entry.reason}</bdi>
                        </p>
                    )}
                </li>
            ))}
        </ol>
    );
}

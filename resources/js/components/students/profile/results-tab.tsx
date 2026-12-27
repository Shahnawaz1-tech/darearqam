import { ClipboardList, Printer } from 'lucide-react';
import { useAttendanceWords } from '@/components/attendance/shared';
import { formatDate, typeKey } from '@/components/exams/shared';
import { Pill } from '@/components/finance/shared';
import { Nothing, Section } from '@/components/students/profile/shared';
import type { Exam } from '@/components/students/profile/types';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import { cn } from '@/lib/utils';

export function ResultsTab({ exams }: { exams: Exam[] }) {
    const { t } = useI18n();

    if (exams.length === 0)
        return (
            <Section title={t('studentProfile.results')} icon={ClipboardList}>
                <Nothing
                    icon={ClipboardList}
                    title={t('studentProfile.noExaminationResults')}
                    hint={t('studentProfile.publishedOrRecordedResultsWill')}
                />
            </Section>
        );

    return (
        <div className="grid items-start gap-5 xl:grid-cols-2">
            {exams.map((exam) => (
                <ExamCard key={exam.id} exam={exam} />
            ))}
        </div>
    );
}

function ExamCard({ exam }: { exam: Exam }) {
    const { t, n, locale } = useI18n();
    const words = useAttendanceWords();
    const { summary } = exam;

    return (
        <Section
            title={exam.title}
            icon={ClipboardList}
            hint={[
                t(typeKey(exam.type)),
                exam.date && formatDate(exam.date, locale),
            ]
                .filter(Boolean)
                .join(' · ')}
            actions={
                <>
                    {!exam.published && (
                        <Pill tone="wait">{t('exams.status.draft')}</Pill>
                    )}
                    {exam.print && (
                        <Button asChild size="sm" variant="outline">
                            <a
                                href={exam.print}
                                target="_blank"
                                rel="noopener"
                                aria-label={`${t('exams.card')}: ${exam.title}`}
                            >
                                <Printer aria-hidden="true" />
                                {t('exams.card')}
                            </a>
                        </Button>
                    )}
                </>
            }
        >
            {summary ? (
                <dl className="mb-4 grid grid-cols-2 gap-px overflow-hidden rounded-xl border border-border bg-border sm:grid-cols-4">
                    {(
                        [
                            [
                                t('studentProfile.percentage'),
                                summary.incomplete
                                    ? '—'
                                    : words.percent(summary.percentage),
                            ],
                            [
                                t('exams.totalMarks'),
                                <bdi key="marks" dir="ltr">
                                    {n(summary.obtained)} / {n(summary.total)}
                                </bdi>,
                            ],
                            [
                                t('exams.position'),
                                summary.position === null
                                    ? '—'
                                    : n(summary.position),
                            ],
                            [
                                t('studentProfile.result'),
                                <span
                                    key="result"
                                    className={
                                        summary.incomplete
                                            ? 'text-warning-ink'
                                            : summary.passed
                                              ? 'text-success-ink'
                                              : 'text-danger-ink'
                                    }
                                >
                                    {[
                                        t(
                                            summary.incomplete
                                                ? 'exams.incompleteResult'
                                                : summary.passed
                                                  ? 'exams.pass'
                                                  : 'exams.fail',
                                        ),
                                        summary.grade,
                                    ]
                                        .filter(Boolean)
                                        .join(' · ')}
                                </span>,
                            ],
                        ] as const
                    ).map(([label, value]) => (
                        <div key={label} className="min-w-0 bg-card px-3 py-2">
                            <dt className="text-xs text-muted-foreground">
                                {label}
                            </dt>
                            <dd className="mt-0.5 text-sm font-bold tabular-nums">
                                {value}
                            </dd>
                        </div>
                    ))}
                </dl>
            ) : (
                !exam.published && (
                    <p className="mb-4 text-sm text-muted-foreground">
                        {t('studentProfile.draftResult')}
                    </p>
                )
            )}
            <div className="-mx-4 overflow-x-auto sm:-mx-5">
                <table className="w-full text-sm">
                    <caption className="sr-only">{exam.title}</caption>
                    <thead className="border-y border-border bg-muted text-xs text-muted-foreground">
                        <tr>
                            <th
                                scope="col"
                                className="py-2 ps-4 pe-2 text-start font-medium sm:ps-5"
                            >
                                {t('studentProfile.subject')}
                            </th>
                            <th
                                scope="col"
                                className="px-2 py-2 text-end font-medium"
                            >
                                {t('studentProfile.marks')}
                            </th>
                            <th
                                scope="col"
                                className="hidden px-2 py-2 text-end font-medium sm:table-cell"
                            >
                                {t('exams.passMarks')}
                            </th>
                            <th
                                scope="col"
                                className="py-2 ps-2 pe-4 text-end font-medium sm:pe-5"
                            >
                                {t('studentProfile.grade')}
                            </th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-border">
                        {exam.subjects.map((row, index) => (
                            <tr key={index}>
                                <th
                                    scope="row"
                                    className="py-2.5 ps-4 pe-2 text-start font-medium break-words sm:ps-5"
                                >
                                    <bdi>{row.subject}</bdi>
                                </th>
                                <td
                                    className={cn(
                                        'px-2 py-2.5 text-end whitespace-nowrap tabular-nums',
                                        row.absent ||
                                            (row.obtained !== null &&
                                                !row.passed)
                                            ? 'font-semibold text-danger-ink'
                                            : '',
                                    )}
                                >
                                    {row.absent ? (
                                        t('exams.absent')
                                    ) : row.obtained === null ? (
                                        <span className="text-muted-foreground">
                                            {t('studentProfile.notEntered')}
                                        </span>
                                    ) : (
                                        <bdi dir="ltr">
                                            {n(row.obtained)} / {n(row.total)}
                                        </bdi>
                                    )}
                                </td>
                                <td className="hidden px-2 py-2.5 text-end text-muted-foreground tabular-nums sm:table-cell">
                                    {n(row.passing)}
                                </td>
                                <td className="py-2.5 ps-2 pe-4 text-end sm:pe-5">
                                    <bdi>{row.grade ?? '—'}</bdi>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </Section>
    );
}

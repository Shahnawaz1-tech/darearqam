import { Link } from '@inertiajs/react';
import { NotebookPen } from 'lucide-react';
import { linkClass } from '@/components/academics/shared';
import { formatDate } from '@/components/exams/shared';
import { Pill, Stat, Stats, Table } from '@/components/finance/shared';
import { Nothing, Section } from '@/components/students/profile/shared';
import type { Homework } from '@/components/students/profile/types';
import { useI18n } from '@/lib/i18n';

const TONES = {
    pending: 'quiet',
    submitted: 'info',
    late: 'wait',
    graded: 'good',
} as const;

export function HomeworkTab({ homework }: { homework: Homework[] }) {
    const { t, n, locale } = useI18n();
    const count = (test: (work: Homework) => boolean) =>
        n(homework.filter(test).length);
    const overdue = homework.filter((work) => work.overdue).length;

    if (homework.length === 0)
        return (
            <Section title={t('homework.title')} icon={NotebookPen}>
                <Nothing
                    icon={NotebookPen}
                    title={t('studentProfile.noHomework')}
                    hint={t('studentProfile.noHomeworkHint')}
                />
            </Section>
        );

    return (
        <div className="grid gap-5">
            <Stats>
                <Stat
                    label={t('homework.status.graded')}
                    value={count((work) => work.status === 'graded')}
                    tone="good"
                />
                <Stat
                    label={t('homework.status.submitted')}
                    value={count((work) =>
                        ['submitted', 'late'].includes(work.status),
                    )}
                />
                <Stat
                    label={t('homework.open')}
                    value={count(
                        (work) => work.status === 'pending' && !work.overdue,
                    )}
                />
                <Stat
                    label={t('studentProfile.missed')}
                    value={n(overdue)}
                    tone={overdue > 0 ? 'bad' : 'plain'}
                />
            </Stats>
            <Section title={t('homework.title')} icon={NotebookPen}>
                <Table
                    label={t('homework.title')}
                    rows={homework}
                    columns={[
                        {
                            label: t('homework.name'),
                            main: true,
                            cell: (work) => (
                                <Link href={work.url} className={linkClass}>
                                    <bdi>{work.title}</bdi>
                                </Link>
                            ),
                        },
                        {
                            label: t('studentProfile.subject'),
                            cell: (work) => <bdi>{work.subject ?? '—'}</bdi>,
                        },
                        {
                            label: t('studentProfile.dueDate'),
                            cell: (work) => formatDate(work.due, locale),
                        },
                        {
                            label: t('dash.status'),
                            cell: (work) =>
                                work.overdue ? (
                                    <Pill tone="bad">
                                        {t('studentProfile.missed')}
                                    </Pill>
                                ) : (
                                    <Pill tone={TONES[work.status]}>
                                        {t(`homework.status.${work.status}`)}
                                    </Pill>
                                ),
                        },
                        {
                            label: t('studentProfile.marks'),
                            amount: true,
                            cell: (work) =>
                                work.marks === null ? (
                                    '—'
                                ) : (
                                    <bdi dir="ltr" className="tabular-nums">
                                        {n(work.marks)}
                                        {work.total !== null &&
                                            ` / ${n(work.total)}`}
                                    </bdi>
                                ),
                        },
                        {
                            label: t('studentProfile.remarks'),
                            cell: (work) => (
                                <bdi className="break-words">
                                    {work.feedback ?? '—'}
                                </bdi>
                            ),
                        },
                    ]}
                />
            </Section>
        </div>
    );
}

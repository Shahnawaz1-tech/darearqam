import { Head, Link } from '@inertiajs/react';
import { Facts, linkClass } from '@/components/academics/shared';
import { EmptyCard } from '@/components/classwork/shared';
import { Table } from '@/components/finance/shared';
import { MiqdarFilters } from '@/components/miqdar/filters';
import {
    Meter,
    MiqdarPage,
    StatusPill,
    Title,
} from '@/components/miqdar/shared';
import { TrackTable } from '@/components/miqdar/track-table';
import type {
    Choices,
    FilterValues,
    SubjectRow,
    Summary,
    TrackRow,
} from '@/components/miqdar/types';
import { address } from '@/components/miqdar/words';
import { useI18n } from '@/lib/i18n';

/** Subject by subject. A chosen subject shows every class that studies it. */
export default function MiqdarSubjects({
    subjects,
    classes,
    summary,
    filters,
    choices,
    base,
}: {
    subjects: SubjectRow[];
    classes: TrackRow[] | null;
    summary: Summary;
    filters: FilterValues;
    choices: Choices;
    base: string;
}) {
    const { t, n } = useI18n();
    const url = `${base}/subjects`;
    const behind = classes?.filter((row) => row.status === 'behind') ?? [];
    const name = subjects.length === 1 ? subjects[0].subject : null;

    return (
        <MiqdarPage
            base={base}
            title={classes && name ? name : t('miqdar.subjectWise')}
            hint={t(
                classes
                    ? 'miqdar.subjectWiseOneHint'
                    : 'miqdar.subjectWiseHint',
            )}
            actions={
                classes && (
                    <Link
                        href={address(url, {
                            ...filters,
                            from: '',
                            subject: '',
                        })}
                        className={`text-sm ${linkClass}`}
                    >
                        {t('miqdar.allSubjects')}
                    </Link>
                )
            }
        >
            <Head title={t('miqdar.subjectWise')} />
            <MiqdarFilters url={url} values={filters} choices={choices} day />
            {subjects.length === 0 ? (
                <EmptyCard>
                    {t(
                        choices.classes.length > 0
                            ? 'miqdar.noMatch'
                            : 'miqdar.noSyllabus',
                    )}
                </EmptyCard>
            ) : classes === null ? (
                <Table
                    label={t('miqdar.subjectWise')}
                    rows={subjects.map((row) => ({ ...row, id: row.key }))}
                    columns={[
                        {
                            label: t('miqdar.subject'),
                            main: true,
                            cell: (row) => (
                                <Title
                                    href={address(url, {
                                        ...filters,
                                        from: '',
                                        subject: row.subject_id,
                                    })}
                                >
                                    {row.subject}
                                </Title>
                            ),
                        },
                        {
                            label: t('miqdar.completed'),
                            cell: (row) => (
                                <Meter
                                    percent={row.percent}
                                    planned={row.planned_percent}
                                />
                            ),
                        },
                        {
                            label: t('nav.classes'),
                            amount: true,
                            cell: (row) => n(row.classes),
                        },
                        {
                            label: t('miqdar.topicsDone'),
                            amount: true,
                            cell: (row) =>
                                t('miqdar.ofTotal', {
                                    done: n(row.topics.completed),
                                    total: n(row.topics.total),
                                }),
                        },
                        {
                            label: t('miqdar.classesBehind'),
                            amount: true,
                            cell: (row) => n(row.statuses.behind),
                        },
                        {
                            label: t('miqdar.statusLabel'),
                            cell: (row) => <StatusPill status={row.status} />,
                        },
                    ]}
                />
            ) : (
                <>
                    <Facts
                        items={[
                            [
                                t('miqdar.overall'),
                                <Meter
                                    key="meter"
                                    wide
                                    percent={summary.percent}
                                    planned={summary.planned}
                                />,
                            ],
                            [t('nav.classes'), n(classes.length)],
                            [
                                t('miqdar.topicsDone'),
                                t('miqdar.ofTotal', {
                                    done: n(summary.topics.completed),
                                    total: n(summary.topics.total),
                                }),
                            ],
                            [t('miqdar.classesBehind'), n(behind.length)],
                        ]}
                    />
                    <TrackTable
                        label={t('miqdar.subjectWise')}
                        rows={classes}
                        base={base}
                        by="class"
                    />
                    <section className="grid gap-3">
                        <h2 className="text-lg font-semibold">
                            {t('miqdar.plannedActual')}
                        </h2>
                        <TrackTable
                            label={t('miqdar.plannedActual')}
                            rows={classes}
                            base={base}
                            by="class"
                            dates
                        />
                    </section>
                </>
            )}
        </MiqdarPage>
    );
}

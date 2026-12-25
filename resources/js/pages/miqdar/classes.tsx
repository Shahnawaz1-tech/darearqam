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
    ClassRow,
    FilterValues,
    Summary,
    TrackRow,
} from '@/components/miqdar/types';
import { address, placeName, useWords } from '@/components/miqdar/words';
import { useI18n } from '@/lib/i18n';

/** Class by class. A chosen class shows all its subjects. */
export default function MiqdarClasses({
    classes,
    subjects,
    summary,
    filters,
    choices,
    base,
}: {
    classes: ClassRow[];
    subjects: TrackRow[] | null;
    summary: Summary;
    filters: FilterValues;
    choices: Choices;
    base: string;
}) {
    const { t, n } = useI18n();
    const words = useWords();
    const url = `${base}/classes`;
    const open = (row: ClassRow) =>
        address(url, {
            ...filters,
            from: '',
            class: row.class_id,
            section: row.section_id,
        });
    const chosen = classes.length === 1 ? classes[0] : null;
    const name = choices.classes.find(
        (item) => String(item.id) === filters.class,
    )?.name;

    return (
        <MiqdarPage
            base={base}
            title={subjects && name ? name : t('miqdar.classWise')}
            hint={t(
                subjects ? 'miqdar.classWiseOneHint' : 'miqdar.classWiseHint',
            )}
            actions={
                subjects && (
                    <Link
                        href={address(url, {
                            ...filters,
                            from: '',
                            class: '',
                            section: '',
                        })}
                        className={`text-sm ${linkClass}`}
                    >
                        {t('miqdar.allClasses')}
                    </Link>
                )
            }
        >
            <Head title={t('miqdar.classWise')} />
            <MiqdarFilters url={url} values={filters} choices={choices} day />
            {classes.length === 0 ? (
                <EmptyCard>
                    {t(
                        choices.classes.length > 0
                            ? 'miqdar.noMatch'
                            : 'miqdar.noSyllabus',
                    )}
                </EmptyCard>
            ) : subjects === null ? (
                <Table
                    label={t('miqdar.classWise')}
                    rows={classes.map((row) => ({ ...row, id: row.key }))}
                    columns={[
                        {
                            label: t('classwork.class'),
                            main: true,
                            cell: (row) => (
                                <>
                                    <Title href={open(row)}>
                                        {placeName(row)}
                                    </Title>
                                    {row.department && (
                                        <span className="block text-xs font-normal text-muted-foreground">
                                            <bdi>{row.department}</bdi>
                                        </span>
                                    )}
                                </>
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
                            label: t('nav.subjects'),
                            amount: true,
                            cell: (row) => n(row.subjects),
                        },
                        {
                            label: t('miqdar.finishedCount'),
                            amount: true,
                            cell: (row) => n(row.statuses.completed),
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
                            label: t('miqdar.behindCount'),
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
                    {chosen && (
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
                                [
                                    t('miqdar.topicsDone'),
                                    t('miqdar.ofTotal', {
                                        done: n(summary.topics.completed),
                                        total: n(summary.topics.total),
                                    }),
                                ],
                                [
                                    t('miqdar.lateTopics'),
                                    n(summary.topics.late),
                                ],
                                [
                                    t('miqdar.finishedCount'),
                                    t('miqdar.ofTotal', {
                                        done: n(summary.statuses.completed),
                                        total: n(summary.keys.length),
                                    }),
                                ],
                            ]}
                        />
                    )}
                    {!chosen && (
                        <p className="text-sm text-muted-foreground">
                            {t('miqdar.sectionsApart', {
                                percent: words.percent(summary.percent),
                            })}
                        </p>
                    )}
                    <TrackTable
                        label={t('miqdar.classWise')}
                        rows={subjects}
                        base={base}
                        by={chosen ? 'subject' : 'both'}
                    />
                </>
            )}
        </MiqdarPage>
    );
}

import { Head, Link } from '@inertiajs/react';
import {
    AlertTriangle,
    BookOpenCheck,
    CheckCircle2,
    ListChecks,
} from 'lucide-react';
import { linkClass } from '@/components/academics/shared';
import { StatCard } from '@/components/admin/stat-card';
import { EmptyCard } from '@/components/classwork/shared';
import { formatDate } from '@/components/exams/shared';
import { Panel, Table } from '@/components/finance/shared';
import { CoverageBars } from '@/components/miqdar/coverage-bars';
import { MiqdarFilters } from '@/components/miqdar/filters';
import { EntryLines, MiqdarPage, PlanLines } from '@/components/miqdar/shared';
import { TeacherTable } from '@/components/miqdar/teacher-table';
import { TrackTable } from '@/components/miqdar/track-table';
import type {
    Choices,
    ClassRow,
    Entry,
    FilterValues,
    Plan,
    SubjectRow,
    Summary,
    TeacherRow,
    Total,
    TrackRow,
} from '@/components/miqdar/types';
import { address, placeName, useWords } from '@/components/miqdar/words';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';

export default function MiqdarDashboard({
    summary,
    units,
    classes,
    subjects,
    teachers,
    attention,
    upcoming,
    recent,
    filters,
    choices,
    base,
    canManage,
}: {
    summary: Summary;
    units: Total[];
    classes: ClassRow[];
    subjects: SubjectRow[];
    teachers: TeacherRow[];
    attention: TrackRow[];
    upcoming: Plan[];
    recent: Entry[];
    filters: FilterValues;
    choices: Choices;
    base: string;
    canManage: boolean;
}) {
    const { t, n, locale } = useI18n();
    const words = useWords();
    const { statuses, topics } = summary;
    const keep = { session: filters.session, to: filters.to };

    return (
        <MiqdarPage
            base={base}
            title={t('miqdar.dashboard')}
            hint={t('miqdar.dashboardHint')}
        >
            <Head title={t('miqdar.dashboard')} />
            <MiqdarFilters
                url={`${base}/dashboard`}
                values={filters}
                choices={choices}
                period
            />
            {summary.keys.length === 0 ? (
                <EmptyCard>
                    {choices.classes.length > 0
                        ? t('miqdar.noMatch')
                        : t('miqdar.noSyllabus')}
                    {canManage && choices.classes.length === 0 && (
                        <span className="mt-3 block">
                            <Button asChild>
                                <Link href={`${base}/syllabi`}>
                                    {t('miqdar.openLibrary')}
                                </Link>
                            </Button>
                        </span>
                    )}
                </EmptyCard>
            ) : (
                <>
                    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        <StatCard
                            label={t('miqdar.overall')}
                            value={words.percent(summary.percent)}
                            icon={BookOpenCheck}
                            progress={summary.percent}
                            hint={
                                summary.planned === null
                                    ? t('miqdar.overallHint')
                                    : t('miqdar.plannedBy', {
                                          percent: words.percent(
                                              summary.planned,
                                          ),
                                          date: formatDate(filters.to, locale),
                                      })
                            }
                        />
                        <StatCard
                            label={t('miqdar.topicsDone')}
                            value={t('miqdar.ofTotal', {
                                done: n(topics.completed),
                                total: n(topics.total),
                            })}
                            icon={ListChecks}
                            tone="info"
                            hint={t('miqdar.topicsLeft', {
                                count: n(topics.remaining),
                            })}
                        />
                        <StatCard
                            label={t('miqdar.behindCount')}
                            value={n(statuses.behind)}
                            icon={AlertTriangle}
                            tone={statuses.behind > 0 ? 'danger' : 'success'}
                            hint={t('miqdar.onTrackCount', {
                                count: n(statuses.on_track + statuses.ahead),
                            })}
                        />
                        <StatCard
                            label={t('miqdar.finishedCount')}
                            value={n(statuses.completed)}
                            icon={CheckCircle2}
                            tone="success"
                            hint={t('miqdar.runningCount', {
                                count: n(
                                    summary.keys.length -
                                        statuses.completed -
                                        statuses.not_ready,
                                ),
                            })}
                        />
                    </div>
                    <p className="text-sm text-muted-foreground">
                        {t('miqdar.notLearning')}
                    </p>

                    {attention.length > 0 && (
                        <section className="grid gap-3">
                            <h2 className="text-lg font-semibold">
                                {t('miqdar.behindTitle')}
                            </h2>
                            <TrackTable
                                label={t('miqdar.behindTitle')}
                                rows={attention}
                                base={base}
                                by="both"
                                dates
                            />
                        </section>
                    )}

                    <div className="grid gap-4 lg:grid-cols-2">
                        <Panel
                            title={t('miqdar.byClass')}
                            hint={t('miqdar.markHint')}
                        >
                            <CoverageBars
                                empty={t('miqdar.noMatch')}
                                rows={classes.map((row) => ({
                                    key: row.key,
                                    name: placeName(row),
                                    note: t('miqdar.subjectCount', {
                                        count: n(row.subjects),
                                    }),
                                    href: address(`${base}/classes`, {
                                        ...keep,
                                        class: row.class_id,
                                        section: row.section_id,
                                    }),
                                    percent: row.percent,
                                    planned: row.planned_percent,
                                    status: row.status,
                                }))}
                            />
                        </Panel>
                        <Panel
                            title={t('miqdar.bySubject')}
                            hint={t('miqdar.markHint')}
                        >
                            <CoverageBars
                                empty={t('miqdar.noMatch')}
                                rows={subjects.map((row) => ({
                                    key: row.key,
                                    name: row.subject,
                                    note: t('miqdar.classCount', {
                                        count: n(row.classes),
                                    }),
                                    href: address(`${base}/subjects`, {
                                        ...keep,
                                        subject: row.subject_id,
                                    }),
                                    percent: row.percent,
                                    planned: row.planned_percent,
                                    status: row.status,
                                }))}
                            />
                        </Panel>
                        <Panel
                            title={t('miqdar.upcoming')}
                            hint={t('miqdar.upcomingHint')}
                            actions={
                                <Link
                                    href={`${base}/planner`}
                                    className={`text-sm ${linkClass}`}
                                >
                                    {t('miqdar.openPlanner')}
                                </Link>
                            }
                        >
                            <PlanLines
                                plans={upcoming.slice(0, 8)}
                                empty={t('miqdar.noPlans')}
                            />
                        </Panel>
                        <Panel
                            title={t('miqdar.recent')}
                            hint={t('miqdar.periodHint', {
                                from: formatDate(filters.from, locale),
                                to: formatDate(filters.to, locale),
                            })}
                            actions={
                                <Link
                                    href={`${base}/history`}
                                    className={`text-sm ${linkClass}`}
                                >
                                    {t('miqdar.openHistory')}
                                </Link>
                            }
                        >
                            <EntryLines
                                entries={recent}
                                empty={t('miqdar.noEntries')}
                            />
                        </Panel>
                    </div>

                    {units.length > 0 && (
                        <section className="grid gap-3">
                            <h2 className="text-lg font-semibold">
                                {t('miqdar.units')}
                            </h2>
                            <Table
                                label={t('miqdar.units')}
                                rows={units.map((unit) => ({
                                    ...unit,
                                    id: `${unit.measure}|${unit.unit_label}`,
                                }))}
                                columns={[
                                    {
                                        label: t('miqdar.unitLabel'),
                                        main: true,
                                        cell: (row) => (
                                            <bdi>
                                                {words.unit(
                                                    row.measure,
                                                    row.unit_label,
                                                )}
                                            </bdi>
                                        ),
                                    },
                                    {
                                        label: t('miqdar.planned'),
                                        amount: true,
                                        cell: (row) => n(row.planned),
                                    },
                                    {
                                        label: t('miqdar.completed'),
                                        amount: true,
                                        cell: (row) => n(row.done),
                                    },
                                    {
                                        label: t('miqdar.remaining'),
                                        amount: true,
                                        cell: (row) => n(row.remaining),
                                    },
                                ]}
                            />
                        </section>
                    )}

                    {teachers.length > 0 && (
                        <section className="grid gap-3">
                            <h2 className="text-lg font-semibold">
                                {t('miqdar.byTeacher')}
                            </h2>
                            <TeacherTable
                                rows={teachers}
                                base={base}
                                keep={keep}
                            />
                        </section>
                    )}
                </>
            )}
        </MiqdarPage>
    );
}

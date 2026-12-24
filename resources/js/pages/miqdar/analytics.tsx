import { Head } from '@inertiajs/react';
import { EmptyCard } from '@/components/classwork/shared';
import { formatDate } from '@/components/exams/shared';
import { Panel, Stat, Stats } from '@/components/finance/shared';
import { CoverageBars } from '@/components/miqdar/coverage-bars';
import { CoverageLine, type Point } from '@/components/miqdar/coverage-line';
import { MiqdarFilters } from '@/components/miqdar/filters';
import { Difference, MiqdarPage } from '@/components/miqdar/shared';
import { TeacherTable } from '@/components/miqdar/teacher-table';
import { TrackTable } from '@/components/miqdar/track-table';
import type {
    Choices,
    ClassRow,
    FilterValues,
    SubjectRow,
    Summary,
    TeacherRow,
    TrackRow,
} from '@/components/miqdar/types';
import { address, placeName, useWords } from '@/components/miqdar/words';
import { useI18n } from '@/lib/i18n';

/** Planned against actual: over time, and for each class, subject and teacher. */
export default function MiqdarAnalytics({
    summary,
    timeline,
    rows,
    classes,
    subjects,
    teachers,
    filters,
    choices,
    base,
}: {
    summary: Summary;
    timeline: Point[];
    rows: TrackRow[];
    classes: ClassRow[];
    subjects: SubjectRow[];
    teachers: TeacherRow[];
    filters: FilterValues;
    choices: Choices;
    base: string;
}) {
    const { t, n, locale } = useI18n();
    const words = useWords();
    const keep = { session: filters.session, to: filters.to };
    const late = rows.filter(
        (row) =>
            row.estimated_on &&
            row.target_on &&
            row.estimated_on > row.target_on,
    );

    return (
        <MiqdarPage
            base={base}
            title={t('miqdar.analytics')}
            hint={t('miqdar.analyticsHint')}
        >
            <Head title={t('miqdar.analytics')} />
            <MiqdarFilters
                url={`${base}/analytics`}
                values={filters}
                choices={choices}
                period
            />
            {rows.length === 0 ? (
                <EmptyCard>
                    {t(
                        choices.classes.length > 0
                            ? 'miqdar.noMatch'
                            : 'miqdar.noSyllabus',
                    )}
                </EmptyCard>
            ) : (
                <>
                    <Stats>
                        <Stat
                            label={t('miqdar.taughtLine')}
                            value={words.percent(summary.percent)}
                            hint={formatDate(filters.to, locale)}
                        />
                        <Stat
                            label={t('miqdar.plannedLine')}
                            value={words.percent(summary.planned)}
                            hint={
                                summary.planned === null
                                    ? t('miqdar.noDatesHint')
                                    : undefined
                            }
                        />
                        <Stat
                            label={t('miqdar.difference')}
                            value={<Difference value={summary.difference} />}
                            hint={t('miqdar.points')}
                        />
                        <Stat
                            label={t('miqdar.mayFinishLate')}
                            value={n(late.length)}
                            hint={t('miqdar.estimateHint')}
                        />
                    </Stats>
                    <Panel
                        title={t('miqdar.overTime')}
                        hint={t('miqdar.overTimeHint')}
                    >
                        {timeline.length > 1 ? (
                            <CoverageLine points={timeline} />
                        ) : (
                            <p className="text-sm text-muted-foreground">
                                {t('miqdar.noTimeline')}
                            </p>
                        )}
                    </Panel>
                    <section className="grid gap-3">
                        <div>
                            <h2 className="text-lg font-semibold">
                                {t('miqdar.plannedActual')}
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                {t('miqdar.plannedActualHint')}
                            </p>
                        </div>
                        <TrackTable
                            label={t('miqdar.plannedActual')}
                            rows={rows}
                            base={base}
                            by="both"
                            dates
                        />
                    </section>
                    <div className="grid items-start gap-4 lg:grid-cols-2">
                        <Panel
                            title={t('miqdar.byClass')}
                            hint={t('miqdar.markHint')}
                        >
                            <CoverageBars
                                empty={t('miqdar.noMatch')}
                                rows={classes.map((row) => ({
                                    key: row.key,
                                    name: placeName(row),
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
                    </div>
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

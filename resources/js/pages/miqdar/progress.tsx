import { Head, Link } from '@inertiajs/react';
import { PenLine } from 'lucide-react';
import { useState } from 'react';
import { Facts, linkClass } from '@/components/academics/shared';
import { isolate } from '@/components/admissions/isolate';
import { Pager, type Paginated } from '@/components/classwork/shared';
import { formatDate } from '@/components/exams/shared';
import { Panel, Pill } from '@/components/finance/shared';
import {
    ChangeLines,
    Difference,
    EntryLines,
    Meter,
    MiqdarPage,
    PlanLines,
    StatusPill,
    TopicName,
} from '@/components/miqdar/shared';
import type {
    Change,
    Entry,
    Plan,
    TopicRow,
    TrackRow,
} from '@/components/miqdar/types';
import { placeName, useWords } from '@/components/miqdar/words';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';

type Line = {
    id: number;
    number: string;
    title: string;
    depth: number;
    is_topic: boolean;
    objectives: string | null;
    state: TopicRow | null;
};

/** One class and subject: every topic, what was taught and what comes next. */
export default function MiqdarProgress({
    track,
    outline,
    entries,
    plans,
    changes,
    asOf,
    base,
    canRecord,
    canManage,
}: {
    track: TrackRow;
    outline: Line[];
    entries: Paginated<Entry>;
    plans: Plan[];
    changes: Change[];
    asOf: string;
    base: string;
    canRecord: boolean;
    canManage: boolean;
}) {
    const { t, n, locale } = useI18n();
    const words = useWords();
    const day = (value: string | null) => formatDate(value, locale);

    return (
        <MiqdarPage
            base={base}
            title={`${isolate(placeName(track))} · ${isolate(track.subject)}`}
            hint={t('miqdar.progressHint', { date: day(asOf) })}
            actions={
                <>
                    {canManage && (
                        <Button asChild variant="outline">
                            <Link href={`${base}/syllabi/${track.syllabus_id}`}>
                                {t('miqdar.openSyllabus')}
                            </Link>
                        </Button>
                    )}
                    {canRecord && (
                        <Button asChild>
                            <Link href={`${base}/teach?track=${track.key}`}>
                                <PenLine
                                    className="size-4"
                                    aria-hidden="true"
                                />
                                {t('miqdar.recordLesson')}
                            </Link>
                        </Button>
                    )}
                </>
            }
        >
            <Head title={`${placeName(track)} · ${track.subject}`} />
            <Facts
                items={[
                    [
                        t('miqdar.coverage'),
                        <Meter
                            key="meter"
                            wide
                            percent={track.percent}
                            planned={track.planned_percent}
                        />,
                    ],
                    [
                        t('miqdar.statusLabel'),
                        <StatusPill key="status" status={track.status} />,
                    ],
                    [
                        t('miqdar.difference'),
                        <Difference key="gap" value={track.difference} />,
                    ],
                    [
                        t('miqdar.topicsDone'),
                        t('miqdar.ofTotal', {
                            done: n(track.topics.completed),
                            total: n(track.topics.total),
                        }),
                    ],
                    [
                        t('miqdar.planned'),
                        words.totals(track.totals, 'planned'),
                    ],
                    [t('miqdar.completed'), words.totals(track.totals, 'done')],
                    [
                        t('miqdar.remaining'),
                        words.totals(track.totals, 'remaining'),
                    ],
                    [
                        t('academics.teacher'),
                        track.teachers.map(isolate).join(', '),
                    ],
                    [
                        t('miqdar.currentTopic'),
                        <TopicName key="current" topic={track.current} />,
                    ],
                    [
                        t('miqdar.lastTopic'),
                        <TopicName key="last" topic={track.last_completed} />,
                    ],
                    [
                        t('miqdar.nextTopic'),
                        <TopicName key="next" topic={track.next} />,
                    ],
                    [t('miqdar.lastTaught'), day(track.last_taught_on)],
                    [t('miqdar.startsOn'), day(track.starts_on)],
                    [t('miqdar.targetOn'), day(track.target_on)],
                    [
                        t('miqdar.estimatedOn'),
                        track.estimated_on
                            ? day(track.estimated_on)
                            : t('miqdar.notEnough'),
                    ],
                    [
                        t('miqdar.syllabus'),
                        `${isolate(track.syllabus)} · ${t('miqdar.versionNumber', { number: n(track.version ?? 0) })}`,
                    ],
                ]}
            />
            <Panel title={t('miqdar.topics')} hint={t('miqdar.notLearning')}>
                <ul className="divide-y divide-border text-sm">
                    {outline.map((line) => (
                        <OutlineLine
                            key={line.id}
                            line={line}
                            isCurrent={line.id === track.current?.id}
                            isNext={line.id === track.next?.id}
                        />
                    ))}
                </ul>
            </Panel>
            <div className="grid items-start gap-4 lg:grid-cols-2">
                <Panel
                    title={t('miqdar.upcoming')}
                    actions={
                        <Link
                            href={`${base}/planner?class=${track.class_id}`}
                            className={`text-sm ${linkClass}`}
                        >
                            {t('miqdar.openPlanner')}
                        </Link>
                    }
                >
                    <PlanLines plans={plans} empty={t('miqdar.noPlans')} />
                </Panel>
                <Panel title={t('miqdar.lessonsTaught')}>
                    <EntryLines
                        entries={entries.data}
                        empty={t('miqdar.noEntries')}
                    />
                    <Pager links={entries.links} />
                </Panel>
            </div>
            {changes.length > 0 && (
                <Panel title={t('miqdar.changes')}>
                    <ChangeLines
                        changes={changes}
                        empty={t('miqdar.noChanges')}
                    />
                </Panel>
            )}
        </MiqdarPage>
    );
}

function OutlineLine({
    line,
    isCurrent,
    isNext,
}: {
    line: Line;
    isCurrent: boolean;
    isNext: boolean;
}) {
    const { t, locale } = useI18n();
    const words = useWords();
    const [open, setOpen] = useState(false);
    const { state } = line;
    const indent = { paddingInlineStart: `${line.depth * 1.25}rem` };
    if (state === null)
        return (
            <li className="py-2.5 font-semibold" style={indent}>
                <bdi>
                    {line.number} {line.title}
                </bdi>
            </li>
        );

    return (
        <li
            className={`grid gap-x-4 gap-y-1 py-2.5 sm:grid-cols-[1fr_11rem] ${isCurrent ? 'bg-brand/5' : ''}`}
            style={indent}
        >
            <div className="min-w-0">
                <p className="break-words">
                    <bdi className="font-medium">
                        {line.number} {line.title}
                    </bdi>{' '}
                    {isCurrent && (
                        <Pill tone="info">{t('miqdar.currentTopic')}</Pill>
                    )}
                    {isNext && <Pill tone="wait">{t('miqdar.nextTopic')}</Pill>}
                    {state.is_late && (
                        <Pill tone="bad">{t('miqdar.late')}</Pill>
                    )}
                </p>
                <p className="text-xs text-muted-foreground">
                    {[
                        state.quantity > 1 &&
                            t('miqdar.amountOf', {
                                done: words.amount(
                                    state.done,
                                    state.measure,
                                    state.unit_label,
                                ),
                                total: words.amount(
                                    state.quantity,
                                    state.measure,
                                    state.unit_label,
                                ),
                            }),
                        state.completed_on
                            ? t('miqdar.completedOn', {
                                  date: formatDate(state.completed_on, locale),
                              })
                            : state.planned_to &&
                              t('miqdar.plannedTo', {
                                  date: formatDate(state.planned_to, locale),
                              }),
                    ]
                        .filter(Boolean)
                        .join(' · ')}
                </p>
                {line.objectives && (
                    <button
                        type="button"
                        aria-expanded={open}
                        className={`text-xs ${linkClass}`}
                        onClick={() => setOpen(!open)}
                    >
                        {t('miqdar.objectives')}
                    </button>
                )}
                {open && (
                    <p className="mt-1 text-xs whitespace-pre-line">
                        <bdi>{line.objectives}</bdi>
                    </p>
                )}
            </div>
            <Meter percent={state.percent} />
        </li>
    );
}

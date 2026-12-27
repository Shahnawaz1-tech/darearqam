import {
    AlertTriangle,
    CheckCircle2,
    CircleDashed,
    Download,
    Printer,
    Search,
    Table2,
} from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { ConfirmDialog, EmptyCard } from '@/components/classwork/shared';
import { useErrors } from '@/components/finance/dialogs';
import { Panel, Pill, Table } from '@/components/finance/shared';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import { ReasonDialog } from './reason-dialog';
import {
    Bar,
    cardClass,
    formatDate,
    inputClass,
    percent,
    type ExamStudent,
    type Summary,
} from './shared';

type Named = { id: number; name: string };
export type Readiness = {
    papers: number;
    students: number;
    complete: number;
    without_marks: Named[];
    incomplete: (Named & { missing: string[] })[];
};
export type SectionResult = {
    id: number;
    name: string;
    students: number;
    passed: number;
    incomplete: number;
    average: number | null;
    highest: number | null;
};
export type Analysis = {
    students: number;
    passed: number;
    /** Published without all their marks: neither passed nor failed. */
    incomplete: number;
    average: number | null;
    highest: number | null;
    grades: { name: string; count: number }[];
    subjects: {
        subject_id: number;
        name: string;
        total_marks: number;
        appeared: number;
        absent: number;
        passed: number;
        average: number | null;
        highest: number | null;
        lowest: number | null;
    }[];
};
type Ranked = ExamStudent & { summary: Summary };

/** Checks and publishes the results, then shows and prints them. */
export function ResultsTab({
    url,
    examId,
    published,
    cancelled,
    admin,
    canEdit,
    readiness,
    analysis,
    sections,
    students,
    lastPaper,
    today,
    processing,
    onPublish,
    onUnpublish,
}: {
    url: string;
    examId: number;
    published: boolean;
    cancelled: boolean;
    admin: boolean;
    canEdit: boolean;
    readiness: Readiness | null;
    analysis: Analysis | null;
    sections: SectionResult[];
    students: ExamStudent[];
    lastPaper: string | null;
    today: string;
    processing: boolean;
    /** With a reason when some students have marks missing. */
    onPublish: (done: () => void, reason?: string) => void;
    onUnpublish: () => void;
}) {
    const { t, n, locale } = useI18n();
    const errors = useErrors();
    const [asking, setAsking] = useState(false);
    const [forcing, setForcing] = useState(false);
    const ranked = students
        .filter((student): student is Ranked => student.summary !== null)
        .sort(
            (a, b) =>
                Number(a.summary.position === null) -
                    Number(b.summary.position === null) ||
                (a.summary.position ?? 0) - (b.summary.position ?? 0) ||
                a.name.localeCompare(b.name),
        );
    const early = lastPaper !== null && lastPaper > today;

    if (cancelled) return <EmptyCard>{t('exams.cancelledShort')}</EmptyCard>;
    if (!published && !readiness) {
        return <EmptyCard>{t('exams.notPublished')}</EmptyCard>;
    }

    const blocked =
        !readiness ||
        readiness.papers === 0 ||
        readiness.complete === 0 ||
        readiness.incomplete.length > 0;

    return (
        <section className="grid gap-4">
            {!published && readiness && (
                <Panel
                    title={t('exams.checkTitle')}
                    hint={t('exams.checkHint')}
                    actions={
                        <>
                            {readiness.incomplete.length > 0 && (
                                <Button
                                    variant="outline"
                                    disabled={processing}
                                    onClick={() => setForcing(true)}
                                >
                                    {t('exams.publishIncomplete')}
                                </Button>
                            )}
                            <Button
                                disabled={blocked || processing}
                                onClick={() => setAsking(true)}
                            >
                                {t('exams.publish')}
                            </Button>
                        </>
                    }
                >
                    <InputError message={errors.exam} />
                    <ul className="divide-y divide-border">
                        <Check
                            state={readiness.papers > 0 ? 'good' : 'bad'}
                            text={t('exams.paperCount', {
                                count: n(readiness.papers),
                            })}
                        />
                        <Check
                            state={
                                readiness.complete === 0
                                    ? 'todo'
                                    : readiness.incomplete.length > 0
                                      ? 'bad'
                                      : 'good'
                            }
                            text={t('exams.ready', {
                                n: n(readiness.complete),
                                total: n(readiness.students),
                            })}
                        />
                        {readiness.incomplete.length > 0 && (
                            <Check
                                state="bad"
                                text={t('exams.incomplete', {
                                    n: n(readiness.incomplete.length),
                                })}
                                lines={readiness.incomplete.map(
                                    (item) =>
                                        `${item.name}: ${item.missing.join(locale === 'en' ? ', ' : '، ')}`,
                                )}
                            />
                        )}
                        {readiness.without_marks.length > 0 && (
                            <Check
                                state="warn"
                                text={t('exams.withoutMarks', {
                                    n: n(readiness.without_marks.length),
                                })}
                                lines={readiness.without_marks.map(
                                    (item) => item.name,
                                )}
                            />
                        )}
                        {early && (
                            <Check
                                state="warn"
                                text={t('exams.notHeldYet', {
                                    date: formatDate(lastPaper, locale),
                                })}
                            />
                        )}
                    </ul>
                </Panel>
            )}

            {(published || ranked.length > 0) && (
                <div
                    className={`${cardClass} flex flex-wrap items-center justify-between gap-2 !p-3`}
                >
                    <p className="px-1 text-sm text-muted-foreground">
                        {!published
                            ? t('exams.previewNote')
                            : ranked.length > 0
                              ? t('exams.publishedNote')
                              : canEdit
                                ? t('exams.noTotalsFix')
                                : t('exams.noTotals')}
                    </p>
                    <div className="flex flex-wrap gap-2">
                        {published && admin && ranked.length > 0 && (
                            <Button asChild size="sm">
                                <a
                                    href={`${url}/result-cards/print`}
                                    target="_blank"
                                    rel="noreferrer"
                                >
                                    <Printer aria-hidden="true" />
                                    {t('exams.printAll')}
                                </a>
                            </Button>
                        )}
                        {ranked.length > 0 && (
                            <Button asChild size="sm" variant="outline">
                                <a
                                    href={`${url}/result-sheet/print`}
                                    target="_blank"
                                    rel="noreferrer"
                                >
                                    <Table2 aria-hidden="true" />
                                    {t('exams.printResultSheet')}
                                </a>
                            </Button>
                        )}
                        <Button asChild size="sm" variant="outline">
                            <a href={`${url}/export`}>
                                <Download aria-hidden="true" />
                                {t('exams.export')}
                            </a>
                        </Button>
                        {published && canEdit && (
                            <Button
                                size="sm"
                                variant="outline"
                                onClick={onUnpublish}
                            >
                                {t('exams.unpublish')}
                            </Button>
                        )}
                    </div>
                </div>
            )}

            {analysis && ranked.length > 0 && (
                <>
                    <Overview analysis={analysis} ranked={ranked} />
                    <Results
                        ranked={ranked}
                        cardUrl={
                            published && admin
                                ? (id) =>
                                      `/admin/documents/result-cards/${examId}/${id}/print`
                                : null
                        }
                    />
                    {sections.length > 1 && <Sections sections={sections} />}
                    <Subjects analysis={analysis} />
                </>
            )}

            <ReasonDialog
                key={String(forcing)}
                open={forcing}
                title={t('exams.publishIncomplete')}
                description={t('exams.publishIncompleteText', {
                    count: n(readiness?.incomplete.length ?? 0),
                })}
                confirmLabel={t('exams.publishIncomplete')}
                error={errors.reason ?? errors.exam}
                processing={processing}
                onClose={() => setForcing(false)}
                onConfirm={(reason) =>
                    onPublish(() => setForcing(false), reason)
                }
            />
            {asking && (
                <ConfirmDialog
                    title={t('exams.publish')}
                    text={[
                        t('exams.publishConfirm'),
                        (readiness?.without_marks.length ?? 0) > 0 &&
                            t('exams.withoutMarks', {
                                n: n(readiness?.without_marks.length ?? 0),
                            }),
                        early &&
                            t('exams.notHeldYet', {
                                date: formatDate(lastPaper, locale),
                            }),
                    ]
                        .filter(Boolean)
                        .join(' ')}
                    action={t('exams.publish')}
                    destructive={false}
                    processing={processing}
                    onConfirm={() => onPublish(() => setAsking(false))}
                    onClose={() => setAsking(false)}
                />
            )}
        </section>
    );
}

function Check({
    state,
    text,
    lines = [],
}: {
    state: 'good' | 'bad' | 'warn' | 'todo';
    text: string;
    lines?: string[];
}) {
    const { icon: Icon, tone } = {
        good: { icon: CheckCircle2, tone: 'text-success-ink' },
        bad: { icon: AlertTriangle, tone: 'text-danger-ink' },
        warn: { icon: AlertTriangle, tone: 'text-warning-ink' },
        todo: { icon: CircleDashed, tone: 'text-muted-foreground' },
    }[state];
    const row: ReactNode = (
        <>
            <Icon aria-hidden="true" className={`size-5 shrink-0 ${tone}`} />
            <span>{text}</span>
        </>
    );

    return (
        <li className="py-2.5 text-sm font-medium">
            {lines.length === 0 ? (
                <span className="flex items-center gap-2">{row}</span>
            ) : (
                <details>
                    <summary className="flex cursor-pointer items-center gap-2 underline-offset-4 hover:underline">
                        {row}
                    </summary>
                    <ul className="ms-7 mt-1 max-h-48 overflow-y-auto font-normal text-muted-foreground">
                        {lines.map((line, index) => (
                            <li key={index}>
                                <bdi>{line}</bdi>
                            </li>
                        ))}
                    </ul>
                </details>
            )}
        </li>
    );
}

/** Pass or fail for the class, the grades it got, and who came first. */
function Overview({
    analysis,
    ranked,
}: {
    analysis: Analysis;
    ranked: Ranked[];
}) {
    const { t, n } = useI18n();
    const rate = percent(analysis.passed, analysis.students);
    const most = Math.max(1, ...analysis.grades.map((grade) => grade.count));
    const top = ranked.filter(
        ({ summary }) =>
            summary.passed &&
            summary.position !== null &&
            summary.position <= 3,
    );

    return (
        <div className="grid gap-4 lg:grid-cols-3">
            <section className={`${cardClass} flex flex-col gap-3`}>
                <h2 className="text-sm font-semibold">
                    {t('exams.classResult')}
                </h2>
                <p>
                    <bdi className="text-4xl font-bold tabular-nums">
                        {rate}%
                    </bdi>{' '}
                    <span className="text-sm text-muted-foreground">
                        {t('exams.passedOf', {
                            passed: n(analysis.passed),
                            total: n(analysis.students),
                        })}
                    </span>
                </p>
                <Bar value={rate} tone="good" />
                {analysis.incomplete > 0 && (
                    <p className="text-sm font-medium text-warning-ink">
                        {t('exams.incomplete', {
                            n: n(analysis.incomplete),
                        })}
                    </p>
                )}
                <dl className="mt-auto grid grid-cols-3 gap-2 text-sm">
                    {(
                        [
                            [
                                t('exams.failed'),
                                n(
                                    analysis.students -
                                        analysis.passed -
                                        analysis.incomplete,
                                ),
                            ],
                            [t('exams.average'), percentOf(analysis.average)],
                            [t('exams.highest'), percentOf(analysis.highest)],
                        ] as const
                    ).map(([label, value]) => (
                        <div key={label}>
                            <dt className="text-xs text-muted-foreground">
                                {label}
                            </dt>
                            <dd className="font-bold tabular-nums">
                                <bdi>{value}</bdi>
                            </dd>
                        </div>
                    ))}
                </dl>
            </section>

            <section className={cardClass}>
                <h2 className="mb-3 text-sm font-semibold">
                    {t('exams.grades')}
                </h2>
                <ul className="grid gap-2">
                    {analysis.grades.map((grade) => (
                        <li
                            key={grade.name}
                            className="grid grid-cols-[5.5rem_1fr_2rem] items-center gap-2 text-sm"
                        >
                            <bdi className="truncate font-medium">
                                {grade.name}
                            </bdi>
                            <Bar value={(grade.count / most) * 100} />
                            <span className="text-end font-semibold tabular-nums">
                                {n(grade.count)}
                            </span>
                        </li>
                    ))}
                </ul>
            </section>

            <section className={cardClass}>
                <h2 className="mb-3 text-sm font-semibold">
                    {t('exams.topPositions')}
                </h2>
                {top.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        {t('exams.nobodyPassed')}
                    </p>
                ) : (
                    <ol
                        className={`grid gap-2 ${top.length > 4 ? 'max-h-64 overflow-y-auto pe-3' : ''}`}
                    >
                        {top.map((student) => (
                            <li
                                key={student.id}
                                className="flex items-center gap-3 text-sm"
                            >
                                <span
                                    className={`grid size-9 shrink-0 place-items-center rounded-full font-bold tabular-nums ${student.summary.position === 1 ? 'bg-brand text-brand-foreground' : 'bg-subtle'}`}
                                >
                                    {n(student.summary.position ?? 0)}
                                </span>
                                <span className="min-w-0 flex-1">
                                    <span className="block font-semibold break-words">
                                        <bdi>{student.name}</bdi>
                                    </span>
                                    <bdi className="text-xs text-muted-foreground">
                                        {student.father}
                                    </bdi>
                                </span>
                                <bdi className="font-semibold tabular-nums">
                                    {student.summary.percentage}%
                                </bdi>
                            </li>
                        ))}
                    </ol>
                )}
            </section>
        </div>
    );
}

function Results({
    ranked,
    cardUrl,
}: {
    ranked: Ranked[];
    cardUrl: ((id: number) => string) | null;
}) {
    const { t, n } = useI18n();
    const [search, setSearch] = useState('');
    const [show, setShow] = useState<'' | 'pass' | 'fail' | 'incomplete'>('');
    const words = search.trim().toLowerCase();
    const rows = ranked.filter(
        (student) =>
            (show === '' || outcomeOf(student.summary) === show) &&
            (words === '' ||
                [student.name, student.father, student.number].some((value) =>
                    value?.toLowerCase().includes(words),
                )),
    );

    return (
        <div className="grid gap-3">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h2 className="text-lg font-semibold">
                    {t('exams.studentResults')}
                </h2>
                <div className="flex w-full flex-wrap gap-2 sm:w-auto">
                    <select
                        className={`${inputClass} !w-auto`}
                        aria-label={t('exams.result')}
                        value={show}
                        onChange={(event) =>
                            setShow(event.target.value as typeof show)
                        }
                    >
                        <option value="">{t('exams.everyone')}</option>
                        <option value="pass">{t('exams.pass')}</option>
                        <option value="fail">{t('exams.fail')}</option>
                        {ranked.some(({ summary }) => summary.incomplete) && (
                            <option value="incomplete">
                                {t('exams.incompleteResult')}
                            </option>
                        )}
                    </select>
                    <span className="relative min-w-0 flex-1 sm:w-60">
                        <Search
                            aria-hidden="true"
                            className="pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"
                        />
                        <input
                            type="search"
                            dir="auto"
                            className={`${inputClass} !ps-9`}
                            aria-label={t('exams.findStudent')}
                            placeholder={t('exams.findStudent')}
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                        />
                    </span>
                </div>
            </div>
            {rows.length === 0 ? (
                <EmptyCard>{t('exams.nobodyFound')}</EmptyCard>
            ) : (
                <Table
                    wide
                    label={t('exams.studentResults')}
                    rows={rows}
                    columns={[
                        {
                            label: t('exams.position'),
                            cell: ({ summary }) => (
                                <span className="font-bold tabular-nums">
                                    {summary.position === null
                                        ? '—'
                                        : n(summary.position)}
                                </span>
                            ),
                        },
                        {
                            label: t('exams.student'),
                            main: true,
                            cell: (student) => (
                                <>
                                    <bdi className="font-semibold">
                                        {student.name}
                                    </bdi>
                                    <span className="block text-xs font-normal text-muted-foreground">
                                        <bdi>{student.number ?? '—'}</bdi>
                                        {student.father && (
                                            <>
                                                {' · '}
                                                <bdi>{student.father}</bdi>
                                            </>
                                        )}
                                    </span>
                                </>
                            ),
                        },
                        {
                            label: t('exams.tab.marks'),
                            cell: ({ summary }) => (
                                <bdi dir="ltr" className="tabular-nums">
                                    {n(summary.obtained)} / {n(summary.total)}
                                </bdi>
                            ),
                        },
                        {
                            label: t('exams.percentage'),
                            // Part of the marks is no percentage of the exam.
                            cell: ({ summary }) =>
                                summary.incomplete ? (
                                    '—'
                                ) : (
                                    <span className="block min-w-24">
                                        <bdi className="font-semibold tabular-nums">
                                            {summary.percentage}%
                                        </bdi>
                                        <span className="mt-1 block">
                                            <Bar
                                                value={summary.percentage}
                                                tone={
                                                    summary.passed
                                                        ? 'good'
                                                        : 'bad'
                                                }
                                            />
                                        </span>
                                    </span>
                                ),
                        },
                        {
                            label: t('exams.grade'),
                            cell: ({ summary }) => (
                                <bdi className="font-semibold">
                                    {summary.grade ?? '—'}
                                </bdi>
                            ),
                        },
                        {
                            label: t('exams.result'),
                            cell: ({ summary }) => (
                                <ResultPill summary={summary} />
                            ),
                        },
                    ]}
                    actions={
                        cardUrl
                            ? (student) => (
                                  <Button asChild size="sm" variant="outline">
                                      <a
                                          href={cardUrl(student.id)}
                                          target="_blank"
                                          rel="noreferrer"
                                          aria-label={`${t('exams.card')}: ${student.name}`}
                                      >
                                          <Printer aria-hidden="true" />
                                          {t('exams.card')}
                                      </a>
                                  </Button>
                              )
                            : undefined
                    }
                />
            )}
        </div>
    );
}

const percentOf = (percent: number | null) =>
    percent === null ? '—' : `${percent}%`;

const outcomeOf = (summary: Pick<Summary, 'passed' | 'incomplete'>) =>
    summary.incomplete ? 'incomplete' : summary.passed ? 'pass' : 'fail';

/** Pass, fail, or incomplete while marks are missing. */
export function ResultPill({
    summary,
}: {
    summary: Pick<Summary, 'passed' | 'incomplete'>;
}) {
    const { t } = useI18n();
    const outcome = outcomeOf(summary);

    return (
        <Pill
            tone={
                ({ pass: 'good', fail: 'bad', incomplete: 'wait' } as const)[
                    outcome
                ]
            }
        >
            {t(
                outcome === 'incomplete'
                    ? 'exams.incompleteResult'
                    : `exams.${outcome}`,
            )}
        </Pill>
    );
}

/** The sections of the class side by side. */
function Sections({ sections }: { sections: SectionResult[] }) {
    const { t, n } = useI18n();

    return (
        <div className="grid gap-3">
            <h2 className="text-lg font-semibold">{t('exams.bySections')}</h2>
            <Table
                wide
                label={t('exams.bySections')}
                rows={sections}
                columns={[
                    {
                        label: t('exams.section'),
                        main: true,
                        cell: (section) => (
                            <bdi className="font-semibold">{section.name}</bdi>
                        ),
                    },
                    {
                        label: t('exams.passedCount'),
                        cell: (section) => {
                            const rate = percent(
                                section.passed,
                                section.students,
                            );

                            return (
                                <span className="block min-w-28">
                                    <span className="tabular-nums">
                                        {t('exams.passedOf', {
                                            passed: n(section.passed),
                                            total: n(section.students),
                                        })}
                                    </span>
                                    <span className="mt-1 block">
                                        <Bar
                                            value={rate}
                                            tone={rate < 50 ? 'bad' : 'good'}
                                        />
                                    </span>
                                </span>
                            );
                        },
                    },
                    {
                        label: t('exams.average'),
                        cell: (section) => (
                            <bdi>
                                {section.average === null
                                    ? '—'
                                    : `${section.average}%`}
                            </bdi>
                        ),
                    },
                    {
                        label: t('exams.highest'),
                        cell: (section) => (
                            <bdi>
                                {section.highest === null
                                    ? '—'
                                    : `${section.highest}%`}
                            </bdi>
                        ),
                    },
                    {
                        label: t('exams.incompleteResult'),
                        cell: (section) => n(section.incomplete),
                    },
                ]}
            />
        </div>
    );
}

/** Which subject the class found hard. */
function Subjects({ analysis }: { analysis: Analysis }) {
    const { t, n } = useI18n();
    const mark = (value: number | null) => (value === null ? '—' : n(value));

    return (
        <div className="grid gap-3">
            <h2 className="text-lg font-semibold">{t('exams.bySubjects')}</h2>
            <Table
                wide
                label={t('exams.bySubjects')}
                rows={analysis.subjects.map((subject) => ({
                    ...subject,
                    id: subject.subject_id,
                }))}
                columns={[
                    {
                        label: t('exams.chooseSubject'),
                        main: true,
                        cell: (subject) => (
                            <bdi className="font-semibold">{subject.name}</bdi>
                        ),
                    },
                    {
                        label: t('exams.passedCount'),
                        cell: (subject) => {
                            const rate = percent(
                                subject.passed,
                                subject.appeared + subject.absent,
                            );

                            return (
                                <span className="block min-w-28">
                                    <span className="tabular-nums">
                                        {t('exams.passedOf', {
                                            passed: n(subject.passed),
                                            total: n(
                                                subject.appeared +
                                                    subject.absent,
                                            ),
                                        })}
                                    </span>
                                    <span className="mt-1 block">
                                        <Bar
                                            value={rate}
                                            tone={rate < 50 ? 'bad' : 'good'}
                                        />
                                    </span>
                                </span>
                            );
                        },
                    },
                    {
                        label: t('exams.averageMarks'),
                        cell: (subject) => (
                            <bdi dir="ltr" className="tabular-nums">
                                {mark(subject.average)} /{' '}
                                {n(subject.total_marks)}
                            </bdi>
                        ),
                    },
                    {
                        label: t('exams.highest'),
                        cell: (subject) => mark(subject.highest),
                    },
                    {
                        label: t('exams.lowest'),
                        cell: (subject) => mark(subject.lowest),
                    },
                    {
                        label: t('exams.absent'),
                        cell: (subject) => n(subject.absent),
                    },
                ]}
            />
        </div>
    );
}

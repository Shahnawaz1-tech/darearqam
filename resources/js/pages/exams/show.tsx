import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    Award,
    CalendarDays,
    ClipboardPen,
    GraduationCap,
    History,
    MapPin,
    Pencil,
    RotateCcw,
    Trash2,
    Users,
    XCircle,
    type LucideIcon,
} from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { RowMenu } from '@/components/academics/row-menu';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import {
    ConfirmDialog,
    useSave,
    type Paginated,
} from '@/components/classwork/shared';
import {
    DateSheetTab,
    type SubjectOption,
} from '@/components/exams/date-sheet-tab';
import { ExamForm } from '@/components/exams/exam-form';
import {
    HistoryTab,
    type HistoryEntry,
    type HistoryFilters,
} from '@/components/exams/history-tab';
import type { OneMark } from '@/components/exams/mark-history';
import { MarksTab, type Entry } from '@/components/exams/marks-tab';
import { ReasonDialog } from '@/components/exams/reason-dialog';
import {
    ResultsTab,
    type Analysis,
    type Readiness,
    type SectionResult,
} from '@/components/exams/results-tab';
import {
    Bar,
    cardClass,
    formatDate,
    percent,
    StagePill,
    writesPaper,
    stageOf,
    typeKey,
    type ExamHeader,
    type ExamStudent,
    type Paper,
    type Rules,
    type SessionChoice,
} from '@/components/exams/shared';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';

type Props = {
    exam: ExamHeader & { announced: boolean; cancelReason: string | null };
    papers: Paper[];
    subjects: SubjectOption[];
    students: ExamStudent[];
    readiness: Readiness | null;
    analysis: Analysis | null;
    history: Paginated<HistoryEntry> | null;
    historyCount: number;
    historyFilters: HistoryFilters;
    /** The story of the one mark that was asked for. */
    markHistory: OneMark | null;
    /** How each section did, where there is more than one. */
    sections: SectionResult[];
    classSections: { id: number; name: string }[];
    /** Of the whole exam, where some papers are not shown here. */
    progress: { entered: number; complete: boolean } | null;
    entry: Entry;
    rules: Rules;
    types: string[];
    sessions: SessionChoice[];
    workingDays: number[];
    today: string;
    can: {
        edit: boolean;
        delete: boolean;
        enterMarks: boolean;
        askRecheck: boolean;
    };
    base: string;
};

const TABS = ['dateSheet', 'marks', 'results', 'history'] as const;
type Tab = (typeof TABS)[number];

export default function ExamShow({
    exam,
    papers,
    subjects,
    students,
    readiness,
    analysis,
    history,
    historyCount,
    historyFilters,
    markHistory,
    sections,
    classSections,
    progress,
    entry,
    rules,
    types,
    sessions,
    workingDays,
    today,
    can,
    base,
}: Props) {
    const { t, n, locale } = useI18n();
    const page = usePage();
    const errors = page.props.errors as Record<string, string>;
    const { processing, options } = useSave();
    const published = exam.status === 'published';
    const cancelled = exam.status === 'cancelled';
    const [tab, setTab] = useState<Tab>(() => {
        const asked = new URLSearchParams(page.url.split('?')[1] ?? '').get(
            'tab',
        );

        return (
            TABS.find(
                (item) => item === asked && (item !== 'history' || can.edit),
            ) ?? (published ? 'results' : 'marks')
        );
    });
    const [asking, setAsking] = useState<
        'edit' | 'cancel' | 'unpublish' | 'delete' | null
    >(null);
    const url = `${base}/${exam.id}`;

    const sheet = papers.map(
        ({ state: _state, teachers: _teachers, ...paper }) => paper,
    );
    const dated = papers.filter((paper) => paper.date !== null);
    const lastPaper = dated.at(-1)?.date ?? exam.examDate;
    const papersOf = (student: ExamStudent) =>
        papers.filter((paper) => writesPaper(student, paper.subject_id));
    const expected = students.reduce(
        (sum, student) => sum + papersOf(student).length,
        0,
    );
    const entered = students.reduce(
        (sum, student) =>
            sum +
            papers.filter((paper) => student.marks[paper.subject_id]).length,
        0,
    );
    const complete =
        entered > 0 &&
        students.every((student) => {
            const own = papersOf(student);
            const marked = own.filter(
                (paper) => student.marks[paper.subject_id],
            ).length;

            return marked === 0 || marked === own.length;
        });

    function open(next: Tab) {
        setTab(next);
        // The address remembers the part, for reloading and for the server's reply.
        router.replace({
            url: `${url}?tab=${next}`,
            preserveState: true,
            preserveScroll: true,
        });
    }

    const act = (
        action: string,
        data: Record<string, string | boolean> = {},
        done?: () => void,
    ) => router.post(`${url}/${action}`, data, options(done));

    const steps: { key: Tab; icon: LucideIcon; text: string; bar?: number }[] =
        [
            {
                key: 'dateSheet',
                icon: CalendarDays,
                text: t('exams.datedOf', {
                    done: n(dated.length),
                    total: n(papers.length),
                }),
            },
            {
                key: 'marks',
                icon: ClipboardPen,
                text: t('exams.entered', {
                    done: n(entered),
                    total: n(expected),
                }),
                bar: percent(entered, expected),
            },
            {
                key: 'results',
                icon: Award,
                text:
                    published && analysis
                        ? t('exams.passedOf', {
                              passed: n(analysis.passed),
                              total: n(analysis.students),
                          })
                        : t(`exams.status.${exam.status}`),
            },
        ];
    if (can.edit) {
        steps.push({
            key: 'history',
            icon: History,
            text: t('exams.historyCount', { count: n(historyCount) }),
        });
    }

    return (
        <AdminPageContent className="exam-page space-y-4">
            <Head title={`${exam.title} – ${exam.className ?? ''}`} />
            <Link
                href={base}
                className="inline-flex w-fit items-center gap-2 text-sm font-medium text-brand-ink hover:underline"
            >
                <ArrowLeft
                    aria-hidden="true"
                    className="size-4 rtl:rotate-180"
                />
                {t('exams.back')}
            </Link>

            <header className={`${cardClass} grid gap-4`}>
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div className="min-w-0">
                        <div className="flex flex-wrap items-center gap-2">
                            <h1 className="text-xl font-bold break-words sm:text-2xl">
                                <bdi>{exam.title}</bdi>
                            </h1>
                            <StagePill
                                stage={stageOf(
                                    exam.status,
                                    progress ?? { entered, complete },
                                )}
                            />
                        </div>
                        <ul className="mt-2 flex flex-wrap gap-x-5 gap-y-1 text-sm text-muted-foreground">
                            <Fact icon={GraduationCap}>
                                <bdi className="font-medium text-foreground">
                                    {exam.className}
                                </bdi>
                                {' · '}
                                {t(typeKey(exam.type))}
                                {exam.academicYear && (
                                    <>
                                        {' · '}
                                        <bdi>{exam.academicYear}</bdi>
                                    </>
                                )}
                                {exam.sections.length > 0 && (
                                    <>
                                        {' · '}
                                        {t('exams.section')}:{' '}
                                        <bdi>
                                            {exam.sections
                                                .map((section) => section.name)
                                                .join(' · ')}
                                        </bdi>
                                    </>
                                )}
                            </Fact>
                            <Fact icon={CalendarDays}>
                                <bdi>
                                    {formatDate(
                                        dated[0]?.date ?? exam.examDate,
                                        locale,
                                    )}
                                    {dated.length > 1 &&
                                        dated[0].date !== lastPaper &&
                                        ` – ${formatDate(lastPaper, locale)}`}
                                </bdi>
                            </Fact>
                            <Fact icon={Users}>
                                {t('exams.studentCount', {
                                    count: n(students.length),
                                })}
                            </Fact>
                            {exam.hall && (
                                <Fact icon={MapPin}>
                                    <bdi>{exam.hall}</bdi>
                                </Fact>
                            )}
                        </ul>
                    </div>
                    {can.edit && (
                        <div className="flex items-center gap-1">
                            {cancelled ? (
                                <Button
                                    disabled={processing}
                                    onClick={() => act('reopen')}
                                >
                                    <RotateCcw aria-hidden="true" />
                                    {t('exams.reopen')}
                                </Button>
                            ) : (
                                <Button
                                    variant="outline"
                                    onClick={() => setAsking('edit')}
                                >
                                    <Pencil aria-hidden="true" />
                                    {t('exams.edit')}
                                </Button>
                            )}
                            <RowMenu
                                name={exam.title}
                                items={[
                                    exam.status === 'draft' && {
                                        label: t('exams.cancelExam'),
                                        icon: XCircle,
                                        destructive: true,
                                        onSelect: () => setAsking('cancel'),
                                    },
                                    can.delete && {
                                        label: t('exams.delete'),
                                        icon: Trash2,
                                        destructive: true,
                                        onSelect: () => setAsking('delete'),
                                    },
                                ]}
                            />
                        </div>
                    )}
                </div>
                {cancelled && (
                    <p
                        role="status"
                        className="rounded-xl border border-danger-border bg-danger-soft px-3 py-2 text-sm text-danger-ink"
                    >
                        {t('exams.cancelledNote')}{' '}
                        <bdi>{exam.cancelReason}</bdi>
                    </p>
                )}
            </header>

            <div
                role="tablist"
                aria-label={t('exams.parts')}
                className={`grid grid-cols-2 gap-2 ${steps.length === 4 ? 'lg:grid-cols-4' : 'sm:grid-cols-3'}`}
            >
                {steps.map(({ key, icon: Icon, text, bar }) => {
                    const on = tab === key;

                    return (
                        <button
                            key={key}
                            id={`exam-tab-${key}`}
                            type="button"
                            role="tab"
                            aria-selected={on}
                            aria-controls={`exam-panel-${key}`}
                            onClick={() => open(key)}
                            className={`flex min-w-0 items-center gap-3 rounded-2xl border p-3 text-start transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring ${on ? 'border-brand bg-brand text-brand-foreground' : 'border-border bg-card hover:border-brand/40'}`}
                        >
                            <span
                                className={`grid size-10 shrink-0 place-items-center rounded-xl max-sm:hidden ${on ? 'bg-white/15' : 'bg-brand/10 text-brand-ink'}`}
                            >
                                <Icon aria-hidden="true" className="size-5" />
                            </span>
                            <span className="min-w-0 flex-1">
                                <span className="block font-semibold">
                                    {t(`exams.tab.${key}`)}
                                </span>
                                <span
                                    className={`block text-xs ${on ? 'text-white/85' : 'text-muted-foreground'}`}
                                >
                                    {text}
                                </span>
                                {bar !== undefined && !on && (
                                    <span className="mt-1.5 block">
                                        <Bar
                                            value={bar}
                                            tone={bar >= 100 ? 'good' : 'brand'}
                                        />
                                    </span>
                                )}
                            </span>
                        </button>
                    );
                })}
            </div>

            {/* Both stay mounted, so nothing typed is lost by looking elsewhere. */}
            <Part name="dateSheet" open={tab}>
                <DateSheetTab
                    // A saved sheet starts afresh. Saved marks leave it as it is.
                    key={JSON.stringify(sheet)}
                    url={`${url}/date-sheet`}
                    papers={sheet}
                    subjects={subjects}
                    workingDays={workingDays}
                    startsOn={exam.examDate}
                    hall={exam.hall}
                    editable={can.edit && exam.status === 'draft'}
                    lockedNote={
                        can.edit && published
                            ? t('exams.dateSheetLocked')
                            : undefined
                    }
                    canAnnounce={can.edit && !cancelled}
                    announced={exam.announced}
                />
            </Part>
            <Part name="marks" open={tab}>
                <MarksTab
                    url={`${url}/marks`}
                    papers={papers}
                    students={students}
                    rules={rules}
                    editable={can.enterMarks}
                    published={published}
                    cancelled={cancelled}
                    entry={entry}
                    dueOn={exam.marksDueOn}
                    canAsk={can.askRecheck}
                    sections={sections}
                    markHistory={markHistory}
                />
            </Part>
            <Part name="results" open={tab}>
                {tab === 'results' && (
                    <ResultsTab
                        url={url}
                        examId={exam.id}
                        published={published}
                        cancelled={cancelled}
                        admin={base.startsWith('/admin')}
                        canEdit={can.edit}
                        readiness={readiness}
                        analysis={analysis}
                        sections={sections}
                        students={students}
                        lastPaper={lastPaper}
                        today={today}
                        processing={processing}
                        onPublish={(done, reason) =>
                            act(
                                'publish',
                                reason === undefined
                                    ? {}
                                    : { incomplete: true, reason },
                                done,
                            )
                        }
                        onUnpublish={() => setAsking('unpublish')}
                    />
                )}
            </Part>
            <Part name="history" open={tab}>
                {tab === 'history' && history && (
                    <HistoryTab
                        url={url}
                        history={history}
                        filters={historyFilters}
                        papers={papers}
                    />
                )}
            </Part>

            {asking === 'edit' && (
                <ExamForm
                    base={base}
                    exam={exam}
                    types={types}
                    sessions={sessions}
                    sections={classSections}
                    onClose={() => setAsking(null)}
                />
            )}
            {asking === 'delete' && (
                <ConfirmDialog
                    title={t('exams.delete')}
                    text={t('exams.deleteText', {
                        name: `${exam.title} – ${exam.className ?? ''}`,
                    })}
                    action={t('exams.delete')}
                    processing={processing}
                    onConfirm={() =>
                        router.delete(
                            url,
                            options(undefined, () => setAsking(null)),
                        )
                    }
                    onClose={() => setAsking(null)}
                />
            )}
            {(asking === 'cancel' || asking === 'unpublish') && (
                <ReasonDialog
                    open
                    title={t(
                        asking === 'cancel'
                            ? 'exams.cancelExam'
                            : 'exams.unpublish',
                    )}
                    description={t(
                        asking === 'cancel'
                            ? 'exams.cancelHint'
                            : 'exams.unpublishHint',
                    )}
                    confirmLabel={t(
                        asking === 'cancel'
                            ? 'exams.cancelExam'
                            : 'exams.unpublish',
                    )}
                    error={errors.reason}
                    processing={processing}
                    onClose={() => setAsking(null)}
                    onConfirm={(reason) =>
                        act(asking, { reason }, () => setAsking(null))
                    }
                />
            )}
            {tab !== 'results' && tab !== 'dateSheet' && tab !== 'marks' && (
                <InputError message={errors.exam} />
            )}
        </AdminPageContent>
    );
}

function Fact({
    icon: Icon,
    children,
}: {
    icon: LucideIcon;
    children: ReactNode;
}) {
    return (
        <li className="inline-flex items-center gap-1.5">
            <Icon aria-hidden="true" className="size-4 shrink-0" />
            <span>{children}</span>
        </li>
    );
}

function Part({
    name,
    open,
    children,
}: {
    name: Tab;
    open: Tab;
    children: ReactNode;
}) {
    return (
        <div
            id={`exam-panel-${name}`}
            role="tabpanel"
            aria-labelledby={`exam-tab-${name}`}
            hidden={open !== name}
        >
            {children}
        </div>
    );
}

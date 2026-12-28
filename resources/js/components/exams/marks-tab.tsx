import { router } from '@inertiajs/react';
import {
    CheckCircle2,
    Download,
    Eraser,
    History,
    LayoutGrid,
    ListChecks,
    Lock,
    Printer,
    Search,
    UserX,
} from 'lucide-react';
import {
    useRef,
    useState,
    type ClipboardEvent,
    type KeyboardEvent,
} from 'react';
import { useSave } from '@/components/classwork/shared';
import { useErrors } from '@/components/finance/dialogs';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import { isolate } from '@/lib/utils';
import { SaveBar } from './date-sheet-tab';
import { MarkHistory, type OneMark } from './mark-history';
import { PaperStatus } from './paper-status';
import { AskRecheck, CorrectMark } from './recheck-dialogs';
import {
    cardClass,
    gradeFor,
    inputClass,
    isAbsentWord,
    latinDigits,
    percent,
    RecheckPill,
    writesPaper,
    type ExamStudent,
    type Paper,
    type Rules,
} from './shared';
import { useLeaveGuard } from './use-leave-guard';

type Edit = { marks: string; absent: boolean };
type Props = {
    url: string;
    papers: Paper[];
    students: ExamStudent[];
    rules: Rules;
    editable: boolean;
    published: boolean;
    cancelled: boolean;
    entry: Entry;
    /** The last day for teachers to enter marks. */
    dueOn: string | null;
    /** A teacher may ask the office to open one locked mark. */
    canAsk: boolean;
    sections: { id: number; name: string }[];
    markHistory: OneMark | null;
};
export type Entry = {
    /** Why teachers cannot enter marks at all. */
    closed: 'cancelled' | 'published' | 'late' | null;
    attempts: number;
    office: boolean;
};

const bad = (edit: Edit, total: number) =>
    !edit.absent &&
    edit.marks !== '' &&
    (!/^\d+$/.test(edit.marks) || Number(edit.marks) > total);

/**
 * Marks for one subject at a time, the way answer sheets are checked, or for
 * the whole class on one sheet. Both write to the same unsaved changes.
 */
export function MarksTab({
    url,
    papers,
    students: everyone,
    rules,
    editable,
    published,
    cancelled,
    entry,
    dueOn,
    canAsk,
    sections,
    markHistory,
}: Props) {
    const { t, n } = useI18n();
    const errors = useErrors();
    const { processing, options } = useSave();
    const box = useRef<HTMLDivElement>(null);
    // A teacher starts with a paper that still waits for them.
    const [subjectId, setSubjectId] = useState(
        (
            papers.find(
                (item) => !entry.office && item.state.mine && item.state.open,
            ) ?? papers[0]
        )?.subject_id ?? 0,
    );
    const [search, setSearch] = useState('');
    const [sectionId, setSectionId] = useState('');
    const [asking, setAsking] = useState<ExamStudent | null>(null);
    const [opened, setOpened] = useState<ExamStudent | null>(null);
    const [looking, setLooking] = useState<string | null>(null);
    const [view, setView] = useState<'subject' | 'class'>('subject');
    const [edits, setEdits] = useState<Record<string, Edit>>({});
    const [reason, setReason] = useState('');
    const [correcting, setCorrecting] = useState(false);
    // Published marks open only when someone says they are correcting one.
    const open = editable && (!published || correcting);
    const paper =
        papers.find((item) => item.subject_id === subjectId) ?? papers[0];
    const canWrite = (student: ExamStudent, id: number) =>
        open && !student.locked.includes(id);
    const words = search.trim().toLowerCase();
    const students = everyone.filter(
        (student) =>
            (sectionId === '' || String(student.sectionId) === sectionId) &&
            (words === '' ||
                [student.name, student.father, student.number].some((value) =>
                    value?.toLowerCase().includes(words),
                )),
    );

    const saved = (student: ExamStudent, id: number): Edit => {
        const mark = student.marks[id];

        return {
            marks: mark?.marks == null ? '' : String(mark.marks),
            absent: mark?.absent ?? false,
        };
    };
    const current = (student: ExamStudent, id: number): Edit =>
        edits[`${student.id}:${id}`] ?? saved(student, id);
    const isDone = (student: ExamStudent, id: number) => {
        const value = current(student, id);

        return value.absent || value.marks !== '';
    };

    const changed = Object.entries(edits).flatMap(([key, edit]) => {
        const [studentId, id] = key.split(':').map(Number);
        const student = everyone.find((item) => item.id === studentId);
        if (!student) return [];
        const before = saved(student, id);

        return before.marks === edit.marks && before.absent === edit.absent
            ? []
            : [{ studentId, subjectId: id, ...edit }];
    });
    const wrong = changed.filter((entry) =>
        bad(
            entry,
            papers.find((item) => item.subject_id === entry.subjectId)
                ?.total_marks ?? 0,
        ),
    ).length;
    useLeaveGuard(changed.length > 0);
    // The office says why when it changes what a teacher has handed in.
    const needsReason =
        changed.length > 0 &&
        (published ||
            (entry.office &&
                changed.some((item) => {
                    const student = everyone.find(
                        (one) => one.id === item.studentId,
                    );

                    return (
                        student?.marks[item.subjectId] !== undefined &&
                        (student.attempts[item.subjectId] ?? 0) > 0
                    );
                })));

    if (!paper) {
        return <Empty text={t('exams.noSubjects')} />;
    }
    if (everyone.length === 0) {
        return <Empty text={t('exams.noStudents')} />;
    }

    /** The students who write this paper: not every section learns every subject. */
    const sitting = (id: number, from = everyone) =>
        from.filter((student) => writesPaper(student, id));
    const writers = sitting(paper.subject_id, students);
    const mayWrite = writers.filter((student) =>
        canWrite(student, paper.subject_id),
    );
    const done = writers.filter((student) =>
        isDone(student, paper.subject_id),
    ).length;

    function write(changes: [ExamStudent, number, Edit][]) {
        setEdits((all) => ({
            ...all,
            ...Object.fromEntries(
                changes.map(([student, id, edit]) => [
                    `${student.id}:${id}`,
                    edit,
                ]),
            ),
        }));
    }

    const read = (text: string): Edit =>
        isAbsentWord(text.trim())
            ? { marks: '', absent: true }
            : { marks: latinDigits(text.trim()), absent: false };

    /** Marks copied from a spreadsheet fill the boxes below and beside. */
    function paste(
        event: ClipboardEvent<HTMLInputElement>,
        row: number,
        column: number,
        columns: Paper[],
        rows: ExamStudent[],
    ) {
        const lines = event.clipboardData
            .getData('text')
            .replace(/\r?\n$/, '')
            .split(/\r?\n/)
            .map((line) => line.split('\t'));
        if (lines.length === 1 && lines[0].length === 1) return;
        event.preventDefault();
        write(
            lines.flatMap((cells, down) =>
                cells.flatMap((cell, across) => {
                    const student = rows[row + down];
                    const target = columns[column + across];

                    return student &&
                        target &&
                        writesPaper(student, target.subject_id) &&
                        canWrite(student, target.subject_id)
                        ? [
                              [student, target.subject_id, read(cell)] as [
                                  ExamStudent,
                                  number,
                                  Edit,
                              ],
                          ]
                        : [];
                }),
            ),
        );
    }

    /** Enter and the arrows go from box to box, as in a spreadsheet. */
    function move(event: KeyboardEvent<HTMLInputElement>) {
        const [row, column] = (event.currentTarget.dataset.cell ?? '0:0')
            .split(':')
            .map(Number);
        const forward = document.documentElement.dir === 'rtl' ? -1 : 1;
        const caret = event.currentTarget.value === '';
        const step = {
            Enter: [1, 0],
            ArrowDown: [1, 0],
            ArrowUp: [-1, 0],
            ArrowRight: caret ? [0, forward] : null,
            ArrowLeft: caret ? [0, -forward] : null,
        }[event.key];
        if (!step) return;
        event.preventDefault();
        // Past the papers that a student does not write or that are locked.
        for (
            let [down, across] = [row + step[0], column + step[1]];
            down in students && across in papers;
            down += step[0], across += step[1]
        ) {
            const next = box.current?.querySelector<HTMLInputElement>(
                `[data-cell="${down}:${across}"]:not(:disabled)`,
            );
            if (next) {
                next.focus();
                next.select();

                return;
            }
        }
    }

    function save() {
        router.post(
            url,
            {
                entries: changed.map((entry) => ({
                    student_id: entry.studentId,
                    subject_id: entry.subjectId,
                    marks:
                        entry.absent || entry.marks === ''
                            ? null
                            : Number(entry.marks),
                    absent: entry.absent,
                })),
                reason,
            },
            options(() => {
                setEdits({});
                setReason('');
                setCorrecting(false);
            }),
        );
    }

    const oneMark = (student: ExamStudent) =>
        `${student.id}-${paper.subject_id}`;
    function look(student: ExamStudent) {
        setLooking(oneMark(student));
        router.reload({
            only: ['markHistory'],
            data: { mark: oneMark(student) },
        });
    }

    return (
        <section ref={box} className="grid min-w-0 gap-3">
            {published && !cancelled && (
                <div className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-info-border bg-info-soft px-3 py-2 text-sm text-info-ink">
                    <p className="flex items-center gap-2">
                        <Lock aria-hidden="true" className="size-4 shrink-0" />
                        {correcting
                            ? t('exams.correctingNote')
                            : t('exams.marksLocked')}
                    </p>
                    {editable && !correcting && (
                        <Button
                            size="sm"
                            variant="outline"
                            className="text-foreground"
                            onClick={() => setCorrecting(true)}
                        >
                            {t('exams.correctMark')}
                        </Button>
                    )}
                </div>
            )}

            <div className={`${cardClass} min-w-0 !p-0`}>
                <div className="flex flex-wrap items-center justify-between gap-2 border-b border-border p-3">
                    <div
                        role="group"
                        aria-label={t('exams.marksView')}
                        className="flex gap-1 rounded-xl bg-subtle p-1"
                    >
                        {(['subject', 'class'] as const).map((item) => {
                            const Icon =
                                item === 'subject' ? ListChecks : LayoutGrid;

                            return (
                                <button
                                    key={item}
                                    type="button"
                                    aria-pressed={view === item}
                                    onClick={() => setView(item)}
                                    className={`inline-flex min-h-8 items-center gap-1.5 rounded-lg px-3 text-sm font-semibold whitespace-nowrap focus-visible:outline-2 focus-visible:outline-ring ${view === item ? 'bg-card shadow-xs' : 'text-foreground-tertiary'}`}
                                >
                                    <Icon
                                        aria-hidden="true"
                                        className="size-4"
                                    />
                                    {t(
                                        item === 'subject'
                                            ? 'exams.bySubject'
                                            : 'exams.wholeClass',
                                    )}
                                </button>
                            );
                        })}
                    </div>
                    <span className="flex flex-wrap gap-2">
                        <Button asChild size="sm" variant="outline">
                            <a href={url.replace(/marks$/, 'export')}>
                                <Download aria-hidden="true" />
                                {t('exams.export')}
                            </a>
                        </Button>
                        {!cancelled && (
                            <Button asChild size="sm" variant="outline">
                                <a
                                    href={`${url}-sheet/print${view === 'subject' ? `?subject_id=${paper.subject_id}` : ''}`}
                                    target="_blank"
                                    rel="noreferrer"
                                >
                                    <Printer aria-hidden="true" />
                                    {t('exams.blankSheet')}
                                </a>
                            </Button>
                        )}
                    </span>
                </div>

                {(everyone.length > 10 || sections.length > 1) && (
                    <div className="flex flex-wrap gap-2 border-b border-border p-3">
                        <span className="relative min-w-48 flex-1 sm:max-w-xs">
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
                                onChange={(event) =>
                                    setSearch(event.target.value)
                                }
                            />
                        </span>
                        {sections.length > 1 && (
                            <select
                                className={`${inputClass} !w-auto`}
                                aria-label={t('exams.section')}
                                value={sectionId}
                                onChange={(event) =>
                                    setSectionId(event.target.value)
                                }
                            >
                                <option value="">
                                    {t('exams.allSections')}
                                </option>
                                {sections.map((section) => (
                                    <option key={section.id} value={section.id}>
                                        {section.name}
                                    </option>
                                ))}
                            </select>
                        )}
                    </div>
                )}

                {view === 'subject' && (
                    <>
                        <div
                            role="group"
                            aria-label={t('exams.chooseSubject')}
                            className="flex gap-2 overflow-x-auto border-b border-border p-3 sm:flex-wrap"
                        >
                            {papers.map((item) => {
                                const group = sitting(item.subject_id);
                                const count = group.filter((student) =>
                                    isDone(student, item.subject_id),
                                ).length;
                                const on = item.subject_id === paper.subject_id;

                                return (
                                    <button
                                        key={item.subject_id}
                                        type="button"
                                        aria-pressed={on}
                                        onClick={() =>
                                            setSubjectId(item.subject_id)
                                        }
                                        className={`inline-flex min-h-9 shrink-0 items-center gap-2 rounded-xl border px-3 text-sm font-semibold whitespace-nowrap transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring ${on ? 'border-brand bg-brand text-brand-foreground' : 'border-border bg-background hover:border-brand/40'}`}
                                    >
                                        <bdi>{item.name}</bdi>
                                        {item.state.status === 'locked' ? (
                                            <Lock
                                                className="size-4"
                                                aria-label={t(
                                                    'exams.paper.locked',
                                                )}
                                            />
                                        ) : count === group.length ? (
                                            <CheckCircle2
                                                className={`size-4 ${on ? '' : 'text-success-ink'}`}
                                                aria-label={t(
                                                    'exams.allEntered',
                                                )}
                                            />
                                        ) : (
                                            <bdi
                                                dir="ltr"
                                                className={`text-xs font-medium tabular-nums ${on ? 'text-white/80' : 'text-muted-foreground'}`}
                                            >
                                                {n(count)}/{n(group.length)}
                                            </bdi>
                                        )}
                                    </button>
                                );
                            })}
                        </div>
                        {!cancelled && (
                            <PaperStatus
                                key={paper.subject_id}
                                url={url.replace(
                                    /marks$/,
                                    `papers/${paper.subject_id}`,
                                )}
                                paper={paper}
                                entry={entry}
                                dueOn={dueOn}
                                unsaved={changed.length > 0}
                            />
                        )}
                        <div className="flex flex-wrap items-center justify-between gap-2 px-4 pt-3">
                            <p
                                className="text-sm text-muted-foreground"
                                aria-live="polite"
                            >
                                {t('exams.entered', {
                                    done: n(done),
                                    total: n(writers.length),
                                })}{' '}
                                ·{' '}
                                {t('exams.outOf', {
                                    total: n(paper.total_marks),
                                })}{' '}
                                ·{' '}
                                {t('exams.passAt', {
                                    marks: n(paper.passing_marks),
                                })}
                            </p>
                            {mayWrite.length > 0 && (
                                <span className="flex flex-wrap gap-2">
                                    {mayWrite.some(
                                        (student) =>
                                            !isDone(student, paper.subject_id),
                                    ) && (
                                        <Button
                                            size="sm"
                                            variant="ghost"
                                            onClick={() =>
                                                write(
                                                    mayWrite
                                                        .filter(
                                                            (student) =>
                                                                !isDone(
                                                                    student,
                                                                    paper.subject_id,
                                                                ),
                                                        )
                                                        .map((student) => [
                                                            student,
                                                            paper.subject_id,
                                                            {
                                                                marks: '',
                                                                absent: true,
                                                            },
                                                        ]),
                                                )
                                            }
                                        >
                                            <UserX aria-hidden="true" />
                                            {t('exams.fillAbsent')}
                                        </Button>
                                    )}
                                    {!published &&
                                        mayWrite.some((student) =>
                                            isDone(student, paper.subject_id),
                                        ) && (
                                            <Button
                                                size="sm"
                                                variant="ghost"
                                                onClick={() =>
                                                    write(
                                                        mayWrite.map(
                                                            (student) => [
                                                                student,
                                                                paper.subject_id,
                                                                {
                                                                    marks: '',
                                                                    absent: false,
                                                                },
                                                            ],
                                                        ),
                                                    )
                                                }
                                            >
                                                <Eraser aria-hidden="true" />
                                                {t('exams.clearSubject')}
                                            </Button>
                                        )}
                                </span>
                            )}
                        </div>
                        {writers.length === 0 && (
                            <p className="px-4 py-8 text-center text-sm text-muted-foreground">
                                {t(
                                    students.length === 0
                                        ? 'exams.nobodyFound'
                                        : 'exams.nobodyWrites',
                                )}
                            </p>
                        )}
                        <ul className="divide-y divide-border pb-1">
                            {writers.map((student, row) => {
                                const value = current(
                                    student,
                                    paper.subject_id,
                                );
                                const invalid = bad(value, paper.total_marks);
                                const writable = canWrite(
                                    student,
                                    paper.subject_id,
                                );
                                const recheck =
                                    student.rechecks[paper.subject_id];

                                return (
                                    <li
                                        key={student.id}
                                        className="grid grid-cols-[minmax(0,1fr)_auto_auto] items-center gap-x-3 gap-y-1 px-4 py-2 sm:grid-cols-[1.75rem_minmax(0,1fr)_6.5rem_auto_auto_auto]"
                                    >
                                        <span className="hidden text-sm text-muted-foreground tabular-nums sm:block">
                                            {n(row + 1)}
                                        </span>
                                        <span className="min-w-0">
                                            <span className="block font-medium break-words">
                                                <bdi>{student.name}</bdi>
                                            </span>
                                            <span className="block text-xs text-muted-foreground">
                                                <bdi>
                                                    {student.number ?? '—'}
                                                </bdi>
                                                {student.father && (
                                                    <span className="max-sm:hidden">
                                                        {' · '}
                                                        <bdi>
                                                            {student.father}
                                                        </bdi>
                                                    </span>
                                                )}
                                            </span>
                                            {recheck && (
                                                <RecheckPill
                                                    status={recheck.status}
                                                />
                                            )}
                                        </span>
                                        <span className="hidden justify-self-end sm:block">
                                            <Outcome
                                                edit={value}
                                                paper={paper}
                                                rules={rules}
                                            />
                                        </span>
                                        <input
                                            className={`${inputClass} !w-20 text-center font-semibold tabular-nums`}
                                            inputMode="numeric"
                                            autoComplete="off"
                                            data-cell={`${row}:0`}
                                            aria-label={`${student.name}: ${paper.name}`}
                                            aria-invalid={invalid}
                                            disabled={!writable}
                                            value={
                                                value.absent
                                                    ? t('exams.absentLetter')
                                                    : value.marks
                                            }
                                            onFocus={(event) =>
                                                event.target.select()
                                            }
                                            onChange={(event) =>
                                                write([
                                                    [
                                                        student,
                                                        paper.subject_id,
                                                        read(
                                                            event.target.value,
                                                        ),
                                                    ],
                                                ])
                                            }
                                            onKeyDown={move}
                                            onPaste={(event) =>
                                                paste(
                                                    event,
                                                    row,
                                                    0,
                                                    [paper],
                                                    writers,
                                                )
                                            }
                                        />
                                        <button
                                            type="button"
                                            aria-pressed={value.absent}
                                            aria-label={`${t('exams.absent')}: ${student.name}`}
                                            disabled={!writable}
                                            onClick={() =>
                                                write([
                                                    [
                                                        student,
                                                        paper.subject_id,
                                                        {
                                                            marks: '',
                                                            absent: !value.absent,
                                                        },
                                                    ],
                                                ])
                                            }
                                            className={`min-h-10 rounded-lg border px-3 text-sm font-medium transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-default ${value.absent ? 'border-danger-border bg-danger-soft text-danger-ink' : 'border-border text-muted-foreground enabled:hover:bg-muted disabled:opacity-50'}`}
                                        >
                                            {t('exams.absent')}
                                        </button>
                                        {(entry.office || paper.state.mine) && (
                                            <span
                                                className={`col-span-full flex flex-wrap items-center justify-end gap-1 sm:col-span-1 ${canAsk && paper.state.locked > 0 ? 'sm:min-w-46' : ''}`}
                                            >
                                                {canAsk &&
                                                    paper.state.mine &&
                                                    !writable &&
                                                    recheck?.status !==
                                                        'pending' &&
                                                    recheck?.status !==
                                                        'approved' && (
                                                        <Button
                                                            size="sm"
                                                            variant="outline"
                                                            onClick={() =>
                                                                setAsking(
                                                                    student,
                                                                )
                                                            }
                                                        >
                                                            {t(
                                                                'exams.recheck.ask',
                                                            )}
                                                        </Button>
                                                    )}
                                                {recheck?.canCorrect && (
                                                    <Button
                                                        size="sm"
                                                        onClick={() =>
                                                            setOpened(student)
                                                        }
                                                    >
                                                        {t(
                                                            'exams.recheck.correct',
                                                        )}
                                                    </Button>
                                                )}
                                                <Button
                                                    size="icon"
                                                    variant="ghost"
                                                    title={t(
                                                        'exams.markHistory',
                                                    )}
                                                    aria-label={`${t('exams.markHistory')}: ${student.name}`}
                                                    onClick={() =>
                                                        look(student)
                                                    }
                                                >
                                                    <History aria-hidden="true" />
                                                </Button>
                                            </span>
                                        )}
                                        {invalid && (
                                            <p className="col-span-full text-end text-xs font-medium text-destructive">
                                                {t('exams.markRange', {
                                                    total: n(paper.total_marks),
                                                })}
                                            </p>
                                        )}
                                    </li>
                                );
                            })}
                        </ul>
                    </>
                )}

                {view === 'class' && (
                    <>
                        {open && (
                            <p className="px-4 pt-3 text-sm text-muted-foreground">
                                {t('exams.gridHint', {
                                    letter: t('exams.absentLetter'),
                                })}
                            </p>
                        )}
                        <div className="overflow-x-auto p-3">
                            <table className="w-full border-separate border-spacing-0 text-sm">
                                <caption className="sr-only">
                                    {t('exams.wholeClass')}
                                </caption>
                                <thead className="text-xs text-muted-foreground">
                                    <tr>
                                        <th
                                            scope="col"
                                            className="sticky start-0 z-[1] min-w-36 border-b border-border bg-card px-2 py-2 text-start font-medium"
                                        >
                                            {t('exams.student')}
                                        </th>
                                        {papers.map((item) => (
                                            <th
                                                key={item.subject_id}
                                                scope="col"
                                                className="border-b border-border px-1 py-2 text-center align-bottom font-medium"
                                            >
                                                <span className="block min-w-16 font-semibold text-foreground">
                                                    <bdi>{item.name}</bdi>
                                                </span>
                                                {n(item.total_marks)}
                                            </th>
                                        ))}
                                        <th
                                            scope="col"
                                            className="border-b border-border px-2 py-2 text-end align-bottom font-medium whitespace-nowrap"
                                        >
                                            {t('exams.total')}
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {students.map((student, row) => {
                                        const own = papers.filter((item) =>
                                            writesPaper(
                                                student,
                                                item.subject_id,
                                            ),
                                        );

                                        return (
                                            <tr key={student.id}>
                                                <th
                                                    scope="row"
                                                    className="sticky start-0 z-[1] border-b border-border bg-card px-2 py-1.5 text-start font-medium"
                                                >
                                                    <span className="block break-words">
                                                        <bdi>
                                                            {student.name}
                                                        </bdi>
                                                    </span>
                                                    <bdi className="text-xs font-normal text-muted-foreground">
                                                        {student.number ?? '—'}
                                                    </bdi>
                                                </th>
                                                {papers.map((item, column) => {
                                                    if (
                                                        !writesPaper(
                                                            student,
                                                            item.subject_id,
                                                        )
                                                    ) {
                                                        return (
                                                            <td
                                                                key={
                                                                    item.subject_id
                                                                }
                                                                title={t(
                                                                    'exams.otherSection',
                                                                )}
                                                                className="border-b border-border px-1 py-1.5 text-center text-muted-foreground"
                                                            >
                                                                <span aria-hidden="true">
                                                                    —
                                                                </span>
                                                                <span className="sr-only">
                                                                    {t(
                                                                        'exams.otherSection',
                                                                    )}
                                                                </span>
                                                            </td>
                                                        );
                                                    }
                                                    const value = current(
                                                        student,
                                                        item.subject_id,
                                                    );
                                                    const failed =
                                                        value.absent ||
                                                        (value.marks !== '' &&
                                                            Number(
                                                                value.marks,
                                                            ) <
                                                                item.passing_marks);

                                                    return (
                                                        <td
                                                            key={
                                                                item.subject_id
                                                            }
                                                            className="border-b border-border px-1 py-1.5 text-center"
                                                        >
                                                            <input
                                                                className={`${inputClass} !h-9 !w-16 !px-1 text-center tabular-nums ${failed ? '!text-danger-ink' : ''}`}
                                                                autoComplete="off"
                                                                data-cell={`${row}:${column}`}
                                                                aria-label={`${student.name}: ${item.name}`}
                                                                aria-invalid={bad(
                                                                    value,
                                                                    item.total_marks,
                                                                )}
                                                                disabled={
                                                                    !canWrite(
                                                                        student,
                                                                        item.subject_id,
                                                                    )
                                                                }
                                                                value={
                                                                    value.absent
                                                                        ? t(
                                                                              'exams.absentLetter',
                                                                          )
                                                                        : value.marks
                                                                }
                                                                onFocus={(
                                                                    event,
                                                                ) =>
                                                                    event.target.select()
                                                                }
                                                                onChange={(
                                                                    event,
                                                                ) =>
                                                                    write([
                                                                        [
                                                                            student,
                                                                            item.subject_id,
                                                                            read(
                                                                                event
                                                                                    .target
                                                                                    .value,
                                                                            ),
                                                                        ],
                                                                    ])
                                                                }
                                                                onKeyDown={move}
                                                                onPaste={(
                                                                    event,
                                                                ) =>
                                                                    paste(
                                                                        event,
                                                                        row,
                                                                        column,
                                                                        papers,
                                                                        students,
                                                                    )
                                                                }
                                                            />
                                                        </td>
                                                    );
                                                })}
                                                <td className="border-b border-border px-2 py-1.5 text-end whitespace-nowrap">
                                                    <Sum
                                                        values={own.map(
                                                            (item) =>
                                                                current(
                                                                    student,
                                                                    item.subject_id,
                                                                ),
                                                        )}
                                                        total={own.reduce(
                                                            (sum, item) =>
                                                                sum +
                                                                item.total_marks,
                                                            0,
                                                        )}
                                                    />
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>
                    </>
                )}
            </div>

            {(changed.length > 0 ||
                everyone.some((student) =>
                    papers.some(
                        (item) =>
                            writesPaper(student, item.subject_id) &&
                            canWrite(student, item.subject_id),
                    ),
                )) && (
                <SaveBar
                    note={
                        wrong > 0
                            ? t('exams.wrongMarks', { count: n(wrong) })
                            : t('exams.unsaved', { n: n(changed.length) })
                    }
                    error={errors.marks ?? errors.reason ?? errors.exam}
                    dirty={changed.length > 0}
                    disabled={
                        wrong > 0 || (needsReason && reason.trim().length < 5)
                    }
                    processing={processing}
                    label={t('exams.saveMarks')}
                    onDiscard={() => {
                        setEdits({});
                        setCorrecting(false);
                    }}
                    onSave={save}
                >
                    {needsReason && (
                        <label className="grid gap-1 text-sm font-medium">
                            {t(
                                published
                                    ? 'exams.publishedReason'
                                    : 'exams.submittedReason',
                            )}
                            <input
                                dir="auto"
                                className={inputClass}
                                maxLength={1000}
                                value={reason}
                                onChange={(event) =>
                                    setReason(event.target.value)
                                }
                            />
                        </label>
                    )}
                </SaveBar>
            )}
            {asking && (
                <AskRecheck
                    url={url.replace(/marks$/, 'rechecks')}
                    student={asking}
                    paper={paper}
                    onClose={() => setAsking(null)}
                />
            )}
            {opened?.rechecks[paper.subject_id] && (
                <CorrectMark
                    url={url.replace(
                        /exams\/\d+\/marks$/,
                        `rechecks/${opened.rechecks[paper.subject_id].id}/correct`,
                    )}
                    name={`${isolate(opened.name)} · ${isolate(paper.name)}`}
                    original={opened.marks[paper.subject_id]}
                    total={paper.total_marks}
                    onClose={() => setOpened(null)}
                />
            )}
            {looking && (
                <MarkHistory
                    mark={markHistory?.key === looking ? markHistory : null}
                    total={paper.total_marks}
                    onClose={() => setLooking(null)}
                />
            )}
        </section>
    );
}

function Empty({ text }: { text: string }) {
    return (
        <p
            className={`${cardClass} py-10 text-center text-sm text-muted-foreground`}
        >
            {text}
        </p>
    );
}

/** How one mark comes out, while it is typed. */
function Outcome({
    edit,
    paper,
    rules,
}: {
    edit: Edit;
    paper: Paper;
    rules: Rules;
}) {
    const { t } = useI18n();
    if (edit.absent || edit.marks === '' || bad(edit, paper.total_marks)) {
        return null;
    }
    const marks = Number(edit.marks);
    const rate = percent(marks, paper.total_marks);
    const passed = marks >= paper.passing_marks;

    return (
        <span
            className={`text-xs font-semibold whitespace-nowrap ${passed ? 'text-success-ink' : 'text-danger-ink'}`}
        >
            <bdi>{gradeFor(rate, rules)}</bdi> · <bdi>{rate}%</bdi>
            {!passed && <> · {t('exams.fail')}</>}
        </span>
    );
}

function Sum({ values, total }: { values: Edit[]; total: number }) {
    const { n } = useI18n();
    const typed = values.filter((value) => value.absent || value.marks !== '');
    if (typed.length === 0) return <>—</>;
    const sum = typed.reduce(
        (all, value) => all + (value.absent ? 0 : Number(value.marks) || 0),
        0,
    );

    return (
        <>
            <span className="block font-semibold tabular-nums">{n(sum)}</span>
            <span className="text-xs text-muted-foreground">
                {typed.length === values.length ? (
                    <bdi>{percent(sum, total)}%</bdi>
                ) : (
                    <bdi dir="ltr">
                        {n(typed.length)}/{n(values.length)}
                    </bdi>
                )}
            </span>
        </>
    );
}

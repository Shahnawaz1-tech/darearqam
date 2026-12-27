import { router } from '@inertiajs/react';
import {
    CheckCircle2,
    Download,
    Eraser,
    LayoutGrid,
    ListChecks,
    Lock,
    Printer,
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
import { SaveBar } from './date-sheet-tab';
import {
    cardClass,
    gradeFor,
    inputClass,
    percent,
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
};

/** What a teacher types for a student who did not come: A, or غ. */
const ABSENT = /^(a|ab|abs|absent|غ|غیر حاضر|غائب)$/i;
const bad = (edit: Edit, total: number) =>
    !edit.absent &&
    edit.marks !== '' &&
    (!/^\d+$/.test(edit.marks) || Number(edit.marks) > total);

/** An Urdu or Arabic keyboard types ۴۵ or ٤٥ for 45. */
const latinDigits = (text: string) =>
    text
        .replace(/[۰-۹]/g, (digit) => String(digit.charCodeAt(0) - 0x06f0))
        .replace(/[٠-٩]/g, (digit) => String(digit.charCodeAt(0) - 0x0660));

/**
 * Marks for one subject at a time, the way answer sheets are checked, or for
 * the whole class on one sheet. Both write to the same unsaved changes.
 */
export function MarksTab({
    url,
    papers,
    students,
    rules,
    editable,
    published,
    cancelled,
}: Props) {
    const { t, n } = useI18n();
    const errors = useErrors();
    const { processing, options } = useSave();
    const box = useRef<HTMLDivElement>(null);
    const [subjectId, setSubjectId] = useState(papers[0]?.subject_id ?? 0);
    const [view, setView] = useState<'subject' | 'class'>('subject');
    const [edits, setEdits] = useState<Record<string, Edit>>({});
    const [reason, setReason] = useState('');
    const [correcting, setCorrecting] = useState(false);
    // Published marks open only when someone says they are correcting one.
    const open = editable && (!published || correcting);
    const paper =
        papers.find((item) => item.subject_id === subjectId) ?? papers[0];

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
        const student = students.find((item) => item.id === studentId);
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

    if (!paper) {
        return <Empty text={t('exams.noSubjects')} />;
    }
    if (students.length === 0) {
        return <Empty text={t('exams.noStudents')} />;
    }

    /** The students who write this paper: not every section learns every subject. */
    const sitting = (id: number) =>
        students.filter((student) => writesPaper(student, id));
    const writers = sitting(paper.subject_id);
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
        ABSENT.test(text.trim())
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
                        writesPaper(student, target.subject_id)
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
        // Past the papers that a student does not write.
        for (
            let [down, across] = [row + step[0], column + step[1]];
            down in students && across in papers;
            down += step[0], across += step[1]
        ) {
            const next = box.current?.querySelector<HTMLInputElement>(
                `[data-cell="${down}:${across}"]`,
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
                                        {count === group.length ? (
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
                            {open && (
                                <span className="flex flex-wrap gap-2">
                                    {done < writers.length && (
                                        <Button
                                            size="sm"
                                            variant="ghost"
                                            onClick={() =>
                                                write(
                                                    writers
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
                                    {done > 0 && !published && (
                                        <Button
                                            size="sm"
                                            variant="ghost"
                                            onClick={() =>
                                                write(
                                                    writers.map((student) => [
                                                        student,
                                                        paper.subject_id,
                                                        {
                                                            marks: '',
                                                            absent: false,
                                                        },
                                                    ]),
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
                                {t('exams.nobodyWrites')}
                            </p>
                        )}
                        <ul className="divide-y divide-border pb-1">
                            {writers.map((student, row) => {
                                const value = current(
                                    student,
                                    paper.subject_id,
                                );
                                const invalid = bad(value, paper.total_marks);

                                return (
                                    <li
                                        key={student.id}
                                        className="grid grid-cols-[minmax(0,1fr)_auto_auto] items-center gap-x-3 gap-y-1 px-4 py-2 sm:grid-cols-[1.75rem_minmax(0,1fr)_8rem_auto_auto]"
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
                                            disabled={!open}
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
                                            disabled={!open}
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
                                                                disabled={!open}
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

            {open && (
                <SaveBar
                    note={
                        wrong > 0
                            ? t('exams.wrongMarks', { count: n(wrong) })
                            : t('exams.unsaved', { n: n(changed.length) })
                    }
                    error={errors.marks ?? errors.reason ?? errors.exam}
                    dirty={changed.length > 0}
                    disabled={
                        wrong > 0 || (published && reason.trim().length < 5)
                    }
                    processing={processing}
                    label={t('exams.saveMarks')}
                    onDiscard={() => {
                        setEdits({});
                        setCorrecting(false);
                    }}
                    onSave={save}
                >
                    {published && changed.length > 0 && (
                        <label className="grid gap-1 text-sm font-medium">
                            {t('exams.publishedReason')}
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

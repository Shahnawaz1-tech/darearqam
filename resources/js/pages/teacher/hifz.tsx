import { Head, router } from '@inertiajs/react';
import { Pencil, Plus } from 'lucide-react';
import { useState } from 'react';
import { Check } from '@/components/academics/form';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import { HifzGrade, HifzPlace } from '@/components/classwork/hifz-lessons';
import {
    EmptyCard,
    Field,
    FormButtons,
    useSave,
} from '@/components/classwork/shared';
import { cardClass, formatDate, inputClass } from '@/components/exams/shared';
import {
    FormDialog,
    useErrors,
    useForgetErrors,
} from '@/components/finance/dialogs';
import { Pill } from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import { useStatusWords } from '@/lib/status-words';
import { index, store } from '@/routes/teacher/hifz';

type Kind = 'sabaq' | 'sabqi' | 'manzil';
type Log = {
    id: number;
    type: Kind;
    para: number | null;
    page_from: number | null;
    page_to: number | null;
    line_from: number | null;
    line_to: number | null;
    total_lines: number | null;
    mistakes: number | null;
    prompts: number | null;
    grade: string | null;
    grade_overridden: boolean | null;
    status: string;
    not_done_reason: string | null;
    remarks: string | null;
    para_completed: boolean | null;
};
type StudentRow = {
    id: number;
    name: string;
    roll: string | null;
    class: { id: number; name: string } | null;
    /** A Nazra student reads a new lesson only. */
    hifz: boolean;
    logs: Log[];
    sabqiSuggestions: Pick<Log, 'para' | 'page_from' | 'page_to'>[];
};
type Rules = {
    linesPerPage: number;
    gradeThresholds: { excellent: number; good: number };
};
type Props = Rules & { date: string; today: string; students: StudentRow[] };

const GRADES = ['excellent', 'good', 'needs_work'];
const kindsOf = (student: StudentRow): Kind[] =>
    student.hifz ? ['sabaq', 'sabqi', 'manzil'] : ['sabaq'];

export default function HifzDaily({
    date,
    today,
    students,
    linesPerPage,
    gradeThresholds,
}: Props) {
    const { t, n, locale } = useI18n();
    const [words, setWords] = useState('');
    const [classId, setClassId] = useState('');
    const [left, setLeft] = useState(false);
    const [writing, setWriting] = useState<{
        student: StudentRow;
        kind: Kind;
    } | null>(null);
    const classes = [
        ...new Map(
            students.flatMap((student) =>
                student.class ? [[student.class.id, student.class.name]] : [],
            ),
        ),
    ];
    const written = students.filter((student) => student.logs.length > 0);
    const asked = words.trim().toLocaleLowerCase();
    const shown = students.filter(
        (student) =>
            (classId === '' || String(student.class?.id) === classId) &&
            (!left || student.logs.length === 0) &&
            (asked === '' ||
                student.name.toLocaleLowerCase().includes(asked) ||
                student.roll?.toLocaleLowerCase().includes(asked)),
    );

    return (
        <>
            <Head title={t('hifzDaily.title')} />
            <AdminPageContent>
                <AdminPageHeader
                    title={t('hifzDaily.title')}
                    description={t('hifzDaily.written', {
                        date: formatDate(date, locale),
                        done: n(written.length),
                        total: n(students.length),
                    })}
                />
                <div
                    className={`${cardClass} grid items-end gap-3 sm:grid-cols-2 lg:grid-cols-4`}
                >
                    <Field label={t('finance.date')}>
                        <input
                            type="date"
                            className={inputClass}
                            max={today}
                            value={date}
                            onChange={(event) =>
                                event.target.value &&
                                router.get(
                                    index.url(),
                                    { date: event.target.value },
                                    {
                                        preserveState: true,
                                        preserveScroll: true,
                                        replace: true,
                                    },
                                )
                            }
                        />
                    </Field>
                    {classes.length > 1 && (
                        <Field label={t('classwork.class')}>
                            <select
                                className={inputClass}
                                value={classId}
                                onChange={(event) =>
                                    setClassId(event.target.value)
                                }
                            >
                                <option value="">
                                    {t('common.allClasses')}
                                </option>
                                {classes.map(([id, name]) => (
                                    <option key={id} value={id}>
                                        {name}
                                    </option>
                                ))}
                            </select>
                        </Field>
                    )}
                    <Field label={t('hifzDaily.search')}>
                        <input
                            type="search"
                            className={inputClass}
                            value={words}
                            onChange={(event) => setWords(event.target.value)}
                        />
                    </Field>
                    <label className="flex min-h-10 items-center gap-2 text-sm">
                        <input
                            type="checkbox"
                            className="size-4"
                            checked={left}
                            onChange={(event) => setLeft(event.target.checked)}
                        />
                        {t('hifzDaily.onlyLeft', {
                            count: n(students.length - written.length),
                        })}
                    </label>
                </div>
                {shown.length === 0 ? (
                    <EmptyCard>
                        {t(
                            students.length === 0
                                ? 'hifzDaily.noStudents'
                                : 'hifzDaily.nobodyFound',
                        )}
                    </EmptyCard>
                ) : (
                    <ul className="grid gap-3 lg:grid-cols-2">
                        {shown.map((student) => (
                            <li
                                key={student.id}
                                className={`${cardClass} min-w-0`}
                            >
                                <h2 className="font-semibold break-words">
                                    <bdi>{student.name}</bdi>
                                </h2>
                                <p className="text-xs text-muted-foreground">
                                    {[
                                        student.roll,
                                        student.class?.name,
                                        t(
                                            student.hifz
                                                ? 'hifzDaily.hifz'
                                                : 'hifzDaily.nazra',
                                        ),
                                    ]
                                        .filter(Boolean)
                                        .map((text, position) => (
                                            <span key={position}>
                                                {position > 0 && ' · '}
                                                <bdi>{text}</bdi>
                                            </span>
                                        ))}
                                </p>
                                <ul className="mt-3 divide-y divide-border border-t border-border">
                                    {kindsOf(student).map((kind) => (
                                        <Lesson
                                            key={kind}
                                            student={student}
                                            kind={kind}
                                            onWrite={() =>
                                                setWriting({ student, kind })
                                            }
                                        />
                                    ))}
                                </ul>
                            </li>
                        ))}
                    </ul>
                )}
            </AdminPageContent>
            {writing && (
                <Entry
                    student={writing.student}
                    start={writing.kind}
                    date={date}
                    linesPerPage={linesPerPage}
                    gradeThresholds={gradeThresholds}
                    onClose={() => setWriting(null)}
                />
            )}
        </>
    );
}

/** One of the three lessons of the day: what is written, or a button to write it. */
function Lesson({
    student,
    kind,
    onWrite,
}: {
    student: StudentRow;
    kind: Kind;
    onWrite: () => void;
}) {
    const { t } = useI18n();
    const word = useStatusWords();
    const logs = student.logs.filter((log) => log.type === kind);
    // Several parts of the manzil may be heard on one day; of the others there is one.
    const more = kind === 'manzil' || logs.length === 0;
    const label = t(more ? 'hifzDaily.write' : 'finance.setup.change');

    return (
        <li className="flex items-start justify-between gap-3 py-2.5 text-sm">
            <div className="min-w-0">
                <p className="font-medium">{word(kind)}</p>
                {logs.length === 0 ? (
                    <p className="text-xs text-muted-foreground">
                        {t('hifzDaily.noEntry')}
                    </p>
                ) : (
                    logs.map((log) => (
                        <p
                            key={log.id}
                            className="mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs"
                        >
                            {log.status === 'not_done' ? (
                                <>
                                    <Pill tone="bad">
                                        {t('studentProfile.notDone')}
                                    </Pill>
                                    <bdi>{log.not_done_reason}</bdi>
                                </>
                            ) : (
                                <>
                                    <HifzPlace lesson={log} />
                                    {log.grade && (
                                        <HifzGrade grade={log.grade} />
                                    )}
                                </>
                            )}
                        </p>
                    ))
                )}
            </div>
            <Button
                size="sm"
                variant={logs.length === 0 ? 'default' : 'outline'}
                aria-label={`${label}: ${word(kind)}, ${student.name}`}
                onClick={onWrite}
            >
                {more ? (
                    <Plus aria-hidden="true" />
                ) : (
                    <Pencil aria-hidden="true" />
                )}
                {label}
            </Button>
        </li>
    );
}

const start = (log?: Log) => ({
    para: String(log?.para ?? ''),
    page_from: String(log?.page_from ?? ''),
    page_to: String(log?.page_to ?? ''),
    line_from: String(log?.line_from ?? ''),
    line_to: String(log?.line_to ?? ''),
    total_lines: String(log?.total_lines ?? ''),
    mistakes: String(log?.mistakes ?? 0),
    prompts: String(log?.prompts ?? 0),
    status: log?.status ?? 'completed',
    not_done_reason: log?.not_done_reason ?? '',
    remarks: log?.remarks ?? '',
    para_completed: log?.para_completed ?? false,
    // Only a grade that the teacher chose; the other is worked out again.
    grade: log?.grade_overridden ? (log.grade ?? '') : '',
});

/** Writes one lesson. A lesson that is written already is opened to change it. */
function Entry({
    student,
    start: first,
    date,
    linesPerPage,
    gradeThresholds,
    onClose,
}: Rules & {
    student: StudentRow;
    start: Kind;
    date: string;
    onClose: () => void;
}) {
    const { t, n, locale } = useI18n();
    const word = useStatusWords();
    const errors = useErrors();
    const forgetErrors = useForgetErrors();
    const { processing, options } = useSave();
    const saved = (kind: Kind) =>
        kind === 'manzil'
            ? undefined
            : student.logs.find((log) => log.type === kind);
    const [kind, setKind] = useState(first);
    const [form, setForm] = useState(() => start(saved(first)));
    const set = (change: Partial<typeof form>) =>
        setForm((now) => ({ ...now, ...change }));
    const close = () => {
        forgetErrors();
        onClose();
    };
    const done = form.status === 'completed';
    const score =
        100 - Number(form.mistakes || 0) * 5 - Number(form.prompts || 0) * 2;
    const grade =
        score >= gradeThresholds.excellent
            ? 'excellent'
            : score >= gradeThresholds.good
              ? 'good'
              : 'needs_work';

    const number = (
        key:
            | 'para'
            | 'page_from'
            | 'page_to'
            | 'line_from'
            | 'line_to'
            | 'total_lines'
            | 'mistakes'
            | 'prompts',
        label: string,
        max: number,
        min = 1,
    ) => (
        <Field label={label} error={errors[key]}>
            <input
                type="number"
                inputMode="numeric"
                dir="ltr"
                min={min}
                max={max}
                className={`${inputClass} text-start`}
                aria-invalid={Boolean(errors[key])}
                value={form[key]}
                onChange={(event) => set({ [key]: event.target.value })}
            />
        </Field>
    );

    return (
        <FormDialog
            title={student.name}
            text={formatDate(date, locale)}
            onClose={close}
            onSubmit={() =>
                router.post(
                    store.url(),
                    { student_id: student.id, date, type: kind, ...form },
                    options(close),
                )
            }
        >
            <div className="grid gap-4">
                {student.hifz && (
                    <Segments
                        name={t('hifzDaily.lessonType')}
                        value={kind}
                        onChange={(next) => {
                            setKind(next);
                            setForm(start(saved(next)));
                        }}
                        options={kindsOf(student).map((value) => ({
                            value,
                            label: word(value),
                        }))}
                    />
                )}
                <Segments
                    name={t('dash.status')}
                    value={form.status}
                    onChange={(status) => set({ status })}
                    options={[
                        { value: 'completed', label: t('words.completed') },
                        {
                            value: 'not_done',
                            label: t('studentProfile.notDone'),
                        },
                    ]}
                />
                {!done && (
                    <Field
                        label={t('hifzDaily.reason')}
                        error={errors.not_done_reason}
                        needed
                    >
                        <input
                            className={inputClass}
                            required
                            maxLength={255}
                            value={form.not_done_reason}
                            onChange={(event) =>
                                set({ not_done_reason: event.target.value })
                            }
                        />
                    </Field>
                )}
                {done && (
                    <>
                        {kind === 'sabqi' &&
                            student.sabqiSuggestions.length > 0 && (
                                <div className="text-sm">
                                    <p className="text-muted-foreground">
                                        {t('hifzDaily.learntLately')}
                                    </p>
                                    <div className="mt-1.5 flex flex-wrap gap-2">
                                        {student.sabqiSuggestions.map(
                                            (item, position) => (
                                                <Button
                                                    key={position}
                                                    type="button"
                                                    size="sm"
                                                    variant="outline"
                                                    onClick={() =>
                                                        set({
                                                            para: String(
                                                                item.para ?? '',
                                                            ),
                                                            page_from: String(
                                                                item.page_from ??
                                                                    '',
                                                            ),
                                                            page_to: String(
                                                                item.page_to ??
                                                                    '',
                                                            ),
                                                        })
                                                    }
                                                >
                                                    <HifzPlace lesson={item} />
                                                </Button>
                                            ),
                                        )}
                                    </div>
                                </div>
                            )}
                        <div className="grid grid-cols-2 gap-3 sm:grid-cols-3">
                            {number('para', t('studentProfile.para'), 30)}
                            {number(
                                'page_from',
                                t('studentProfile.pageFrom'),
                                604,
                            )}
                            {number('page_to', t('studentProfile.pageTo'), 604)}
                            {number(
                                'line_from',
                                t('studentProfile.lineFrom'),
                                linesPerPage,
                            )}
                            {number(
                                'line_to',
                                t('studentProfile.lineTo'),
                                linesPerPage,
                            )}
                            {number(
                                'total_lines',
                                t('studentProfile.totalLines'),
                                320,
                            )}
                            {number(
                                'mistakes',
                                t('studentProfile.mistakes'),
                                1000,
                                0,
                            )}
                            {number(
                                'prompts',
                                t('studentProfile.prompts'),
                                1000,
                                0,
                            )}
                            <Field
                                label={t('hifzDaily.grade')}
                                error={errors.grade}
                                className="col-span-2 sm:col-span-1"
                            >
                                <select
                                    className={inputClass}
                                    value={form.grade}
                                    onChange={(event) =>
                                        set({ grade: event.target.value })
                                    }
                                >
                                    <option value="">
                                        {t('hifzDaily.byMistakes', {
                                            grade: word(grade),
                                        })}
                                    </option>
                                    {GRADES.map((value) => (
                                        <option key={value} value={value}>
                                            {word(value)}
                                        </option>
                                    ))}
                                </select>
                            </Field>
                        </div>
                        {kind === 'sabaq' && (
                            <Check
                                label={t('hifzDaily.paraCompleted')}
                                hint={
                                    form.para
                                        ? t('hifzDaily.paraCompletedHint', {
                                              para: n(Number(form.para)),
                                          })
                                        : undefined
                                }
                                checked={form.para_completed}
                                onChange={(para_completed) =>
                                    set({ para_completed })
                                }
                            />
                        )}
                    </>
                )}
                <Field label={t('hifzDaily.comment')} error={errors.remarks}>
                    <textarea
                        rows={2}
                        maxLength={2000}
                        className={`${inputClass} h-auto py-2`}
                        value={form.remarks}
                        onChange={(event) =>
                            set({ remarks: event.target.value })
                        }
                    />
                </Field>
            </div>
            <FormButtons
                label={t('common.save')}
                processing={processing}
                onCancel={close}
            />
        </FormDialog>
    );
}

/** A few short answers of which one holds. */
function Segments<Value extends string>({
    name,
    value,
    options,
    onChange,
}: {
    name: string;
    value: Value;
    options: { value: Value; label: string }[];
    onChange: (value: Value) => void;
}) {
    return (
        <div role="group" aria-label={name} className="flex flex-wrap gap-2">
            {options.map((option) => (
                <Button
                    key={option.value}
                    type="button"
                    variant={option.value === value ? 'default' : 'outline'}
                    aria-pressed={option.value === value}
                    className="flex-1"
                    onClick={() => onChange(option.value)}
                >
                    {option.label}
                </Button>
            ))}
        </div>
    );
}

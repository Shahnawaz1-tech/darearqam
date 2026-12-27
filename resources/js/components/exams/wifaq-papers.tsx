import { router } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { Field, FormButtons, useSave } from '@/components/classwork/shared';
import { FormDialog, useErrors } from '@/components/finance/dialogs';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import { isolate } from '@/lib/utils';
import { papers as papersRoute, save } from '@/routes/admin/wifaq';
import { inputClass, isAbsentWord, latinDigits, type Mark } from './shared';

export type WifaqPaper = { id: number; name: string; total: number };
type Exam = { year: number; level: string };

/** The subjects of a darja in one year, with their total marks. */
export function WifaqSubjects({
    exam,
    title,
    papers,
    suggested,
    onClose,
}: {
    exam: Exam;
    title: string;
    papers: WifaqPaper[];
    /** The subjects of an earlier year, to start with. */
    suggested: { name: string; total: number }[];
    onClose: () => void;
}) {
    const { t, n } = useI18n();
    const errors = useErrors();
    const { processing, options } = useSave();
    const [rows, setRows] = useState<
        { key: number; id: number | null; name: string; total: string }[]
    >(() =>
        (papers.length > 0
            ? papers
            : [...suggested, ...(suggested.length ? [] : [null])]
        ).map((paper, key) => ({
            key,
            id: paper && 'id' in paper ? (paper as WifaqPaper).id : null,
            name: paper?.name ?? '',
            total: String(paper?.total ?? 100),
        })),
    );
    const change = (key: number, value: { name?: string; total?: string }) =>
        setRows((all) =>
            all.map((row) => (row.key === key ? { ...row, ...value } : row)),
        );
    const filled = rows.filter((row) => row.name.trim() !== '');

    return (
        <FormDialog
            wide
            title={t('wifaq.subjects')}
            text={`${title} · ${exam.year}`}
            onClose={onClose}
            onSubmit={() =>
                !processing &&
                router.put(
                    papersRoute.url(),
                    {
                        ...exam,
                        papers: filled.map((row) => ({
                            id: row.id,
                            name: row.name.trim(),
                            total: Number(row.total),
                        })),
                    },
                    options(onClose),
                )
            }
        >
            <p className="text-sm text-muted-foreground">
                {t(
                    papers.length === 0 && suggested.length > 0
                        ? 'wifaq.subjectsSuggested'
                        : 'wifaq.subjectsHint',
                )}
            </p>
            <ul className="grid gap-2">
                {rows.map((row, position) => {
                    const at = filled.indexOf(row);

                    return (
                        <li key={row.key}>
                            <div className="grid grid-cols-[minmax(0,1fr)_6rem_auto] items-center gap-2">
                                <input
                                    dir="auto"
                                    className={inputClass}
                                    maxLength={120}
                                    aria-label={`${t('wifaq.subject')} ${n(position + 1)}`}
                                    placeholder={t('wifaq.subject')}
                                    value={row.name}
                                    onChange={(event) =>
                                        change(row.key, {
                                            name: event.target.value,
                                        })
                                    }
                                />
                                <input
                                    type="number"
                                    inputMode="numeric"
                                    min={1}
                                    max={1000}
                                    required={row.name.trim() !== ''}
                                    className={inputClass}
                                    aria-label={`${t('wifaq.total')}: ${row.name}`}
                                    value={row.total}
                                    onChange={(event) =>
                                        change(row.key, {
                                            total: event.target.value,
                                        })
                                    }
                                />
                                <Button
                                    type="button"
                                    size="icon"
                                    variant="ghost"
                                    aria-label={`${t('wifaq.remove')}: ${row.name}`}
                                    onClick={() =>
                                        setRows((all) =>
                                            all.filter(
                                                (item) => item.key !== row.key,
                                            ),
                                        )
                                    }
                                >
                                    <Trash2 aria-hidden="true" />
                                </Button>
                            </div>
                            <InputError
                                className="mt-1"
                                message={
                                    at < 0
                                        ? undefined
                                        : (errors[`papers.${at}.name`] ??
                                          errors[`papers.${at}.total`])
                                }
                            />
                        </li>
                    );
                })}
            </ul>
            <div className="flex flex-wrap items-center justify-between gap-2">
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    disabled={rows.length >= 40}
                    onClick={() =>
                        setRows((all) => [
                            ...all,
                            {
                                key:
                                    Math.max(-1, ...all.map((row) => row.key)) +
                                    1,
                                id: null,
                                name: '',
                                total: all.at(-1)?.total ?? '100',
                            },
                        ])
                    }
                >
                    <Plus aria-hidden="true" />
                    {t('wifaq.addSubject')}
                </Button>
                <span className="text-sm text-muted-foreground">
                    {t('wifaq.total')}:{' '}
                    <strong className="text-foreground">
                        {n(
                            filled.reduce(
                                (sum, row) => sum + (Number(row.total) || 0),
                                0,
                            ),
                        )}
                    </strong>
                </span>
            </div>
            <InputError message={errors.papers} />
            <FormButtons
                label={t('wifaq.save')}
                processing={processing}
                disabled={filled.length === 0 && papers.length === 0}
                onCancel={onClose}
            />
        </FormDialog>
    );
}

/** One student's marks by subject, with the grade and result Wifaq announced. */
export function WifaqMarks({
    exam,
    row,
    papers,
    outcomes,
    onClose,
}: {
    exam: Exam;
    row: {
        id: number;
        name: string;
        rollNumber: string | null;
        grade: string | null;
        outcome: string | null;
        marks: Record<string, Mark>;
    };
    papers: WifaqPaper[];
    outcomes: { value: string; name: string }[];
    onClose: () => void;
}) {
    const { t, n } = useI18n();
    const errors = useErrors();
    const { processing, options } = useSave();
    const [marks, setMarks] = useState<Record<number, string>>(() =>
        Object.fromEntries(
            papers.map((paper) => {
                const mark = row.marks[paper.id];

                return [
                    paper.id,
                    mark?.absent ? 'absent' : String(mark?.marks ?? ''),
                ];
            }),
        ),
    );
    const [form, setForm] = useState({
        grade: row.grade ?? '',
        outcome: row.outcome ?? '',
    });
    const typed = papers.filter((paper) => marks[paper.id] !== '');
    const obtained = typed.reduce(
        (sum, paper) => sum + (Number(marks[paper.id]) || 0),
        0,
    );
    const total = typed.reduce((sum, paper) => sum + paper.total, 0);
    const bad = (paper: WifaqPaper) => {
        const value = marks[paper.id];

        return (
            value !== '' &&
            value !== 'absent' &&
            (!/^\d+$/.test(value) || Number(value) > paper.total)
        );
    };
    const wrong = papers.some(bad);
    const error = (name: string) => errors[`rows.${row.id}.${name}`];

    return (
        <FormDialog
            title={t('wifaq.marksBySubject')}
            text={`${isolate(row.name)}${row.rollNumber ? ` · ${isolate(row.rollNumber)}` : ''}`}
            onClose={onClose}
            onSubmit={() =>
                !processing &&
                !wrong &&
                router.put(
                    save.url(),
                    {
                        ...exam,
                        rows: [{ id: row.id, papers: marks, ...form }],
                    },
                    options(onClose),
                )
            }
        >
            <p className="text-sm text-muted-foreground">
                {t('wifaq.marksHint', { letter: t('exams.absentLetter') })}
            </p>
            <ul className="divide-y divide-border rounded-xl border border-border">
                {papers.map((paper) => (
                    <li
                        key={paper.id}
                        className="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-3 px-3 py-2"
                    >
                        <span className="min-w-0 text-sm font-medium break-words">
                            <bdi>{paper.name}</bdi>
                        </span>
                        <span className="flex items-center gap-2">
                            <input
                                autoComplete="off"
                                inputMode="numeric"
                                className={`${inputClass} !w-20 text-center font-semibold tabular-nums`}
                                aria-label={paper.name}
                                aria-invalid={bad(paper)}
                                value={
                                    marks[paper.id] === 'absent'
                                        ? t('exams.absentLetter')
                                        : marks[paper.id]
                                }
                                onFocus={(event) => event.target.select()}
                                onChange={(event) => {
                                    const text = event.target.value.trim();
                                    setMarks({
                                        ...marks,
                                        [paper.id]: isAbsentWord(text)
                                            ? 'absent'
                                            : latinDigits(text),
                                    });
                                }}
                            />
                            <span className="w-12 text-sm text-muted-foreground tabular-nums">
                                / {n(paper.total)}
                            </span>
                        </span>
                        {bad(paper) && (
                            <p className="col-span-full text-end text-xs font-medium text-destructive">
                                {t('exams.markRange', {
                                    total: n(paper.total),
                                })}
                            </p>
                        )}
                    </li>
                ))}
                <li className="flex items-center justify-between gap-3 bg-subtle px-3 py-2 text-sm font-semibold">
                    <span>{t('exams.total')}</span>
                    <bdi dir="ltr" className="tabular-nums">
                        {typed.length === 0
                            ? '—'
                            : `${n(obtained)} / ${n(total)} · ${((obtained / total) * 100).toFixed(1)}%`}
                    </bdi>
                </li>
            </ul>
            <InputError
                message={
                    error('papers') ??
                    error('marks_total') ??
                    error('marks_obtained')
                }
            />
            <div className="grid gap-3 sm:grid-cols-2">
                <Field
                    label={t('wifaq.result')}
                    error={error('outcome')}
                    needed={typed.length > 0}
                >
                    <select
                        className={inputClass}
                        required={typed.length > 0}
                        value={form.outcome}
                        onChange={(event) =>
                            setForm({ ...form, outcome: event.target.value })
                        }
                    >
                        <option value="">—</option>
                        {outcomes.map((item) => (
                            <option key={item.value} value={item.value}>
                                {item.name}
                            </option>
                        ))}
                    </select>
                </Field>
                <Field label={t('wifaq.grade')} error={error('grade')}>
                    <input
                        dir="auto"
                        maxLength={60}
                        list="wifaq-grades"
                        className={inputClass}
                        value={form.grade}
                        onChange={(event) =>
                            setForm({ ...form, grade: event.target.value })
                        }
                    />
                </Field>
            </div>
            <FormButtons
                label={t('wifaq.save')}
                processing={processing}
                disabled={wrong}
                onCancel={onClose}
            />
        </FormDialog>
    );
}

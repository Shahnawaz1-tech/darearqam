import { router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { toast } from 'sonner';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import { cardClass, inputClass, type ExamStudent, type Paper } from './shared';

type Edit = { marks: string; absent: boolean };
type Props = {
    url: string;
    papers: Paper[];
    students: ExamStudent[];
    editable: boolean;
    published: boolean;
};

/**
 * Marks for one subject at a time, the way answer sheets are checked. It reads
 * the same on a phone as on a desktop.
 */
export function MarksTab({
    url,
    papers,
    students,
    editable,
    published,
}: Props) {
    const { t } = useI18n();
    const errors = usePage().props.errors as Record<string, string>;
    const [subjectId, setSubjectId] = useState(papers[0]?.subject_id ?? 0);
    const [edits, setEdits] = useState<Record<string, Edit>>({});
    const [reason, setReason] = useState('');
    const [processing, setProcessing] = useState(false);
    const paper =
        papers.find((item) => item.subject_id === subjectId) ?? papers[0];

    const saved = (student: ExamStudent, id: number): Edit => {
        const mark = student.marks[id];

        return {
            marks: mark?.marks === null || !mark ? '' : String(mark.marks),
            absent: mark?.absent ?? false,
        };
    };
    const current = (student: ExamStudent, id: number): Edit =>
        edits[`${student.id}:${id}`] ?? saved(student, id);

    const changed = Object.entries(edits).flatMap(([key, edit]) => {
        const [studentId, id] = key.split(':').map(Number);
        const student = students.find((item) => item.id === studentId);
        if (!student) return [];
        const before = saved(student, id);

        return before.marks === edit.marks && before.absent === edit.absent
            ? []
            : [{ studentId, subjectId: id, ...edit }];
    });
    const invalid = changed.some((entry) => {
        const total =
            papers.find((item) => item.subject_id === entry.subjectId)
                ?.total_marks ?? 0;

        return (
            !entry.absent &&
            entry.marks !== '' &&
            (!/^\d+$/.test(entry.marks) || Number(entry.marks) > total)
        );
    });

    // Warn before leaving with marks that were typed but not saved.
    useEffect(() => {
        if (changed.length === 0) return;
        const warn = (event: BeforeUnloadEvent) => event.preventDefault();
        window.addEventListener('beforeunload', warn);
        const stop = router.on('before', (event) => {
            if (
                event.detail.visit.method === 'get' &&
                !window.confirm(t('exams.leaveUnsaved'))
            ) {
                event.preventDefault();
            }
        });

        return () => {
            window.removeEventListener('beforeunload', warn);
            stop();
        };
    }, [changed.length, t]);

    if (!paper) {
        return <p className={cardClass}>{t('exams.noSubjects')}</p>;
    }
    if (students.length === 0) {
        return <p className={cardClass}>{t('exams.noStudents')}</p>;
    }

    const done = students.filter((student) => {
        const value = current(student, paper.subject_id);

        return value.absent || value.marks !== '';
    }).length;

    function set(student: ExamStudent, value: Partial<Edit>) {
        setEdits((all) => ({
            ...all,
            [`${student.id}:${paper.subject_id}`]: {
                ...current(student, paper.subject_id),
                ...value,
            },
        }));
    }

    function markRestAbsent() {
        students.forEach((student) => {
            const value = current(student, paper.subject_id);
            if (!value.absent && value.marks === '') {
                set(student, { absent: true });
            }
        });
    }

    function save() {
        setProcessing(true);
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
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: (page) => {
                    const flash = page.props.flash as { success?: string };
                    if (flash?.success) toast.success(flash.success);
                    setEdits({});
                    setReason('');
                },
                onFinish: () => setProcessing(false),
            },
        );
    }

    return (
        <section className={`${cardClass} grid gap-4`}>
            <div className="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                <label className="grid gap-1 text-sm font-medium sm:min-w-64">
                    {t('exams.chooseSubject')}
                    <select
                        className={inputClass}
                        value={paper.subject_id}
                        onChange={(event) =>
                            setSubjectId(Number(event.target.value))
                        }
                    >
                        {papers.map((item) => (
                            <option
                                key={item.subject_id}
                                value={item.subject_id}
                            >
                                {item.name} ({item.total_marks})
                            </option>
                        ))}
                    </select>
                </label>
                <p className="text-sm text-muted-foreground" aria-live="polite">
                    {t('exams.entered', { done, total: students.length })} ·{' '}
                    {t('exams.passAt', { marks: paper.passing_marks })}
                </p>
                {editable && done < students.length && (
                    <Button
                        variant="outline"
                        size="sm"
                        onClick={markRestAbsent}
                    >
                        {t('exams.fillAbsent')}
                    </Button>
                )}
            </div>

            <ul className="divide-y divide-border">
                {students.map((student, index) => {
                    const value = current(student, paper.subject_id);
                    const wrong =
                        !value.absent &&
                        value.marks !== '' &&
                        (!/^\d+$/.test(value.marks) ||
                            Number(value.marks) > paper.total_marks);

                    return (
                        <li
                            key={student.id}
                            className="flex flex-wrap items-center gap-3 py-2"
                        >
                            <span className="min-w-40 flex-1">
                                <span className="block font-medium">
                                    <bdi>{student.name}</bdi>
                                </span>
                                <span className="text-xs text-muted-foreground">
                                    {student.number ?? '—'}
                                </span>
                            </span>
                            <input
                                className={`${inputClass} !w-24 text-center`}
                                inputMode="numeric"
                                data-mark={index}
                                aria-label={`${student.name}: ${paper.name}`}
                                aria-invalid={wrong}
                                disabled={!editable || value.absent}
                                value={value.absent ? '' : value.marks}
                                onChange={(event) =>
                                    set(student, {
                                        marks: event.target.value.trim(),
                                    })
                                }
                                onKeyDown={(event) => {
                                    if (event.key !== 'Enter') return;
                                    event.preventDefault();
                                    document
                                        .querySelector<HTMLInputElement>(
                                            `[data-mark="${index + 1}"]`,
                                        )
                                        ?.focus();
                                }}
                            />
                            <label className="flex items-center gap-2 text-sm">
                                <input
                                    type="checkbox"
                                    className="size-4"
                                    disabled={!editable}
                                    checked={value.absent}
                                    onChange={(event) =>
                                        set(student, {
                                            absent: event.target.checked,
                                        })
                                    }
                                />
                                {t('exams.absent')}
                            </label>
                        </li>
                    );
                })}
            </ul>

            {editable && (
                <div className="sticky bottom-0 -mx-4 grid gap-2 border-t border-border bg-card px-4 py-3 sm:-mx-5 sm:px-5">
                    {published && changed.length > 0 && (
                        <label className="grid gap-1 text-sm font-medium">
                            {t('exams.publishedReason')}
                            <input
                                className={inputClass}
                                value={reason}
                                onChange={(event) =>
                                    setReason(event.target.value)
                                }
                            />
                        </label>
                    )}
                    <InputError
                        message={errors.marks ?? errors.reason ?? errors.exam}
                    />
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <span className="text-sm text-muted-foreground">
                            {t('exams.unsaved', { n: changed.length })}
                        </span>
                        <Button
                            onClick={save}
                            disabled={
                                processing || changed.length === 0 || invalid
                            }
                        >
                            {processing
                                ? t('exams.saving')
                                : t('exams.saveMarks')}
                        </Button>
                    </div>
                </div>
            )}
        </section>
    );
}

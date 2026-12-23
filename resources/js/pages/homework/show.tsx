import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowLeft, Download } from 'lucide-react';
import { useState } from 'react';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import {
    EmptyCard,
    formatDateTime,
    useSave,
} from '@/components/classwork/shared';
import { cardClass, formatDate, inputClass } from '@/components/exams/shared';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import { HomeworkMeta, type HomeworkHeader } from '@/pages/homework/index';

type Status = 'pending' | 'submitted' | 'late' | 'graded';
type Student = {
    id: number;
    name: string;
    number: string | null;
    status: Status;
    submittedAt: string | null;
    text: string | null;
    file: string | null;
    marks: number | null;
    feedback: string | null;
};
type Row = { checked: boolean; marks: string; feedback: string };
type Props = { homework: HomeworkHeader; students: Student[]; base: string };

const tone: Record<Status, string> = {
    pending: 'bg-muted text-muted-foreground',
    submitted: 'bg-warning-soft text-warning-ink',
    late: 'bg-danger-soft text-danger-ink',
    graded: 'bg-success-soft text-success-ink',
};

const saved = (student: Student): Row => ({
    checked: student.status === 'graded',
    marks: String(student.marks ?? ''),
    feedback: student.feedback ?? '',
});

export default function HomeworkShow({ homework, students, base }: Props) {
    const { t, locale } = useI18n();
    const errors = usePage().props.errors as Record<string, string>;
    const { processing, options } = useSave();
    const [edits, setEdits] = useState<Record<number, Row>>({});
    const [search, setSearch] = useState('');
    const row = (student: Student) => edits[student.id] ?? saved(student);
    const changed = students.filter(
        (student) =>
            JSON.stringify(row(student)) !== JSON.stringify(saved(student)),
    );
    const shown = students.filter((student) =>
        `${student.name} ${student.number ?? ''}`
            .toLocaleLowerCase()
            .includes(search.trim().toLocaleLowerCase()),
    );

    function edit(student: Student, change: Partial<Row>) {
        const next = { ...row(student), ...change };
        // Writing marks or a note means the work has been checked.
        if (change.marks || change.feedback) next.checked = true;
        setEdits({ ...edits, [student.id]: next });
    }

    function save() {
        router.put(
            `${base}/${homework.id}/students`,
            {
                students: changed.map((student) => {
                    const { checked, marks, feedback } = row(student);
                    return {
                        id: student.id,
                        checked,
                        marks: checked && marks !== '' ? Number(marks) : null,
                        feedback: checked ? feedback : null,
                    };
                }),
            },
            options(() => setEdits({})),
        );
    }

    return (
        <>
            <Head title={homework.title} />
            <AdminPageContent>
                <AdminPageHeader
                    title={homework.title}
                    description={
                        homework.dueDate
                            ? t(
                                  homework.past
                                      ? 'homework.wasDue'
                                      : 'homework.due',
                                  {
                                      date: formatDate(
                                          homework.dueDate,
                                          locale,
                                      ),
                                  },
                              )
                            : t('homework.noDue')
                    }
                    actions={
                        <Button asChild variant="outline">
                            <Link href={base}>
                                <ArrowLeft className="size-4 rtl:rotate-180" />
                                {t('homework.title')}
                            </Link>
                        </Button>
                    }
                />
                <section className={`${cardClass} flex flex-col gap-3`}>
                    <HomeworkMeta item={homework} />
                    {homework.description && (
                        <p className="text-sm break-words whitespace-pre-line">
                            <bdi>{homework.description}</bdi>
                        </p>
                    )}
                    {homework.hasAttachment && (
                        <Button
                            asChild
                            size="sm"
                            variant="outline"
                            className="w-fit"
                        >
                            <a
                                href={`${base}/${homework.id}/attachment`}
                                target="_blank"
                                rel="noopener"
                            >
                                <Download className="size-4" />
                                {t('homework.openFile')}
                            </a>
                        </Button>
                    )}
                </section>

                {students.length === 0 ? (
                    <EmptyCard>{t('homework.noStudents')}</EmptyCard>
                ) : (
                    <section className={`${cardClass} flex flex-col gap-3`}>
                        <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                            <div>
                                <h2 className="text-lg font-semibold">
                                    {t('homework.students')}
                                </h2>
                                <p className="text-sm text-muted-foreground">
                                    {t('homework.checkHint')}
                                </p>
                            </div>
                            <Button
                                variant="outline"
                                onClick={() =>
                                    setEdits(
                                        Object.fromEntries(
                                            students.map((student) => [
                                                student.id,
                                                {
                                                    ...row(student),
                                                    checked: true,
                                                },
                                            ]),
                                        ),
                                    )
                                }
                            >
                                {t('homework.tickAll')}
                            </Button>
                        </div>
                        <input
                            type="search"
                            className={inputClass}
                            aria-label={t('classwork.searchStudents')}
                            placeholder={t('classwork.searchStudents')}
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                        />
                        <ul className="divide-y divide-border">
                            {shown.map((student) => {
                                const index = changed.indexOf(student);

                                return (
                                    <li
                                        key={student.id}
                                        className="grid gap-3 py-4 md:grid-cols-[minmax(0,1fr)_minmax(0,1.4fr)]"
                                    >
                                        <div className="min-w-0">
                                            <label className="flex items-start gap-3">
                                                <input
                                                    type="checkbox"
                                                    className="mt-1 size-5 shrink-0"
                                                    aria-label={t(
                                                        'homework.checkedFor',
                                                        { name: student.name },
                                                    )}
                                                    checked={
                                                        row(student).checked
                                                    }
                                                    onChange={(event) =>
                                                        edit(student, {
                                                            checked:
                                                                event.target
                                                                    .checked,
                                                        })
                                                    }
                                                />
                                                <span className="min-w-0">
                                                    <span className="flex flex-wrap items-baseline gap-x-2 font-medium break-words">
                                                        <bdi>
                                                            {student.name}
                                                        </bdi>
                                                        {student.number && (
                                                            <bdi className="text-xs font-normal text-muted-foreground">
                                                                {student.number}
                                                            </bdi>
                                                        )}
                                                    </span>
                                                    <span
                                                        className={`mt-1 inline-block rounded-md px-2 py-0.5 text-xs font-semibold ${tone[student.status]}`}
                                                    >
                                                        {t(
                                                            `homework.status.${student.status}` as TranslationKey,
                                                        )}
                                                    </span>
                                                    {student.submittedAt && (
                                                        <span className="ms-2 text-xs text-muted-foreground">
                                                            {formatDateTime(
                                                                student.submittedAt,
                                                                locale,
                                                            )}
                                                        </span>
                                                    )}
                                                </span>
                                            </label>
                                            {student.text && (
                                                <p className="mt-2 rounded-lg bg-muted p-3 text-sm break-words whitespace-pre-line">
                                                    <bdi>{student.text}</bdi>
                                                </p>
                                            )}
                                            {student.file && (
                                                <a
                                                    href={student.file}
                                                    target="_blank"
                                                    rel="noopener"
                                                    className="mt-2 inline-flex items-center gap-1 text-sm font-medium text-brand-ink underline"
                                                >
                                                    <Download className="size-4" />
                                                    {t('homework.studentFile')}
                                                </a>
                                            )}
                                        </div>
                                        <div
                                            className={`grid items-start gap-2 ${homework.totalMarks === null ? '' : 'sm:grid-cols-[8rem_1fr]'}`}
                                        >
                                            {homework.totalMarks !== null && (
                                                <div>
                                                    <input
                                                        type="number"
                                                        min={0}
                                                        max={
                                                            homework.totalMarks
                                                        }
                                                        className={inputClass}
                                                        aria-label={t(
                                                            'homework.marksFor',
                                                            {
                                                                name: student.name,
                                                            },
                                                        )}
                                                        placeholder={t(
                                                            'homework.outOf',
                                                            {
                                                                total: homework.totalMarks,
                                                            },
                                                        )}
                                                        value={
                                                            row(student).marks
                                                        }
                                                        onChange={(event) =>
                                                            edit(student, {
                                                                marks: event
                                                                    .target
                                                                    .value,
                                                            })
                                                        }
                                                    />
                                                    <InputError
                                                        message={
                                                            index >= 0
                                                                ? errors[
                                                                      `students.${index}.marks`
                                                                  ]
                                                                : undefined
                                                        }
                                                        className="mt-1"
                                                    />
                                                </div>
                                            )}
                                            <input
                                                className={inputClass}
                                                maxLength={2000}
                                                aria-label={t(
                                                    'homework.noteFor',
                                                    { name: student.name },
                                                )}
                                                placeholder={t('homework.note')}
                                                value={row(student).feedback}
                                                onChange={(event) =>
                                                    edit(student, {
                                                        feedback:
                                                            event.target.value,
                                                    })
                                                }
                                            />
                                        </div>
                                    </li>
                                );
                            })}
                        </ul>
                        {shown.length === 0 && (
                            <p className="text-center text-sm text-muted-foreground">
                                {t('classwork.noMatches')}
                            </p>
                        )}
                        <div className="sticky bottom-16 flex items-center justify-between gap-3 rounded-xl border border-border bg-card p-3 shadow-sm md:bottom-3">
                            <p className="text-sm text-muted-foreground">
                                {t('homework.changed', {
                                    count: changed.length,
                                })}
                            </p>
                            <Button
                                disabled={processing || changed.length === 0}
                                onClick={save}
                            >
                                {t(
                                    processing
                                        ? 'classwork.saving'
                                        : 'classwork.save',
                                )}
                            </Button>
                        </div>
                    </section>
                )}
            </AdminPageContent>
        </>
    );
}

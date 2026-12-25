import { router } from '@inertiajs/react';
import {
    BookOpen,
    CalendarDays,
    Check as CheckIcon,
    ListChecks,
    Pencil,
    Plus,
} from 'lucide-react';
import { useState } from 'react';
import {
    storeLog,
    updateEnrollment,
} from '@/actions/App/Http/Controllers/Admin/HifzController';
import { Check } from '@/components/academics/form';
import { isolate } from '@/components/admissions/isolate';
import { Field, FormButtons, useSave } from '@/components/classwork/shared';
import { formatDate, inputClass } from '@/components/exams/shared';
import { FormDialog, useErrors } from '@/components/finance/dialogs';
import { monthName, Pill, Table } from '@/components/finance/shared';
import { Facts, Nothing, Section } from '@/components/students/profile/shared';
import type {
    Can,
    Hifz,
    HifzLog,
    Student,
} from '@/components/students/profile/types';
import { Button } from '@/components/ui/button';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import { useStatusWords } from '@/lib/status-words';
import { cn } from '@/lib/utils';

const PARAS = Array.from({ length: 30 }, (_, index) => index + 1);
const GRADES = ['excellent', 'good', 'needs_work'] as const;

export function HifzTab({
    student,
    hifz,
    can,
}: {
    student: Student;
    hifz: Hifz;
    can: Can;
}) {
    const { t, n, locale } = useI18n();
    const [open, setOpen] = useState<'program' | 'lesson' | null>(null);
    const learns = hifz.hifz || hifz.nazra;
    // Paras from before the lessons were kept are counted, but nobody wrote down which.
    const unnamed = Math.max(0, hifz.paras - hifz.done_paras.length);

    return (
        <div className="grid gap-5">
            <div className="grid items-start gap-5 xl:grid-cols-2">
                <Section
                    title={t('studentProfile.quranProgress')}
                    icon={BookOpen}
                    hint={t('studentProfile.ofParas', { count: n(hifz.paras) })}
                >
                    <ol className="grid grid-cols-6 gap-1.5 sm:grid-cols-10">
                        {PARAS.map((para) => {
                            const done = hifz.done_paras.includes(para);

                            return (
                                <li
                                    key={para}
                                    className={cn(
                                        'flex h-10 items-center justify-center gap-0.5 rounded-lg border text-sm font-semibold tabular-nums',
                                        done
                                            ? 'border-success-border bg-success-soft text-success-ink'
                                            : 'border-border text-foreground-faint',
                                    )}
                                >
                                    {n(para)}
                                    {done && (
                                        <CheckIcon
                                            aria-label={t(
                                                'hifzDaily.paraCompleted',
                                            )}
                                            className="size-3"
                                        />
                                    )}
                                </li>
                            );
                        })}
                    </ol>
                    {unnamed > 0 && (
                        <p className="mt-3 text-sm text-muted-foreground">
                            {t('studentProfile.parasWithoutNumber', {
                                count: n(unnamed),
                            })}
                        </p>
                    )}
                </Section>

                <Section
                    title={t('studentProfile.hifzEnrollment')}
                    icon={ListChecks}
                    actions={
                        can.update && (
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={() => setOpen('program')}
                            >
                                <Pencil aria-hidden="true" />
                                {t('classwork.edit')}
                            </Button>
                        )
                    }
                >
                    <Facts
                        className="xl:grid-cols-2"
                        items={[
                            [
                                t('studentProfile.program'),
                                learns
                                    ? [
                                          hifz.hifz &&
                                              t('academics.study.hifz'),
                                          hifz.nazra &&
                                              t('academics.study.nazra'),
                                      ]
                                          .filter(Boolean)
                                          .join(' · ')
                                    : t('studentProfile.notEnrolled'),
                            ],
                            [
                                t('studentProfile.hifzTeacher'),
                                hifz.teacher?.name,
                            ],
                            [
                                t('studentProfile.hifzStartDate'),
                                hifz.started &&
                                    formatDate(hifz.started, locale),
                            ],
                            [
                                t('studentProfile.quranLearningLevel'),
                                hifz.level,
                            ],
                            [
                                t('studentProfile.hifzCompletionDate'),
                                hifz.completed_on &&
                                    formatDate(hifz.completed_on, locale),
                            ],
                            [
                                t('studentProfile.dastarbandiDate'),
                                hifz.dastarbandi_on &&
                                    formatDate(hifz.dastarbandi_on, locale),
                            ],
                            [
                                t('studentProfile.previousProgress'),
                                hifz.before,
                                true,
                            ],
                        ]}
                    />
                </Section>
            </div>

            <Section
                title={t('studentProfile.dailyLessons')}
                icon={CalendarDays}
                actions={
                    learns &&
                    can.hifz && (
                        <Button
                            type="button"
                            size="sm"
                            onClick={() => setOpen('lesson')}
                        >
                            <Plus aria-hidden="true" />
                            {t('studentProfile.addLesson')}
                        </Button>
                    )
                }
            >
                {hifz.logs.length === 0 ? (
                    <Nothing
                        icon={BookOpen}
                        title={t('studentProfile.noLessons')}
                        hint={
                            learns ? undefined : t('studentProfile.enrollFirst')
                        }
                    />
                ) : (
                    <Lessons logs={hifz.logs} />
                )}
            </Section>

            {hifz.months.length > 0 && (
                <Section
                    title={t('studentProfile.byMonth')}
                    icon={CalendarDays}
                >
                    <Table
                        label={t('studentProfile.byMonth')}
                        rows={hifz.months}
                        columns={[
                            {
                                label: t('studentProfile.month'),
                                main: true,
                                cell: (row) =>
                                    monthName(row.month.slice(0, 7), locale),
                            },
                            ...(
                                [
                                    ['parent.sabaq', 'sabaq_count'],
                                    ['parent.sabqi', 'sabqi_count'],
                                    ['parent.manzil', 'manzil_count'],
                                    [
                                        'studentProfile.excellent',
                                        'excellent_count',
                                    ],
                                    ['studentProfile.good', 'good_count'],
                                    [
                                        'studentProfile.needsWork',
                                        'needs_work_count',
                                    ],
                                    [
                                        'studentProfile.parasDone',
                                        'completed_paras',
                                    ],
                                ] as const
                            ).map(([label, key]) => ({
                                label: t(label),
                                amount: true,
                                cell: (row: Hifz['months'][number]) =>
                                    n(row[key]),
                            })),
                        ]}
                    />
                </Section>
            )}

            {open === 'program' && (
                <ProgramDialog
                    student={student}
                    hifz={hifz}
                    onClose={() => setOpen(null)}
                />
            )}
            {open === 'lesson' && (
                <LessonDialog
                    student={student}
                    hifz={hifz}
                    onClose={() => setOpen(null)}
                />
            )}
        </div>
    );
}

function GradePill({ grade }: { grade: string }) {
    const word = useStatusWords();
    const tones: Record<string, 'good' | 'info' | 'wait'> = {
        excellent: 'good',
        good: 'info',
        needs_work: 'wait',
    };

    return <Pill tone={tones[grade] ?? 'info'}>{word(grade)}</Pill>;
}

function Lessons({ logs }: { logs: HifzLog[] }) {
    const { t, n, locale } = useI18n();
    const word = useStatusWords();
    const range = (from: string | number | null, to: string | number | null) =>
        isolate(
            [from, to]
                .filter((value) => value !== null && value !== '')
                .filter((value, index, all) => all.indexOf(value) === index)
                .join('–'),
        );
    /** Where the lesson was, in the way it was written down. */
    const place = (log: HifzLog) =>
        [
            log.para !== null &&
                `${t('studentProfile.para')} ${isolate(n(log.para))}`,
            log.page_from !== null &&
                `${t('studentProfile.pages')} ${range(log.page_from, log.page_to)}`,
            log.line_from !== null &&
                `${t('studentProfile.lines')} ${range(log.line_from, log.line_to)}`,
            log.surah && isolate(log.surah),
            log.ayat_from &&
                `${t('studentProfile.ayat')} ${range(log.ayat_from, log.ayat_to)}`,
            log.page_from === null &&
                log.from_ref &&
                range(log.from_ref, log.to_ref),
        ]
            .filter(Boolean)
            .join(' · ') || '—';

    return (
        <Table
            label={t('studentProfile.dailyLessons')}
            rows={logs}
            columns={[
                {
                    label: t('studentProfile.date'),
                    main: true,
                    cell: (log) => (
                        <>
                            <span className="block font-medium whitespace-nowrap">
                                {formatDate(log.date, locale)}
                            </span>
                            <span className="text-xs font-normal text-muted-foreground">
                                {word(log.type)}
                            </span>
                        </>
                    ),
                },
                {
                    label: t('studentProfile.lesson'),
                    cell: (log) => (
                        <>
                            {place(log)}
                            {log.para_completed && (
                                <span className="mt-1 block">
                                    <Pill tone="good">
                                        {t('hifzDaily.paraCompleted')}
                                    </Pill>
                                </span>
                            )}
                        </>
                    ),
                },
                {
                    label: t('studentProfile.mistakesPrompts'),
                    cell: (log) =>
                        log.status === 'not_done' ? (
                            '—'
                        ) : (
                            <bdi className="tabular-nums">
                                {n(log.mistakes)} / {n(log.prompts)}
                            </bdi>
                        ),
                },
                {
                    label: t('studentProfile.grade'),
                    cell: (log) =>
                        log.status === 'not_done' ? (
                            <Pill tone="bad">
                                {t('studentProfile.notDone')}
                            </Pill>
                        ) : log.grade ? (
                            <GradePill grade={log.grade} />
                        ) : (
                            '—'
                        ),
                },
                {
                    label: t('studentProfile.remarks'),
                    cell: (log) => (
                        <bdi className="break-words">
                            {[log.not_done_reason, log.remarks]
                                .filter(Boolean)
                                .join(' · ') || '—'}
                        </bdi>
                    ),
                },
                {
                    label: t('academics.teacher'),
                    cell: (log) => <bdi>{log.teacher ?? '—'}</bdi>,
                },
            ]}
        />
    );
}

function ProgramDialog({
    student,
    hifz,
    onClose,
}: {
    student: Student;
    hifz: Hifz;
    onClose: () => void;
}) {
    const { t } = useI18n();
    const errors = useErrors();
    const { processing, options } = useSave();
    const [form, setForm] = useState({
        hifz_program: hifz.hifz,
        nazra_program: hifz.nazra,
        hifz_start_date: hifz.started ?? '',
        quran_learning_level: hifz.level ?? '',
        assigned_hifz_teacher_id: hifz.teacher ? String(hifz.teacher.id) : '',
        previous_hifz_progress: hifz.before ?? '',
        hifz_completion_date: hifz.completed_on ?? '',
        dastarbandi_date: hifz.dastarbandi_on ?? '',
    });
    const set = (change: Partial<typeof form>) =>
        setForm((now) => ({ ...now, ...change }));
    // A teacher who has left, or is of another branch, stays until somebody changes it.
    const missing =
        hifz.teacher !== null &&
        !hifz.teachers.some((teacher) => teacher.id === hifz.teacher?.id);
    const day = (
        key: 'hifz_start_date' | 'hifz_completion_date' | 'dastarbandi_date',
        label: TranslationKey,
    ) => (
        <Field label={t(label)} error={errors[key]}>
            <input
                type="date"
                className={inputClass}
                value={form[key]}
                onChange={(event) => set({ [key]: event.target.value })}
            />
        </Field>
    );

    return (
        <FormDialog
            title={t('studentProfile.hifzEnrollment')}
            text={student.name}
            onClose={onClose}
            onSubmit={() =>
                router.patch(
                    updateEnrollment.url({ student: student.id }),
                    form,
                    options(onClose),
                )
            }
        >
            <div className="grid gap-3 sm:grid-cols-2">
                <Check
                    label={t('studentProfile.hifzEnrolled')}
                    checked={form.hifz_program}
                    onChange={(hifz_program) => set({ hifz_program })}
                    error={errors.hifz_program}
                />
                <Check
                    label={t('studentProfile.nazraEnrolled')}
                    checked={form.nazra_program}
                    onChange={(nazra_program) => set({ nazra_program })}
                    error={errors.nazra_program}
                />
                <Field
                    label={t('studentProfile.hifzTeacher')}
                    error={errors.assigned_hifz_teacher_id}
                    hint={
                        hifz.teachers.length === 0
                            ? t('academics.noStaff')
                            : undefined
                    }
                >
                    <select
                        className={inputClass}
                        value={form.assigned_hifz_teacher_id}
                        onChange={(event) =>
                            set({
                                assigned_hifz_teacher_id: event.target.value,
                            })
                        }
                    >
                        <option value="">{t('academics.nobody')}</option>
                        {missing && hifz.teacher && (
                            <option value={hifz.teacher.id}>
                                {hifz.teacher.name ?? hifz.teacher.id}
                            </option>
                        )}
                        {hifz.teachers.map((teacher) => (
                            <option key={teacher.id} value={teacher.id}>
                                {teacher.name}
                            </option>
                        ))}
                    </select>
                </Field>
                {day('hifz_start_date', 'studentProfile.hifzStartDate')}
                <Field
                    className="sm:col-span-2"
                    label={t('studentProfile.quranLearningLevel')}
                    error={errors.quran_learning_level}
                >
                    <input
                        className={inputClass}
                        maxLength={80}
                        value={form.quran_learning_level}
                        onChange={(event) =>
                            set({ quran_learning_level: event.target.value })
                        }
                    />
                </Field>
                <Field
                    className="sm:col-span-2"
                    label={t('studentProfile.previousProgress')}
                    error={errors.previous_hifz_progress}
                >
                    <textarea
                        className={cn(inputClass, 'h-20 py-2')}
                        maxLength={2000}
                        value={form.previous_hifz_progress}
                        onChange={(event) =>
                            set({ previous_hifz_progress: event.target.value })
                        }
                    />
                </Field>
                {day(
                    'hifz_completion_date',
                    'studentProfile.hifzCompletionDate',
                )}
                {day('dastarbandi_date', 'studentProfile.dastarbandiDate')}
            </div>
            <FormButtons
                label={t('classwork.save')}
                processing={processing}
                onCancel={onClose}
            />
        </FormDialog>
    );
}

type LessonNumber =
    | 'para'
    | 'page_from'
    | 'page_to'
    | 'line_from'
    | 'line_to'
    | 'total_lines'
    | 'mistakes'
    | 'prompts';
type LessonText =
    | 'surah'
    | 'ayat_from'
    | 'ayat_to'
    | 'sabaq_para'
    | 'sabaq_revision'
    | 'from_ref'
    | 'to_ref';

/** The lesson of one day. What is rarely written down waits under "More fields". */
function LessonDialog({
    student,
    hifz,
    onClose,
}: {
    student: Student;
    hifz: Hifz;
    onClose: () => void;
}) {
    const { t } = useI18n();
    const errors = useErrors();
    const { processing, options } = useSave();
    const [form, setForm] = useState({
        date: hifz.today,
        type: 'sabaq',
        status: 'completed',
        para: '',
        page_from: '',
        page_to: '',
        line_from: '',
        line_to: '',
        total_lines: '',
        mistakes: '0',
        prompts: '0',
        not_done_reason: '',
        para_completed: false,
        grade: '',
        memorization_quality: '',
        surah: '',
        ayat_from: '',
        ayat_to: '',
        sabaq_para: '',
        sabaq_revision: '',
        from_ref: '',
        to_ref: '',
        remarks: '',
    });
    const set = (change: Partial<typeof form>) =>
        setForm((now) => ({ ...now, ...change }));
    const isDone = form.status === 'completed';
    // One day keeps one sabaq and one sabqi. Of manzil there can be more.
    const replaces =
        form.type !== 'manzil' &&
        hifz.logs.some(
            (log) => log.date === form.date && log.type === form.type,
        );
    const number = (
        key: LessonNumber,
        label: TranslationKey,
        max: number,
        min = 1,
    ) => (
        <Field label={t(label)} error={errors[key]}>
            <input
                type="number"
                inputMode="numeric"
                min={min}
                max={max}
                className={inputClass}
                value={form[key]}
                onChange={(event) => set({ [key]: event.target.value })}
            />
        </Field>
    );
    const text = (key: LessonText, label: TranslationKey, max: number) => (
        <Field label={t(label)} error={errors[key]}>
            <input
                maxLength={max}
                className={inputClass}
                value={form[key]}
                onChange={(event) => set({ [key]: event.target.value })}
            />
        </Field>
    );

    return (
        <FormDialog
            title={t('studentProfile.addLesson')}
            text={t('studentProfile.lessonText', { name: student.name })}
            onClose={onClose}
            onSubmit={() =>
                router.post(
                    storeLog.url({ student: student.id }),
                    {
                        ...form,
                        para_completed:
                            isDone &&
                            form.type === 'sabaq' &&
                            form.para_completed,
                    },
                    options(onClose),
                )
            }
        >
            {replaces && (
                <p
                    role="status"
                    className="rounded-lg border border-warning-border bg-warning-soft px-3 py-2 text-sm text-warning-ink"
                >
                    {t('studentProfile.lessonReplaces')}
                </p>
            )}
            <div className="grid grid-cols-2 gap-3 sm:grid-cols-3">
                <Field label={t('studentProfile.date')} error={errors.date}>
                    <input
                        type="date"
                        required
                        className={inputClass}
                        value={form.date}
                        onChange={(event) => set({ date: event.target.value })}
                    />
                </Field>
                <Field label={t('hifzDaily.lessonType')} error={errors.type}>
                    <select
                        className={inputClass}
                        value={form.type}
                        onChange={(event) => set({ type: event.target.value })}
                    >
                        <option value="sabaq">{t('parent.sabaq')}</option>
                        {/* Nazra has the lesson of the day only. */}
                        {hifz.hifz && (
                            <>
                                <option value="sabqi">
                                    {t('parent.sabqi')}
                                </option>
                                <option value="manzil">
                                    {t('parent.manzil')}
                                </option>
                            </>
                        )}
                    </select>
                </Field>
                <Field label={t('dash.status')} error={errors.status}>
                    <select
                        className={inputClass}
                        value={form.status}
                        onChange={(event) =>
                            set({ status: event.target.value })
                        }
                    >
                        <option value="completed">
                            {t('words.completed')}
                        </option>
                        <option value="not_done">
                            {t('studentProfile.notDone')}
                        </option>
                    </select>
                </Field>
                {number('para', 'studentProfile.para', 30)}
                {number('page_from', 'studentProfile.pageFrom', 604)}
                {number('page_to', 'studentProfile.pageTo', 604)}
                {isDone && (
                    <>
                        {number('mistakes', 'studentProfile.mistakes', 1000, 0)}
                        {number('prompts', 'studentProfile.prompts', 1000, 0)}
                        <Field
                            className="col-span-2 sm:col-span-1"
                            label={t('studentProfile.grade')}
                            error={errors.grade}
                        >
                            <select
                                className={inputClass}
                                value={form.grade}
                                onChange={(event) =>
                                    set({ grade: event.target.value })
                                }
                            >
                                <option value="">
                                    {t('hifzDaily.automaticGrade')}
                                </option>
                                {GRADES.map((grade) => (
                                    <option key={grade} value={grade}>
                                        {t(
                                            grade === 'needs_work'
                                                ? 'studentProfile.needsWork'
                                                : `studentProfile.${grade}`,
                                        )}
                                    </option>
                                ))}
                            </select>
                        </Field>
                    </>
                )}
            </div>
            {!isDone && (
                <Field
                    label={t('studentProfile.reasonNotDone')}
                    error={errors.not_done_reason}
                >
                    <input
                        required
                        maxLength={255}
                        className={inputClass}
                        value={form.not_done_reason}
                        onChange={(event) =>
                            set({ not_done_reason: event.target.value })
                        }
                    />
                </Field>
            )}
            {isDone && form.type === 'sabaq' && (
                <Check
                    label={t('hifzDaily.paraCompleted')}
                    hint={t('studentProfile.paraCompletedHint')}
                    checked={form.para_completed}
                    onChange={(para_completed) => set({ para_completed })}
                    error={errors.para_completed}
                />
            )}
            <Field
                label={t('studentProfile.teacherRemarks')}
                error={errors.remarks}
            >
                <textarea
                    className={cn(inputClass, 'h-16 py-2')}
                    maxLength={2000}
                    value={form.remarks}
                    onChange={(event) => set({ remarks: event.target.value })}
                />
            </Field>
            <details className="rounded-lg border border-border">
                <summary className="cursor-pointer px-3 py-2.5 text-sm font-medium text-brand-ink">
                    {t('studentProfile.moreFields')}
                </summary>
                <div className="grid grid-cols-2 gap-3 border-t border-border p-3 sm:grid-cols-3">
                    {number(
                        'line_from',
                        'studentProfile.lineFrom',
                        hifz.lines_per_page,
                    )}
                    {number(
                        'line_to',
                        'studentProfile.lineTo',
                        hifz.lines_per_page,
                    )}
                    {number('total_lines', 'studentProfile.totalLines', 320)}
                    {text('surah', 'studentProfile.surah', 120)}
                    {text('ayat_from', 'studentProfile.ayatFrom', 30)}
                    {text('ayat_to', 'studentProfile.ayatTo', 30)}
                    {text('sabaq_para', 'studentProfile.sabaqPara', 40)}
                    {text('sabaq_revision', 'studentProfile.revision', 120)}
                    <Field
                        label={t('studentProfile.quality15')}
                        error={errors.memorization_quality}
                    >
                        <input
                            type="number"
                            min={1}
                            max={5}
                            className={inputClass}
                            value={form.memorization_quality}
                            onChange={(event) =>
                                set({
                                    memorization_quality: event.target.value,
                                })
                            }
                        />
                    </Field>
                    {text('from_ref', 'studentProfile.fromReference', 80)}
                    {text('to_ref', 'studentProfile.toReference', 80)}
                </div>
            </details>
            <FormButtons
                label={t('classwork.save')}
                processing={processing}
                onCancel={onClose}
            />
        </FormDialog>
    );
}

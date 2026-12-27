import { Head, Link, router } from '@inertiajs/react';
import {
    CalendarClock,
    CalendarX,
    FileText,
    Pencil,
    Plus,
    UserCheck,
} from 'lucide-react';
import { useState } from 'react';
import { Empty } from '@/components/academics/empty';
import { Filters } from '@/components/academics/filters';
import { TeacherSelect } from '@/components/academics/form';
import { RowMenu } from '@/components/academics/row-menu';
import { AcademicPage, linkClass } from '@/components/academics/shared';
import type {
    ClassOption,
    SessionOption,
    TeacherOption,
} from '@/components/academics/types';
import { isolate } from '@/components/admissions/isolate';
import {
    ConfirmDialog,
    Field,
    FormButtons,
    Pager,
    useSave,
    weekdayName,
    type Option,
    type Paginated,
} from '@/components/classwork/shared';
import { formatDate, inputClass } from '@/components/exams/shared';
import { clockSpan } from '@/components/exams/watch-duties';
import { FormDialog, useErrors } from '@/components/finance/dialogs';
import { Pill, Table } from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import { destroy, index, store, update } from '@/routes/admin/exam-timetable';
import { index as examsIndex, show as showExam } from '@/routes/admin/exams';

type Paper = {
    id: number;
    exam_id: number;
    exam: string;
    class_id: number;
    class: string | null;
    subject_id: number;
    subject: string;
    date: string;
    time: string | null;
    ends_at: string | null;
    hall: string | null;
    supervisor_id: number | null;
    exam_hall: string | null;
    supervisor: string | null;
    /** The results are not published, so it can still be moved. */
    open: boolean;
    /** Students and parents see it. */
    shown: boolean;
};
type ExamOption = {
    id: number;
    title: string;
    class_id: number;
    class: string | null;
    branch_id: number | null;
    hall: string | null;
    /** Papers that have no day yet. */
    waiting: Option[];
};

export default function ExamTimetable({
    papers,
    filters,
    today,
    classes,
    academicSessions,
    exams,
    teachers,
}: {
    papers: Paginated<Paper>;
    filters: Record<string, string>;
    today: string;
    classes: ClassOption[];
    academicSessions: SessionOption[];
    exams: ExamOption[];
    teachers: TeacherOption[];
}) {
    const { t, locale } = useI18n();
    const { processing, options } = useSave();
    const [form, setForm] = useState<Paper | 'new' | null>(null);
    const [removing, setRemoving] = useState<Paper | null>(null);
    const session = Number(filters.academic_session_id);
    const offered = classes.filter(
        (item) =>
            filters.academic_session_id === '' ||
            item.session_ids.includes(session) ||
            String(item.id) === filters.class_id,
    );
    const open = exams.filter((item) => item.waiting.length > 0);
    const narrowed = ['academic_session_id', 'class_id', 'exam_id'].some(
        (key) => filters[key] !== '',
    );
    const add = (
        <Button onClick={() => setForm('new')} disabled={open.length === 0}>
            <Plus aria-hidden="true" className="size-4" />
            {t('examTimetable.add')}
        </Button>
    );

    return (
        <AcademicPage
            title={t('nav.examTimetable')}
            hint={t('examTimetable.hint')}
            actions={add}
        >
            <Head title={t('nav.examTimetable')} />
            <Filters
                url={index.url()}
                values={filters}
                fields={[
                    {
                        name: 'academic_session_id',
                        label: t('academics.session'),
                        options: academicSessions.map((item) => ({
                            value: item.id,
                            label: item.name,
                        })),
                        clears: ['class_id', 'exam_id'],
                    },
                    {
                        name: 'class_id',
                        label: t('classwork.class'),
                        options: offered.map((item) => ({
                            value: item.id,
                            label:
                                filters.academic_session_id === '' &&
                                item.other_session
                                    ? `${item.name} — ${item.other_session}`
                                    : item.name,
                        })),
                        clears: ['exam_id'],
                    },
                    {
                        name: 'exam_id',
                        label: t('examTimetable.exam'),
                        options: exams
                            .filter(
                                (item) =>
                                    filters.class_id === '' ||
                                    String(item.class_id) === filters.class_id,
                            )
                            .map((item) => ({
                                value: item.id,
                                label: `${item.title} — ${item.class ?? ''}`,
                            })),
                    },
                    {
                        name: 'when',
                        label: t('examTimetable.when'),
                        required: true,
                        options: (['coming', 'past', 'all'] as const).map(
                            (when) => ({
                                value: when,
                                label: t(`examTimetable.when.${when}`),
                            }),
                        ),
                    },
                ]}
            />
            {papers.data.length === 0 ? (
                <Empty
                    icon={CalendarClock}
                    title={t(
                        narrowed
                            ? 'classwork.noMatches'
                            : 'examTimetable.empty',
                    )}
                    text={t(
                        open.length > 0
                            ? 'examTimetable.emptyText'
                            : 'examTimetable.noExams',
                    )}
                >
                    {open.length > 0 ? (
                        add
                    ) : (
                        <Button asChild>
                            <Link href={examsIndex.url()}>
                                <FileText
                                    aria-hidden="true"
                                    className="size-4"
                                />
                                {t('nav.exams')}
                            </Link>
                        </Button>
                    )}
                </Empty>
            ) : (
                <Table
                    label={t('nav.examTimetable')}
                    rows={papers.data}
                    faded={(row) => row.date < today}
                    corner
                    wide
                    columns={[
                        {
                            label: t('classwork.subject'),
                            main: true,
                            cell: (row) => (
                                <>
                                    <bdi className="font-semibold">
                                        {row.subject}
                                    </bdi>
                                    <span className="block text-xs font-normal text-muted-foreground">
                                        <bdi>{row.class}</bdi> ·{' '}
                                        <Link
                                            href={showExam.url(row.exam_id)}
                                            className={linkClass}
                                        >
                                            <bdi>{row.exam}</bdi>
                                        </Link>
                                    </span>
                                </>
                            ),
                        },
                        {
                            label: t('exams.field.date'),
                            cell: (row) => (
                                <>
                                    {formatDate(row.date, locale)}
                                    <span className="block text-xs text-muted-foreground">
                                        {weekdayName(
                                            new Date(
                                                `${row.date}T00:00:00Z`,
                                            ).getUTCDay(),
                                            locale,
                                        )}
                                    </span>
                                </>
                            ),
                        },
                        {
                            label: t('exams.time'),
                            cell: (row) => (
                                <bdi>
                                    {clockSpan(row.time, row.ends_at, locale) ||
                                        '—'}
                                </bdi>
                            ),
                        },
                        {
                            label: t('exams.field.hall'),
                            cell: (row) => (
                                <bdi>{row.hall ?? row.exam_hall ?? '—'}</bdi>
                            ),
                        },
                        {
                            label: t('examTimetable.supervisor'),
                            cell: (row) => <bdi>{row.supervisor ?? '—'}</bdi>,
                        },
                        {
                            label: t('examTimetable.families'),
                            cell: (row) => (
                                <Pill tone={row.shown ? 'good' : 'wait'}>
                                    {t(
                                        row.shown
                                            ? 'examTimetable.shown'
                                            : 'examTimetable.hidden',
                                    )}
                                </Pill>
                            ),
                        },
                    ]}
                    actions={(row) => (
                        <RowMenu
                            name={row.subject}
                            items={[
                                row.open && {
                                    label: t('examTimetable.edit'),
                                    icon: Pencil,
                                    onSelect: () => setForm(row),
                                },
                                {
                                    label: t('examTimetable.openExam'),
                                    icon: UserCheck,
                                    href: showExam.url(row.exam_id, {
                                        query: { tab: 'dateSheet' },
                                    }),
                                },
                                row.open && {
                                    label: t('examTimetable.remove'),
                                    icon: CalendarX,
                                    destructive: true,
                                    onSelect: () => setRemoving(row),
                                },
                            ]}
                        />
                    )}
                />
            )}
            <Pager links={papers.links} />
            {form && (
                <PaperForm
                    paper={form === 'new' ? null : form}
                    exams={form === 'new' ? open : exams}
                    chosenExam={filters.exam_id}
                    today={today}
                    teachers={teachers}
                    onClose={() => setForm(null)}
                />
            )}
            {removing && (
                <ConfirmDialog
                    title={t('examTimetable.remove')}
                    text={t('examTimetable.removeText', {
                        subject: isolate(removing.subject),
                        class: isolate(removing.class ?? ''),
                    })}
                    action={t('examTimetable.remove')}
                    processing={processing}
                    onClose={() => setRemoving(null)}
                    onConfirm={() =>
                        router.delete(
                            destroy.url(removing.id),
                            options(() => setRemoving(null)),
                        )
                    }
                />
            )}
        </AcademicPage>
    );
}

/** The day, the hours, the hall and the teacher who watches one paper. */
function PaperForm({
    paper,
    exams,
    chosenExam,
    today,
    teachers,
    onClose,
}: {
    /** Missing for a paper that has no day yet. */
    paper: Paper | null;
    exams: ExamOption[];
    chosenExam: string;
    today: string;
    teachers: TeacherOption[];
    onClose: () => void;
}) {
    const { t } = useI18n();
    const errors = useErrors();
    const { processing, options } = useSave();
    const [form, setForm] = useState({
        exam_id: String(
            paper?.exam_id ??
                exams.find((item) => String(item.id) === chosenExam)?.id ??
                (exams.length === 1 ? exams[0].id : ''),
        ),
        subject_id: String(paper?.subject_id ?? ''),
        date: paper?.date ?? '',
        time: paper?.time ?? '',
        ends_at: paper?.ends_at ?? '',
        hall: paper?.hall ?? '',
        supervisor_id: String(paper?.supervisor_id ?? ''),
    });
    const set = (change: Partial<typeof form>) =>
        setForm((now) => ({ ...now, ...change }));
    const exam = exams.find((item) => String(item.id) === form.exam_id);
    const backwards =
        form.time !== '' && form.ends_at !== '' && form.ends_at <= form.time;

    return (
        <FormDialog
            wide
            title={t(paper ? 'examTimetable.edit' : 'examTimetable.add')}
            text={
                paper
                    ? [paper.class, paper.exam, paper.subject]
                          .filter(Boolean)
                          .map((text) => isolate(String(text)))
                          .join(' · ')
                    : t('examTimetable.formHint')
            }
            onClose={onClose}
            onSubmit={() => {
                if (backwards) return;
                if (paper)
                    router.patch(update.url(paper.id), form, options(onClose));
                else router.post(store.url(), form, options(onClose));
            }}
        >
            <div className="grid gap-3 sm:grid-cols-2">
                {!paper && (
                    <>
                        <Field
                            label={t('examTimetable.exam')}
                            error={errors.exam_id}
                            needed
                        >
                            <select
                                required
                                className={inputClass}
                                value={form.exam_id}
                                onChange={(event) =>
                                    set({
                                        exam_id: event.target.value,
                                        subject_id: '',
                                        supervisor_id: '',
                                    })
                                }
                            >
                                <option value="">
                                    {t('classwork.choose')}
                                </option>
                                {exams.map((item) => (
                                    <option key={item.id} value={item.id}>
                                        {`${item.title} — ${item.class ?? ''}`}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <Field
                            label={t('classwork.subject')}
                            hint={
                                exam
                                    ? t('examTimetable.waitingHint')
                                    : undefined
                            }
                            error={errors.subject_id}
                            needed
                        >
                            <select
                                required
                                disabled={!exam}
                                className={inputClass}
                                value={form.subject_id}
                                onChange={(event) =>
                                    set({ subject_id: event.target.value })
                                }
                            >
                                <option value="">
                                    {t('classwork.choose')}
                                </option>
                                {exam?.waiting.map((item) => (
                                    <option key={item.id} value={item.id}>
                                        {item.name}
                                    </option>
                                ))}
                            </select>
                        </Field>
                    </>
                )}
                <Field
                    label={t('exams.field.date')}
                    hint={
                        form.date !== '' && form.date < today
                            ? t('examTimetable.pastDay')
                            : undefined
                    }
                    error={errors.date}
                    needed
                    className="sm:col-span-2"
                >
                    <input
                        type="date"
                        required
                        className={inputClass}
                        value={form.date}
                        onChange={(event) => set({ date: event.target.value })}
                    />
                </Field>
                <Field label={t('timetable.from')} error={errors.time} needed>
                    <input
                        type="time"
                        required
                        className={inputClass}
                        value={form.time}
                        onChange={(event) => set({ time: event.target.value })}
                    />
                </Field>
                <Field
                    label={t('timetable.to')}
                    error={
                        backwards
                            ? t('examTimetable.endsBeforeStart')
                            : errors.ends_at
                    }
                    needed
                >
                    <input
                        type="time"
                        required
                        aria-invalid={backwards}
                        className={inputClass}
                        value={form.ends_at}
                        onChange={(event) =>
                            set({ ends_at: event.target.value })
                        }
                    />
                </Field>
                <Field label={t('exams.field.hall')} error={errors.hall}>
                    <input
                        dir="auto"
                        maxLength={80}
                        className={inputClass}
                        placeholder={exam?.hall ?? paper?.exam_hall ?? ''}
                        value={form.hall}
                        onChange={(event) => set({ hall: event.target.value })}
                    />
                </Field>
                <TeacherSelect
                    label={t('examTimetable.supervisor')}
                    hint={t('examTimetable.supervisorHint')}
                    error={errors.supervisor_id}
                    value={form.supervisor_id}
                    onChange={(supervisor_id) => set({ supervisor_id })}
                    teachers={teachers}
                    branchId={exam?.branch_id ?? null}
                    current={{
                        id: paper?.supervisor_id ?? null,
                        name: paper?.supervisor ?? null,
                    }}
                />
            </div>
            <FormButtons
                label={t('classwork.save')}
                processing={processing}
                onCancel={onClose}
            />
        </FormDialog>
    );
}

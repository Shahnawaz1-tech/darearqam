import { Head, router } from '@inertiajs/react';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import { EmptyCard, Field, type Option } from '@/components/classwork/shared';
import {
    Bar,
    cardClass,
    formatDate,
    inputClass,
} from '@/components/exams/shared';
import { Panel, Pill, Table } from '@/components/finance/shared';
import { Measures } from '@/components/teacher/parts';
import { useI18n } from '@/lib/i18n';
import { performance as page } from '@/routes/teacher';

type Props = {
    /** One row per class and subject, all in percent. */
    subjects: {
        id: string;
        name: string;
        className: string | null;
        isMine: boolean;
        average: number;
        highest: number;
        lowest: number;
        passed: number;
        marks: number;
    }[];
    best: {
        id: string;
        name: string;
        className: string | null;
        percent: number;
    }[];
    classes: Option[];
    exams: (Option & { classId: number; date: string | null })[];
    filters: { class_id: string; exam_id: string };
};

export default function TeacherPerformance({
    subjects,
    best,
    classes,
    exams,
    filters,
}: Props) {
    const { t, n, locale } = useI18n();
    const className = (id: number) =>
        classes.find((item) => item.id === id)?.name ?? '';
    const open = (next: Partial<Props['filters']>) => {
        const query = { ...filters, ...next };
        router.get(
            page.url({
                query: {
                    class_id: query.class_id || undefined,
                    exam_id: query.exam_id || undefined,
                },
            }),
            {},
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    return (
        <>
            <Head title={t('nav.subjectPerformance')} />
            <AdminPageContent>
                <AdminPageHeader
                    title={t('nav.subjectPerformance')}
                    description={t('teacherPerformance.about')}
                />
                {exams.length === 0 ? (
                    <EmptyCard>{t('teacherPerformance.none')}</EmptyCard>
                ) : (
                    <>
                        <div
                            className={`${cardClass} grid gap-3 sm:grid-cols-2`}
                        >
                            <Field label={t('classwork.class')}>
                                <select
                                    className={inputClass}
                                    value={filters.class_id}
                                    onChange={(event) =>
                                        open({
                                            class_id: event.target.value,
                                            // An exam belongs to one class.
                                            exam_id: '',
                                        })
                                    }
                                >
                                    <option value="">
                                        {t('classwork.allClasses')}
                                    </option>
                                    {classes.map((item) => (
                                        <option key={item.id} value={item.id}>
                                            {item.name}
                                        </option>
                                    ))}
                                </select>
                            </Field>
                            <Field label={t('teacherPerformance.exam')}>
                                <select
                                    className={inputClass}
                                    value={filters.exam_id}
                                    onChange={(event) =>
                                        open({ exam_id: event.target.value })
                                    }
                                >
                                    <option value="">
                                        {t('teacherPerformance.allExams')}
                                    </option>
                                    {exams
                                        .filter(
                                            (item) =>
                                                filters.class_id === '' ||
                                                String(item.classId) ===
                                                    filters.class_id,
                                        )
                                        .map((item) => (
                                            <option
                                                key={item.id}
                                                value={item.id}
                                            >
                                                {[
                                                    item.name,
                                                    filters.class_id === '' &&
                                                        className(item.classId),
                                                    item.date &&
                                                        formatDate(
                                                            item.date,
                                                            locale,
                                                        ),
                                                ]
                                                    .filter(Boolean)
                                                    .join(' · ')}
                                            </option>
                                        ))}
                                </select>
                            </Field>
                        </div>
                        {subjects.length === 0 ? (
                            <EmptyCard>
                                {t('teacherPerformance.noMarks')}
                            </EmptyCard>
                        ) : (
                            <Table
                                label={t('nav.subjectPerformance')}
                                rows={subjects}
                                columns={[
                                    {
                                        label: t('classwork.subject'),
                                        main: true,
                                        cell: (row) => (
                                            <span className="inline-flex flex-wrap items-center gap-2 font-medium">
                                                <bdi>{row.name}</bdi>
                                                {row.isMine && (
                                                    <Pill tone="info">
                                                        {t(
                                                            'teacherPerformance.mine',
                                                        )}
                                                    </Pill>
                                                )}
                                            </span>
                                        ),
                                    },
                                    {
                                        label: t('classwork.class'),
                                        cell: (row) => (
                                            <bdi>{row.className ?? '—'}</bdi>
                                        ),
                                    },
                                    {
                                        label: t('exams.average'),
                                        cell: (row) => (
                                            <span className="grid min-w-24 gap-1.5 font-semibold">
                                                <bdi>{n(row.average)}%</bdi>
                                                <Bar value={row.average} />
                                            </span>
                                        ),
                                    },
                                    {
                                        label: t('exams.highest'),
                                        cell: (row) => (
                                            <bdi>{n(row.highest)}%</bdi>
                                        ),
                                    },
                                    {
                                        label: t('exams.lowest'),
                                        cell: (row) => (
                                            <bdi>{n(row.lowest)}%</bdi>
                                        ),
                                    },
                                    {
                                        label: t('exams.passedCount'),
                                        cell: (row) =>
                                            t('teacherPerformance.of', {
                                                part: n(row.passed),
                                                all: n(row.marks),
                                            }),
                                    },
                                ]}
                            />
                        )}
                        {best.length > 0 && (
                            <Panel
                                title={t(
                                    'dashboardWidgets.topPerformingStudents',
                                )}
                                hint={t('teacherPerformance.bestHint')}
                            >
                                <div className="max-w-3xl">
                                    <Measures
                                        tone="good"
                                        items={best.map((student) => ({
                                            ...student,
                                            note: student.className,
                                        }))}
                                    />
                                </div>
                            </Panel>
                        )}
                    </>
                )}
            </AdminPageContent>
        </>
    );
}

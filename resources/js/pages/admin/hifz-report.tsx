import { Head, Link, router } from '@inertiajs/react';
import { BookOpen, Download, Printer } from 'lucide-react';
import { useState } from 'react';
import { Empty } from '@/components/academics/empty';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import { Field, useSave } from '@/components/classwork/shared';
import { inputClass } from '@/components/exams/shared';
import { useErrors } from '@/components/finance/dialogs';
import { MonthPicker } from '@/components/finance/page';
import { Panel, Pill, Table, monthName } from '@/components/finance/shared';
import { tabUrl } from '@/components/students/profile/shared';
import { Button } from '@/components/ui/button';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import { exportMethod, index } from '@/routes/admin/hifz';
import { update as updateSettings } from '@/routes/admin/hifz/settings';
import { index as studentsIndex } from '@/routes/admin/students';

type StudentReport = {
    student_id: number;
    name: string;
    roll: string | null;
    sabaq: number;
    sabqi: number;
    manzil: number;
    paras: number;
    needs_work: number;
    at_risk: boolean;
};
type Settings = {
    lines_per_page?: number;
    sabqi_window_days?: number;
    grade_thresholds?: { excellent?: number; good?: number };
} | null;

/** What each column counts, in the order of the table. */
const COLUMNS: [TranslationKey, TranslationKey][] = [
    ['hifzReport.sabaq', 'hifzReport.sabaqMeans'],
    ['hifzReport.sabqi', 'hifzReport.sabqiMeans'],
    ['hifzReport.manzil', 'hifzReport.manzilMeans'],
    ['hifzReport.parasDone', 'hifzReport.parasDoneMeans'],
    ['hifzReport.needsPractice', 'hifzReport.needsPracticeMeans'],
    ['hifzReport.atRisk', 'hifzReport.atRiskMeans'],
];

export default function HifzReport({
    month,
    students,
    settings,
    canEditSettings,
}: {
    month: string;
    students: StudentReport[];
    settings: Settings;
    canEditSettings: boolean;
}) {
    const { t, n, locale } = useI18n();
    const nothingHeard = students.every(
        (student) => student.sabaq + student.sabqi + student.manzil === 0,
    );

    return (
        <AdminPageContent className="finance-page print:p-0">
            <Head title={t('hifzReport.monthly')} />
            <AdminPageHeader
                title={t('hifzReport.monthly')}
                description={t('hifzReport.about')}
                actions={
                    students.length > 0 && (
                        <div className="flex flex-wrap gap-2 print:hidden">
                            <Button asChild variant="outline">
                                <a href={exportMethod.url({ query: { month } })}>
                                    <Download aria-hidden="true" />
                                    {t('hifzReport.downloadCsv')}
                                </a>
                            </Button>
                            <Button onClick={() => window.print()}>
                                <Printer aria-hidden="true" />
                                {t('hifzReport.print')}
                            </Button>
                        </div>
                    )
                }
            />
            {canEditSettings && (
                <div className="print:hidden">
                    <Rules settings={settings} />
                </div>
            )}
            <section className="space-y-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h2 className="text-lg font-semibold">
                        {monthName(month, locale)}
                    </h2>
                    <div className="print:hidden">
                        <MonthPicker
                            value={month}
                            onChange={(next) =>
                                router.get(
                                    index.url(),
                                    { month: next },
                                    // Rules that are not saved yet stay as typed.
                                    { preserveScroll: true, preserveState: true },
                                )
                            }
                        />
                    </div>
                </div>
                {students.length === 0 ? (
                    <Empty
                        icon={BookOpen}
                        title={t('hifzReport.emptyTitle')}
                        text={t('hifzReport.emptyText', {
                            tab: t('studentProfile.hifz'),
                            button: t('classwork.edit'),
                            section: t('studentProfile.hifzEnrollment'),
                            hifz: t('studentProfile.hifzEnrolled'),
                            nazra: t('studentProfile.nazraEnrolled'),
                        })}
                    >
                        <Button asChild>
                            <Link href={studentsIndex.url()}>
                                {t('hifzReport.openStudents')}
                            </Link>
                        </Button>
                    </Empty>
                ) : (
                    <>
                        {nothingHeard && (
                            <p className="rounded-xl bg-info-soft px-4 py-3 text-sm text-info-ink">
                                {t('hifzReport.nothingHeard', {
                                    month: monthName(month, locale),
                                    log: t('nav.hifzLog'),
                                })}
                            </p>
                        )}
                        <Table
                            label={t('hifzReport.monthly')}
                            rows={students.map((student) => ({
                                ...student,
                                id: student.student_id,
                            }))}
                            columns={[
                                {
                                    label: t('hifzReport.student'),
                                    main: true,
                                    cell: (student) => (
                                        <>
                                            <Link
                                                href={tabUrl(
                                                    student.student_id,
                                                    'hifz',
                                                )}
                                                className="font-medium underline-offset-4 hover:underline"
                                            >
                                                <bdi>{student.name}</bdi>
                                            </Link>
                                            {student.roll && (
                                                <span className="block text-xs font-normal text-muted-foreground"><bdi>{student.roll}</bdi></span>
                                            )}
                                        </>
                                    ),
                                },
                                ...(
                                    [
                                        ['hifzReport.sabaq', 'sabaq'],
                                        ['hifzReport.sabqi', 'sabqi'],
                                        ['hifzReport.manzil', 'manzil'],
                                        ['hifzReport.parasDone', 'paras'],
                                        [
                                            'hifzReport.needsPractice',
                                            'needs_work',
                                        ],
                                    ] as const
                                ).map(([label, key]) => ({
                                    label: t(label),
                                    cell: (student: StudentReport) => (
                                        <span className="tabular-nums">
                                            {n(student[key])}
                                        </span>
                                    ),
                                })),
                                {
                                    label: t('hifzReport.status'),
                                    cell: (student) => (
                                        <Pill
                                            tone={
                                                student.at_risk ? 'wait' : 'good'
                                            }
                                        >
                                            {t(
                                                student.at_risk
                                                    ? 'hifzReport.atRisk'
                                                    : 'hifzReport.steady',
                                            )}
                                        </Pill>
                                    ),
                                },
                            ]}
                        />
                        <div className="print:hidden">
                            <Panel
                                title={t('hifzReport.meaning')}
                                hint={t('hifzReport.meaningHint')}
                            >
                                <dl className="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2 lg:grid-cols-3">
                                    {COLUMNS.map(([label, means]) => (
                                        <div key={label}>
                                            <dt className="font-medium">
                                                {t(label)}
                                            </dt>
                                            <dd className="text-muted-foreground">
                                                {t(means)}
                                            </dd>
                                        </div>
                                    ))}
                                </dl>
                            </Panel>
                        </div>
                    </>
                )}
            </section>
        </AdminPageContent>
    );
}

/** The rules every teacher of the madrasa writes lessons by. */
function Rules({ settings }: { settings: Settings }) {
    const { t } = useI18n();
    const errors = useErrors();
    const { processing, options } = useSave();
    const [form, setForm] = useState({
        lines_per_page: String(settings?.lines_per_page ?? 15),
        sabqi_window_days: String(settings?.sabqi_window_days ?? 7),
        excellent: String(settings?.grade_thresholds?.excellent ?? 90),
        good: String(settings?.grade_thresholds?.good ?? 70),
    });
    const set = (change: Partial<typeof form>) =>
        setForm((now) => ({ ...now, ...change }));
    const score = (
        key: 'excellent' | 'good',
        label: TranslationKey,
        hint: TranslationKey,
        [min, max]: [number, number],
    ) => {
        const error = errors[`grade_thresholds.${key}`];

        return (
            <Field label={t(label)} hint={t(hint)} error={error}>
                <input
                    type="number"
                    inputMode="numeric"
                    dir="ltr"
                    required
                    min={min}
                    max={max}
                    className={inputClass}
                    aria-invalid={error ? true : undefined}
                    value={form[key]}
                    onChange={(event) => set({ [key]: event.target.value })}
                />
            </Field>
        );
    };

    return (
        <Panel
            title={t('hifzReport.rules')}
            hint={t('hifzReport.rulesHint')}
        >
            <form
                className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4"
                onSubmit={(event) => {
                    event.preventDefault();
                    router.patch(
                        updateSettings.url(),
                        {
                            lines_per_page: form.lines_per_page,
                            sabqi_window_days: form.sabqi_window_days,
                            grade_thresholds: {
                                excellent: form.excellent,
                                good: form.good,
                            },
                        },
                        options(),
                    );
                }}
            >
                <Field
                    label={t('hifzReport.linesPerPage')}
                    hint={t('hifzReport.linesPerPageHint')}
                    error={errors.lines_per_page}
                >
                    <select
                        className={inputClass}
                        value={form.lines_per_page}
                        onChange={(event) =>
                            set({ lines_per_page: event.target.value })
                        }
                    >
                        <option value="15">15</option>
                        <option value="16">16</option>
                    </select>
                </Field>
                <Field
                    label={t('hifzReport.sabqiWindow')}
                    hint={t('hifzReport.sabqiWindowHint')}
                    error={errors.sabqi_window_days}
                >
                    <select
                        className={inputClass}
                        value={form.sabqi_window_days}
                        onChange={(event) =>
                            set({ sabqi_window_days: event.target.value })
                        }
                    >
                        <option value="7">
                            {t('hifzReport.lastSevenDays')}
                        </option>
                        <option value="0">
                            {t('hifzReport.currentParaOnly')}
                        </option>
                    </select>
                </Field>
                {score(
                    'excellent',
                    'hifzReport.excellentFrom',
                    'hifzReport.excellentFromHint',
                    [1, 100],
                )}
                {score(
                    'good',
                    'hifzReport.goodFrom',
                    'hifzReport.goodFromHint',
                    [0, 99],
                )}
                <div className="flex justify-end sm:col-span-full">
                    <Button disabled={processing} className="w-full sm:w-auto">
                        {processing
                            ? t('classwork.saving')
                            : t('hifzReport.saveSettings')}
                    </Button>
                </div>
            </form>
        </Panel>
    );
}

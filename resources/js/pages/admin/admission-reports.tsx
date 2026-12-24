import { Head, Link, router } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import {
    TallyTable,
    formatMonth,
    type Tally,
} from '@/components/admissions/charts';
import {
    FigureFilterBar,
    chosenOnly,
    type FigureChoices,
    type FigureFilters,
} from '@/components/admissions/figure-filters';
import { MeetingStatus } from '@/components/admissions/meetings';
import { StatusBadge } from '@/components/admissions/status-badge';
import type { ApplicationRow, Assessment } from '@/components/admissions/types';
import {
    EmptyCard,
    Pager,
    formatDateTime,
    type Paginated,
} from '@/components/classwork/shared';
import { cardClass, formatDate, inputClass } from '@/components/exams/shared';
import { Button } from '@/components/ui/button';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import { show } from '@/routes/admin/admission-applications';
import {
    dashboard,
    exportMethod,
    reports as address,
} from '@/routes/admin/admissions';
import { isolate } from '@/components/admissions/isolate';

type Row = ApplicationRow & {
    verified?: number;
    checking?: number;
    refused?: number;
    missing?: number;
};
type Test = Assessment & {
    application_id: number;
    number: string | null;
    student: string | null;
};
type Props = FigureChoices & {
    report: string;
    reports: string[];
    filters: FigureFilters & { search: string };
    tally: Tally[] | null;
    funnel: { step: string; total: number; rate: number | null }[] | null;
    applications: Paginated<Row> | null;
    assessments: Paginated<Test> | null;
};

export default function AdmissionReports({
    report,
    reports,
    filters,
    tally,
    funnel,
    applications,
    assessments,
    sessions,
    departments,
    branches,
}: Props) {
    const { t, n, locale } = useI18n();
    const { search, ...figureFilters } = filters;
    const [words, setWords] = useState(search);
    const query = { ...chosenOnly(filters), report };
    const visit = (next: Record<string, string>) =>
        router.get(address.url(), chosenOnly({ ...filters, report, ...next }), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    const list = applications ?? assessments;
    const empty =
        (tally ?? list?.data ?? []).length === 0 &&
        (funnel === null || funnel[0]?.total === 0);
    const name = (label: string) =>
        report === 'daily'
            ? formatDate(label, locale)
            : report === 'monthly'
              ? formatMonth(label, locale)
              : report === 'source'
                ? t(`apply.source.${label}` as TranslationKey)
                : report === 'channel'
                  ? t(`applications.channel.${label}` as TranslationKey)
                  : label;
    const head = (labels: string[]) => (
        <thead>
            <tr className="border-b border-border text-muted-foreground">
                {labels.map((label) => (
                    <th
                        key={label}
                        className="px-2 py-2 text-start font-medium"
                    >
                        {label}
                    </th>
                ))}
            </tr>
        </thead>
    );
    const cell = 'px-2 py-2 align-top';

    return (
        <AdminPageContent>
            <Head title={t('admissions.reports')} />
            <AdminPageHeader
                title={t('admissions.reports')}
                description={t('admissions.reportsHint')}
                actions={
                    <>
                        <Button asChild variant="outline">
                            <Link href={dashboard.url()}>
                                {t('nav.admissionDashboard')}
                            </Link>
                        </Button>
                        <Button asChild>
                            <a href={exportMethod.url({ query })}>
                                <Download
                                    className="size-4"
                                    aria-hidden="true"
                                />
                                {t('admissions.download')}
                            </a>
                        </Button>
                    </>
                }
            />
            <nav
                aria-label={t('admissions.reports')}
                className="flex flex-wrap gap-2"
            >
                {reports.map((item) => (
                    <Button
                        key={item}
                        size="sm"
                        variant={item === report ? 'default' : 'outline'}
                        aria-current={item === report ? 'page' : undefined}
                        onClick={() => visit({ report: item })}
                    >
                        {t(`admissions.report.${item}` as TranslationKey)}
                    </Button>
                ))}
            </nav>
            <FigureFilterBar
                filters={figureFilters}
                choices={{ sessions, departments, branches }}
                onApply={visit}
            />
            {list && (
                <form
                    className="flex flex-wrap items-end gap-2"
                    onSubmit={(event: FormEvent) => {
                        event.preventDefault();
                        visit({ search: words });
                    }}
                >
                    <label className="min-w-0 flex-1 basis-60 text-sm font-medium sm:max-w-sm">
                        <span className="mb-1 block">
                            {t('admissions.search')}
                        </span>
                        <input
                            type="search"
                            maxLength={150}
                            className={inputClass}
                            value={words}
                            onChange={(event) => setWords(event.target.value)}
                        />
                    </label>
                    <Button type="submit" variant="outline">
                        {t('admissions.find')}
                    </Button>
                </form>
            )}
            {empty && <EmptyCard>{t('admissions.nothing')}</EmptyCard>}
            {tally && tally.length > 0 && (
                <section className={cardClass}>
                    <TallyTable
                        rows={tally}
                        name={name}
                        heading={t(
                            `admissions.report.${report}` as TranslationKey,
                        )}
                    />
                </section>
            )}
            {funnel && !empty && (
                <section className={cardClass}>
                    <ol className="grid gap-3 text-sm">
                        {funnel.map((step) => (
                            <li key={step.step}>
                                <div className="mb-1 flex justify-between gap-3">
                                    <span className="font-medium">
                                        {t(
                                            `admissions.step.${step.step}` as TranslationKey,
                                        )}
                                    </span>
                                    <span className="text-muted-foreground tabular-nums">
                                        {n(step.total)}
                                        {step.rate !== null &&
                                            ` · ${n(step.rate)}%`}
                                    </span>
                                </div>
                                <span
                                    aria-hidden="true"
                                    className="block h-3 rounded-e-sm bg-chart-1"
                                    style={{
                                        width: `${step.rate ?? 0}%`,
                                        minWidth: step.total > 0 ? 2 : 0,
                                    }}
                                />
                            </li>
                        ))}
                    </ol>
                </section>
            )}
            {applications && applications.data.length > 0 && (
                <section className={`${cardClass} overflow-x-auto`}>
                    <table className="w-full min-w-2xl text-sm">
                        {head([
                            t('apply.number'),
                            t('applications.student'),
                            t('apply.department_id'),
                            t('applications.status'),
                            t('apply.sentOn'),
                            ...(report === 'documents'
                                ? [
                                      t('applications.paper.verified'),
                                      t('admissions.checking'),
                                      t('applications.paper.rejected'),
                                      t('admissions.missing'),
                                  ]
                                : []),
                        ])}
                        <tbody>
                            {applications.data.map((row) => (
                                <tr
                                    key={row.id}
                                    className="border-b border-border"
                                >
                                    <td className={cell}>
                                        <Link
                                            href={show.url(row.id)}
                                            className="font-mono text-brand-ink underline underline-offset-4"
                                        >
                                            <bdi dir="ltr">
                                                {row.number ?? '—'}
                                            </bdi>
                                        </Link>
                                    </td>
                                    <td className={cell}>
                                        <span className="block font-medium">
                                            <bdi>{row.student}</bdi>
                                        </span>
                                        <span className="block text-muted-foreground">
                                            <bdi>{row.father}</bdi>
                                        </span>
                                    </td>
                                    <td className={cell}>
                                        {[row.department, row.branch]
                                            .filter(Boolean)
                                            .map(isolate)
                                            .join(' · ') || '—'}
                                    </td>
                                    <td className={cell}>
                                        <StatusBadge status={row.status} />
                                    </td>
                                    <td className={cell}>
                                        {row.sent_at &&
                                            formatDateTime(row.sent_at, locale)}
                                    </td>
                                    {report === 'documents' &&
                                        (
                                            [
                                                'verified',
                                                'checking',
                                                'refused',
                                                'missing',
                                            ] as const
                                        ).map((key) => (
                                            <td
                                                key={key}
                                                className={`${cell} tabular-nums`}
                                            >
                                                {n(row[key] ?? 0)}
                                            </td>
                                        ))}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </section>
            )}
            {assessments && assessments.data.length > 0 && (
                <section className={`${cardClass} overflow-x-auto`}>
                    <table className="w-full min-w-2xl text-sm">
                        {head([
                            t('apply.number'),
                            t('applications.student'),
                            t('applications.test'),
                            t('applications.day'),
                            t('applications.status'),
                            t('admissions.result'),
                        ])}
                        <tbody>
                            {assessments.data.map((test) => (
                                <tr
                                    key={test.id}
                                    className="border-b border-border"
                                >
                                    <td className={cell}>
                                        <Link
                                            href={show.url(test.application_id)}
                                            className="font-mono text-brand-ink underline underline-offset-4"
                                        >
                                            <bdi dir="ltr">{test.number}</bdi>
                                        </Link>
                                    </td>
                                    <td className={cell}>
                                        <bdi className="font-medium">
                                            {test.student}
                                        </bdi>
                                    </td>
                                    <td className={cell}>{test.name}</td>
                                    <td className={cell}>
                                        {formatDate(test.date, locale)}
                                    </td>
                                    <td className={cell}>
                                        <MeetingStatus status={test.status} />
                                    </td>
                                    <td className={cell}>
                                        {test.marks === null
                                            ? '—'
                                            : `${t('applications.marksOf', { marks: test.marks, total: test.total })} · ${t(test.passed ? 'applications.passed' : 'applications.notPassed')}`}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </section>
            )}
            {list && <Pager links={list.links} />}
        </AdminPageContent>
    );
}

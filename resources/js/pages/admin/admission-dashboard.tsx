import { Head, Link, router } from '@inertiajs/react';
import {
    BadgeCheck,
    ClipboardList,
    FileWarning,
    GraduationCap,
    Inbox,
    MessagesSquare,
    PenLine,
    Percent,
    Plus,
    Search,
    XCircle,
    type LucideIcon,
} from 'lucide-react';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import { StatCard, type StatTone } from '@/components/admin/stat-card';
import {
    Bars,
    Columns,
    formatMonth,
    type Tally,
} from '@/components/admissions/charts';
import {
    FigureFilterBar,
    chosenOnly,
    type FigureChoices,
    type FigureFilters,
} from '@/components/admissions/figure-filters';
import {
    StatusBadge,
    type ApplicationStatus,
} from '@/components/admissions/status-badge';
import type { ApplicationRow } from '@/components/admissions/types';
import { formatDateTime } from '@/components/classwork/shared';
import { cardClass, formatDate } from '@/components/exams/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import {
    create,
    index as applications,
    show,
} from '@/routes/admin/admission-applications';
import { index as settings } from '@/routes/admin/admission-settings';
import { dashboard, reports } from '@/routes/admin/admissions';
import { isolate } from '@/components/admissions/isolate';

type Card =
    | 'total'
    | 'new'
    | 'review'
    | 'documents'
    | 'assessment'
    | 'interview'
    | 'approved'
    | 'rejected'
    | 'enrolled';
type Props = FigureChoices & {
    figures: {
        cards: Record<Card, number> & { rate: number | null };
        waiting: {
            key:
                | 'new'
                | 'papers'
                | 'late_results'
                | 'today'
                | 'to_enroll'
                | 'to_confirm';
            total: number;
        }[];
        recent: ApplicationRow[];
        by: Record<'branch' | 'program' | 'session', Tally[]>;
        daily: { key: string; total: number }[];
        monthly: { key: string; total: number }[];
    };
    filters: FigureFilters;
};

/** The statuses behind each figure, so that a click shows exactly those applications. */
const CARDS: Record<
    Card,
    { icon: LucideIcon; tone: StatTone; statuses: ApplicationStatus[] }
> = {
    total: { icon: Inbox, tone: 'brand', statuses: [] },
    new: { icon: Plus, tone: 'warning', statuses: ['pending'] },
    review: {
        icon: Search,
        tone: 'info',
        statuses: [
            'under_review',
            'assessment_completed',
            'interview_completed',
        ],
    },
    documents: {
        icon: FileWarning,
        tone: 'iris',
        statuses: ['documents_incomplete', 'correction_requested'],
    },
    assessment: {
        icon: PenLine,
        tone: 'info',
        statuses: ['assessment_scheduled'],
    },
    interview: {
        icon: MessagesSquare,
        tone: 'info',
        statuses: ['interview_scheduled'],
    },
    approved: { icon: BadgeCheck, tone: 'success', statuses: ['approved'] },
    enrolled: { icon: GraduationCap, tone: 'success', statuses: ['enrolled'] },
    rejected: { icon: XCircle, tone: 'danger', statuses: ['rejected'] },
};

export default function AdmissionDashboard({
    figures,
    filters,
    sessions,
    departments,
    branches,
}: Props) {
    const { t, n, locale } = useI18n();
    const chosen = chosenOnly(filters);
    const list = (status = '') =>
        applications.url({
            query: { ...chosen, ...(status ? { status } : {}) },
        });
    const waiting = figures.waiting.filter((item) => item.total > 0);
    const links: Record<(typeof waiting)[number]['key'], string> = {
        new: list('pending'),
        papers: reports.url({ query: { ...chosen, report: 'documents' } }),
        late_results: reports.url({
            query: { ...chosen, report: 'assessments' },
        }),
        today: list('assessment_scheduled,interview_scheduled'),
        to_enroll: list('approved'),
        to_confirm: list('enrolled'),
    };

    return (
        <AdminPageContent>
            <Head title={t('nav.admissionDashboard')} />
            <AdminPageHeader
                title={t('nav.admissionDashboard')}
                description={t('admissions.description')}
                actions={
                    <>
                        <Button asChild variant="outline">
                            <Link href={settings.url()}>
                                {t('admissions.settings')}
                            </Link>
                        </Button>
                        <Button asChild variant="outline">
                            <Link href={reports.url({ query: chosen })}>
                                {t('admissions.reports')}
                            </Link>
                        </Button>
                        <Button asChild>
                            <Link href={create.url()}>
                                <Plus className="size-4" aria-hidden="true" />
                                {t('applications.new')}
                            </Link>
                        </Button>
                    </>
                }
            />
            <FigureFilterBar
                filters={filters}
                choices={{ sessions, departments, branches }}
                onApply={(next) =>
                    router.get(dashboard.url(), chosenOnly(next), {
                        preserveState: true,
                        preserveScroll: true,
                        replace: true,
                    })
                }
            />
            <div className="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-5">
                {(Object.keys(CARDS) as Card[]).map((key) => (
                    <StatCard
                        key={key}
                        label={t(`admissions.card.${key}`)}
                        value={n(figures.cards[key])}
                        icon={CARDS[key].icon}
                        tone={CARDS[key].tone}
                        href={list(CARDS[key].statuses.join(','))}
                    />
                ))}
                <StatCard
                    label={t('admissions.card.rate')}
                    value={
                        figures.cards.rate === null
                            ? '—'
                            : `${n(figures.cards.rate)}%`
                    }
                    icon={Percent}
                    tone="success"
                    progress={figures.cards.rate}
                    href={reports.url({
                        query: { ...chosen, report: 'conversion' },
                    })}
                />
            </div>
            <div className="grid items-start gap-4 lg:grid-cols-2">
                <section className={cardClass}>
                    <h2 className="mb-3 font-semibold">
                        {t('admissions.todo')}
                    </h2>
                    {waiting.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            {t('admissions.nothingToDo')}
                        </p>
                    ) : (
                        <ul className="divide-y divide-border">
                            {waiting.map((item) => (
                                <li key={item.key}>
                                    <Link
                                        href={links[item.key]}
                                        className="flex min-h-11 items-center justify-between gap-3 py-2 text-sm underline-offset-4 hover:underline"
                                    >
                                        <span className="flex items-center gap-2">
                                            <ClipboardList
                                                className="size-4 shrink-0 text-muted-foreground"
                                                aria-hidden="true"
                                            />
                                            {t(`admissions.todo.${item.key}`)}
                                        </span>
                                        <span className="font-semibold tabular-nums">
                                            {n(item.total)}
                                        </span>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
                <section className={cardClass}>
                    <div className="mb-3 flex items-center justify-between gap-3">
                        <h2 className="font-semibold">
                            {t('admissions.recent')}
                        </h2>
                        <Link
                            href={list()}
                            className="inline-flex min-h-9 items-center text-sm text-brand-ink underline underline-offset-4"
                        >
                            {t('admissions.seeAll')}
                        </Link>
                    </div>
                    {figures.recent.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            {t('admissions.nothing')}
                        </p>
                    ) : (
                        <ul className="divide-y divide-border">
                            {figures.recent.map((item) => (
                                <li key={item.id}>
                                    <Link
                                        href={show.url(item.id)}
                                        className="flex flex-wrap items-center justify-between gap-2 py-2 text-sm hover:bg-muted/40"
                                    >
                                        <span className="min-w-0">
                                            <span className="block font-medium">
                                                <bdi>{item.student}</bdi>
                                            </span>
                                            <span className="block text-xs text-muted-foreground">
                                                {[
                                                    item.department,
                                                    item.branch,
                                                    item.sent_at &&
                                                        formatDateTime(
                                                            item.sent_at,
                                                            locale,
                                                        ),
                                                ]
                                                    .filter(Boolean)
                                                    .map(isolate)
                                                    .join(' · ')}
                                            </span>
                                        </span>
                                        <StatusBadge status={item.status} />
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
                <Columns
                    title={t('admissions.daily')}
                    points={figures.daily.map((point) => ({
                        ...point,
                        label: formatDate(point.key, locale),
                        short: `${Number(point.key.slice(8))}/${Number(point.key.slice(5, 7))}`,
                    }))}
                />
                <Columns
                    title={t('admissions.monthly')}
                    points={figures.monthly.map((point) => ({
                        ...point,
                        label: formatMonth(point.key, locale),
                        short: formatMonth(point.key, locale, 'short'),
                    }))}
                />
                <Bars
                    title={t('admissions.byProgram')}
                    rows={figures.by.program}
                />
                <Bars
                    title={t('admissions.bySession')}
                    rows={figures.by.session}
                />
                {branches.length > 1 && (
                    <Bars
                        title={t('admissions.byBranch')}
                        rows={figures.by.branch}
                    />
                )}
            </div>
        </AdminPageContent>
    );
}

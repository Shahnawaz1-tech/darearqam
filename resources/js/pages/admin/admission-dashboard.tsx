import { Head, Link, router } from '@inertiajs/react';
import {
    BadgeCheck,
    BarChart3,
    GraduationCap,
    Hourglass,
    Inbox,
    Plus,
    Settings2,
} from 'lucide-react';
import { useState } from 'react';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import { StatCard } from '@/components/admin/stat-card';
import { Bars, Columns, formatMonth } from '@/components/admissions/charts';
import {
    FigureFilterBar,
    NO_FIGURE_FILTERS,
    chosenOnly,
    type FigureChoices,
    type FigureFilters,
} from '@/components/admissions/figure-filters';
import { isolate } from '@/components/admissions/isolate';
import {
    OnlineSwitch,
    type Online,
} from '@/components/admissions/online-switch';
import { Journey } from '@/components/admissions/overview/journey';
import {
    LatestCard,
    TodoCard,
    UpcomingCard,
} from '@/components/admissions/overview/lists';
import { SeasonBanner } from '@/components/admissions/overview/season-banner';
import type {
    Figures,
    Season,
    Task,
} from '@/components/admissions/overview/types';
import { Segments } from '@/components/admissions/segments';
import { formatDate } from '@/components/exams/shared';
import { Button } from '@/components/ui/button';
import { useRefresh } from '@/hooks/use-refresh';
import { useI18n } from '@/lib/i18n';
import {
    create,
    index as applications,
} from '@/routes/admin/admission-applications';
import { index as settings } from '@/routes/admin/admission-settings';
import { dashboard, reports } from '@/routes/admin/admissions';

type Group = keyof Figures['by'];
type Props = FigureChoices & {
    figures: Figures;
    filters: FigureFilters;
    season: Season | null;
    /** Only for those who may open and close the form on the website. */
    online: Online | null;
};

const LIVE = ['figures', 'season', 'online'];

export default function AdmissionDashboard({
    figures,
    filters,
    season,
    online,
    sessions,
    departments,
    branches,
}: Props) {
    const { t, n, locale } = useI18n();
    const [by, setBy] = useState<'daily' | 'monthly'>('daily');
    const [group, setGroup] = useState<Group>('program');
    const [refreshing, setRefreshing] = useState(false);
    useRefresh(60000, LIVE);

    const { cards } = figures;
    const chosen = chosenOnly(filters);
    const apply = (next: FigureFilters) =>
        router.get(dashboard.url(), chosenOnly(next), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    // The list keeps the filters, so it holds as many as the number says.
    const list = (more: { status?: string; show?: string }) =>
        applications.url({ query: { ...chosen, ...more } });
    const tasks: Record<Task['key'], string> = {
        new: list({ status: 'pending' }),
        papers: list({ show: 'papers' }),
        late_results: list({ show: 'late_results' }),
        today: list({ show: 'today' }),
        to_enroll: list({ status: 'approved' }),
        to_confirm: list({ show: 'to_confirm' }),
    };
    const share = (count: number) =>
        cards.total === 0
            ? undefined
            : t('admissions.ofAll', {
                  share: isolate(
                      `${n(Math.round((count / cards.total) * 100))}%`,
                  ),
              });
    const dated = filters.from !== '' || filters.to !== '';
    const thisMonth = figures.monthly.at(-1)?.total ?? 0;
    const groups: { value: Group; label: string }[] = [
        { value: 'program', label: t('apply.department_id') },
        { value: 'session', label: t('applications.session') },
        ...(branches.length > 1
            ? [{ value: 'branch' as const, label: t('apply.branch_id') }]
            : []),
    ];

    return (
        <AdminPageContent className="space-y-4 sm:space-y-5">
            <Head title={t('nav.admissionDashboard')} />
            <AdminPageHeader
                title={t('nav.admissionDashboard')}
                description={t('admissions.description')}
                actions={
                    <>
                        <Button asChild>
                            <Link href={create.url()}>
                                <Plus aria-hidden="true" />
                                {t('applications.new')}
                            </Link>
                        </Button>
                        <Button asChild variant="outline">
                            <Link href={reports.url({ query: chosen })}>
                                <BarChart3 aria-hidden="true" />
                                {t('admissions.reports')}
                            </Link>
                        </Button>
                        <Button asChild variant="outline">
                            <Link href={settings.url()}>
                                <Settings2 aria-hidden="true" />
                                {t('admissions.settings')}
                            </Link>
                        </Button>
                    </>
                }
            />
            <SeasonBanner
                season={season}
                today={figures.today}
                countedAt={figures.counted_at}
                refreshing={refreshing}
                onRefresh={() =>
                    router.reload({
                        only: LIVE,
                        onStart: () => setRefreshing(true),
                        onFinish: () => setRefreshing(false),
                    })
                }
            />
            <FigureFilterBar
                filters={filters}
                choices={{ sessions, departments, branches }}
                onApply={apply}
            />
            <div className="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
                <StatCard
                    label={t('admissions.card.total')}
                    value={n(cards.total)}
                    icon={Inbox}
                    hint={
                        dated
                            ? undefined
                            : t('admissions.thisMonth', { total: n(thisMonth) })
                    }
                    href={list({ show: 'received' })}
                />
                <StatCard
                    label={t('admissions.card.open')}
                    value={n(cards.open)}
                    icon={Hourglass}
                    tone="warning"
                    hint={share(cards.open)}
                    href={list({ show: 'open' })}
                />
                <StatCard
                    label={t('admissions.card.approved')}
                    value={n(cards.approved)}
                    icon={BadgeCheck}
                    tone="info"
                    hint={t('admissions.card.approvedHint')}
                    href={list({ status: 'approved' })}
                />
                <StatCard
                    label={t('admissions.card.enrolled')}
                    value={n(cards.enrolled)}
                    icon={GraduationCap}
                    tone="success"
                    hint={share(cards.enrolled)}
                    href={list({ status: 'enrolled' })}
                />
            </div>
            <Journey counts={cards} href={(status) => list({ status })} />
            {/* One column on a phone, with the work first and the switch last.
                From xl up there are two, so the wrappers become columns there. */}
            <div className="grid items-start gap-4 sm:gap-5 md:grid-cols-2 xl:grid-cols-3">
                <div className="contents xl:order-last xl:grid xl:min-w-0 xl:gap-5">
                    <TodoCard
                        tasks={figures.waiting}
                        href={(key) => tasks[key]}
                    />
                    <UpcomingCard
                        items={figures.upcoming}
                        today={figures.today}
                    />
                    {online && (
                        <div className="order-last md:col-span-2 xl:order-none xl:col-span-1">
                            <OnlineSwitch online={online} />
                        </div>
                    )}
                </div>
                <div className="grid min-w-0 gap-4 sm:gap-5 md:col-span-2">
                    <LatestCard
                        rows={figures.recent}
                        all={list({})}
                        empty={
                            <div className="flex flex-col items-center gap-3 px-4 py-8 text-center text-sm text-muted-foreground">
                                <Inbox className="size-8" aria-hidden="true" />
                                {Object.keys(chosen).length > 0 ? (
                                    <>
                                        {t('admissions.nothing')}
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            onClick={() =>
                                                apply(NO_FIGURE_FILTERS)
                                            }
                                        >
                                            {t('applications.reset')}
                                        </Button>
                                    </>
                                ) : (
                                    <>
                                        <p className="max-w-md">
                                            {t('applications.noneYet')}
                                        </p>
                                        <Button asChild size="sm">
                                            <Link href={create.url()}>
                                                <Plus aria-hidden="true" />
                                                {t('applications.new')}
                                            </Link>
                                        </Button>
                                    </>
                                )}
                            </div>
                        }
                    />
                    <Columns
                        key={by}
                        title={t('admissions.overTime')}
                        actions={
                            <Segments
                                label={t('admissions.overTime')}
                                value={by}
                                onChange={setBy}
                                items={[
                                    {
                                        value: 'daily',
                                        label: t('admissions.byDay'),
                                    },
                                    {
                                        value: 'monthly',
                                        label: t('admissions.byMonth'),
                                    },
                                ]}
                            />
                        }
                        points={figures[by].map((point) =>
                            by === 'daily'
                                ? {
                                      ...point,
                                      label: formatDate(point.key, locale),
                                      short: `${Number(point.key.slice(8))}/${Number(point.key.slice(5, 7))}`,
                                  }
                                : {
                                      ...point,
                                      label: formatMonth(point.key, locale),
                                      short: formatMonth(
                                          point.key,
                                          locale,
                                          'short',
                                      ),
                                  },
                        )}
                    />
                    <Bars
                        title={t('admissions.compare')}
                        actions={
                            <Segments
                                label={t('admissions.compare')}
                                value={group}
                                onChange={setGroup}
                                items={groups}
                            />
                        }
                        rows={figures.by[group]}
                    />
                </div>
            </div>
        </AdminPageContent>
    );
}

import { Head, Link, usePage } from '@inertiajs/react';
import { Building2, Eye, Pencil, Plus, RotateCcw, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { useQuestion } from '@/components/academics/form';
import { RowMenu } from '@/components/academics/row-menu';
import { isolate } from '@/components/admissions/isolate';
import { Pager, type Paginated } from '@/components/classwork/shared';
import { cardClass, formatDate } from '@/components/exams/shared';
import {
    asOptions,
    Choices,
    ClearFilters,
    FilterCard,
    SearchBox,
    SelectBox,
    useFilters,
} from '@/components/finance/page';
import { Pill, Table } from '@/components/finance/shared';
import { DeleteMadrasa } from '@/components/platform/delete-madrasa';
import {
    DatabaseBadge,
    GONE,
    MadrasaLogo,
    PlatformPage,
    StateBadge,
    usePlanName,
    type MadrasaStatus,
    type MadrasaSummary,
} from '@/components/platform/shared';
import { Button } from '@/components/ui/button';
import { useRefresh } from '@/hooks/use-refresh';
import { useI18n } from '@/lib/i18n';
import { create, edit, index, restore, show } from '@/routes/platform/madrasas';

type Row = MadrasaSummary & {
    students: number;
    branches: number;
};

const STATUSES: MadrasaStatus[] = [
    'active',
    'pending',
    'suspended',
    'rejected',
    ...GONE,
];

const NO_FILTERS = {
    search: '',
    status: '',
    plan: '',
    sort: '',
    direction: '',
};

export default function Madrasas({
    madrasas,
    filters,
    counts,
    plans,
}: {
    madrasas: Paginated<Row>;
    filters: typeof NO_FILTERS;
    counts: Partial<Record<MadrasaStatus, number>>;
    plans: { id: number; name: string }[];
}) {
    const { t, n, locale } = useI18n();
    const { can } = usePage().props.auth;
    const isOwner = can['platform.manage'] === true;
    const planName = usePlanName();
    const list = useFilters(index.url(), filters);
    const { ask, dialog } = useQuestion();
    const [deleting, setDeleting] = useState<Row | null>(null);
    useRefresh(60000, ['madrasas', 'counts']);
    const filtered = Boolean(filters.search || filters.plan);
    const count = (status: MadrasaStatus) => counts[status] ?? 0;
    const open = STATUSES.reduce(
        (sum, status) => sum + (GONE.includes(status) ? 0 : count(status)),
        0,
    );
    // A rare status takes no room until there is one of it.
    const shown = STATUSES.filter(
        (status) =>
            status === 'active' ||
            status === filters.status ||
            count(status) > 0,
    );

    return (
        <>
            <Head title={t('nav.madrasas')} />
            <PlatformPage
                title={t('nav.madrasas')}
                description={t('platform.madrasas.description')}
                action={
                    isOwner && (
                        <Button asChild>
                            <Link href={create()}>
                                <Plus aria-hidden="true" />
                                {t('platform.register.title')}
                            </Link>
                        </Button>
                    )
                }
            >
                <FilterCard loading={list.loading}>
                    <Choices
                        label={t('platform.status')}
                        value={list.chosen.status}
                        onChange={(status) => list.apply({ status })}
                        options={[
                            {
                                value: '',
                                label: t('platform.allStatuses'),
                                count: open,
                            },
                            ...shown.map((status) => ({
                                value: status as string,
                                label: t(`platform.state.${status}`),
                                count: count(status),
                            })),
                        ]}
                    />
                    <div className="flex flex-col gap-2 sm:flex-row sm:flex-wrap">
                        <SearchBox
                            value={list.chosen.search}
                            placeholder={t('platform.madrasas.search')}
                            onType={list.type}
                        />
                        <SelectBox
                            label={t('platform.plan')}
                            all={t('platform.allPlans')}
                            value={list.chosen.plan}
                            options={asOptions(plans)}
                            onChange={(plan) => list.apply({ plan })}
                        />
                        {filtered && (
                            <ClearFilters
                                onClear={() =>
                                    list.apply({ search: '', plan: '' })
                                }
                            />
                        )}
                    </div>
                </FilterCard>

                {madrasas.data.length === 0 ? (
                    <div
                        className={`${cardClass} grid justify-items-center gap-3 py-12 text-center`}
                    >
                        <Building2
                            className="size-8 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <p className="text-sm text-muted-foreground">
                            {t(
                                filtered || filters.status
                                    ? 'platform.madrasas.noMatch'
                                    : 'platform.madrasas.empty',
                            )}
                        </p>
                        {isOwner && !filtered && !filters.status && (
                            <Button asChild>
                                <Link href={create()}>
                                    <Plus aria-hidden="true" />
                                    {t('platform.register.title')}
                                </Link>
                            </Button>
                        )}
                    </div>
                ) : (
                    <div
                        aria-busy={list.loading}
                        className={`transition-opacity ${list.loading ? 'opacity-60' : ''}`}
                    >
                        <Table
                            label={t('nav.madrasas')}
                            rows={madrasas.data}
                            wide
                            corner
                            sorting={{
                                column: filters.sort,
                                direction: filters.direction,
                                onSort: (sort, direction) =>
                                    list.apply({ sort, direction }),
                            }}
                            columns={[
                                {
                                    label: t('platform.payments.madrasa'),
                                    main: true,
                                    sort: 'name',
                                    cell: (row) => (
                                        <span className="flex min-w-44 items-center gap-3">
                                            <MadrasaLogo src={row.logo} />
                                            <span className="min-w-0">
                                                <Link
                                                    href={show(row.id)}
                                                    className="font-semibold break-words text-brand-ink hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                                >
                                                    <bdi>{row.name}</bdi>
                                                </Link>
                                                <span className="block text-xs font-normal text-muted-foreground">
                                                    {[
                                                        row.city,
                                                        row.registration_number,
                                                    ]
                                                        .filter(Boolean)
                                                        .map((part) =>
                                                            isolate(part),
                                                        )
                                                        .join(' · ')}
                                                </span>
                                            </span>
                                        </span>
                                    ),
                                },
                                {
                                    label: t('platform.status'),
                                    cell: (row) => (
                                        <span className="inline-flex flex-wrap gap-1">
                                            <StateBadge state={row.state} />
                                            <DatabaseBadge madrasa={row} />
                                        </span>
                                    ),
                                },
                                {
                                    label: t('platform.plan'),
                                    cell: (row) => (
                                        <>
                                            <bdi>{planName(row)}</bdi>{' '}
                                            {row.plan_cancelled && (
                                                <Pill tone="bad">
                                                    {t(
                                                        'platform.period.cancelled',
                                                    )}
                                                </Pill>
                                            )}
                                        </>
                                    ),
                                },
                                {
                                    label: t('platform.students'),
                                    sort: 'students',
                                    cell: (row) => (
                                        <bdi dir="ltr" className="tabular-nums">
                                            {n(row.students)}
                                            {row.student_limit !== null &&
                                                ` / ${n(row.student_limit)}`}
                                        </bdi>
                                    ),
                                },
                                {
                                    label: t('platform.usage.branches'),
                                    cell: (row) => n(row.branches),
                                },
                                {
                                    label: t('platform.endsOn'),
                                    sort: 'ends_on',
                                    cell: (row) => (
                                        <span className="whitespace-nowrap">
                                            {formatDate(row.ends_on, locale)}
                                        </span>
                                    ),
                                },
                                {
                                    label: t('platform.registeredOn'),
                                    sort: 'created',
                                    cell: (row) => (
                                        <span className="whitespace-nowrap">
                                            {formatDate(row.created_on, locale)}
                                        </span>
                                    ),
                                },
                            ]}
                            actions={(row) => (
                                <RowMenu
                                    name={row.name}
                                    items={[
                                        {
                                            label: t('platform.open'),
                                            icon: Eye,
                                            href: show.url(row.id),
                                        },
                                        can['platform.help'] === true &&
                                            !GONE.includes(row.status) && {
                                                label: t('platform.edit.title'),
                                                icon: Pencil,
                                                href: edit.url(row.id),
                                            },
                                        isOwner &&
                                            row.status === 'deleted' && {
                                                label: t(
                                                    'platform.restore.title',
                                                ),
                                                icon: RotateCcw,
                                                onSelect: () =>
                                                    ask({
                                                        title: t(
                                                            'platform.restore.title',
                                                        ),
                                                        text: t(
                                                            'platform.restore.text',
                                                            {
                                                                name: isolate(
                                                                    row.name,
                                                                ),
                                                            },
                                                        ),
                                                        action: t(
                                                            'platform.restore.title',
                                                        ),
                                                        url: restore.url(
                                                            row.id,
                                                        ),
                                                    }),
                                            },
                                        isOwner &&
                                            row.can_delete && {
                                                label: t(
                                                    'platform.delete.title',
                                                ),
                                                icon: Trash2,
                                                destructive: true,
                                                onSelect: () =>
                                                    setDeleting(row),
                                            },
                                    ]}
                                />
                            )}
                        />
                    </div>
                )}
                <Pager links={madrasas.links} />
            </PlatformPage>
            {dialog}
            {deleting && (
                <DeleteMadrasa
                    madrasa={deleting}
                    onClose={() => setDeleting(null)}
                />
            )}
        </>
    );
}

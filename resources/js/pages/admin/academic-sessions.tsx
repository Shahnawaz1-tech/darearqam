import { Head, Link } from '@inertiajs/react';
import { CalendarPlus, Eye, Pencil, Plus, Star, Trash2 } from 'lucide-react';
import { Empty } from '@/components/academics/empty';
import { Filters, tableSorting } from '@/components/academics/filters';
import { useQuestion } from '@/components/academics/form';
import { RowMenu, type MenuItem } from '@/components/academics/row-menu';
import { AcademicPage, RecordPill } from '@/components/academics/shared';
import { isolate } from '@/components/admissions/isolate';
import {
    EmptyCard,
    Pager,
    type Paginated,
} from '@/components/classwork/shared';
import { formatDate } from '@/components/exams/shared';
import { Table } from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import {
    create,
    current as makeCurrent,
    destroy,
    edit,
    index,
    show,
} from '@/routes/admin/academic-sessions';

export type AcademicSession = {
    id: number;
    name: string;
    code: string;
    hijri_label: string | null;
    starts_at: string | null;
    ends_at: string | null;
    admissions_open_at: string | null;
    admissions_close_at: string | null;
    description: string | null;
    is_active: boolean;
    is_current: boolean;
    closed_at: string | null;
    archived_at: string | null;
    created_at: string | null;
    operational_status: string;
    classes_count: number;
    enrollments_count: number;
    open_places_count: number;
};

export default function AcademicSessionsPage({
    sessions,
    filters,
}: {
    sessions: Paginated<AcademicSession>;
    filters: Record<string, string>;
}) {
    const { t, n, locale } = useI18n();
    const { ask, dialog } = useQuestion();
    const filtered = Boolean(filters.search || filters.status);

    const items = (row: AcademicSession): (MenuItem | false)[] => [
        { label: t('classwork.show'), icon: Eye, href: show.url(row.id) },
        !row.closed_at &&
            !row.archived_at && {
                label: t('admission.form.edit'),
                icon: Pencil,
                href: edit.url(row.id),
            },
        row.is_active &&
            !row.closed_at &&
            !row.archived_at &&
            !row.is_current && {
                label: t('academics.makeCurrent'),
                icon: Star,
                onSelect: () =>
                    ask({
                        title: t('academics.makeCurrent'),
                        text: t('academics.makeCurrentText', {
                            name: isolate(row.name),
                        }),
                        action: t('academics.makeCurrent'),
                        url: makeCurrent.url(row.id),
                    }),
            },
        row.classes_count === 0 &&
            row.enrollments_count === 0 && {
                label: t('classwork.delete'),
                icon: Trash2,
                destructive: true,
                onSelect: () =>
                    ask({
                        title: t('classwork.delete'),
                        text: t('academics.deleteText', {
                            name: isolate(row.name),
                        }),
                        action: t('classwork.delete'),
                        url: destroy.url(row.id),
                        method: 'delete',
                        destructive: true,
                    }),
            },
    ];

    return (
        <AcademicPage
            title={t('academicSessions.academicSessions')}
            hint={t('academics.sessionsHint')}
            actions={
                <Button asChild>
                    <Link href={create.url()}>
                        <Plus className="size-4" aria-hidden="true" />
                        {t('academicSessions.addSession')}
                    </Link>
                </Button>
            }
        >
            <Head title={t('academicSessions.academicSessions')} />
            <Filters
                url={index.url()}
                values={filters}
                search={t('academics.searchNameCode')}
                fields={[
                    {
                        name: 'status',
                        label: t('academics.statusLabel'),
                        options: (
                            ['active', 'inactive', 'archived'] as const
                        ).map((value) => ({
                            value,
                            label: t(`academics.status.${value}`),
                        })),
                    },
                ]}
            />
            {sessions.data.length === 0 ? (
                filtered ? (
                    <EmptyCard>{t('classwork.noMatches')}</EmptyCard>
                ) : (
                    <Empty
                        icon={CalendarPlus}
                        title={t('academics.empty.sessions')}
                        text={t('academics.empty.sessionsText')}
                    >
                        <Button asChild>
                            <Link href={create.url()}>
                                <Plus className="size-4" aria-hidden="true" />
                                {t('academicSessions.addSession')}
                            </Link>
                        </Button>
                    </Empty>
                )
            ) : (
                <>
                    <p className="text-sm text-muted-foreground">
                        {t('academics.found', { count: n(sessions.total) })}
                    </p>
                    <Table
                        label={t('academicSessions.academicSessions')}
                        rows={sessions.data}
                        faded={(row) => row.archived_at !== null}
                        tableOnly
                        sorting={tableSorting(
                            index.url(),
                            filters,
                            'starts_at',
                        )}
                        columns={[
                            {
                                label: t('academics.id'),
                                sort: 'id',
                                cell: (row) => (
                                    <bdi dir="ltr">#{n(row.id)}</bdi>
                                ),
                            },
                            {
                                label: t('academics.name'),
                                main: true,
                                sort: 'name',
                                cell: (row) => (
                                    <span className="flex flex-wrap items-center gap-2">
                                        <Link
                                            href={show.url(row.id)}
                                            className="font-medium text-brand-ink underline-offset-4 hover:underline focus-visible:underline"
                                        >
                                            <bdi>{row.name}</bdi>
                                        </Link>
                                        {row.is_current && (
                                            <span className="rounded-md bg-info-soft px-2 py-0.5 text-xs font-semibold text-info-ink">
                                                {t('academics.currentSession')}
                                            </span>
                                        )}
                                    </span>
                                ),
                            },
                            {
                                label: t('academics.code'),
                                sort: 'code',
                                cell: (row) => (
                                    <bdi dir="ltr" className="font-mono">
                                        {row.code}
                                    </bdi>
                                ),
                            },
                            {
                                label: t('academics.period'),
                                sort: 'starts_at',
                                cell: (row) => (
                                    <span className="whitespace-nowrap">
                                        {formatDate(row.starts_at, locale)}
                                        {' – '}
                                        {formatDate(row.ends_at, locale)}
                                    </span>
                                ),
                            },
                            {
                                label: t('academics.hijriLabel'),
                                cell: (row) => (
                                    <bdi>{row.hijri_label ?? '—'}</bdi>
                                ),
                            },
                            {
                                label: t('academics.statusLabel'),
                                sort: 'status',
                                cell: (row) => (
                                    <RecordPill
                                        status={
                                            row.archived_at !== null
                                                ? 'archived'
                                                : row.is_active
                                                  ? 'active'
                                                  : 'inactive'
                                        }
                                    />
                                ),
                            },
                            {
                                label: t('academics.createdAt'),
                                sort: 'created_at',
                                cell: (row) =>
                                    formatDate(row.created_at, locale),
                            },
                        ]}
                        actions={(row) => (
                            <RowMenu name={row.name} items={items(row)} />
                        )}
                    />
                    <Pager links={sessions.links} />
                </>
            )}
            {dialog}
        </AcademicPage>
    );
}

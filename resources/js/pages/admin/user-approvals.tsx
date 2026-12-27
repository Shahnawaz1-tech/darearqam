import { Head, Link } from '@inertiajs/react';
import { filterQuery, Filters } from '@/components/academics/filters';
import { ViewTabs } from '@/components/academics/view-tabs';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import { AccountStatus, useReview } from '@/components/admin/user-parts';
import {
    EmptyCard,
    Pager,
    type Paginated,
} from '@/components/classwork/shared';
import { formatDate } from '@/components/exams/shared';
import { Table } from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { useRefresh } from '@/hooks/use-refresh';
import { useI18n } from '@/lib/i18n';
import { useStatusWords } from '@/lib/status-words';
import { index, show } from '@/routes/admin/user-approvals';

const STATUSES = [
    'pending',
    'approved',
    'rejected',
    'suspended',
    'all',
] as const;

type Props = {
    users: Paginated<{
        id: number;
        name: string;
        email: string;
        phone: string | null;
        role: string;
        status: string;
        created_at: string | null;
    }>;
    counts: Record<(typeof STATUSES)[number], number>;
    filters: { search: string; role: string; status: string };
};

/** People who registered by themselves. Those who wait for an answer come first. */
export default function UserApprovals({ users, counts, filters }: Props) {
    const { t, n, locale } = useI18n();
    const word = useStatusWords();
    const review = useReview();
    useRefresh(60000, ['users', 'counts']);

    return (
        <>
            <Head title={t('nav.pendingApprovals')} />
            <AdminPageContent>
                <AdminPageHeader
                    title={t('nav.pendingApprovals')}
                    description={t('userApprovals.description')}
                />
                <ViewTabs
                    label={t('userApprovals.filterApprovalStatus')}
                    items={STATUSES.map((status) => ({
                        key: status,
                        label: `${status === 'all' ? t('dash.allStatuses') : word(status)} (${n(counts[status])})`,
                        href: index.url({
                            query: filterQuery({ ...filters, status }),
                        }),
                        active: filters.status === status,
                    }))}
                />
                <Filters
                    // The tab is part of the address, not a filter of its own.
                    key={filters.status}
                    url={index.url()}
                    values={{ search: filters.search, role: filters.role }}
                    keep={{ status: filters.status }}
                    search={t('users.searchAny')}
                    fields={[
                        {
                            name: 'role',
                            label: t('userApprovals.accountType'),
                            options: ['student', 'parent', 'staff'].map(
                                (value) => ({ value, label: word(value) }),
                            ),
                        },
                    ]}
                />
                {users.data.length === 0 ? (
                    <EmptyCard>
                        {t(
                            filters.status === 'pending' &&
                                filters.search === '' &&
                                filters.role === ''
                                ? 'userApprovals.nobodyWaits'
                                : 'userApprovals.noRegistrationsMatchTheseFilters',
                        )}
                    </EmptyCard>
                ) : (
                    <Table
                        label={t('nav.pendingApprovals')}
                        rows={users.data}
                        columns={[
                            {
                                label: t('studentProfile.name'),
                                main: true,
                                cell: (user) => (
                                    <>
                                        <Link
                                            href={show.url(user.id)}
                                            className="font-medium text-brand-ink underline-offset-4 hover:underline"
                                        >
                                            <bdi>{user.name}</bdi>
                                        </Link>
                                        <bdi
                                            dir="ltr"
                                            className="block text-start text-xs font-normal break-all text-muted-foreground"
                                        >
                                            {user.email}
                                        </bdi>
                                    </>
                                ),
                            },
                            {
                                label: t('userApprovals.accountType'),
                                cell: (user) => word(user.role),
                            },
                            {
                                label: t('mobile.phone'),
                                cell: (user) => (
                                    <bdi dir="ltr">{user.phone || '—'}</bdi>
                                ),
                            },
                            {
                                label: t('userApprovals.registered'),
                                cell: (user) =>
                                    formatDate(user.created_at, locale),
                            },
                            {
                                label: t('dash.status'),
                                cell: (user) => (
                                    <AccountStatus status={user.status} />
                                ),
                            },
                        ]}
                        actions={(user) =>
                            user.status === 'pending' ? (
                                <>
                                    <Button
                                        size="sm"
                                        onClick={() => review.approve(user)}
                                    >
                                        {t('leave.approve')}
                                    </Button>
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() => review.reject(user)}
                                    >
                                        {t('common.reject')}
                                    </Button>
                                </>
                            ) : (
                                <Button asChild size="sm" variant="outline">
                                    <Link href={show.url(user.id)}>
                                        {t('common.view')}
                                    </Link>
                                </Button>
                            )
                        }
                    />
                )}
                <Pager links={users.links} />
            </AdminPageContent>
            {review.dialogs}
        </>
    );
}

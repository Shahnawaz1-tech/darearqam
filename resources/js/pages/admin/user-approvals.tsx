import { Head, Link } from '@inertiajs/react';
import {
    Check,
    Clock,
    Mail,
    MailWarning,
    Phone,
    SearchX,
    UserCheck,
    UsersRound,
    X,
} from 'lucide-react';
import { filterQuery, Filters } from '@/components/academics/filters';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import {
    AccountStatus,
    CountTabs,
    Identity,
    NobodyHere,
    RegistrationLink,
    RoleChip,
    STANDINGS,
    useReview,
    useSince,
    type Standing,
} from '@/components/admin/user-parts';
import { Pager, type Paginated } from '@/components/classwork/shared';
import { cardClass, formatDate } from '@/components/exams/shared';
import { Button } from '@/components/ui/button';
import { useRefresh } from '@/hooks/use-refresh';
import { useI18n } from '@/lib/i18n';
import { useStatusWords } from '@/lib/status-words';
import { index, show } from '@/routes/admin/user-approvals';
import { index as everyone } from '@/routes/admin/users';

type Registration = {
    id: number;
    name: string;
    email: string;
    phone: string | null;
    avatar: string | null;
    role: string;
    status: string;
    created_at: string | null;
    email_confirmed: boolean;
    reason: string | null;
};

type Props = {
    users: Paginated<Registration>;
    counts: Record<Standing | 'all', number>;
    filters: { search: string; role: string; status: string };
    registrationLink: string | null;
};

/** People who registered by themselves. Those who wait for an answer come first. */
export default function UserApprovals({
    users,
    counts,
    filters,
    registrationLink,
}: Props) {
    const { t } = useI18n();
    const word = useStatusWords();
    const review = useReview();
    useRefresh(60000, ['users', 'counts', 'waitingRegistrations']);
    const filtered = filters.search !== '' || filters.role !== '';

    return (
        <>
            <Head title={t('nav.pendingApprovals')} />
            <AdminPageContent>
                <AdminPageHeader
                    title={t('nav.pendingApprovals')}
                    description={t('userApprovals.description')}
                    actions={
                        <>
                            <RegistrationLink link={registrationLink} />
                            <Button asChild variant="outline">
                                <Link href={everyone.url()}>
                                    <UsersRound aria-hidden="true" />
                                    {t('users.allUsers')}
                                </Link>
                            </Button>
                        </>
                    }
                />
                <CountTabs
                    label={t('userApprovals.filterApprovalStatus')}
                    items={([...STANDINGS, 'all'] as const).map((status) => ({
                        key: status,
                        label: t(
                            status === 'all'
                                ? 'dash.allStatuses'
                                : `users.standing.${status}`,
                        ),
                        count: counts[status],
                        href: index.url({
                            query: filterQuery({ ...filters, status }),
                        }),
                        active: filters.status === status,
                    }))}
                />
                {(counts.all > 0 || filtered) && (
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
                )}
                {users.data.length > 0 ? (
                    <ul
                        className="@container grid gap-3"
                        aria-label={t('nav.pendingApprovals')}
                    >
                        {users.data.map((person) => (
                            <Request
                                key={person.id}
                                person={person}
                                review={review}
                            />
                        ))}
                    </ul>
                ) : !filtered && filters.status === 'pending' ? (
                    <NobodyHere
                        icon={UserCheck}
                        title={t('userApprovals.nobodyWaits')}
                        text={t('userApprovals.nobodyWaitsText')}
                    />
                ) : (
                    <NobodyHere
                        icon={SearchX}
                        title={t(
                            'userApprovals.noRegistrationsMatchTheseFilters',
                        )}
                    />
                )}
                <Pager links={users.links} />
            </AdminPageContent>
            {review.dialogs}
        </>
    );
}

/** One person, with all that is needed to decide and the two answers. */
function Request({
    person,
    review,
}: {
    person: Registration;
    review: ReturnType<typeof useReview>;
}) {
    const { t, locale } = useI18n();
    const since = useSince();
    const waits = person.status === 'pending';
    const line = 'inline-flex min-w-0 items-center gap-1.5';

    return (
        <li
            className={`${cardClass} grid gap-4 @2xl:grid-cols-[minmax(0,1fr)_auto] @2xl:items-center`}
        >
            <Identity
                name={{ text: person.name, href: show.url(person.id) }}
                avatar={person.avatar}
                beside={
                    <>
                        <RoleChip role={person.role} />
                        {!waits && <AccountStatus status={person.status} />}
                    </>
                }
            >
                <div className="mt-1.5 flex flex-wrap gap-x-4 gap-y-1 text-sm text-muted-foreground">
                    <span className={line}>
                        <Mail aria-hidden="true" className="size-4 shrink-0" />
                        <bdi dir="ltr" className="break-all">
                            {person.email}
                        </bdi>
                    </span>
                    {person.phone && (
                        <a
                            href={`tel:${person.phone.replace(/[^+\d]/g, '')}`}
                            className={`${line} underline-offset-4 hover:text-brand-ink hover:underline`}
                        >
                            <Phone
                                aria-hidden="true"
                                className="size-4 shrink-0"
                            />
                            <bdi dir="ltr">{person.phone}</bdi>
                        </a>
                    )}
                    {person.created_at && (
                        <span
                            className={line}
                            title={formatDate(person.created_at, locale)}
                        >
                            <Clock
                                aria-hidden="true"
                                className="size-4 shrink-0"
                            />
                            {t('userApprovals.registered')}:{' '}
                            {since(person.created_at) ??
                                formatDate(person.created_at, locale)}
                        </span>
                    )}
                </div>
                {!person.email_confirmed && (
                    <p className="mt-2 flex items-start gap-1.5 text-sm text-warning-ink">
                        <MailWarning
                            aria-hidden="true"
                            className="mt-0.5 size-4 shrink-0"
                        />
                        {t('userApprovals.emailNotConfirmed')}
                    </p>
                )}
                {person.reason && (
                    <p className="mt-2 text-sm break-words">
                        <span className="text-muted-foreground">
                            {t('exams.reason')}:
                        </span>{' '}
                        <bdi>{person.reason}</bdi>
                    </p>
                )}
            </Identity>
            {waits ? (
                <div className="grid grid-cols-2 gap-2 @2xl:flex">
                    <Button
                        className="max-@2xl:h-11"
                        onClick={() => review.approve(person)}
                    >
                        <Check aria-hidden="true" />
                        {t('leave.approve')}
                    </Button>
                    <Button
                        variant="outline"
                        className="max-@2xl:h-11"
                        onClick={() => review.reject(person)}
                    >
                        <X aria-hidden="true" />
                        {t('common.reject')}
                    </Button>
                </div>
            ) : (
                <Button asChild variant="outline">
                    <Link href={show.url(person.id)}>{t('common.view')}</Link>
                </Button>
            )}
        </li>
    );
}

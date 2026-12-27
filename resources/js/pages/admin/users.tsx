import { Head, Link, router } from '@inertiajs/react';
import {
    Ban,
    CircleCheck,
    ClipboardPen,
    Clock,
    History,
    Pencil,
    RotateCcw,
    SearchX,
    ShieldCheck,
    Trash2,
    UserPlus,
    UsersRound,
} from 'lucide-react';
import { useState } from 'react';
import { filterQuery, Filters } from '@/components/academics/filters';
import { useQuestion } from '@/components/academics/form';
import { RowMenu } from '@/components/academics/row-menu';
import {
    AccountForm,
    NewLoginDialog,
    type NewLogin,
} from '@/components/admin/account-form';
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
    type Standing,
} from '@/components/admin/user-parts';
import { isolate } from '@/components/admissions/isolate';
import { Pager, useSave, type Paginated } from '@/components/classwork/shared';
import { ReasonDialog } from '@/components/exams/reason-dialog';
import { formatDate } from '@/components/exams/shared';
import { useErrors, useForgetErrors } from '@/components/finance/dialogs';
import { Panel, Pill, Stat, Stats, Table } from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import { useStatusWords } from '@/lib/status-words';
import { destroy as cancelInvitation } from '@/routes/admin/invitations';
import {
    index as approvals,
    show as registration,
} from '@/routes/admin/user-approvals';
import { access, destroy, index } from '@/routes/admin/users';

type UserRow = {
    id: number;
    name: string;
    email: string;
    phone: string | null;
    avatar: string | null;
    role: string | null;
    status: string;
    is_active: boolean;
    is_member: boolean;
    access_stopped: boolean;
    stop_reason: string | null;
    /** Registered here, and this reader may see how that went. */
    has_registration: boolean;
    is_privileged: boolean;
    is_self: boolean;
    is_protected: boolean;
    is_shared: boolean;
    /** What this reader may do with the account. The server decides it again. */
    can_review: boolean;
    can_edit: boolean;
    can_remove: boolean;
    created_at: string | null;
    admission_student_id: number | null;
};

const GROUPS: [string, TranslationKey][] = [
    ['all', 'users.allUsers'],
    ['student', 'offline.students'],
    ['parent', 'mobile.parents'],
    ['staff', 'users.teachersStaff'],
    ['accountant', 'users.accountants'],
    ['computer_operator', 'users.computerOperators'],
    ['management', 'users.management'],
];

type Props = {
    users: Paginated<UserRow>;
    /** An empty word when a filter is not used. */
    filters: { search: string; role: string; status: string };
    /** How many of the whole list are in each tab, after the search. */
    groups: Record<string, number>;
    counts: Record<'total' | Standing, number>;
    canManageAdmissions: boolean;
    canEditAccounts: boolean;
    canCreate: boolean;
    canReview: boolean;
    registrationLink: string | null;
    invitations: {
        id: number;
        email: string;
        role: string;
        expires_at: string;
    }[];
};

/** Whoever cannot open the madrasa is stopped, however that was done. */
const standingOf = (user: UserRow): string =>
    user.access_stopped || (user.status === 'approved' && !user.is_active)
        ? 'suspended'
        : user.status;

export default function UsersPage({
    users,
    filters,
    groups,
    counts,
    canManageAdmissions,
    canEditAccounts,
    canCreate,
    canReview,
    registrationLink,
    invitations,
}: Props) {
    const { t, n, locale } = useI18n();
    const word = useStatusWords();
    const review = useReview();
    const { ask, dialog } = useQuestion();
    const [editing, setEditing] = useState<UserRow | 'new' | null>(null);
    const [stopping, setStopping] = useState<UserRow | null>(null);
    const [made, setMade] = useState<NewLogin | null>(null);
    const filtered = Object.values(filters).some((value) => value !== '');
    const only = (status: Standing) => index.url({ query: { status } });

    const actions = (user: UserRow) => (
        <div className="flex shrink-0 items-center">
            {user.can_edit && (
                <Button
                    type="button"
                    size="icon"
                    variant="ghost"
                    aria-label={t('common.editName', {
                        name: isolate(user.name),
                    })}
                    title={t('admission.form.edit')}
                    onClick={() => setEditing(user)}
                >
                    <Pencil aria-hidden="true" />
                </Button>
            )}
            <RowMenu
                name={user.name}
                items={[
                    canManageAdmissions &&
                        user.admission_student_id !== null && {
                            label: t('users.admissionPending'),
                            icon: ClipboardPen,
                            href: `/admin/admission?student_id=${user.admission_student_id}`,
                        },
                    user.has_registration && {
                        label: t('users.history'),
                        icon: History,
                        href: registration.url(user.id),
                    },
                    user.can_remove &&
                        (user.access_stopped
                            ? {
                                  label: t('users.restoreAccess'),
                                  icon: RotateCcw,
                                  onSelect: () =>
                                      ask({
                                          title: t('users.restoreAccess'),
                                          text: t('users.restoreAccessText', {
                                              name: isolate(user.name),
                                          }),
                                          action: t('users.restoreAccess'),
                                          url: access.url(user.id),
                                          method: 'patch',
                                          data: { action: 'restore' },
                                      }),
                              }
                            : {
                                  label: t('users.stopAccess'),
                                  icon: Ban,
                                  onSelect: () => setStopping(user),
                              }),
                    user.can_remove && {
                        label: t('admission.form.remove'),
                        icon: Trash2,
                        destructive: true,
                        onSelect: () =>
                            ask({
                                title: t('users.removeFromThisSchool', {
                                    name: isolate(user.name),
                                }),
                                text: t('users.removeText'),
                                action: t('admission.form.remove'),
                                url: destroy.url(user.id),
                                method: 'delete',
                                destructive: true,
                            }),
                    },
                ]}
            />
        </div>
    );

    return (
        <>
            <Head title={t('nav.users')} />
            <AdminPageContent>
                <AdminPageHeader
                    title={t('nav.users')}
                    description={t('users.pageText')}
                    actions={
                        <>
                            <RegistrationLink link={registrationLink} />
                            {canCreate && (
                                <Button onClick={() => setEditing('new')}>
                                    <UserPlus aria-hidden="true" />
                                    {t('users.createUser')}
                                </Button>
                            )}
                        </>
                    }
                />
                {!canEditAccounts && (
                    <p className="flex items-start gap-2 rounded-xl bg-info-soft p-3 text-sm text-info-ink">
                        <ShieldCheck
                            aria-hidden="true"
                            className="mt-0.5 size-4 shrink-0"
                        />
                        {t('users.adminOnlyChanges')}
                    </p>
                )}
                <Stats>
                    <Stat
                        label={t('users.allUsers')}
                        value={n(counts.total)}
                        icon={UsersRound}
                        href={index.url()}
                    />
                    <Stat
                        label={t('users.standing.approved')}
                        value={n(counts.approved)}
                        hint={t('users.standingHint.approved')}
                        icon={CircleCheck}
                        href={only('approved')}
                    />
                    <Stat
                        label={t('users.standing.pending')}
                        value={n(counts.pending)}
                        hint={t('users.standingHint.pending')}
                        icon={Clock}
                        href={canReview ? approvals.url() : only('pending')}
                    />
                    <Stat
                        label={t('users.standing.suspended')}
                        value={n(counts.suspended)}
                        hint={t('users.standingHint.suspended')}
                        icon={Ban}
                        href={only('suspended')}
                    />
                </Stats>
                {invitations.length > 0 && (
                    <Panel title={t('invitations.pendingTitle')}>
                        <ul className="divide-y divide-border text-sm">
                            {invitations.map((invitation) => (
                                <li
                                    key={invitation.id}
                                    className="flex flex-wrap items-center justify-between gap-2 py-2"
                                >
                                    <span className="min-w-0">
                                        <bdi className="font-medium break-all">
                                            {invitation.email}
                                        </bdi>
                                        <span className="block text-xs text-muted-foreground">
                                            {word(invitation.role)}
                                            {' · '}
                                            {t('invitations.expires')}:{' '}
                                            <bdi>
                                                {formatDate(
                                                    invitation.expires_at,
                                                    locale,
                                                )}
                                            </bdi>
                                        </span>
                                    </span>
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() =>
                                            ask({
                                                title: t('invitations.cancel'),
                                                text: invitation.email,
                                                action: t('invitations.cancel'),
                                                url: cancelInvitation.url(
                                                    invitation.id,
                                                ),
                                                method: 'delete',
                                                destructive: true,
                                            })
                                        }
                                    >
                                        {t('invitations.cancel')}
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    </Panel>
                )}
                <CountTabs
                    label={t('userApprovals.accountType')}
                    items={GROUPS.filter(
                        ([key]) =>
                            key === 'all' ||
                            groups[key] > 0 ||
                            filters.role === key,
                    ).map(([key, label]) => ({
                        key,
                        label: t(label),
                        count: groups[key],
                        href: index.url({
                            query: filterQuery({
                                ...filters,
                                role: key === 'all' ? '' : key,
                            }),
                        }),
                        active: (filters.role || 'all') === key,
                    }))}
                />
                <Filters
                    // The tab and the figures are links, so the boxes start again from the address.
                    key={`${filters.role} ${filters.status}`}
                    url={index.url()}
                    values={filters}
                    search={t('users.searchAny')}
                    fields={[
                        {
                            name: 'status',
                            label: t('dash.status'),
                            options: STANDINGS.map((value) => ({
                                value,
                                label: t(`users.standing.${value}`),
                            })),
                        },
                    ]}
                />
                {users.data.length === 0 ? (
                    <NobodyHere
                        icon={filtered ? SearchX : UsersRound}
                        title={t('users.noUsersInThisGroup')}
                        text={t(
                            filtered
                                ? 'users.tryOtherFilter'
                                : 'users.nobodyYet',
                        )}
                    >
                        {filtered ? (
                            <Button asChild variant="outline">
                                <Link href={index.url()}>
                                    {t('applications.reset')}
                                </Link>
                            </Button>
                        ) : (
                            canCreate && (
                                <Button onClick={() => setEditing('new')}>
                                    <UserPlus aria-hidden="true" />
                                    {t('users.createUser')}
                                </Button>
                            )
                        )}
                    </NobodyHere>
                ) : (
                    <Table
                        label={t('nav.users')}
                        rows={users.data}
                        corner
                        columns={[
                            {
                                label: t('studentProfile.name'),
                                main: true,
                                cell: (user) => <Who user={user} />,
                            },
                            {
                                label: t('invitations.role'),
                                cell: (user) => <RoleChip role={user.role} />,
                            },
                            {
                                label: t('mobile.phone'),
                                cell: (user) => <Phone number={user.phone} />,
                            },
                            {
                                label: t('users.since'),
                                cell: (user) => (
                                    <span className="whitespace-nowrap">
                                        {formatDate(user.created_at, locale)}
                                    </span>
                                ),
                            },
                            {
                                label: t('dash.status'),
                                cell: (user) => (
                                    <State user={user} review={review} />
                                ),
                            },
                        ]}
                        actions={actions}
                    />
                )}
                <Pager links={users.links} />
            </AdminPageContent>
            {editing && (
                <AccountForm
                    user={editing === 'new' ? null : editing}
                    everyRole={canEditAccounts}
                    onClose={() => setEditing(null)}
                    onMade={setMade}
                />
            )}
            {made && (
                <NewLoginDialog
                    made={made}
                    canManage={canEditAccounts}
                    onClose={() => setMade(null)}
                />
            )}
            {stopping && (
                <StopAccess user={stopping} onClose={() => setStopping(null)} />
            )}
            {review.dialogs}
            {dialog}
        </>
    );
}

function Who({ user }: { user: UserRow }) {
    const { t } = useI18n();

    return (
        <Identity
            name={{ text: user.name }}
            avatar={user.avatar}
            beside={
                user.is_self && <Pill tone="info">{t('messages.you')}</Pill>
            }
        >
            <p className="text-xs font-normal break-all text-muted-foreground">
                <bdi dir="ltr">{user.email}</bdi>
            </p>
            {user.is_protected && (
                <p className="mt-0.5 text-xs font-normal text-muted-foreground">
                    {t('users.protectedAccount')}
                </p>
            )}
        </Identity>
    );
}

function Phone({ number }: { number: string | null }) {
    if (!number) return '—';

    return (
        <a
            href={`tel:${number.replace(/[^+\d]/g, '')}`}
            className="whitespace-nowrap underline-offset-4 hover:text-brand-ink hover:underline"
        >
            <bdi dir="ltr">{number}</bdi>
        </a>
    );
}

/** How the account stands, and why; somebody who waits is answered right here. */
function State({
    user,
    review,
}: {
    user: UserRow;
    review: ReturnType<typeof useReview>;
}) {
    const { t } = useI18n();

    return (
        <div className="grid justify-items-start gap-2">
            <AccountStatus status={standingOf(user)} />
            {user.stop_reason && (
                <p className="max-w-56 text-xs break-words text-muted-foreground">
                    <bdi>{user.stop_reason}</bdi>
                </p>
            )}
            {user.can_review && (
                <div className="flex flex-wrap gap-2">
                    <Button size="sm" onClick={() => review.approve(user)}>
                        {t('leave.approve')}
                    </Button>
                    <Button
                        size="sm"
                        variant="outline"
                        onClick={() => review.reject(user)}
                    >
                        {t('common.reject')}
                    </Button>
                </div>
            )}
        </div>
    );
}

function StopAccess({ user, onClose }: { user: UserRow; onClose: () => void }) {
    const { t } = useI18n();
    const errors = useErrors();
    const forgetErrors = useForgetErrors();
    const { processing, options } = useSave();
    const close = () => {
        forgetErrors();
        onClose();
    };

    return (
        <ReasonDialog
            open
            title={t('users.stopAccess')}
            description={t('users.stopAccessText', {
                name: isolate(user.name),
            })}
            confirmLabel={t('users.stopAccess')}
            error={errors.reason ?? errors.action ?? errors.refused}
            processing={processing}
            onClose={close}
            onConfirm={(reason) =>
                router.patch(
                    access.url(user.id),
                    { action: 'stop', reason },
                    options(close),
                )
            }
        />
    );
}

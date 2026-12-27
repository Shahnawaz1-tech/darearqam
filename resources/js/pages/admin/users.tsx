import { Head, router } from '@inertiajs/react';
import {
    Ban,
    ClipboardPen,
    History,
    Pencil,
    RotateCcw,
    Trash2,
    UserPlus,
} from 'lucide-react';
import { useState } from 'react';
import { filterQuery, Filters } from '@/components/academics/filters';
import { useQuestion } from '@/components/academics/form';
import { RowMenu } from '@/components/academics/row-menu';
import { ViewTabs } from '@/components/academics/view-tabs';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import { AccountStatus, useReview } from '@/components/admin/user-parts';
import {
    EmptyCard,
    Field,
    FormButtons,
    Pager,
    useSave,
    type Paginated,
} from '@/components/classwork/shared';
import { ReasonDialog } from '@/components/exams/reason-dialog';
import { formatDate, inputClass } from '@/components/exams/shared';
import {
    FormDialog,
    useErrors,
    useForgetErrors,
} from '@/components/finance/dialogs';
import { Panel, Pill, Stat, Stats, Table } from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import { useStatusWords } from '@/lib/status-words';
import { destroy as cancelInvitation } from '@/routes/admin/invitations';
import { show as registration } from '@/routes/admin/user-approvals';
import { access, destroy, index, store, update } from '@/routes/admin/users';

type UserRow = {
    id: number;
    name: string;
    email: string;
    phone: string | null;
    role: string | null;
    status: string;
    is_active: boolean;
    is_member: boolean;
    access_stopped: boolean;
    has_registration: boolean;
    is_privileged: boolean;
    is_self: boolean;
    is_protected: boolean;
    is_shared: boolean;
    /** This reader may stop or remove the account. */
    can_remove: boolean;
    created_at: string | null;
    admission_student_id: number | null;
};

const GROUPS: [string, TranslationKey][] = [
    ['all', 'users.allUsers'],
    ['student', 'offline.students'],
    ['staff', 'users.teachersStaff'],
    ['parent', 'mobile.parents'],
    ['accountant', 'users.accountants'],
    ['computer_operator', 'users.computerOperators'],
    ['management', 'users.management'],
];

const ROLES: [string, TranslationKey][] = [
    ['student', 'role.student'],
    ['parent', 'role.parent'],
    ['staff', 'invitations.roles.staff'],
    ['member', 'common.member'],
    ['accountant', 'role.accountant'],
    ['computer_operator', 'invitations.roles.computer_operator'],
];

type Props = {
    users: Paginated<UserRow>;
    /** An empty word when a filter is not used. */
    filters: { search: string; role: string; status: string };
    /** How many of the whole list are in each tab, after the search. */
    groups: Record<string, number>;
    counts: Record<
        'total' | 'pending' | 'approved' | 'rejected' | 'suspended',
        number
    >;
    canManageAdmissions: boolean;
    canEditAccounts: boolean;
    registrationLink: string | null;
    invitations: {
        id: number;
        email: string;
        role: string;
        expires_at: string;
    }[];
};

export default function UsersPage({
    users,
    filters,
    groups,
    counts,
    canManageAdmissions,
    canEditAccounts,
    registrationLink,
    invitations,
}: Props) {
    const { t, n, locale } = useI18n();
    const word = useStatusWords();
    const review = useReview();
    const { ask, dialog } = useQuestion();
    const [editing, setEditing] = useState<UserRow | 'new' | null>(null);
    const [stopping, setStopping] = useState<UserRow | null>(null);

    const menu = (user: UserRow) => {
        const mine = canEditAccounts && !user.is_protected;

        return (
            <RowMenu
                name={user.name}
                items={[
                    canManageAdmissions &&
                        user.admission_student_id !== null && {
                            label: t('users.admissionPending'),
                            icon: ClipboardPen,
                            href: `/admin/admission?student_id=${user.admission_student_id}`,
                        },
                    mine && {
                        label: t('admission.form.edit'),
                        icon: Pencil,
                        onSelect: () => setEditing(user),
                    },
                    user.has_registration && {
                        label: t('users.history'),
                        icon: History,
                        href: registration.url(user.id),
                    },
                    user.can_remove &&
                        user.is_member &&
                        (user.access_stopped
                            ? {
                                  label: t('users.restoreAccess'),
                                  icon: RotateCcw,
                                  onSelect: () =>
                                      ask({
                                          title: t('users.restoreAccess'),
                                          text: t('users.restoreAccessText', {
                                              name: user.name,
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
                                    name: user.name,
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
        );
    };

    return (
        <>
            <Head title={t('nav.users')} />
            <AdminPageContent>
                <AdminPageHeader
                    title={t('nav.users')}
                    description={t('users.manageSchoolAccountsAndRegistration')}
                    actions={
                        <Button onClick={() => setEditing('new')}>
                            <UserPlus aria-hidden="true" />
                            {t('users.createUser')}
                        </Button>
                    }
                />
                {!canEditAccounts && (
                    <p className="text-sm text-muted-foreground">
                        {t('users.adminOnlyChanges')}
                    </p>
                )}
                <Stats>
                    <Stat label={t('dash.total')} value={n(counts.total)} />
                    {(['pending', 'approved', 'suspended'] as const).map(
                        (status) => (
                            <Stat
                                key={status}
                                label={word(status)}
                                value={n(counts[status])}
                            />
                        ),
                    )}
                </Stats>
                {registrationLink && (
                    <p className="text-sm break-words text-muted-foreground">
                        {t('users.registrationLink')}{' '}
                        <bdi
                            dir="ltr"
                            className="break-all text-foreground select-all"
                        >
                            {registrationLink}
                        </bdi>
                    </p>
                )}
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
                <ViewTabs
                    label={t('userApprovals.accountType')}
                    items={GROUPS.filter(
                        ([key]) =>
                            key === 'all' ||
                            groups[key] > 0 ||
                            filters.role === key,
                    ).map(([key, label]) => ({
                        key,
                        label: `${t(label)} (${n(groups[key])})`,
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
                    // The tab is part of the address, not a filter of its own.
                    key={filters.role}
                    url={index.url()}
                    values={filters}
                    search={t('users.searchAny')}
                    fields={[
                        {
                            name: 'status',
                            label: t('dash.status'),
                            options: (
                                [
                                    'pending',
                                    'approved',
                                    'rejected',
                                    'suspended',
                                ] as const
                            ).map((value) => ({ value, label: word(value) })),
                        },
                    ]}
                />
                {users.data.length === 0 ? (
                    <EmptyCard>
                        {t('users.noUsersInThisGroup')}{' '}
                        {t('users.tryADifferentFilterOr')}
                    </EmptyCard>
                ) : (
                    <Table
                        label={t('nav.users')}
                        rows={users.data}
                        corner
                        faded={(user) => user.access_stopped}
                        columns={[
                            {
                                label: t('studentProfile.name'),
                                main: true,
                                cell: (user) => <Who user={user} />,
                            },
                            {
                                label: t('invitations.role'),
                                cell: (user) => word(user.role) || '—',
                            },
                            {
                                label: t('mobile.phone'),
                                cell: (user) => (
                                    <bdi dir="ltr">{user.phone || '—'}</bdi>
                                ),
                            },
                            {
                                label: t('users.since'),
                                cell: (user) =>
                                    formatDate(user.created_at, locale),
                            },
                            {
                                label: t('dash.status'),
                                cell: (user) => (
                                    <State
                                        user={user}
                                        review={review}
                                        canEdit={canEditAccounts}
                                    />
                                ),
                            },
                        ]}
                        actions={menu}
                    />
                )}
                <Pager links={users.links} />
            </AdminPageContent>
            {editing && (
                <AccountForm
                    user={editing === 'new' ? null : editing}
                    everyRole={canEditAccounts}
                    onClose={() => setEditing(null)}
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
        <div className="min-w-0">
            <p className="flex flex-wrap items-center gap-x-2 font-medium">
                <bdi className="break-words">{user.name}</bdi>
                {user.is_self && (
                    <Pill tone="info">{t('messages.you')}</Pill>
                )}
            </p>
            <bdi
                dir="ltr"
                className="block text-start text-xs font-normal break-all text-muted-foreground"
            >
                {user.email}
            </bdi>
            {user.is_protected && (
                <p className="mt-0.5 text-xs font-normal text-muted-foreground">
                    {t('users.protectedAccount')}
                </p>
            )}
        </div>
    );
}

/** How the account stands; somebody who waits is answered right here. */
function State({
    user,
    review,
    canEdit,
}: {
    user: UserRow;
    review: ReturnType<typeof useReview>;
    canEdit: boolean;
}) {
    const { t } = useI18n();
    if (user.access_stopped) {
        return <Pill tone="quiet">{t('users.accessStopped')}</Pill>;
    }
    const waiting =
        user.status === 'pending' &&
        user.has_registration &&
        !user.is_protected &&
        !user.is_self &&
        (canEdit || user.role === 'student' || user.role === 'parent');

    return (
        <div className="grid justify-items-start gap-2">
            <AccountStatus
                status={
                    user.status === 'approved' && !user.is_active
                        ? 'inactive'
                        : user.status
                }
            />
            {waiting && (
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

/** A new account, or the details of one that is there. */
function AccountForm({
    user,
    everyRole,
    onClose,
}: {
    user: UserRow | null;
    /** A teacher makes accounts for students and parents only. */
    everyRole: boolean;
    onClose: () => void;
}) {
    const { t } = useI18n();
    const errors = useErrors();
    const forgetErrors = useForgetErrors();
    const { processing, options } = useSave();
    const [form, setForm] = useState({
        name: user?.name ?? '',
        email: user?.email ?? '',
        phone: user?.phone ?? '',
        role: user ? (user.role ?? 'member') : '',
        password: '',
        password_confirmation: '',
    });
    const set = (change: Partial<typeof form>) =>
        setForm((now) => ({ ...now, ...change }));
    const close = () => {
        forgetErrors();
        onClose();
    };
    // Nobody changes their own role, and the one of an admin is not changed here.
    const fixedRole = user !== null && (user.is_privileged || user.is_self);
    const roles = ROLES.filter(
        ([value]) => everyRole || value === 'student' || value === 'parent',
    );

    function submit() {
        if (user === null) {
            router.post(store.url(), form, options(close));

            return;
        }
        const { name, email, phone, role } = form;
        router.patch(
            update.url(user.id),
            fixedRole
                ? { name, email, phone }
                : { name, email, phone, role },
            options(close),
        );
    }

    return (
        <FormDialog
            title={
                user
                    ? t('common.editName', { name: user.name })
                    : t('users.createAUserAccount')
            }
            text={t(
                user
                    ? 'users.updateAccountDetailsForThis'
                    : 'users.createsAnApprovedAccountThe',
            )}
            onClose={close}
            onSubmit={submit}
        >
            <div className="grid gap-4 sm:grid-cols-2">
                <Field
                    label={t('madrasa.fullName')}
                    error={errors.name}
                    hint={user?.is_shared ? t('users.sharedAccount') : undefined}
                    needed
                >
                    <input
                        className={inputClass}
                        required
                        maxLength={255}
                        readOnly={user?.is_shared}
                        value={form.name}
                        onChange={(event) => set({ name: event.target.value })}
                    />
                </Field>
                <Field
                    label={t('common.email')}
                    error={errors.email}
                    hint={user ? t('users.emailOwnerOnly') : undefined}
                    needed
                >
                    <input
                        type="email"
                        dir="ltr"
                        className={inputClass}
                        required
                        maxLength={255}
                        readOnly={user !== null}
                        value={form.email}
                        onChange={(event) => set({ email: event.target.value })}
                    />
                </Field>
                <Field label={t('mobile.phone')} error={errors.phone}>
                    <input
                        type="tel"
                        dir="ltr"
                        className={inputClass}
                        maxLength={32}
                        readOnly={user?.is_shared}
                        value={form.phone}
                        onChange={(event) => set({ phone: event.target.value })}
                    />
                </Field>
                {fixedRole ? null : (
                    <Field
                        label={t('users.accountRole')}
                        error={errors.role}
                        needed
                    >
                        <select
                            className={inputClass}
                            required
                            value={form.role}
                            onChange={(event) =>
                                set({ role: event.target.value })
                            }
                        >
                            <option value="" disabled>
                                {t('users.chooseARole')}
                            </option>
                            {roles.map(([value, label]) => (
                                <option key={value} value={value}>
                                    {t(label)}
                                </option>
                            ))}
                        </select>
                    </Field>
                )}
                {user === null && (
                    <>
                        <Field
                            label={t('users.temporaryPassword')}
                            error={errors.password}
                            needed
                        >
                            <input
                                type="password"
                                dir="ltr"
                                autoComplete="new-password"
                                className={inputClass}
                                required
                                value={form.password}
                                onChange={(event) =>
                                    set({ password: event.target.value })
                                }
                            />
                        </Field>
                        <Field label={t('users.confirmPassword')} needed>
                            <input
                                type="password"
                                dir="ltr"
                                autoComplete="new-password"
                                className={inputClass}
                                required
                                value={form.password_confirmation}
                                onChange={(event) =>
                                    set({
                                        password_confirmation:
                                            event.target.value,
                                    })
                                }
                            />
                        </Field>
                    </>
                )}
            </div>
            <FormButtons
                label={t(user ? 'platform.site.save' : 'users.createUser')}
                processing={processing}
                onCancel={close}
            />
        </FormDialog>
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
            description={t('users.stopAccessText', { name: user.name })}
            confirmLabel={t('users.stopAccess')}
            error={errors.reason}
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

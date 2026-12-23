import { Form, Head, Link, router } from '@inertiajs/react';
import { useSave } from '@/components/classwork/shared';
import { ReasonDialog } from '@/components/exams/reason-dialog';
import { access } from '@/routes/admin/users';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    BookUser,
    Check,
    Clock3,
    GraduationCap,
    History,
    Pencil,
    ShieldCheck,
    Trash2,
    UserCheck,
    UserCog,
    UserPlus,
    UserRound,
    Users,
    X,
} from 'lucide-react';

// ─── Types ────────────────────────────────────────────────────────────────────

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
    created_at: string | null;
    admission_student_id: number | null;
};

type PendingInvitation = {
    id: number;
    email: string;
    role: string;
    expires_at: string;
};

type Props = {
    invitations: PendingInvitation[];
    users: {
        data: UserRow[];
        links: { url: string | null; label: string; active: boolean }[];
    };
    filters: { search?: string; role?: string; status?: string };
    counts: {
        total: number;
        pending: number;
        approved: number;
        rejected: number;
        suspended: number;
    };
    canManageAdmissions: boolean;
    canEditAccounts: boolean;
    registrationLink: string | null;
};

// ─── Constants ────────────────────────────────────────────────────────────────

const roles: [string, string][] = [
    ['member', 'Member'],
    ['staff', 'Teacher / Staff'],
    ['student', 'Student'],
    ['parent', 'Parent'],
    ['accountant', 'Accountant'],
    ['computer_operator', 'Computer Operator'],
];

/** Groups shown as tabs, with their display info */
const roleGroups: {
    key: string;
    label: string;
    roles: string[];
    icon: React.ElementType;
    color: string;
    iconBg: string;
}[] = [
    {
        key: 'all',
        label: 'All Users',
        roles: [],
        icon: Users,
        color: 'text-brand-ink',
        iconBg: 'bg-brand/10',
    },
    {
        key: 'student',
        label: 'Students',
        roles: ['student'],
        icon: GraduationCap,
        color: 'text-sky-700 dark:text-sky-400',
        iconBg: 'bg-sky-100 dark:bg-sky-900/40',
    },
    {
        key: 'staff',
        label: 'Teachers & Staff',
        roles: ['staff', 'member'],
        icon: BookUser,
        color: 'text-violet-700 dark:text-violet-400',
        iconBg: 'bg-violet-100 dark:bg-violet-900/40',
    },
    {
        key: 'parent',
        label: 'Parents',
        roles: ['parent'],
        icon: UserCheck,
        color: 'text-emerald-700 dark:text-emerald-400',
        iconBg: 'bg-emerald-100 dark:bg-emerald-900/40',
    },
    {
        key: 'accountant',
        label: 'Accountants',
        roles: ['accountant'],
        icon: UserCog,
        color: 'text-amber-700 dark:text-amber-400',
        iconBg: 'bg-amber-100 dark:bg-amber-900/40',
    },
    {
        key: 'computer_operator',
        label: 'Computer Operators',
        roles: ['computer_operator'],
        icon: UserCog,
        color: 'text-cyan-700 dark:text-cyan-400',
        iconBg: 'bg-cyan-100 dark:bg-cyan-900/40',
    },
];

const statusStyle: Record<string, string> = {
    pending: 'bg-warning-soft text-warning-ink',
    approved: 'bg-success-soft text-success-ink',
    rejected: 'bg-danger-soft text-danger-ink',
    suspended: 'bg-subtle text-foreground-tertiary',
    inactive: 'bg-subtle text-foreground-tertiary',
};

const roleStyle: Record<string, string> = {
    student: 'bg-sky-100 text-sky-800 dark:bg-sky-900/40 dark:text-sky-300',
    staff: 'bg-violet-100 text-violet-800 dark:bg-violet-900/40 dark:text-violet-300',
    member: 'bg-violet-100 text-violet-800 dark:bg-violet-900/40 dark:text-violet-300',
    parent: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300',
    accountant:
        'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300',
    computer_operator:
        'bg-cyan-100 text-cyan-800 dark:bg-cyan-900/40 dark:text-cyan-300',
    admin: 'bg-rose-100 text-rose-800 dark:bg-rose-900/40 dark:text-rose-300',
    owner: 'bg-rose-100 text-rose-800 dark:bg-rose-900/40 dark:text-rose-300',
    branch_admin:
        'bg-rose-100 text-rose-800 dark:bg-rose-900/40 dark:text-rose-300',
};

const roleLabel: Record<string, string> = {
    student: 'Student',
    staff: 'Teacher',
    member: 'Staff',
    parent: 'Parent',
    accountant: 'Accountant',
    computer_operator: 'Computer Operator',
    admin: 'Admin',
    owner: 'Owner',
    branch_admin: 'Branch Admin',
};

function initials(name: string) {
    return name
        .split(' ')
        .map((n) => n[0])
        .slice(0, 2)
        .join('')
        .toUpperCase();
}

function shortDate(iso: string | null) {
    if (!iso) return '—';
    return new Date(iso).toLocaleDateString('en-GB', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
    });
}

// ─── Main Page ────────────────────────────────────────────────────────────────

export default function UsersPage({
    users,
    filters,
    counts,
    canManageAdmissions,
    canEditAccounts,
    invitations,
    registrationLink,
}: Props) {
    const [createOpen, setCreateOpen] = useState(false);
    const [activeGroup, setActiveGroup] = useState('all');
    const { t } = useTranslation();

    // Client-side group filter on current page data
    const group =
        roleGroups.find((g) => g.key === activeGroup) ?? roleGroups[0];
    const visibleUsers =
        group.roles.length === 0
            ? users.data
            : users.data.filter((u) => group.roles.includes(u.role ?? ''));

    // Per-group counts from current page
    const groupCounts = Object.fromEntries(
        roleGroups.map((g) => [
            g.key,
            g.roles.length === 0
                ? users.data.length
                : users.data.filter((u) => g.roles.includes(u.role ?? ''))
                      .length,
        ]),
    );

    return (
        <>
            <Head title="Users" />
            <main className="min-h-[calc(100svh-62px)] space-y-6 bg-page p-4 sm:p-6 lg:p-7">
                {/* ── Page header ── */}
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="text-xl font-semibold text-brand-ink sm:text-2xl">
                            Users
                        </h1>
                        <p className="mt-0.5 text-sm text-muted-foreground">
                            Manage school accounts and registration requests.
                        </p>
                        {!canEditAccounts && (
                            <p className="mt-1 text-sm text-muted-foreground">
                                {t('users.adminOnlyChanges')}
                            </p>
                        )}
                        {registrationLink && (
                            <p className="mt-1 text-sm break-words text-muted-foreground">
                                {t('users.registrationLink')}{' '}
                                <bdi
                                    dir="ltr"
                                    className="text-foreground select-all"
                                >
                                    {registrationLink}
                                </bdi>
                            </p>
                        )}
                    </div>
                    <button
                        type="button"
                        onClick={() => setCreateOpen(true)}
                        className="inline-flex items-center gap-2 rounded-xl bg-brand px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                    >
                        <UserPlus className="size-4" aria-hidden="true" />
                        Create user
                    </button>
                </div>

                {/* ── Summary stat cards ── */}
                <section
                    aria-label="User totals"
                    className="grid grid-cols-2 gap-3 sm:grid-cols-5"
                >
                    {(
                        [
                            ['Total', counts.total, 'text-brand-ink'],
                            ['Pending', counts.pending, 'text-warning-ink'],
                            ['Approved', counts.approved, 'text-success-ink'],
                            ['Rejected', counts.rejected, 'text-danger-ink'],
                            [
                                'Suspended',
                                counts.suspended,
                                'text-foreground-tertiary',
                            ],
                        ] as const
                    ).map(([label, value, color]) => (
                        <div
                            key={label}
                            className="rounded-2xl border border-border bg-card p-4 shadow-xs"
                        >
                            <p className="text-xs font-medium text-muted-foreground">
                                {label}
                            </p>
                            <p className={`mt-1 text-2xl font-bold ${color}`}>
                                {value ?? 0}
                            </p>
                        </div>
                    ))}
                </section>

                {invitations.length > 0 && (
                    <section className="rounded-2xl border border-border bg-card p-4 shadow-xs">
                        <h2 className="text-sm font-semibold text-brand-ink">
                            {t('invitations.pendingTitle')}
                        </h2>
                        <ul className="mt-2 divide-y divide-border-subtle">
                            {invitations.map((invitation) => (
                                <li
                                    key={invitation.id}
                                    className="flex flex-wrap items-center justify-between gap-2 py-2 text-sm"
                                >
                                    <span className="min-w-0 break-all">
                                        <bdi>{invitation.email}</bdi>
                                        <span className="text-muted-foreground">
                                            {' · '}
                                            {t(
                                                `invitations.roles.${invitation.role}`,
                                            )}
                                            {' · '}
                                            {t('invitations.expires')}:{' '}
                                            <bdi>{invitation.expires_at}</bdi>
                                        </span>
                                    </span>
                                    <Form
                                        action={`/admin/invitations/${invitation.id}`}
                                        method="delete"
                                    >
                                        <button className="h-9 rounded-lg border border-danger-border px-3 text-xs font-semibold text-danger-ink hover:bg-danger-soft">
                                            {t('invitations.cancel')}
                                        </button>
                                    </Form>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                {/* ── Filter bar ── */}
                <Form
                    action="/admin/users"
                    method="get"
                    className="flex flex-wrap gap-3 rounded-2xl border border-border bg-card p-4 shadow-xs"
                >
                    <input
                        name="search"
                        defaultValue={filters.search}
                        placeholder="Search name or email…"
                        aria-label="Search name or email"
                        className="h-9 min-w-48 flex-1 rounded-lg border border-input bg-background px-3 text-sm focus:ring-2 focus:ring-brand/40 focus:outline-none"
                    />
                    <select
                        name="role"
                        defaultValue={filters.role ?? ''}
                        aria-label="Filter by role"
                        className="h-9 rounded-lg border border-input bg-background px-3 text-sm"
                    >
                        <option value="">All roles</option>
                        {roles.map(([value, label]) => (
                            <option key={value} value={value}>
                                {label}
                            </option>
                        ))}
                    </select>
                    <select
                        name="status"
                        defaultValue={filters.status ?? ''}
                        aria-label="Filter by status"
                        className="h-9 rounded-lg border border-input bg-background px-3 text-sm"
                    >
                        <option value="">All statuses</option>
                        {['pending', 'approved', 'rejected', 'suspended'].map(
                            (s) => (
                                <option key={s} value={s}>
                                    {s.charAt(0).toUpperCase() + s.slice(1)}
                                </option>
                            ),
                        )}
                    </select>
                    <button
                        type="submit"
                        className="h-9 rounded-lg bg-brand px-4 text-sm font-semibold text-white transition hover:bg-brand-hover"
                    >
                        Search
                    </button>
                </Form>

                {/* ── Role group tabs ── */}
                <div className="flex flex-wrap gap-2">
                    {roleGroups.map((g) => {
                        const Icon = g.icon;
                        const active = activeGroup === g.key;
                        return (
                            <button
                                key={g.key}
                                type="button"
                                onClick={() => setActiveGroup(g.key)}
                                className={`inline-flex items-center gap-2 rounded-xl border px-3.5 py-2 text-sm font-semibold transition-all ${
                                    active
                                        ? 'border-brand bg-brand text-white shadow-sm'
                                        : 'border-border bg-card text-muted-foreground hover:border-brand/40 hover:text-foreground'
                                }`}
                            >
                                <Icon className="size-4" aria-hidden="true" />
                                {g.label}
                                <span
                                    className={`rounded-full px-1.5 py-0.5 text-xs font-bold ${
                                        active
                                            ? 'bg-white/20 text-white'
                                            : 'bg-muted text-muted-foreground'
                                    }`}
                                >
                                    {groupCounts[g.key]}
                                </span>
                            </button>
                        );
                    })}
                </div>

                {/* ── User cards list ── */}
                <div className="overflow-hidden rounded-2xl border border-border/80 bg-card shadow-[0_2px_12px_rgba(15,23,42,0.03)]">
                    {/* Table header */}
                    <div className="border-b border-border-subtle px-5 py-3.5">
                        <h2 className="text-sm font-semibold text-brand-ink">
                            {group.label}
                        </h2>
                        <p className="text-xs text-muted-foreground">
                            {visibleUsers.length === 0
                                ? 'No users in this group'
                                : `${visibleUsers.length} user${visibleUsers.length !== 1 ? 's' : ''} on this page`}
                        </p>
                    </div>

                    {visibleUsers.length === 0 ? (
                        <div className="flex flex-col items-center gap-3 px-5 py-14 text-center">
                            <span
                                className={`flex size-14 items-center justify-center rounded-2xl ${group.iconBg}`}
                            >
                                {(() => {
                                    const Icon = group.icon;
                                    return (
                                        <Icon
                                            className={`size-7 ${group.color}`}
                                            aria-hidden="true"
                                        />
                                    );
                                })()}
                            </span>
                            <p className="font-semibold text-foreground">
                                No {group.label.toLowerCase()} found
                            </p>
                            <p className="text-sm text-muted-foreground">
                                Try a different filter or create a new user.
                            </p>
                        </div>
                    ) : (
                        <div className="divide-y divide-border-subtle">
                            {visibleUsers.map((user) => (
                                <UserCard
                                    key={user.id}
                                    user={user}
                                    canManageAdmissions={canManageAdmissions}
                                    canEditAccounts={canEditAccounts}
                                    t={t}
                                />
                            ))}
                        </div>
                    )}

                    {/* Pagination */}
                    {users.links.some((l) => l.url) && (
                        <nav
                            aria-label="User pages"
                            className="flex flex-wrap items-center gap-2 border-t border-border-subtle px-5 py-3.5"
                        >
                            {users.links.map((link, i) => (
                                <Link
                                    key={i}
                                    href={link.url ?? '#'}
                                    aria-current={
                                        link.active ? 'page' : undefined
                                    }
                                    className={`rounded-lg border px-3 py-1.5 text-sm font-medium transition ${
                                        link.active
                                            ? 'border-brand bg-brand text-white'
                                            : 'border-border bg-card text-muted-foreground hover:bg-muted'
                                    } ${!link.url ? 'pointer-events-none opacity-40' : ''}`}
                                    dangerouslySetInnerHTML={{
                                        __html: link.label,
                                    }}
                                />
                            ))}
                        </nav>
                    )}
                </div>
            </main>

            {/* ── Create user dialog ── */}
            <Dialog open={createOpen} onOpenChange={setCreateOpen}>
                <DialogContent className="max-h-[calc(100svh-2rem)] gap-0 overflow-y-auto rounded-2xl border-border bg-card p-0 sm:max-w-2xl">
                    <DialogHeader className="border-b border-border px-6 py-5 text-left">
                        <div className="flex items-center gap-3">
                            <span className="flex size-10 items-center justify-center rounded-xl bg-brand/10">
                                <UserPlus
                                    className="size-5 text-brand-ink"
                                    aria-hidden="true"
                                />
                            </span>
                            <div>
                                <DialogTitle>Create a user account</DialogTitle>
                                <DialogDescription className="mt-0.5">
                                    Creates an approved account. The user
                                    changes their temporary password after first
                                    sign-in.
                                </DialogDescription>
                            </div>
                        </div>
                    </DialogHeader>
                    <Form
                        action="/admin/users"
                        method="post"
                        resetOnSuccess
                        onSuccess={() => setCreateOpen(false)}
                        className="grid gap-4 p-6 sm:grid-cols-2"
                    >
                        {({ errors, processing }) => (
                            <>
                                <Field
                                    name="name"
                                    label="Full name"
                                    error={errors.name}
                                    required
                                />
                                <Field
                                    name="email"
                                    label="Email"
                                    type="email"
                                    error={errors.email}
                                    required
                                />
                                <Field
                                    name="phone"
                                    label="Phone"
                                    error={errors.phone}
                                />
                                <label className="block text-sm font-medium text-foreground">
                                    Account role
                                    <select
                                        name="role"
                                        required
                                        defaultValue=""
                                        className="mt-1.5 h-11 w-full rounded-lg border border-input bg-background px-3 text-sm"
                                    >
                                        <option value="" disabled>
                                            Choose a role
                                        </option>
                                        {roles
                                            .filter(
                                                ([value]) =>
                                                    canEditAccounts ||
                                                    value === 'student' ||
                                                    value === 'parent',
                                            )
                                            .map(([value, label]) => (
                                                <option
                                                    key={value}
                                                    value={value}
                                                >
                                                    {label}
                                                </option>
                                            ))}
                                    </select>
                                    {errors.role && (
                                        <ErrorText>{errors.role}</ErrorText>
                                    )}
                                </label>
                                <Field
                                    name="password"
                                    label="Temporary password"
                                    type="password"
                                    error={errors.password}
                                    required
                                />
                                <Field
                                    name="password_confirmation"
                                    label="Confirm password"
                                    type="password"
                                    required
                                />
                                <DialogFooter className="gap-2 border-t border-border pt-4 sm:col-span-2 sm:flex-row sm:justify-end">
                                    <DialogClose asChild>
                                        <button
                                            type="button"
                                            className="h-11 rounded-xl border border-border px-5 text-sm font-semibold transition hover:bg-muted"
                                        >
                                            Cancel
                                        </button>
                                    </DialogClose>
                                    <button
                                        disabled={processing}
                                        className="h-11 rounded-xl bg-brand px-5 text-sm font-semibold text-white transition hover:bg-brand-hover disabled:opacity-60"
                                    >
                                        {processing
                                            ? 'Creating…'
                                            : 'Create user'}
                                    </button>
                                </DialogFooter>
                            </>
                        )}
                    </Form>
                </DialogContent>
            </Dialog>
        </>
    );
}

// ─── User Card Row ─────────────────────────────────────────────────────────────

function UserCard({
    user,
    canManageAdmissions,
    canEditAccounts,
    t,
}: {
    user: UserRow;
    canManageAdmissions: boolean;
    canEditAccounts: boolean;
    t: (key: string) => string;
}) {
    const [editOpen, setEditOpen] = useState(false);
    const status =
        user.access_stopped || !user.is_active && user.status === 'approved'
            ? 'inactive'
            : user.status;
    const roleBadgeClass =
        roleStyle[user.role ?? ''] ?? 'bg-muted text-muted-foreground';

    return (
        <div className="flex flex-wrap items-start gap-4 px-5 py-4 transition-colors hover:bg-muted/40 sm:flex-nowrap">
            {/* Avatar */}
            <div className="shrink-0">
                <span className="flex size-10 items-center justify-center rounded-full bg-gradient-to-br from-brand to-brand-hover text-sm font-bold text-white shadow-sm">
                    {initials(user.name)}
                </span>
            </div>

            {/* Main info */}
            <div className="min-w-0 flex-1 space-y-1">
                <div className="flex flex-wrap items-center gap-2">
                    <span className="leading-tight font-semibold text-foreground">
                        {user.name}
                    </span>
                    {user.role && (
                        <span
                            className={`rounded-full px-2 py-0.5 text-[11px] font-semibold ${roleBadgeClass}`}
                        >
                            {roleLabel[user.role] ?? user.role}
                        </span>
                    )}
                    {user.is_self && (
                        <span className="rounded-full bg-brand/10 px-2 py-0.5 text-[11px] font-semibold text-brand-ink">
                            You
                        </span>
                    )}
                </div>
                <p className="text-sm text-muted-foreground">{user.email}</p>
                <div className="flex flex-wrap items-center gap-3 pt-0.5">
                    {user.phone && (
                        <span className="text-xs text-muted-foreground">
                            {user.phone}
                        </span>
                    )}
                    <span className="text-xs text-muted-foreground">
                        Joined {shortDate(user.created_at)}
                    </span>
                </div>
            </div>

            {/* Status + membership */}
            <div className="flex shrink-0 flex-wrap items-center gap-2 sm:flex-col sm:items-end">
                <span
                    className={`inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold capitalize ${statusStyle[status] ?? 'bg-muted text-muted-foreground'}`}
                >
                    <span
                        className="size-1.5 rounded-full bg-current"
                        aria-hidden="true"
                    />
                    {status}
                </span>
                <span
                    className={`inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs font-medium ${
                        user.is_member
                            ? 'border-border bg-muted/50 text-foreground'
                            : 'border-info-border bg-info-soft text-info-ink'
                    }`}
                >
                    {user.is_member ? (
                        <ShieldCheck className="size-3.5" aria-hidden="true" />
                    ) : (
                        <Clock3 className="size-3.5" aria-hidden="true" />
                    )}
                    {user.is_member ? 'Member' : 'Registration'}
                </span>
            </div>

            {/* Actions */}
            <div className="flex shrink-0 flex-wrap items-center gap-1.5">
                {/* Pending admission link */}
                {canManageAdmissions && user.admission_student_id !== null && (
                    <Link
                        href={`/admin/admission?student_id=${user.admission_student_id}`}
                        className="inline-flex h-8 items-center gap-1.5 rounded-lg bg-sky-600 px-3 text-xs font-semibold text-white shadow-xs transition hover:bg-sky-700"
                    >
                        <UserRound className="size-3.5" aria-hidden="true" />
                        {t('users.admissionPending')}
                    </Link>
                )}

                {/* Edit button */}
                {canEditAccounts && !user.is_protected && (
                    <button
                        type="button"
                        onClick={() => setEditOpen(true)}
                        className="inline-flex h-8 items-center gap-1.5 rounded-lg border border-border bg-background px-3 text-xs font-semibold transition hover:bg-muted"
                    >
                        <Pencil className="size-3.5" aria-hidden="true" />
                        Edit
                    </button>
                )}

                {/* Approve / Reject for pending */}
                {user.status === 'pending' && (
                    <>
                        <Form
                            action={`/admin/user-approvals/${user.id}`}
                            method="patch"
                        >
                            <input
                                type="hidden"
                                name="action"
                                value="approve"
                            />
                            <button
                                aria-label={`Approve ${user.name}`}
                                className="inline-flex h-8 items-center gap-1.5 rounded-lg bg-success-soft px-3 text-xs font-semibold text-success-ink transition hover:bg-success-soft/80"
                            >
                                <Check
                                    className="size-3.5"
                                    aria-hidden="true"
                                />
                                Approve
                            </button>
                        </Form>
                        <RejectPopover userId={user.id} userName={user.name} />
                        <Link
                            href={`/admin/user-approvals/${user.id}`}
                            className="inline-flex h-8 items-center gap-1.5 rounded-lg px-2 text-xs font-semibold text-muted-foreground transition hover:bg-muted hover:text-foreground"
                        >
                            <UserRound
                                className="size-3.5"
                                aria-hidden="true"
                            />
                            View
                        </Link>
                    </>
                )}

                {/* History for approved registrations */}
                {user.status === 'approved' && user.has_registration && (
                    <Link
                        href={`/admin/user-approvals/${user.id}`}
                        className="inline-flex h-8 items-center gap-1.5 rounded-lg px-2 text-xs font-semibold text-muted-foreground transition hover:bg-muted hover:text-foreground"
                    >
                        <History className="size-3.5" aria-hidden="true" />
                        History
                    </Link>
                )}

                {canEditAccounts &&
                    user.is_member &&
                    !user.is_self &&
                    !user.is_protected && <AccessButton user={user} />}

                {/* Delete */}
                {!canEditAccounts ? null : user.is_protected ? (
                    <span className="inline-flex min-h-8 max-w-56 items-center px-2 text-xs text-muted-foreground">
                        {t('users.protectedAccount')}
                    </span>
                ) : !user.is_self ? (
                    <Form
                        action={`/admin/users/${user.id}`}
                        method="delete"
                        onSubmit={(e) => {
                            if (
                                !window.confirm(
                                    `Remove ${user.name} from this school?`,
                                )
                            )
                                e.preventDefault();
                        }}
                    >
                        <button
                            aria-label={`Delete ${user.name}`}
                            className="inline-flex h-8 items-center gap-1.5 rounded-lg border border-danger-border bg-background px-3 text-xs font-semibold text-danger-ink transition hover:bg-danger-soft"
                        >
                            <Trash2 className="size-3.5" aria-hidden="true" />
                            Remove
                        </button>
                    </Form>
                ) : (
                    <span className="inline-flex h-8 items-center px-2 text-xs text-muted-foreground">
                        Current account
                    </span>
                )}
            </div>

            {/* Edit dialog */}
            <Dialog open={editOpen} onOpenChange={setEditOpen}>
                <DialogContent className="rounded-2xl border-border bg-card p-0 sm:max-w-lg">
                    <DialogHeader className="border-b border-border px-6 py-5 text-left">
                        <DialogTitle>Edit {user.name}</DialogTitle>
                        <DialogDescription>
                            Update account details for this user.
                        </DialogDescription>
                    </DialogHeader>
                    <Form
                        action={`/admin/users/${user.id}`}
                        method="patch"
                        onSuccess={() => setEditOpen(false)}
                        className="grid gap-4 p-6 sm:grid-cols-2"
                    >
                        {({ errors, processing }) => (
                            <>
                                <Field
                                    name="name"
                                    label="Full name"
                                    defaultValue={user.name}
                                    error={errors.name}
                                    readOnly={user.is_shared}
                                    hint={
                                        user.is_shared
                                            ? t('users.sharedAccount')
                                            : undefined
                                    }
                                    required
                                />
                                <Field
                                    name="email"
                                    label="Email"
                                    type="email"
                                    defaultValue={user.email}
                                    error={errors.email}
                                    readOnly
                                    hint={t('users.emailOwnerOnly')}
                                    required
                                />
                                <Field
                                    name="phone"
                                    label="Phone"
                                    defaultValue={user.phone ?? ''}
                                    error={errors.phone}
                                    readOnly={user.is_shared}
                                />
                                {!user.is_privileged && (
                                    <label className="block text-sm font-medium text-foreground">
                                        Role
                                        <select
                                            name="role"
                                            defaultValue={user.role ?? 'member'}
                                            className="mt-1.5 h-11 w-full rounded-lg border border-input bg-background px-3 text-sm"
                                        >
                                            {roles.map(([value, label]) => (
                                                <option
                                                    key={value}
                                                    value={value}
                                                >
                                                    {label}
                                                </option>
                                            ))}
                                        </select>
                                        {errors.role && (
                                            <ErrorText>{errors.role}</ErrorText>
                                        )}
                                    </label>
                                )}
                                <DialogFooter className="gap-2 border-t border-border pt-4 sm:col-span-2 sm:flex-row sm:justify-end">
                                    <DialogClose asChild>
                                        <button
                                            type="button"
                                            className="h-10 rounded-xl border border-border px-5 text-sm font-semibold transition hover:bg-muted"
                                        >
                                            Cancel
                                        </button>
                                    </DialogClose>
                                    <button
                                        disabled={processing}
                                        className="h-10 rounded-xl bg-brand px-5 text-sm font-semibold text-white transition hover:bg-brand-hover disabled:opacity-60"
                                    >
                                        {processing
                                            ? 'Saving…'
                                            : 'Save changes'}
                                    </button>
                                </DialogFooter>
                            </>
                        )}
                    </Form>
                </DialogContent>
            </Dialog>
        </div>
    );
}

// ─── Stop or restore access to this madrasa ───────────────────────────────────

function AccessButton({ user }: { user: UserRow }) {
    const { t } = useTranslation();
    const { processing, options } = useSave();
    const [asking, setAsking] = useState(false);
    const [error, setError] = useState<string>();

    function send(action: 'stop' | 'restore', reason = '') {
        router.patch(
            access.url(user.id),
            { action, reason },
            {
                ...options(() => setAsking(false)),
                onError: (failed) => setError(failed.reason),
            },
        );
    }

    return (
        <>
            <button
                type="button"
                disabled={processing}
                onClick={() =>
                    user.access_stopped ? send('restore') : setAsking(true)
                }
                className="inline-flex h-8 items-center gap-1.5 rounded-lg border border-border bg-background px-3 text-xs font-semibold transition hover:bg-muted disabled:opacity-60"
            >
                {t(
                    user.access_stopped
                        ? 'users.restoreAccess'
                        : 'users.stopAccess',
                )}
            </button>
            {asking && (
                <ReasonDialog
                    open
                    title={t('users.stopAccess')}
                    description={t('users.stopAccessText', { name: user.name })}
                    confirmLabel={t('users.stopAccess')}
                    error={error}
                    processing={processing}
                    onClose={() => setAsking(false)}
                    onConfirm={(reason) => send('stop', reason)}
                />
            )}
        </>
    );
}

// ─── Reject Popover ───────────────────────────────────────────────────────────

function RejectPopover({
    userId,
    userName,
}: {
    userId: number;
    userName: string;
}) {
    const [open, setOpen] = useState(false);
    return (
        <div className="relative">
            <button
                type="button"
                onClick={() => setOpen((v) => !v)}
                aria-expanded={open}
                className="inline-flex h-8 items-center gap-1.5 rounded-lg border border-danger-border bg-background px-3 text-xs font-semibold text-danger-ink transition hover:bg-danger-soft"
            >
                <X className="size-3.5" aria-hidden="true" />
                Reject
            </button>
            {open && (
                <>
                    <div
                        className="fixed inset-0 z-10"
                        onClick={() => setOpen(false)}
                    />
                    <Form
                        action={`/admin/user-approvals/${userId}`}
                        method="patch"
                        onSuccess={() => setOpen(false)}
                        className="absolute right-0 z-20 mt-2 grid min-w-64 gap-2 rounded-xl border border-border bg-card p-3 shadow-lg"
                    >
                        {({ processing }) => (
                            <>
                                <input
                                    type="hidden"
                                    name="action"
                                    value="reject"
                                />
                                <label className="grid gap-1 text-xs font-semibold text-foreground">
                                    Rejection reason
                                    <input
                                        name="reason"
                                        required
                                        placeholder="Enter a reason"
                                        aria-label={`Rejection reason for ${userName}`}
                                        className="h-9 rounded-lg border border-input bg-background px-2 text-xs font-normal"
                                    />
                                </label>
                                <button
                                    disabled={processing}
                                    className="inline-flex h-9 items-center justify-center gap-1.5 rounded-lg bg-danger-soft px-3 text-xs font-semibold text-danger-ink transition hover:bg-danger-soft/80 disabled:opacity-60"
                                >
                                    <X
                                        className="size-3.5"
                                        aria-hidden="true"
                                    />
                                    {processing
                                        ? 'Rejecting…'
                                        : 'Confirm reject'}
                                </button>
                            </>
                        )}
                    </Form>
                </>
            )}
        </div>
    );
}

// ─── Shared helpers ───────────────────────────────────────────────────────────

function Field({
    name,
    label,
    error,
    type = 'text',
    defaultValue,
    required = false,
    readOnly = false,
    hint,
}: {
    name: string;
    label: string;
    error?: string;
    type?: string;
    defaultValue?: string;
    required?: boolean;
    readOnly?: boolean;
    hint?: string;
}) {
    return (
        <label className="block text-sm font-medium text-foreground">
            {label}
            {required && <span className="ml-0.5 text-destructive">*</span>}
            <input
                name={name}
                type={type}
                defaultValue={defaultValue}
                required={required}
                readOnly={readOnly}
                autoComplete={
                    name === 'password' || name === 'password_confirmation'
                        ? 'new-password'
                        : undefined
                }
                className="mt-1.5 h-11 w-full rounded-lg border border-input bg-background px-3 text-sm read-only:bg-muted read-only:text-muted-foreground focus:ring-2 focus:ring-brand/40 focus:outline-none"
            />
            {hint && (
                <span className="mt-1 block text-xs font-normal text-muted-foreground">
                    {hint}
                </span>
            )}
            {error && <ErrorText>{error}</ErrorText>}
        </label>
    );
}

function ErrorText({ children }: { children: string }) {
    return (
        <span className="mt-1 block text-xs text-destructive">{children}</span>
    );
}

import { Form, Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Check, Clock3, History, Pencil, ShieldCheck, Trash2, UserRound, X } from 'lucide-react';

type UserRow = {
    id: number;
    name: string;
    email: string;
    phone: string | null;
    role: string | null;
    status: string;
    is_active: boolean;
    is_member: boolean;
    has_registration: boolean;
    is_privileged: boolean;
    is_self: boolean;
    created_at: string | null;
    admission_student_id: number | null;
};
type Props = {
    users: { data: UserRow[]; links: { url: string | null; label: string; active: boolean }[] };
    filters: { search?: string; role?: string; status?: string };
    counts: { total: number; pending: number; approved: number; rejected: number; suspended: number };
    canManageAdmissions: boolean;
};

const roles = [
    ['member', 'Member'], ['staff', 'Teacher / staff'], ['student', 'Student'],
    ['parent', 'Parent'], ['accountant', 'Accountant'],
];
const statusStyle: Record<string, string> = {
    pending: 'bg-amber-100 text-amber-900', approved: 'bg-emerald-100 text-emerald-900',
    rejected: 'bg-rose-100 text-rose-900', suspended: 'bg-slate-200 text-slate-800',
    inactive: 'bg-slate-200 text-slate-800',
};

export default function UsersPage({ users, filters, counts, canManageAdmissions }: Props) {
    const [createOpen, setCreateOpen] = useState(false);
    const { t } = useTranslation();
    const summary = [
        ['All users', counts.total], ['Pending', counts.pending], ['Approved', counts.approved],
        ['Rejected', counts.rejected], ['Suspended', counts.suspended],
    ];

    return <>
        <Head title="Users" />
        <main className="space-y-6 p-4 sm:p-6">
            <header className="flex flex-wrap items-end justify-between gap-4">
                <div>
                <p className="text-sm font-semibold uppercase tracking-wider text-emerald-700">Administration</p>
                <h1 className="mt-1 text-2xl font-bold">Users</h1>
                <p className="mt-1 text-sm text-muted-foreground">Manage school accounts and review registration requests.</p>
                </div>
                <button type="button" onClick={() => setCreateOpen(true)} className="inline-flex min-h-11 items-center justify-center rounded-lg bg-emerald-700 px-5 font-semibold text-white shadow-sm transition-colors hover:bg-emerald-800 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600 focus-visible:ring-offset-2">
                    Create user
                </button>
            </header>

            <Dialog open={createOpen} onOpenChange={setCreateOpen}>
                <DialogContent className="max-h-[calc(100svh-2rem)] gap-0 overflow-y-auto rounded-2xl border-border bg-card p-0 sm:max-w-2xl">
                    <DialogHeader className="border-b px-6 py-5 text-left">
                        <DialogTitle>Create a user account</DialogTitle>
                        <DialogDescription>Create an approved account for this school. The user will change their temporary password after sign-in.</DialogDescription>
                    </DialogHeader>
                    <Form action="/admin/users" method="post" resetOnSuccess onSuccess={() => setCreateOpen(false)} className="grid gap-4 p-6 sm:grid-cols-2">
                        {({ errors, processing }) => <>
                            <Field name="name" label="Full name" error={errors.name} required />
                            <Field name="email" label="Email" type="email" error={errors.email} required />
                            <Field name="phone" label="Phone" error={errors.phone} />
                            <label className="block text-sm font-medium">Account role
                                <select name="role" required defaultValue="" className="mt-1 min-h-11 w-full rounded-lg border bg-background px-3">
                                    <option value="" disabled>Choose a role</option>{roles.map(([value, label]) => <option key={value} value={value}>{label}</option>)}
                                </select>{errors.role && <ErrorText>{errors.role}</ErrorText>}
                            </label>
                            <Field name="password" label="Temporary password" type="password" error={errors.password} required />
                            <Field name="password_confirmation" label="Confirm password" type="password" required />
                            <DialogFooter className="gap-2 border-t pt-4 sm:col-span-2 sm:flex-row sm:justify-end">
                                <DialogClose asChild><button type="button" className="min-h-11 rounded-lg border px-5 font-semibold">Cancel</button></DialogClose>
                                <button disabled={processing} className="min-h-11 rounded-lg bg-emerald-800 px-5 font-semibold text-white disabled:opacity-60">{processing ? 'Creating…' : 'Create user'}</button>
                            </DialogFooter>
                        </>}
                    </Form>
                </DialogContent>
            </Dialog>

            <section aria-label="User totals" className="grid grid-cols-2 gap-3 lg:grid-cols-5">
                {summary.map(([label, value]) => <div key={label} className="rounded-xl border bg-card p-4">
                    <p className="text-sm text-muted-foreground">{label}</p><p className="mt-1 text-2xl font-bold">{value ?? 0}</p>
                </div>)}
            </section>

            <Form action="/admin/users" method="get" className="grid gap-3 rounded-xl border bg-card p-4 sm:grid-cols-[1fr_190px_180px_auto]">
                <input name="search" defaultValue={filters.search} placeholder="Search name or email" aria-label="Search name or email" className="min-h-11 rounded-lg border bg-background px-3" />
                <select name="role" defaultValue={filters.role ?? ''} aria-label="Filter by role" className="min-h-11 rounded-lg border bg-background px-3">
                    <option value="">All roles</option>{roles.map(([value, label]) => <option key={value} value={value}>{label}</option>)}
                </select>
                <select name="status" defaultValue={filters.status ?? ''} aria-label="Filter by status" className="min-h-11 rounded-lg border bg-background px-3">
                    <option value="">All statuses</option>{['pending', 'approved', 'rejected', 'suspended'].map((status) => <option key={status} value={status}>{status}</option>)}
                </select>
                <button className="min-h-11 rounded-lg bg-emerald-800 px-5 font-semibold text-white">Filter</button>
            </Form>

            <div className="overflow-hidden rounded-xl border bg-card">
                <div className="overflow-x-auto">
                    <table className="w-full min-w-[1120px] text-left text-sm">
                        <thead className="bg-muted/60"><tr>{['Name', 'Email', 'Phone', 'Role', 'Approval status', 'Account', 'Actions'].map((heading) => <th key={heading} className="px-4 py-3 font-semibold">{heading}</th>)}</tr></thead>
                        <tbody className="divide-y">
                            {users.data.map((user) => {
                                const status = !user.is_active && user.status === 'approved' ? 'inactive' : user.status;
                                return <tr key={user.id} className="align-top">
                                    <td className="px-4 py-4 font-medium">{user.name}<div className="mt-1 text-xs text-muted-foreground">{user.created_at ? new Date(user.created_at).toLocaleDateString() : ''}</div></td>
                                    <td className="px-4 py-4">{user.email}</td><td className="px-4 py-4">{user.phone || '—'}</td>
                                    <td className="px-4 py-4 capitalize">{user.role || '—'}</td>
                                    <td className="px-4 py-4"><span aria-label={`Approval status: ${status}`} className={`inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 text-xs font-bold capitalize ${statusStyle[status] ?? 'bg-muted text-muted-foreground'}`}><span className="size-1.5 rounded-full bg-current" aria-hidden="true" />{status}</span></td>
                                    <td className="px-4 py-4"><span className={`inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs font-medium ${user.is_member ? 'border-border bg-muted/50 text-foreground' : 'border-blue-200 bg-blue-50 text-blue-800 dark:border-blue-900 dark:bg-blue-950 dark:text-blue-200'}`}>{user.is_member ? <ShieldCheck className="size-3.5" aria-hidden="true" /> : <Clock3 className="size-3.5" aria-hidden="true" />}{user.is_member ? 'School member' : 'Registration request'}</span></td>
                                    <td className="px-4 py-3">
                                        <div className="flex max-w-[390px] flex-wrap items-start gap-2">
                                        {canManageAdmissions && user.admission_student_id !== null && <Link href={`/admin/admission?student_id=${user.admission_student_id}`} className="inline-flex min-h-9 items-center gap-1.5 rounded-lg bg-sky-700 px-3 text-xs font-semibold text-white shadow-xs transition-colors hover:bg-sky-800 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-600"><UserRound className="size-3.5" aria-hidden="true" />{t('users.admissionPending')}</Link>}
                                        <details className="group relative">
                                            <summary aria-label={`Edit ${user.name}`} className="inline-flex min-h-9 cursor-pointer list-none items-center gap-1.5 rounded-lg border border-border bg-background px-3 text-xs font-semibold text-foreground shadow-xs transition-colors hover:bg-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring [&::-webkit-details-marker]:hidden"><Pencil className="size-3.5" aria-hidden="true" />Edit</summary>
                                            <Form action={`/admin/users/${user.id}`} method="patch" className="absolute right-0 z-20 mt-2 grid min-w-64 gap-2 rounded-xl border bg-card p-3 shadow-lg">
                                                {({ errors, processing }) => <>
                                                    <Field name="name" label="Full name" defaultValue={user.name} error={errors.name} required />
                                                    <Field name="email" label="Email" type="email" defaultValue={user.email} error={errors.email} required />
                                                    <Field name="phone" label="Phone" defaultValue={user.phone ?? ''} error={errors.phone} />
                                                    {!user.is_privileged && <label className="block text-xs font-medium">Role<select name="role" defaultValue={user.role ?? 'member'} className="mt-1 min-h-10 w-full rounded border bg-card px-2">{roles.map(([value, label]) => <option key={value} value={value}>{label}</option>)}</select>{errors.role && <ErrorText>{errors.role}</ErrorText>}</label>}
                                                    <button disabled={processing} className="min-h-10 rounded bg-emerald-800 px-3 text-sm font-semibold text-white">Save changes</button>
                                                </>}
                                            </Form>
                                        </details>
                                        {user.status === 'pending' && <>
                                            <Form action={`/admin/user-approvals/${user.id}`} method="patch"><input type="hidden" name="action" value="approve" /><button aria-label={`Approve ${user.name}`} className="inline-flex min-h-9 items-center gap-1.5 rounded-lg bg-emerald-700 px-3 text-xs font-semibold text-white shadow-xs transition-colors hover:bg-emerald-800 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600"><Check className="size-3.5" aria-hidden="true" />Approve</button></Form>
                                            <details className="group relative">
                                                <summary aria-label={`Reject ${user.name}`} className="inline-flex min-h-9 cursor-pointer list-none items-center gap-1.5 rounded-lg border border-rose-200 bg-rose-50 px-3 text-xs font-semibold text-rose-800 transition-colors hover:bg-rose-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-rose-500 dark:border-rose-900 dark:bg-rose-950 dark:text-rose-200 [&::-webkit-details-marker]:hidden"><X className="size-3.5" aria-hidden="true" />Reject</summary>
                                                <Form action={`/admin/user-approvals/${user.id}`} method="patch" className="absolute right-0 z-20 mt-2 grid min-w-64 gap-2 rounded-xl border bg-card p-3 shadow-lg"><input type="hidden" name="action" value="reject" /><label className="grid gap-1 text-xs font-semibold text-foreground">Rejection reason<input name="reason" aria-label={`Rejection reason for ${user.name}`} required placeholder="Enter a reason" className="min-h-9 rounded-md border bg-background px-2 font-normal" /></label><button className="inline-flex min-h-9 items-center justify-center gap-1.5 rounded-lg bg-rose-700 px-3 text-xs font-semibold text-white hover:bg-rose-800"><X className="size-3.5" aria-hidden="true" />Confirm reject</button></Form>
                                            </details>
                                            <Link href={`/admin/user-approvals/${user.id}`} className="inline-flex min-h-9 items-center gap-1.5 rounded-lg px-2 text-xs font-semibold text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"><UserRound className="size-3.5" aria-hidden="true" />View</Link>
                                        </>}
                                        {user.status === 'approved' && user.has_registration && <Link href={`/admin/user-approvals/${user.id}`} className="inline-flex min-h-9 items-center gap-1.5 rounded-lg px-2 text-xs font-semibold text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"><History className="size-3.5" aria-hidden="true" />History / suspend</Link>}
                                        {!user.is_self ? <Form action={`/admin/users/${user.id}`} method="delete" onSubmit={(event) => { if (!window.confirm(`Remove ${user.name} from this school?`)) event.preventDefault(); }}><button aria-label={`Delete ${user.name}`} className="inline-flex min-h-9 items-center gap-1.5 rounded-lg border border-rose-200 bg-background px-3 text-xs font-semibold text-rose-700 transition-colors hover:bg-rose-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-rose-500 dark:border-rose-900 dark:text-rose-300 dark:hover:bg-rose-950"><Trash2 className="size-3.5" aria-hidden="true" />Delete</button></Form> : <span className="inline-flex min-h-9 items-center px-2 text-xs text-muted-foreground">Current account</span>}
                                        </div>
                                    </td>
                                </tr>;
                            })}
                            {users.data.length === 0 && <tr><td colSpan={7} className="px-4 py-12 text-center text-muted-foreground">No users match these filters.</td></tr>}
                        </tbody>
                    </table>
                </div>
                <nav aria-label="User pages" className="flex flex-wrap gap-2 border-t p-3">{users.links.map((link, index) => <Link key={index} href={link.url ?? '#'} aria-current={link.active ? 'page' : undefined} className={`rounded border px-3 py-2 text-sm ${link.active ? 'bg-emerald-800 text-white' : ''} ${!link.url ? 'pointer-events-none opacity-40' : ''}`} dangerouslySetInnerHTML={{ __html: link.label }} />)}</nav>
            </div>
        </main>
    </>;
}

function Field({ name, label, error, type = 'text', defaultValue, required = false }: { name: string; label: string; error?: string; type?: string; defaultValue?: string; required?: boolean }) {
    return <label className="block text-sm font-medium">{label}<input name={name} type={type} defaultValue={defaultValue} required={required} autoComplete={name === 'password' || name === 'password_confirmation' ? 'new-password' : undefined} className="mt-1 min-h-11 w-full rounded-lg border bg-background px-3" />{error && <ErrorText>{error}</ErrorText>}</label>;
}

function ErrorText({ children }: { children: string }) {
    return <span className="mt-1 block text-xs text-rose-700">{children}</span>;
}

import { Form, Head, Link } from '@inertiajs/react';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';

type UserRow = {
    id: number;
    name: string;
    email: string;
    phone: string | null;
    role: string;
    status: string;
    created_at: string | null;
};
type Props = {
    users: {
        data: UserRow[];
        links: { url: string | null; label: string; active: boolean }[];
    };
    counts: Record<string, number>;
    filters: { search?: string; role?: string; status?: string };
};
const badge: Record<string, string> = {
    pending: 'bg-amber-100 text-amber-900',
    approved: 'bg-emerald-100 text-emerald-900',
    rejected: 'bg-rose-100 text-rose-900',
    suspended: 'bg-slate-200 text-slate-800',
};

export default function UserApprovals({ users, counts, filters }: Props) {
    const cards = [
        ['Registered', counts.total],
        ['Pending', counts.pending],
        ['Approved', counts.approved],
        ['Rejected', counts.rejected],
        ['Suspended', counts.suspended],
    ];
    return (
        <>
            <Head title="User approvals" />
            <AdminPageContent>
                <AdminPageHeader
                    eyebrow="Administration"
                    title="User approvals"
                    description="Review registrations for this school."
                />
                <section className="grid grid-cols-2 gap-3 lg:grid-cols-5">
                    {cards.map(([label, value]) => (
                        <div
                            key={label}
                            className="rounded-xl border bg-card p-4"
                        >
                            <p className="text-sm text-muted-foreground">
                                {label}
                            </p>
                            <p className="mt-1 text-2xl font-bold">
                                {value ?? 0}
                            </p>
                        </div>
                    ))}
                </section>
                <Form
                    action="/admin/user-approvals"
                    method="get"
                    className="grid gap-3 rounded-xl border bg-card p-4 sm:grid-cols-[1fr_180px_180px_auto]"
                >
                    <input
                        name="search"
                        defaultValue={filters.search}
                        placeholder="Search name or email"
                        aria-label="Search name or email"
                        className="min-h-11 rounded-lg border bg-background px-3"
                    />
                    <select
                        name="role"
                        defaultValue={filters.role ?? ''}
                        aria-label="Filter account type"
                        className="min-h-11 rounded-lg border bg-background px-3"
                    >
                        <option value="">All account types</option>
                        <option value="student">Student</option>
                        <option value="parent">Parent</option>
                        <option value="staff">Teacher / staff</option>
                    </select>
                    <select
                        name="status"
                        defaultValue={filters.status ?? ''}
                        aria-label="Filter approval status"
                        className="min-h-11 rounded-lg border bg-background px-3"
                    >
                        <option value="">All statuses</option>
                        {['pending', 'approved', 'rejected', 'suspended'].map(
                            (s) => (
                                <option key={s}>{s}</option>
                            ),
                        )}
                    </select>
                    <button className="min-h-11 rounded-lg bg-emerald-800 px-5 font-semibold text-white">
                        Filter
                    </button>
                </Form>
                <div className="overflow-hidden rounded-xl border bg-card">
                    <div className="overflow-x-auto">
                        <table className="table-stack w-full min-w-[780px] text-left text-sm">
                            <thead className="bg-muted/60">
                                <tr>
                                    {[
                                        'Name',
                                        'Email',
                                        'Phone',
                                        'Account type',
                                        'Registered',
                                        'Status',
                                        '',
                                    ].map((h) => (
                                        <th
                                            key={h}
                                            className="px-4 py-3 font-semibold"
                                        >
                                            {h}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {users.data.map((user) => (
                                    <tr key={user.id}>
                                        <td className="px-4 py-3 font-medium">
                                            {user.name}
                                        </td>
                                        <td data-label="Email" className="px-4 py-3">
                                            {user.email}
                                        </td>
                                        <td data-label="Phone" className="px-4 py-3">
                                            {user.phone || '—'}
                                        </td>
                                        <td data-label="Account type" className="px-4 py-3 capitalize">
                                            {user.role}
                                        </td>
                                        <td data-label="Registered" className="px-4 py-3">
                                            {user.created_at
                                                ? new Date(
                                                      user.created_at,
                                                  ).toLocaleDateString()
                                                : '—'}
                                        </td>
                                        <td data-label="Status" className="px-4 py-3">
                                            <span
                                                className={`rounded-full px-2.5 py-1 text-xs font-semibold capitalize ${badge[user.status] ?? ''}`}
                                            >
                                                {user.status}
                                            </span>
                                        </td>
                                        <td className="px-4 py-3">
                                            <Link
                                                href={`/admin/user-approvals/${user.id}`}
                                                className="font-semibold text-emerald-800"
                                            >
                                                View
                                            </Link>
                                        </td>
                                    </tr>
                                ))}
                                {users.data.length === 0 && (
                                    <tr>
                                        <td
                                            colSpan={7}
                                            className="px-4 py-12 text-center text-muted-foreground"
                                        >
                                            No registrations match these
                                            filters.
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>
                    <nav
                        aria-label="Pagination"
                        className="flex flex-wrap gap-2 border-t p-3"
                    >
                        {users.links.map((link, i) => (
                            <Link
                                key={i}
                                href={link.url ?? '#'}
                                aria-current={link.active ? 'page' : undefined}
                                className={`rounded border px-3 py-2 text-sm ${link.active ? 'bg-emerald-800 text-white' : ''} ${!link.url ? 'pointer-events-none opacity-40' : ''}`}
                                dangerouslySetInnerHTML={{ __html: link.label }}
                            />
                        ))}
                    </nav>
                </div>
            </AdminPageContent>
        </>
    );
}

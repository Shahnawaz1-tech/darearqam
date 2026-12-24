import { Form, Head, Link } from '@inertiajs/react';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import { formatDate } from '@/components/exams/shared';
import { useI18n } from '@/lib/i18n';
import { useStatusWords } from '@/lib/status-words';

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
    const { t, locale } = useI18n();
    const word = useStatusWords();
    const cards = [
        [t('userApprovals.registered'), counts.total],
        [t('applications.status.pending'), counts.pending],
        [t('applications.status.approved'), counts.approved],
        [t('applications.status.rejected'), counts.rejected],
        [t('platform.count.suspended'), counts.suspended],
    ];
    return (
        <>
            <Head title={t('userApprovals.userApprovals')} />
            <AdminPageContent>
                <AdminPageHeader
                    eyebrow={t('userApprovals.administration')}
                    title={t('userApprovals.userApprovals')}
                    description={t('userApprovals.reviewRegistrationsForThisSchool')}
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
                        placeholder={t('common.searchNameOrEmail')}
                        aria-label={t('common.searchNameOrEmail')}
                        className="min-h-11 rounded-lg border bg-background px-3"
                    />
                    <select
                        name="role"
                        defaultValue={filters.role ?? ''}
                        aria-label={t('userApprovals.filterAccountType')}
                        className="min-h-11 rounded-lg border bg-background px-3"
                    >
                        <option value="">{t('userApprovals.allAccountTypes')}</option>
                        <option value="student">{t('role.student')}</option>
                        <option value="parent">{t('role.parent')}</option>
                        <option value="staff">{t('userApprovals.teacherStaff')}</option>
                    </select>
                    <select
                        name="status"
                        defaultValue={filters.status ?? ''}
                        aria-label={t('userApprovals.filterApprovalStatus')}
                        className="min-h-11 rounded-lg border bg-background px-3"
                    >
                        <option value="">{t('dash.allStatuses')}</option>
                        {['pending', 'approved', 'rejected', 'suspended'].map(
                            (s) => (
                                <option key={s}>{s}</option>
                            ),
                        )}
                    </select>
                    <button className="min-h-11 rounded-lg bg-emerald-800 px-5 font-semibold text-white">
                        {t('dash.filter')}
                    </button>
                </Form>
                <div className="overflow-hidden rounded-xl border bg-card">
                    <div className="overflow-x-auto">
                        <table className="table-stack w-full min-w-[780px] text-left text-sm">
                            <thead className="bg-muted/60">
                                <tr>
                                    {[
                                        t('studentProfile.name'),
                                        t('common.email'),
                                        t('studentProfile.phone'),
                                        t('userApprovals.accountType'),
                                        t('userApprovals.registered'),
                                        t('dash.status'),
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
                                        <td data-label={t('common.email')} className="px-4 py-3">
                                            {user.email}
                                        </td>
                                        <td data-label={t('mobile.phone')} className="px-4 py-3">
                                            {user.phone || '—'}
                                        </td>
                                        <td data-label={t('userApprovals.accountType')} className="px-4 py-3 capitalize">
                                            {word(user.role)}
                                        </td>
                                        <td data-label={t('userApprovals.registered')} className="px-4 py-3">
                                            {formatDate(user.created_at, locale)}
                                        </td>
                                        <td data-label={t('dash.status')} className="px-4 py-3">
                                            <span
                                                className={`rounded-full px-2.5 py-1 text-xs font-semibold capitalize ${badge[user.status] ?? ''}`}
                                            >
                                                {word(user.status)}
                                            </span>
                                        </td>
                                        <td className="px-4 py-3">
                                            <Link
                                                href={`/admin/user-approvals/${user.id}`}
                                                className="font-semibold text-emerald-800"
                                            >
                                                {t('common.view')}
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
                                            {t('userApprovals.noRegistrationsMatchTheseFilters')}
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>
                    <nav
                        aria-label={t('userApprovals.pagination')}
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

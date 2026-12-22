import { Form, Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';

type Props = {
    user: {
        id: number;
        name: string;
        email: string;
        phone: string | null;
        registration_role: string;
        registration_status: string;
        created_at: string;
        approved_at: string | null;
        rejected_at: string | null;
        rejection_reason: string | null;
        suspension_reason: string | null;
    };
    history: {
        action: string;
        previous_status: string | null;
        new_status: string;
        reason: string | null;
        created_at: string;
    }[];
    canSuspend: boolean;
};
export default function UserApprovalDetail({
    user,
    history,
    canSuspend,
}: Props) {
    const { t } = useTranslation();
    const [action, setAction] = useState(
        user.registration_status === 'approved'
            ? 'suspend'
            : user.registration_status === 'suspended'
              ? 'reactivate'
              : 'approve',
    );
    const needsReason = action === 'reject' || action === 'suspend';
    const canReview =
        user.registration_status === 'pending' ||
        (canSuspend && user.registration_status !== 'rejected');
    return (
        <>
            <Head title={`Registration: ${user.name}`} />
            <AdminPageContent className="max-w-4xl">
                <Link
                    href="/admin/user-approvals"
                    className="text-sm font-semibold text-emerald-800"
                >
                    ← All registrations
                </Link>
                <section className="rounded-xl border bg-card p-5 sm:p-7">
                    <AdminPageHeader
                        eyebrow="Registration details"
                        title={user.name}
                    />
                    <dl className="mt-6 grid gap-4 sm:grid-cols-2">
                        {[
                            ['Email', user.email],
                            ['Phone', user.phone || 'Not provided'],
                            ['Account type', user.registration_role],
                            ['Status', user.registration_status],
                            [
                                'Registered',
                                new Date(user.created_at).toLocaleString(),
                            ],
                        ].map(([k, v]) => (
                            <div key={k}>
                                <dt className="text-sm text-muted-foreground">
                                    {k}
                                </dt>
                                <dd
                                    className={`mt-1 font-medium ${k === 'Email' ? 'break-all' : 'capitalize'}`}
                                >
                                    {v}
                                </dd>
                            </div>
                        ))}
                    </dl>
                    {!canSuspend &&
                        ['approved', 'suspended'].includes(
                            user.registration_status,
                        ) && (
                            <p className="mt-8 border-t pt-5 text-sm text-muted-foreground">
                                {t('users.adminOnlyChanges')}
                            </p>
                        )}
                    {canReview && (
                        <Form
                            action={`/admin/user-approvals/${user.id}`}
                            method="patch"
                            className="mt-8 space-y-3 border-t pt-5"
                        >
                            <label
                                className="block text-sm font-semibold"
                                htmlFor="action"
                            >
                                Review action
                            </label>
                            <select
                                id="action"
                                name="action"
                                value={action}
                                onChange={(e) => setAction(e.target.value)}
                                className="min-h-11 w-full rounded-lg border bg-background px-3 sm:max-w-sm"
                            >
                                {user.registration_status === 'pending' && (
                                    <>
                                        <option value="approve">Approve</option>
                                        <option value="reject">Reject</option>
                                    </>
                                )}
                                {user.registration_status === 'approved' && (
                                    <option value="suspend">Suspend</option>
                                )}
                                {user.registration_status === 'suspended' && (
                                    <option value="reactivate">
                                        Reactivate
                                    </option>
                                )}
                            </select>
                            {needsReason && (
                                <div>
                                    <label
                                        htmlFor="reason"
                                        className="block text-sm font-semibold"
                                    >
                                        Reason (required)
                                    </label>
                                    <textarea
                                        id="reason"
                                        name="reason"
                                        required
                                        maxLength={2000}
                                        rows={3}
                                        className="mt-1 w-full rounded-lg border bg-background p-3"
                                    />
                                </div>
                            )}
                            <button className="min-h-11 rounded-lg bg-emerald-800 px-5 font-semibold text-white">
                                Save decision
                            </button>
                        </Form>
                    )}
                </section>
                <section className="rounded-xl border bg-card p-5">
                    <h2 className="text-lg font-bold">Approval history</h2>
                    {history.length ? (
                        <ol className="mt-4 space-y-4">
                            {history.map((item, i) => (
                                <li
                                    key={i}
                                    className="border-l-2 border-emerald-600 pl-4"
                                >
                                    <p className="font-semibold capitalize">
                                        {item.action}:{' '}
                                        {item.previous_status ?? 'new'} →{' '}
                                        {item.new_status}
                                    </p>
                                    <p className="text-sm text-muted-foreground">
                                        {new Date(
                                            item.created_at,
                                        ).toLocaleString()}
                                        {item.reason ? ` · ${item.reason}` : ''}
                                    </p>
                                </li>
                            ))}
                        </ol>
                    ) : (
                        <p className="mt-3 text-sm text-muted-foreground">
                            No review actions recorded.
                        </p>
                    )}
                </section>
            </AdminPageContent>
        </>
    );
}

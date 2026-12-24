import { Form, Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import { useI18n } from '@/lib/i18n';
import { formatDate } from '@/components/exams/shared';
import { useStatusWords } from '@/lib/status-words';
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
    const { t, locale } = useI18n();
    const word = useStatusWords();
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
            <Head title={t('userApprovalDetail.registration', { name: user.name })} />
            <AdminPageContent className="max-w-4xl">
                <Link
                    href="/admin/user-approvals"
                    className="text-sm font-semibold text-emerald-800"
                >
                    {t('userApprovalDetail.allRegistrations')}
                </Link>
                <section className="rounded-xl border bg-card p-5 sm:p-7">
                    <AdminPageHeader
                        eyebrow={t('userApprovalDetail.registrationDetails')}
                        title={user.name}
                    />
                    <dl className="mt-6 grid gap-4 sm:grid-cols-2">
                        {[
                            [t('common.email'), user.email],
                            [t('studentProfile.phone'), user.phone || t('userApprovalDetail.notProvided')],
                            [t('userApprovals.accountType'), word(user.registration_role)],
                            [t('dash.status'), word(user.registration_status)],
                            [
                                t('userApprovals.registered'),
                                formatDate(user.created_at, locale),
                            ],
                        ].map(([k, v]) => (
                            <div key={k}>
                                <dt className="text-sm text-muted-foreground">
                                    {k}
                                </dt>
                                <dd
                                    className={`mt-1 font-medium ${v === user.email ? 'break-all' : ''}`}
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
                                {t('userApprovalDetail.reviewAction')}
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
                                        <option value="approve">{t('leave.approve')}</option>
                                        <option value="reject">{t('common.reject')}</option>
                                    </>
                                )}
                                {user.registration_status === 'approved' && (
                                    <option value="suspend">{t('platform.action.suspend')}</option>
                                )}
                                {user.registration_status === 'suspended' && (
                                    <option value="reactivate">
                                        {t('userApprovalDetail.reactivate')}
                                    </option>
                                )}
                            </select>
                            {needsReason && (
                                <div>
                                    <label
                                        htmlFor="reason"
                                        className="block text-sm font-semibold"
                                    >
                                        {t('common.reasonRequired')}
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
                                {t('userApprovalDetail.saveDecision')}
                            </button>
                        </Form>
                    )}
                </section>
                <section className="rounded-xl border bg-card p-5">
                    <h2 className="text-lg font-bold">{t('userApprovalDetail.approvalHistory')}</h2>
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
                            {t('userApprovalDetail.noReviewActionsRecorded')}
                        </p>
                    )}
                </section>
            </AdminPageContent>
        </>
    );
}

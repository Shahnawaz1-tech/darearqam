import { Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import { AccountStatus, useReview } from '@/components/admin/user-parts';
import { formatDate, formatDateTime } from '@/components/exams/shared';
import { Panel } from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import { useStatusWords } from '@/lib/status-words';
import { index } from '@/routes/admin/user-approvals';

type Props = {
    user: {
        id: number;
        name: string;
        email: string;
        phone: string | null;
        registration_role: string;
        registration_status: string;
        created_at: string;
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
    const review = useReview();
    const status = user.registration_status;
    const reason =
        status === 'rejected'
            ? user.rejection_reason
            : status === 'suspended'
              ? user.suspension_reason
              : null;

    return (
        <>
            <Head
                title={t('userApprovalDetail.registration', {
                    name: user.name,
                })}
            />
            <AdminPageContent>
                <AdminPageHeader
                    title={user.name}
                    description={t('userApprovalDetail.registrationDetails')}
                    actions={
                        <div className="flex flex-wrap gap-2">
                            <Button asChild variant="outline">
                                <Link href={index.url()}>
                                    <ArrowLeft
                                        className="rtl:rotate-180"
                                        aria-hidden="true"
                                    />
                                    {t('userApprovalDetail.allRegistrations')}
                                </Link>
                            </Button>
                            {status === 'pending' && (
                                <>
                                    <Button
                                        variant="outline"
                                        onClick={() => review.reject(user)}
                                    >
                                        {t('common.reject')}
                                    </Button>
                                    <Button
                                        onClick={() => review.approve(user)}
                                    >
                                        {t('leave.approve')}
                                    </Button>
                                </>
                            )}
                            {canSuspend && status === 'approved' && (
                                <Button
                                    variant="outline"
                                    onClick={() => review.suspend(user)}
                                >
                                    {t('platform.action.suspend')}
                                </Button>
                            )}
                            {canSuspend && status === 'suspended' && (
                                <Button onClick={() => review.reactivate(user)}>
                                    {t('userApprovalDetail.reactivate')}
                                </Button>
                            )}
                        </div>
                    }
                />
                <Panel title={t('userApprovalDetail.registrationDetails')}>
                    <dl className="grid gap-4 text-sm sm:grid-cols-2 lg:grid-cols-3">
                        <Fact label={t('dash.status')}>
                            <AccountStatus status={status} />
                        </Fact>
                        <Fact label={t('userApprovals.accountType')}>
                            {word(user.registration_role)}
                        </Fact>
                        <Fact label={t('userApprovals.registered')}>
                            {formatDate(user.created_at, locale)}
                        </Fact>
                        <Fact label={t('common.email')}>
                            <bdi dir="ltr" className="break-all">
                                {user.email}
                            </bdi>
                        </Fact>
                        <Fact label={t('studentProfile.phone')}>
                            <bdi dir="ltr">
                                {user.phone ||
                                    t('userApprovalDetail.notProvided')}
                            </bdi>
                        </Fact>
                        {reason && (
                            <Fact label={t('exams.reason')}>
                                <bdi>{reason}</bdi>
                            </Fact>
                        )}
                    </dl>
                    {!canSuspend &&
                        (status === 'approved' || status === 'suspended') && (
                            <p className="mt-4 text-sm text-muted-foreground">
                                {t('users.adminOnlyChanges')}
                            </p>
                        )}
                </Panel>
                <Panel title={t('userApprovalDetail.approvalHistory')}>
                    {history.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            {t('userApprovalDetail.noReviewActionsRecorded')}
                        </p>
                    ) : (
                        <ol className="divide-y divide-border text-sm">
                            {history.map((item, position) => (
                                <li key={position} className="py-2.5">
                                    <p className="font-medium">
                                        {word(item.new_status)}
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        {formatDateTime(
                                            item.created_at,
                                            locale,
                                        )}
                                    </p>
                                    {item.reason && (
                                        <p className="mt-1 break-words">
                                            <bdi>{item.reason}</bdi>
                                        </p>
                                    )}
                                </li>
                            ))}
                        </ol>
                    )}
                </Panel>
            </AdminPageContent>
            {review.dialogs}
        </>
    );
}

function Fact({
    label,
    children,
}: {
    label: string;
    children: React.ReactNode;
}) {
    return (
        <div className="min-w-0">
            <dt className="text-xs text-muted-foreground">{label}</dt>
            <dd className="mt-0.5 font-medium break-words">{children}</dd>
        </div>
    );
}

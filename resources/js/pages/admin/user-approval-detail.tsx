import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, MailWarning } from 'lucide-react';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import {
    AccountStatus,
    Identity,
    RoleChip,
    useReview,
} from '@/components/admin/user-parts';
import { formatDateTime } from '@/components/classwork/shared';
import { cardClass, formatDate } from '@/components/exams/shared';
import { Panel } from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import { index } from '@/routes/admin/user-approvals';

type Props = {
    user: {
        id: number;
        name: string;
        email: string;
        phone: string | null;
        avatar: string | null;
        registration_role: string;
        registration_status: string;
        created_at: string;
        email_confirmed: boolean;
        /** Why this person was turned down or stopped. */
        reason: string | null;
    };
    history: {
        action: string;
        new_status: string;
        reason: string | null;
        created_at: string;
        /** Who did it, unless that account is gone. */
        by: string | null;
    }[];
    canSuspend: boolean;
};

export default function UserApprovalDetail({
    user,
    history,
    canSuspend,
}: Props) {
    const { t, locale } = useI18n();
    const review = useReview();
    const status = user.registration_status;
    const person = { ...user, role: user.registration_role };

    return (
        <>
            <Head
                title={t('userApprovalDetail.registration', {
                    name: user.name,
                })}
            />
            <AdminPageContent>
                <AdminPageHeader
                    title={t('userApprovalDetail.registrationDetails')}
                    description={t('userApprovals.description')}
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
                                        onClick={() => review.reject(person)}
                                    >
                                        {t('common.reject')}
                                    </Button>
                                    <Button
                                        onClick={() => review.approve(person)}
                                    >
                                        {t('leave.approve')}
                                    </Button>
                                </>
                            )}
                            {canSuspend && status === 'approved' && (
                                <Button
                                    variant="outline"
                                    onClick={() => review.suspend(person)}
                                >
                                    {t('platform.action.suspend')}
                                </Button>
                            )}
                            {canSuspend && status === 'suspended' && (
                                <Button onClick={() => review.reactivate(person)}>
                                    {t('userApprovalDetail.reactivate')}
                                </Button>
                            )}
                        </div>
                    }
                />
                <div className="@container">
                    <div className="grid items-start gap-6 @4xl:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
                        <section className={`${cardClass} min-w-0`}>
                            <h2 className="sr-only">
                                {t('userApprovalDetail.registrationDetails')}
                            </h2>
                            <Identity
                                name={{ text: user.name }}
                                avatar={user.avatar}
                                beside={<AccountStatus status={status} />}
                            >
                                <div className="mt-1.5">
                                    <RoleChip role={user.registration_role} />
                                </div>
                            </Identity>
                            <dl className="mt-4 grid gap-4 border-t border-border pt-4 text-sm sm:grid-cols-2">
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
                                <Fact label={t('userApprovals.registered')}>
                                    {formatDate(user.created_at, locale)}
                                </Fact>
                                {user.reason && (
                                    <Fact label={t('exams.reason')}>
                                        <bdi>{user.reason}</bdi>
                                    </Fact>
                                )}
                            </dl>
                            {!user.email_confirmed && (
                                <p className="mt-4 flex items-start gap-2 rounded-xl bg-warning-soft p-3 text-sm text-warning-ink">
                                    <MailWarning
                                        aria-hidden="true"
                                        className="mt-0.5 size-4 shrink-0"
                                    />
                                    {t('userApprovals.emailNotConfirmed')}
                                </p>
                            )}
                            {!canSuspend &&
                                (status === 'approved' ||
                                    status === 'suspended') && (
                                    <p className="mt-4 text-sm text-muted-foreground">
                                        {t('users.adminOnlyChanges')}
                                    </p>
                                )}
                        </section>
                        <Panel title={t('userApprovalDetail.approvalHistory')}>
                            {history.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    {t(
                                        'userApprovalDetail.noReviewActionsRecorded',
                                    )}
                                </p>
                            ) : (
                                <ol className="grid gap-4 border-s-2 border-border ps-4 text-sm">
                                    {history.map((item, position) => (
                                        <li key={position} className="grid gap-1">
                                            <div>
                                                <AccountStatus
                                                    status={item.new_status}
                                                />
                                            </div>
                                            <p className="text-xs text-muted-foreground">
                                                {formatDateTime(
                                                    item.created_at,
                                                    locale,
                                                )}
                                                {item.by && (
                                                    <>
                                                        {' · '}
                                                        <bdi>{item.by}</bdi>
                                                    </>
                                                )}
                                            </p>
                                            {item.reason && (
                                                <p className="break-words">
                                                    <bdi>{item.reason}</bdi>
                                                </p>
                                            )}
                                        </li>
                                    ))}
                                </ol>
                            )}
                        </Panel>
                    </div>
                </div>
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

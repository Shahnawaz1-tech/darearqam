import { router } from '@inertiajs/react';
import { useState } from 'react';
import { useQuestion } from '@/components/academics/form';
import { useSave } from '@/components/classwork/shared';
import { ReasonDialog } from '@/components/exams/reason-dialog';
import { useErrors, useForgetErrors } from '@/components/finance/dialogs';
import { Pill } from '@/components/finance/shared';
import { useI18n } from '@/lib/i18n';
import { useStatusWords } from '@/lib/status-words';
import { update } from '@/routes/admin/user-approvals';

const TONE = {
    pending: 'wait',
    approved: 'good',
    rejected: 'bad',
    suspended: 'quiet',
    inactive: 'quiet',
} as const;

export function AccountStatus({ status }: { status: string }) {
    const word = useStatusWords();

    return (
        <Pill tone={TONE[status as keyof typeof TONE] ?? 'quiet'}>
            {word(status)}
        </Pill>
    );
}

type Person = { id: number; name: string };

/** Answers somebody who registered. Each answer is asked about once, and a refusal needs a reason. */
export function useReview() {
    const { t } = useI18n();
    const { ask, dialog } = useQuestion();
    const errors = useErrors();
    const forgetErrors = useForgetErrors();
    const { processing, options } = useSave();
    const [refusing, setRefusing] = useState<{
        person: Person;
        action: 'reject' | 'suspend';
    } | null>(null);
    const close = () => {
        forgetErrors();
        setRefusing(null);
    };

    return {
        approve: (person: Person) =>
            ask({
                title: t('users.approve', { name: person.name }),
                text: t('users.approveText'),
                action: t('leave.approve'),
                url: update.url(person.id),
                method: 'patch',
                data: { action: 'approve' },
            }),
        reactivate: (person: Person) =>
            ask({
                title: t('userApprovalDetail.reactivate'),
                text: t('users.reactivateText', { name: person.name }),
                action: t('userApprovalDetail.reactivate'),
                url: update.url(person.id),
                method: 'patch',
                data: { action: 'reactivate' },
            }),
        reject: (person: Person) => setRefusing({ person, action: 'reject' }),
        suspend: (person: Person) => setRefusing({ person, action: 'suspend' }),
        dialogs: (
            <>
                {dialog}
                {refusing && (
                    <ReasonDialog
                        open
                        title={
                            refusing.action === 'reject'
                                ? t('users.rejectTitle', {
                                      name: refusing.person.name,
                                  })
                                : t('users.suspendTitle', {
                                      name: refusing.person.name,
                                  })
                        }
                        description={t(
                            refusing.action === 'reject'
                                ? 'users.rejectText'
                                : 'users.suspendText',
                        )}
                        confirmLabel={t(
                            refusing.action === 'reject'
                                ? 'common.reject'
                                : 'platform.action.suspend',
                        )}
                        error={errors.reason ?? errors.action}
                        processing={processing}
                        onClose={close}
                        onConfirm={(reason) =>
                            router.patch(
                                update.url(refusing.person.id),
                                { action: refusing.action, reason },
                                options(close),
                            )
                        }
                    />
                )}
            </>
        ),
    };
}

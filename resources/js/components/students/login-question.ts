import type { Question } from '@/components/academics/form';
import type { useI18n } from '@/lib/i18n';

const text = {
    reset: {
        student: 'students.confirmResetStudent',
        parent: 'students.confirmResetParent',
    },
    disable: {
        student: 'students.confirmDisableStudent',
        parent: 'students.confirmDisableParent',
    },
    enable: {
        student: 'students.confirmEnableStudent',
        parent: 'students.confirmEnableParent',
    },
} as const;

const button = {
    reset: 'students.emailPasswordLink',
    disable: 'students.disableLogin',
    enable: 'students.enableLogin',
} as const;

export type LoginAccount = 'student' | 'parent';
export type LoginAction = keyof typeof button;

/** Asks before a login is switched on or off, or a password link is sent. */
export function loginQuestion(
    t: ReturnType<typeof useI18n>['t'],
    student: { id: number; name: string },
    account: LoginAccount,
    action: LoginAction,
    /** Which parent, when there can be more than one. */
    guardianId?: number,
): Question {
    return {
        title: student.name,
        text: t(text[action][account]),
        action: t(button[action]),
        url: `/admin/students/${student.id}/account`,
        data: {
            account,
            action,
            ...(guardianId === undefined ? {} : { guardian_id: guardianId }),
        },
        destructive: action === 'disable',
    };
}

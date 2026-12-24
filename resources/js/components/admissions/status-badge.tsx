import { useI18n } from '@/lib/i18n';

export const STATUSES = [
    'draft',
    'pending',
    'under_review',
    'documents_incomplete',
    'correction_requested',
    'assessment_scheduled',
    'assessment_completed',
    'interview_scheduled',
    'interview_completed',
    'approved',
    'rejected',
    'enrolled',
] as const;
export type ApplicationStatus = (typeof STATUSES)[number];

const TONES: Record<ApplicationStatus, string> = {
    draft: 'bg-muted text-muted-foreground',
    pending: 'bg-warning-soft text-warning-ink',
    under_review: 'bg-info-soft text-info-ink',
    documents_incomplete: 'bg-iris-soft text-iris-ink',
    correction_requested: 'bg-iris-soft text-iris-ink',
    assessment_scheduled: 'bg-info-soft text-info-ink',
    assessment_completed: 'bg-info-soft text-info-ink',
    interview_scheduled: 'bg-info-soft text-info-ink',
    interview_completed: 'bg-info-soft text-info-ink',
    approved: 'bg-success-soft text-success-ink',
    rejected: 'bg-muted text-muted-foreground',
    enrolled: 'bg-success-soft text-success-ink',
};

export function StatusBadge({ status }: { status: ApplicationStatus }) {
    const { t } = useI18n();

    return (
        <span
            className={`inline-block rounded-md px-2 py-0.5 text-xs font-medium ${TONES[status]}`}
        >
            {t(`applications.status.${status}`)}
        </span>
    );
}

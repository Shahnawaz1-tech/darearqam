import { useI18n } from '@/lib/i18n';

export type ApplicationStatus =
    | 'draft'
    | 'pending'
    | 'under_review'
    | 'correction_requested'
    | 'approved'
    | 'rejected';

const TONES: Record<ApplicationStatus, string> = {
    draft: 'bg-muted text-muted-foreground',
    pending: 'bg-warning-soft text-warning-ink',
    under_review: 'bg-info-soft text-info-ink',
    correction_requested: 'bg-iris-soft text-iris-ink',
    approved: 'bg-success-soft text-success-ink',
    rejected: 'bg-muted text-muted-foreground',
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

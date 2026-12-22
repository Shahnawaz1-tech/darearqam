import { Link, usePage } from '@inertiajs/react';
import { MailOpen } from 'lucide-react';
import { useTranslation } from 'react-i18next';

/** Tells a signed-in user that a madrasa is waiting for their answer. */
export function InvitationBanner() {
    const { pendingInvitations } = usePage().props;
    const { t } = useTranslation();

    if (!pendingInvitations) {
        return null;
    }

    return (
        <div
            role="status"
            className="flex flex-wrap items-center gap-3 border-b border-info-border bg-info-soft px-4 py-3 text-sm text-info-ink sm:px-6"
        >
            <MailOpen className="size-4 shrink-0" aria-hidden="true" />
            <span>{t('invitations.banner')}</span>
            <Link href="/invitations" className="font-semibold underline">
                {t('invitations.review')}
            </Link>
        </div>
    );
}

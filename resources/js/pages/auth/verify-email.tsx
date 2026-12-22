import { Form, Head, Link } from '@inertiajs/react';
import { MailCheck } from 'lucide-react';
import { AuthButton } from '@/components/auth/auth-button';
import { AuthStatus } from '@/components/auth/auth-status';
import { useI18n } from '@/lib/i18n';
import { logout } from '@/routes';
import { send } from '@/routes/verification';

export default function VerifyEmail({ status }: { status?: string }) {
    const { t } = useI18n();

    return (
        <>
            <Head title={t('auth.verify.title')} />

            <AuthStatus>
                {status === 'verification-link-sent'
                    ? t('auth.verifySent')
                    : null}
            </AuthStatus>

            <div className="mb-6 flex justify-center">
                <span className="flex size-14 items-center justify-center rounded-2xl bg-success-soft text-success-ink">
                    <MailCheck className="size-7" aria-hidden />
                </span>
            </div>

            <Form {...send.form()} className="grid gap-3">
                {({ processing }) => (
                    <>
                        <AuthButton
                            processing={processing}
                            busyLabel={t('auth.sending')}
                        >
                            {t('auth.resend')}
                        </AuthButton>
                        <Link
                            href={logout()}
                            method="post"
                            as="button"
                            className="h-10 w-full rounded-xl text-sm font-medium text-muted-foreground hover:bg-muted hover:text-foreground"
                        >
                            {t('auth.logout')}
                        </Link>
                    </>
                )}
            </Form>
        </>
    );
}

VerifyEmail.layout = {
    title: 'auth.verify.title',
    description: 'auth.verify.description',
};

import { Form, Head, Link } from '@inertiajs/react';
import { AuthButton } from '@/components/auth/auth-button';
import { AuthField } from '@/components/auth/auth-field';
import { ArrowLeft } from 'lucide-react';
import { AuthStatus } from '@/components/auth/auth-status';
import { Input } from '@/components/ui/input';
import { authInputClass } from '@/layouts/auth/auth-simple-layout';
import { useI18n } from '@/lib/i18n';
import { login } from '@/routes';
import { email } from '@/routes/password';

export default function ForgotPassword({ status }: { status?: string }) {
    const { t } = useI18n();

    return (
        <>
            <Head title={t('auth.forgot.title')} />

            <AuthStatus>{status}</AuthStatus>

            <Form {...email.form()} className="grid gap-5">
                {({ processing, errors }) => (
                    <>
                        <AuthField
                            id="email"
                            label={t('auth.email')}
                            error={errors.email}
                        >
                            {(field) => (
                                <Input
                                    {...field}
                                    type="email"
                                    required
                                    autoComplete="email"
                                    autoFocus
                                    dir="ltr"
                                    placeholder={t('auth.emailPlaceholder')}
                                    className={authInputClass}
                                />
                            )}
                        </AuthField>

                        <AuthButton
                            processing={processing}
                            busyLabel={t('auth.sending')}
                            data-test="email-password-reset-link-button"
                        >
                            {t('auth.sendLink')}
                        </AuthButton>
                    </>
                )}
            </Form>

            <Link
                href={login()}
                className="mt-5 inline-flex w-full items-center justify-center gap-1.5 text-sm font-medium text-muted-foreground hover:text-foreground"
            >
                <ArrowLeft className="size-4 rtl:rotate-180" aria-hidden />
                {t('auth.backToLogin')}
            </Link>
        </>
    );
}

ForgotPassword.layout = {
    title: 'auth.forgot.title',
    description: 'auth.forgot.description',
};

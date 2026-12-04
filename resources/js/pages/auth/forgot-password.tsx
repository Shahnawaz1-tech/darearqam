import { Form, Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { AuthStatus } from '@/components/auth/auth-status';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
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
                        <div className="grid gap-1.5">
                            <Label htmlFor="email">{t('auth.email')}</Label>
                            <Input id="email" type="email" name="email" required autoComplete="email" autoFocus dir="ltr" placeholder={t('auth.emailPlaceholder')} aria-invalid={!!errors.email} className={authInputClass} />
                            <InputError message={errors.email} />
                        </div>

                        <Button
                            className="h-11 w-full rounded-xl bg-brand font-semibold text-brand-foreground shadow-md hover:bg-brand-hover"
                            disabled={processing}
                            aria-busy={processing}
                            data-test="email-password-reset-link-button"
                        >
                            {processing && <Spinner />}
                            {processing ? t('auth.sending') : t('auth.sendLink')}
                        </Button>
                    </>
                )}
            </Form>

            <Link href={login()} className="mt-5 inline-flex w-full items-center justify-center gap-1.5 text-sm font-medium text-muted-foreground hover:text-foreground">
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

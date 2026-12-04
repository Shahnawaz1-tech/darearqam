import { Form, Head, Link } from '@inertiajs/react';
import { AuthStatus } from '@/components/auth/auth-status';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { authInputClass } from '@/layouts/auth/auth-simple-layout';
import { useI18n } from '@/lib/i18n';
import { register } from '@/routes';
import { store } from '@/routes/login';
import { request } from '@/routes/password';

type Props = {
    status?: string;
    canResetPassword: boolean;
    canRegister?: boolean;
};

export default function Login({ status, canResetPassword, canRegister = true }: Props) {
    const { t } = useI18n();

    return (
        <>
            <Head title={t('auth.signIn')} />

            <AuthStatus>{status}</AuthStatus>

            <Form {...store.form()} resetOnSuccess={['password']} className="flex flex-col gap-5">
                {({ processing, errors }) => (
                    <>
                        <div className="grid gap-1.5">
                            <Label htmlFor="email">{t('auth.email')}</Label>
                            <Input
                                id="email"
                                type="email"
                                name="email"
                                required
                                autoFocus
                                tabIndex={1}
                                autoComplete="email"
                                dir="ltr"
                                placeholder={t('auth.emailPlaceholder')}
                                aria-invalid={!!errors.email}
                                className={authInputClass}
                            />
                            <InputError message={errors.email} />
                        </div>

                        <div className="grid gap-1.5">
                            <div className="flex items-center justify-between gap-3">
                                <Label htmlFor="password">{t('auth.password')}</Label>
                                {canResetPassword && (
                                    <Link href={request()} tabIndex={5} className="text-sm font-medium text-brand-ink hover:underline dark:text-emerald-300">
                                        {t('auth.forgotLink')}
                                    </Link>
                                )}
                            </div>
                            <PasswordInput
                                id="password"
                                name="password"
                                required
                                tabIndex={2}
                                autoComplete="current-password"
                                placeholder={t('auth.passwordPlaceholder')}
                                aria-invalid={!!errors.password}
                                className={authInputClass}
                            />
                            <InputError message={errors.password} />
                        </div>

                        <div className="flex items-center gap-2">
                            <Checkbox id="remember" name="remember" tabIndex={3} />
                            <Label htmlFor="remember" className="font-normal text-muted-foreground">
                                {t('auth.remember')}
                            </Label>
                        </div>

                        <Button
                            type="submit"
                            className="h-11 w-full rounded-xl bg-brand font-semibold text-brand-foreground shadow-md hover:bg-brand-hover"
                            tabIndex={4}
                            disabled={processing}
                            aria-busy={processing}
                            data-test="login-button"
                        >
                            {processing && <Spinner />}
                            {processing ? t('auth.signingIn') : t('auth.signIn')}
                        </Button>

                        {canRegister && (
                            <p className="text-center text-sm text-muted-foreground">
                                {t('auth.noAccount')}{' '}
                                <Link href={register()} tabIndex={6} className="font-semibold text-brand-ink hover:underline dark:text-emerald-300">
                                    {t('auth.signUp')}
                                </Link>
                            </p>
                        )}
                    </>
                )}
            </Form>
        </>
    );
}

Login.layout = {
    title: 'auth.login.title',
    description: 'auth.login.description',
};

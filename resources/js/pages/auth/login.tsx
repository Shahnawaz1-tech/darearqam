import { Form, Head, Link } from '@inertiajs/react';
import { AuthButton } from '@/components/auth/auth-button';
import { AuthField } from '@/components/auth/auth-field';
import { AuthStatus } from '@/components/auth/auth-status';
import PasswordInput from '@/components/password-input';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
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

export default function Login({
    status,
    canResetPassword,
    canRegister = true,
}: Props) {
    const { t } = useI18n();

    return (
        <>
            <Head title={t('auth.signIn')} />

            <AuthStatus>{status}</AuthStatus>

            <Form
                {...store.form()}
                resetOnSuccess={['password']}
                className="flex flex-col gap-5"
            >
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
                                    autoFocus
                                    autoComplete="email"
                                    dir="ltr"
                                    placeholder={t('auth.emailPlaceholder')}
                                    className={authInputClass}
                                />
                            )}
                        </AuthField>

                        <AuthField
                            id="password"
                            label={t('auth.password')}
                            error={errors.password}
                            action={
                                canResetPassword && (
                                    <Link
                                        href={request()}
                                        className="text-sm font-medium text-brand-ink hover:underline"
                                    >
                                        {t('auth.forgotLink')}
                                    </Link>
                                )
                            }
                        >
                            {(field) => (
                                <PasswordInput
                                    {...field}
                                    required
                                    autoComplete="current-password"
                                    placeholder={t('auth.passwordPlaceholder')}
                                    className={authInputClass}
                                />
                            )}
                        </AuthField>

                        <div className="flex items-center gap-2">
                            <Checkbox id="remember" name="remember" />
                            <Label
                                htmlFor="remember"
                                className="font-normal text-muted-foreground"
                            >
                                {t('auth.remember')}
                            </Label>
                        </div>

                        <AuthButton
                            processing={processing}
                            busyLabel={t('auth.signingIn')}
                            data-test="login-button"
                        >
                            {t('auth.signIn')}
                        </AuthButton>

                        {canRegister && (
                            <p className="text-center text-sm text-muted-foreground">
                                {t('auth.noAccount')}{' '}
                                <Link
                                    href={register()}
                                    className="font-semibold text-brand-ink hover:underline"
                                >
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

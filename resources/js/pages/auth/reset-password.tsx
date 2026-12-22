import { Form, Head } from '@inertiajs/react';
import { AuthButton } from '@/components/auth/auth-button';
import { AuthField } from '@/components/auth/auth-field';
import PasswordInput from '@/components/password-input';
import { Input } from '@/components/ui/input';
import { authInputClass } from '@/layouts/auth/auth-simple-layout';
import { useI18n } from '@/lib/i18n';
import { update } from '@/routes/password';

type Props = {
    token: string;
    email: string;
    passwordRules: string;
};

export default function ResetPassword({ token, email, passwordRules }: Props) {
    const { t } = useI18n();

    return (
        <>
            <Head title={t('auth.reset.title')} />

            <Form
                {...update.form()}
                transform={(data) => ({ ...data, token, email })}
                resetOnSuccess={['password', 'password_confirmation']}
            >
                {({ processing, errors }) => (
                    <div className="grid gap-5">
                        <AuthField
                            id="email"
                            label={t('auth.email')}
                            error={errors.email}
                        >
                            {(field) => (
                                <Input
                                    {...field}
                                    type="email"
                                    autoComplete="email"
                                    value={email}
                                    dir="ltr"
                                    readOnly
                                    className={`${authInputClass} bg-muted text-muted-foreground`}
                                />
                            )}
                        </AuthField>

                        <AuthField
                            id="password"
                            label={t('auth.newPassword')}
                            error={errors.password}
                        >
                            {(field) => (
                                <PasswordInput
                                    {...field}
                                    autoComplete="new-password"
                                    autoFocus
                                    required
                                    placeholder={t('auth.createPlaceholder')}
                                    passwordrules={passwordRules}
                                    className={authInputClass}
                                />
                            )}
                        </AuthField>

                        <AuthField
                            id="password_confirmation"
                            label={t('auth.confirmPassword')}
                            error={errors.password_confirmation}
                        >
                            {(field) => (
                                <PasswordInput
                                    {...field}
                                    autoComplete="new-password"
                                    required
                                    placeholder={t('auth.confirmPlaceholder')}
                                    passwordrules={passwordRules}
                                    className={authInputClass}
                                />
                            )}
                        </AuthField>

                        <AuthButton
                            processing={processing}
                            busyLabel={t('auth.resetting')}
                            data-test="reset-password-button"
                        >
                            {t('auth.resetPassword')}
                        </AuthButton>
                    </div>
                )}
            </Form>
        </>
    );
}

ResetPassword.layout = {
    title: 'auth.reset.title',
    description: 'auth.reset.description',
};
